/**
 * The MIT License (MIT)
 *
 * Copyright (c) 2026 Printess GmbH & Co. KG
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
 * THE SOFTWARE.
 *
 * Modification is permitted under the terms above. Printess GmbH & Co. KG
 * supports only the official releases of this plugin and does not provide
 * support for modified copies.
 */

/**
 * The merchant's editor for an ordered design (step 12).
 *
 * Opens the order line's save token, and on "add to basket" saves the edited design over the
 * line. The server then resets the line's production to "waiting for approval"; the merchant is
 * asked whether to start it now, which is the order panel's own approve action. A line that has
 * reached a dropshipper before is asked on the order screen instead ("Produce again", with the
 * choice of a new order number). Either way the page returns to the order. Back returns without
 * changing anything.
 *
 * Nothing here follows the variant or the price, unlike the shopper's pages: a merchant edit
 * changes neither. Every price callback is still answered (P60), with the price the line was
 * ordered at, or the editor would show its price as updating for good.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var config = window.printessConfig || {};
	var line = window.printessOrderLine || null;
	var core = window.printessV2Core;

	if ( ! core || ! line ) {
		return;
	}

	var log = core.logger( config );
	var texts = Object.assign( {}, config.strings || {}, line.strings || {} );

	/** The editor instance, once `load()` has handed it over. */
	var editor = null;

	/** The load in progress, so an early price callback can wait for the instance. */
	var loading = null;

	/** Moves on with every price callback, so only the newest is answered. */
	var priceRequestId = 0;

	/** Set while a save is on its way, so a second click cannot save twice. */
	var saving = false;

	function status( text ) {
		var node = document.querySelector( '[data-printess-edit-status]' );

		if ( node ) {
			node.textContent = text || '';
		}
	}

	function leave() {
		window.location.assign( line.backUrl );
	}

	function post( url, body ) {
		return window.fetch( url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce,
			},
			body: JSON.stringify( body ),
		} ).then( function ( response ) {
			return response.json().then( function ( payload ) {
				if ( ! response.ok ) {
					throw new Error( ( payload && payload.message ) || texts.saveFailed );
				}

				return payload;
			} );
		} );
	}

	function answerPrice( requestId ) {
		if ( requestId !== priceRequestId ) {
			return;
		}

		if ( ! editor ) {
			if ( loading ) {
				loading.then( function () {
					answerPrice( requestId );
				} );
			}

			return;
		}

		core.showPrice( editor, line.price, log, 'the order line' );
	}

	/**
	 * Asks whether to start production now, and starts it if so.
	 *
	 * A failure to start is reported but does not keep the merchant here: the design is saved,
	 * and the order screen shows the line's state and offers "Approve" again.
	 */
	function offerStart( state ) {
		if ( ! state || ! state.askToStart || ! window.confirm( state.dropshipped ? texts.startNowDropship : texts.startNow ) ) {
			return Promise.resolve();
		}

		status( texts.starting );
		log( 'Starting production of the edited design.' );

		return post( line.approveUrl, { order: line.order, line: line.line } ).catch( function ( error ) {
			log( 'Starting production failed.', error );
			window.alert( texts.startFailed + ' ' + ( ( error && error.message ) || '' ) );
		} );
	}

	/**
	 * Saves the edited design over the order line.
	 *
	 * On a refusal the editor stays open with the reason shown, so the edit is not lost.
	 */
	function save( saveToken, thumbnailUrl ) {
		if ( saving ) {
			return;
		}

		saving = true;
		log( 'Saving the edited design over the order line.', line.order, line.line );

		post( line.saveUrl, {
			order: line.order,
			line: line.line,
			save_token: saveToken,
			thumbnail_url: thumbnailUrl || '',
		} ).then( function ( state ) {
			log( 'The order line has the edited design.', state );

			/*
			 * Sent to a dropshipper before: the order screen asks how to produce it again (this
			 * line or all dropship lines, same order number or a copy) instead of a plain yes/no.
			 */
			if ( state && state.reproduceUrl ) {
				window.location.assign( state.reproduceUrl );

				return;
			}

			return offerStart( state ).then( leave );
		}, function ( error ) {
			saving = false;
			log( 'Saving the edited design failed.', error );
			window.alert( ( error && error.message ) || texts.saveFailed );
		} );
	}

	function start() {
		if ( ! config.shopToken || ! config.loaderUrl ) {
			status( texts.notReady );

			return;
		}

		/*
		 * The save token is the template, as on every page that reopens a design: no form
		 * fields but the photobook theme, no merge templates (P3), no book settings.
		 */
		var params = Object.assign( core.baseLoadParams( config, line.saveToken, line.editorTheme ), {
			addToBasketCallback: function ( saveToken, thumbnailUrl ) {
				save( saveToken, thumbnailUrl );
			},
			backButtonCallback: function () {
				leave();
			},
			priceChangeCallback: function () {
				var requestId = ++priceRequestId;

				// Answered on the next task, not inside the callback (P60).
				window.setTimeout( function () {
					answerPrice( requestId );
				}, 0 );
			},
		} );

		if ( line.bookTheme ) {
			params.formFields = [ { name: 'PHOTOBOOK_THEME', value: line.bookTheme } ];
		}

		log( 'Opening the ordered design for editing.', line.order, line.line );

		loading = import( /* webpackIgnore: true */ config.loaderUrl )
			.then( function ( loader ) {
				return loader.load( params );
			} )
			.then( function ( instance ) {
				editor = instance;
				loading = null;
				status( '' );
				log( 'Editor ready.' );
			} )
			.catch( function ( error ) {
				loading = null;
				log( 'The editor failed to load.', error );
				status( texts.loadFailed );
			} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
