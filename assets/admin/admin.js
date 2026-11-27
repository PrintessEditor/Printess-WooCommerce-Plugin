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
 * Wires <printess-select> controls to the plugin's admin REST proxies, and drives the
 * connection test.
 *
 * Nothing here talks to Printess directly. Every list comes from this plugin's own
 * endpoints, which hold the service token on the server where it belongs.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var config = window.printessAdmin || {};
	var strings = config.strings || {};
	var cache = {};

	function request( path, options ) {
		var settings = Object.assign(
			{
				headers: {
					'X-WP-Nonce': config.nonce,
					'Content-Type': 'application/json',
				},
				credentials: 'same-origin',
			},
			options || {}
		);

		return window.fetch( config.restBase + path, settings ).then( function ( response ) {
			return response.json().then( function ( payload ) {
				if ( ! response.ok ) {
					throw new Error( payload && payload.error ? payload.error : strings.loadFailed );
				}

				return payload;
			} );
		} );
	}

	/**
	 * Loads a catalog list once per page and shares it between controls that want it.
	 */
	function loadCatalog( source ) {
		if ( ! cache[ source ] ) {
			cache[ source ] = request( '/catalog/' + source ).then( function ( payload ) {
				return payload.data || [];
			} ).catch( function ( error ) {
				delete cache[ source ];
				throw error;
			} );
		}

		return cache[ source ];
	}

	/**
	 * Gives every <printess-select> on the page the loader its data-source names.
	 */
	function attachLoaders( root ) {
		( root || document ).querySelectorAll( 'printess-select[data-source]' ).forEach( function ( element ) {
			if ( element.dataset.printessBound ) {
				return;
			}

			element.dataset.printessBound = '1';

			var source = element.dataset.source;
			var loader = function () {
				return loadCatalog( source );
			};

			/*
			 * A stored value whose name the server already knows (a dropship product definition
			 * is stored as a bare number): show the name rather than the number until the list
			 * is opened. Setting the options marks the list loaded, so the loader goes on after
			 * them, which opens the full list as usual.
			 */
			var known = element.closest( '[data-current-label]' );

			if ( known && known.dataset.currentLabel && element.value && element.value === known.dataset.currentDefinition ) {
				element.options = [ { value: element.value, label: known.dataset.currentLabel } ];
			}

			element.loader = loader;
		} );
	}

	/**
	 * Re-fetches every list, for when a merchant has just changed something in Printess.
	 */
	function refreshCatalogs() {
		return request( '/catalog/refresh', { method: 'POST' } ).then( function () {
			cache = {};

			document.querySelectorAll( 'printess-select[data-source]' ).forEach( function ( element ) {
				if ( 'function' === typeof element.reload ) {
					element.reload();
				}
			} );
		} );
	}

	function renderProbe( container, label, probe ) {
		var line = document.createElement( 'span' );
		var tone = 'ok' === probe.status ? 'ok' : ( 'missing' === probe.status ? 'warn' : 'error' );

		line.className = 'printess-status printess-status--' + tone;
		line.textContent = label + ': ' + probe.message;
		container.append( line );
		container.append( document.createElement( 'br' ) );
	}

	function bindConnectionTest() {
		var button = document.getElementById( 'printess-test-connection' );
		var result = document.getElementById( 'printess-test-result' );

		if ( ! button || ! result ) {
			return;
		}

		button.addEventListener( 'click', function () {
			button.disabled = true;
			result.textContent = strings.testing;

			request( '/connection/test', { method: 'POST' } ).then( function ( payload ) {
				result.textContent = '';
				renderProbe( result, 'Service token', payload.service );
				renderProbe( result, 'Shop token', payload.shop );
			} ).catch( function ( error ) {
				result.textContent = error.message || strings.testFailed;
			} ).finally( function () {
				button.disabled = false;
			} );
		} );
	}

	function bindRefreshButtons() {
		document.querySelectorAll( '[data-printess-refresh]' ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				button.disabled = true;

				refreshCatalogs().finally( function () {
					button.disabled = false;
				} );
			} );
		} );
	}

	/**
	 * Shows or hides fields that only apply for certain values of another field.
	 *
	 * Driven by data attributes rather than by a list of rules here, so adding a dependent
	 * field is a change in one PHP call and nothing in this file.
	 */
	function bindConditionalFields( root ) {
		( root || document ).querySelectorAll( '[data-printess-show-if]' ).forEach( function ( field ) {
			var controller = document.getElementById( field.dataset.printessShowIf );

			if ( ! controller ) {
				return;
			}

			var wanted = ( field.dataset.printessShowIfValue || '' ).split( ',' );

			var apply = function () {
				// A checkbox's value is always its `value`; what counts is whether it is ticked.
				var value = 'checkbox' === controller.type ? ( controller.checked ? '1' : '' ) : controller.value;

				field.hidden = -1 === wanted.indexOf( value );
			};

			controller.addEventListener( 'change', apply );
			controller.addEventListener( 'input', apply );
			apply();
		} );
	}

	/* ------------------------------------------------------- theme report */

	function row( label, value, tone ) {
		var line = document.createElement( 'p' );
		line.className = 'printess-report__row';

		var name = document.createElement( 'span' );
		name.className = 'printess-report__label';
		name.textContent = label;

		var text = document.createElement( 'span' );
		text.className = tone ? 'printess-status printess-status--' + tone : 'printess-report__value';
		text.textContent = value;

		line.append( name, text );

		return line;
	}

	/**
	 * Draws what the server knows about how this theme will behave.
	 *
	 * Deliberately says what it cannot know as loudly as what it can. The transport a page
	 * ends up using is chosen in the browser from the DOM the theme produced, so anything
	 * printed here about it would be a guess, and a merchant would act on it.
	 */
	function renderReport( container, report ) {
		var strings = ( config.strings && config.strings.report ) || {};

		container.textContent = '';

		var theme = report.theme || {};
		var button = report.button || {};

		var block = document.createElement( 'div' );
		block.className = 'printess-report';

		block.append( row( strings.theme || 'Theme', theme.name + ( theme.version ? ' ' + theme.version : '' ) ) );
		block.append( row( strings.kind || 'Rendering', theme.isBlockTheme ? ( strings.blockTheme || 'Block theme' ) : ( strings.classicTheme || 'Classic theme' ) ) );

		if ( theme.compatibilityOverridden ) {
			block.append( row( strings.compat || 'Classic hooks', strings.compatOverridden || 'Something on this site changes WooCommerce\u2019s compatibility layer', 'warn' ) );
		}

		block.append( row( strings.hook || 'Button hook', button.hook + ' (' + button.priority + ')' ) );
		block.append( row( strings.method || 'Add to cart method', button.transport ) );

		if ( 'store-api' === button.transport && ! theme.storeApiAvailable ) {
			block.append( row( strings.method || 'Add to cart method', strings.noStoreApi || 'This WooCommerce has no Store API cart update, so this setting cannot work.', 'error' ) );
		}

		/*
		 * The note names the logging switch, which lives on another tab. It is built as a
		 * real link rather than as prose telling the merchant to go and find it — this whole
		 * panel exists for someone who is already stuck.
		 */
		var note = document.createElement( 'p' );
		note.className = 'printess-field__help';

		var template = strings.browserNote || '';
		var parts = template.split( '%s' );

		note.append( document.createTextNode( parts[ 0 ] ) );

		if ( parts.length > 1 ) {
			var link = document.createElement( 'a' );
			link.href = strings.browserNoteUrl || '';
			link.textContent = strings.browserNoteLink || '';
			note.append( link, document.createTextNode( parts[ 1 ] ) );
		}

		block.append( note );

		block.append( renderProducts( report.products || {}, strings ) );
		container.append( block );
	}

	/**
	 * Says whether a product will actually show the button.
	 *
	 * For a variable product this is a count rather than a yes or no, because the answer can
	 * differ per variation — but it is still a count, not a shrug. Saying "depends on the
	 * variation" when every variation inherits the parent's template and is in stock told the
	 * merchant nothing and was, in the ordinary case, simply wrong.
	 */
	function productState( product, strings ) {
		var state = document.createElement( 'span' );
		var variations = product.variations;

		if ( ! variations ) {
			if ( product.available ) {
				state.className = 'printess-status printess-status--ok';
				state.textContent = strings.willShow || 'button shows';
			} else {
				state.className = 'printess-status printess-status--warn';
				state.textContent = strings.notBuyable || 'not buyable, so no button';
			}

			return state;
		}

		if ( ! variations.counted ) {
			state.className = 'printess-status';
			state.textContent = strings.tooManyVariations || 'too many variations to check here';

			return state;
		}

		if ( 0 === variations.ready ) {
			state.className = 'printess-status printess-status--warn';
			state.textContent = strings.noVariation || 'no variation can show it';
		} else if ( variations.ready === variations.total ) {
			state.className = 'printess-status printess-status--ok';
			state.textContent = ( strings.allVariations || 'button shows for all %d variations' )
				.replace( '%d', variations.total );
		} else {
			state.className = 'printess-status printess-status--warn';
			state.textContent = ( strings.someVariations || 'button shows for %1$d of %2$d variations' )
				.replace( '%1$d', variations.ready )
				.replace( '%2$d', variations.total );
		}

		return state;
	}

	function renderProducts( products, strings ) {
		var wrap = document.createElement( 'div' );
		var rows = products.shown || [];

		var heading = document.createElement( 'p' );
		heading.className = 'printess-report__label';
		heading.textContent = strings.products || 'Personalizable products';
		wrap.append( heading );

		if ( ! rows.length ) {
			wrap.append( row( '', strings.noProducts || 'No product has a Printess template yet.', 'warn' ) );

			return wrap;
		}

		var list = document.createElement( 'ul' );
		list.className = 'printess-report__products';

		rows.forEach( function ( product ) {
			var item = document.createElement( 'li' );

			var link = document.createElement( 'a' );
			link.href = product.editUrl;
			link.textContent = product.name;
			item.append( link );

			var detail = document.createElement( 'span' );
			detail.className = 'printess-report__value';
			detail.textContent = ' — ' + product.template;
			item.append( detail );

			item.append( productState( product, strings ) );

			/*
			 * Only mentioned when it is true. A merchant editing the parent's template needs to
			 * know that some variations will ignore it; on the usual product, where none do,
			 * the sentence would be noise.
			 */
			var variations = product.variations;

			if ( variations && variations.counted && variations.overrides > 0 ) {
				var note = document.createElement( 'span' );
				note.className = 'printess-report__value';
				note.textContent = ( strings.overrides || '%1$d of %2$d use their own template' )
					.replace( '%1$d', variations.overrides )
					.replace( '%2$d', variations.total );
				item.append( note );
			}
			list.append( item );
		} );

		wrap.append( list );

		if ( products.hasMore ) {
			wrap.append( row( '', strings.more || 'Only the first 20 are listed.' ) );
		}

		return wrap;
	}

	function loadReport() {
		var container = document.getElementById( 'printess-theme-report' );

		if ( ! container ) {
			return;
		}

		container.textContent = strings.loading || 'Loading…';

		request( '/diagnostics/theme' ).then( function ( report ) {
			renderReport( container, report );
		} ).catch( function ( error ) {
			container.textContent = error.message || strings.loadFailed;
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		attachLoaders( document );
		bindConditionalFields( document );
		bindConnectionTest();
		bindRefreshButtons();
		loadReport();
	} );

	// The product tab adds controls after its panels render, so expose the binders.
	window.printessAdminAttach = function ( root ) {
		attachLoaders( root );
		bindConditionalFields( root );
	};

	// For the product screen's own editors, which call the same proxies with parameters.
	window.printessAdminRequest = request;
}() );
