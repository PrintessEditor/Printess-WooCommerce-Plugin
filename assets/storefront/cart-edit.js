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
 * The page that reopens a design: a cart line's (step 05), which the save replaces, or an
 * ordered line's (step 11), which the save adds to the cart as a new line. It opens the design
 * at once and lets the variant and the price follow the editor.
 *
 * A third mode, `resume` (step 13), continues a design that is not in the cart yet: one saved
 * to the account, or one an anonymous visitor saved before logging in. Its save adds a new cart
 * line like a reorder; it also wires the editor's Save and Load, saves the design under the
 * account once after a login (P23), and, for a design opened from "Saved designs", asks whether
 * to update it (create the new one, then delete the old — P24).
 *
 * A line designed in SlimUi (step 14, `line.slimUi`) is reopened in SlimUi instead of the
 * full editor, in the edit and the reorder mode alike: its controls on the page, a preview that
 * starts as the line's thumbnail, the price, and the page's own save button.
 *
 * All modes share everything but where the save goes and what it carries besides the design:
 * `line.saveUrl` and `line.request` (the cart line's key, or the order and its line), and
 * `line.afterSaveUrl`, where the shopper goes next.
 *
 * There is no product form on this page. What the product page reads from WooCommerce's
 * variation form arrives here in `printessCartLine` instead: the line's current options, the
 * product's option map and its variations. The price callback is answered exactly as on the
 * product page (P60) — with the variation the line's options and the editor's together stand
 * for — and those same options travel with the save, so the line becomes the variation the
 * editor ended on.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var config = window.printessConfig || {};
	var strings = config.strings || {};
	var line = window.printessCartLine || null;
	var core = window.printessV2Core;

	if ( ! core || ! line ) {
		return;
	}

	var log = core.logger( config );

	/** The editor instance, once `load()` has handed it over. */
	var editor = null;

	/** The load in progress, so an early price callback can wait for the instance. */
	var loading = null;

	/** Hidden page elements, the warning before leaving and the save reminder (W136, W137). */
	var session = core.editorSession( config, function () {
		return editor;
	}, log, !! line.saving );

	/**
	 * The options the line stands for: its own, with every option the editor reports laid
	 * over them. Written synchronously (P11); sent with the save.
	 */
	var selection = Object.assign( {}, line.attributes || {} );

	/**
	 * The editor's last price report: page count and price-relevant fields for the save. A
	 * resumed design starts with the one it was saved with.
	 */
	var lastPriceInfo = line.pageCount || line.formFields ? core.savedPriceInfo( { pageCount: line.pageCount, priceRelevantFormFields: line.formFields } ) : null;

	/** Moves on with every price callback, so an answer that waited is dropped when overtaken. */
	var priceRequestId = 0;

	/** Set while a save is on its way, so a second click cannot replace the line twice. */
	var saving = false;

	/** The page's own wording first: a reorder's failures say something else than an edit's. */
	var texts = Object.assign( {}, strings, line.strings || {} );

	/** Only variations the shop would actually put in the cart. */
	var sellable = ( line.variations || [] ).filter( function ( variation ) {
		return variation.is_purchasable && variation.is_in_stock;
	} );

	function status( text ) {
		var node = document.querySelector( '[data-printess-edit-status]' );

		if ( node ) {
			node.textContent = text || '';
		}
	}

	function leave() {
		session.closed();
		window.location.assign( line.backUrl );
	}

	/** The last price the editor showed, for the tracking events (W130). */
	var shownPrice = null;

	/**
	 * Sends one of version 1's tracking events for this design (W130). Version 1 edited, reordered
	 * and continued designs on the product page, so the same events fire here: the design opens
	 * as a save token, saving it is the add to cart, and going back closes it without one.
	 */
	function trackEvent( event ) {
		if ( ! config.tracking || ! line.tracking ) {
			return;
		}

		var variation = sellable.length ? core.resolveVariation( sellable, selection ) : null;

		core.track( config, event, {
			productId: line.productId,
			product: line.tracking,
			entries: selection,
			designId: line.saveToken,
			price: null != shownPrice ? shownPrice : core.priceAmount( line.price, variation, 0 ),
			quantity: parseInt( line.quantity, 10 ) || 1,
		}, log );
	}

	function takeFields( fields ) {
		core.takeOptions( selection, line.optionMap || [], fields, null, log );
	}

	/**
	 * The editor has recalculated the design and waits to be told its price (P60).
	 *
	 * With no match — an option the product lacks, or a combination it does not sell — the
	 * line keeps its variation, and so does the price: the server does the same on save.
	 */
	function onPriceChanged( priceInfo, requestId ) {
		if ( requestId !== priceRequestId ) {
			return;
		}

		var fields = core.editorFields( priceInfo && priceInfo.priceRelevantFormFields );
		var pageField = ( line.book || {} ).pageCountGroup ? core.pageCountField( line.optionMap || [], line.book.pageCountGroup, priceInfo && priceInfo.pageCount ) : null;

		// Step 07: the book's page count switches the line's page count option.
		if ( pageField ) {
			fields.push( pageField );
		}

		takeFields( fields );

		answerPrice( sellable.length ? core.resolveVariation( sellable, selection ) : null, requestId );
	}

	function answerPrice( variation, requestId ) {
		if ( requestId !== priceRequestId ) {
			log( 'Dropped a price answer that a newer price callback overtook.' );

			return;
		}

		if ( ! editor ) {
			if ( loading ) {
				loading.then( function () {
					answerPrice( variation, requestId );
				} );
			}

			return;
		}

		if ( ! line.customPricing ) {
			shownPrice = core.priceAmount( line.price, variation, core.priceQuantity( line, editor, lastPriceInfo ) );
			core.showPrice( editor, core.priceDisplay( line.price, variation, config.currency, core.priceQuantity( line, editor, lastPriceInfo ) ), log, ( variation || {} ).variation_id || 'the line', config.editorPrice );

			return;
		}

		// Step 08, as on the product page: the server prices the design; newer callbacks win.
		var chosen = variation ? variation.variation_id : line.variationId;

		core.pricePreview( config, line.productId, chosen, lastPriceInfo )
			.then( function ( priced ) {
				if ( requestId !== priceRequestId ) {
					log( 'Dropped a price preview that a newer price callback overtook.' );

					return;
				}

				shownPrice = core.priceAmount( line.price, priced, core.priceQuantity( line, editor, lastPriceInfo ) );
				core.showPrice( editor, core.priceDisplay( line.price, priced, config.currency, core.priceQuantity( line, editor, lastPriceInfo ) ), log, priced.explanation || 'the price preview', config.editorPrice );
			} )
			.catch( function ( error ) {
				if ( requestId !== priceRequestId ) {
					return;
				}

				log( 'The price preview failed; showing the line price.', error );
				shownPrice = core.priceAmount( line.price, variation, core.priceQuantity( line, editor, lastPriceInfo ) );
				core.showPrice( editor, core.priceDisplay( line.price, variation, config.currency, core.priceQuantity( line, editor, lastPriceInfo ) ), log, ( variation || {} ).variation_id || 'the line', config.editorPrice );
			} );
	}

	/**
	 * Sends the edit to replace the line, then returns the shopper to where they came from.
	 *
	 * On a refusal the editor stays open with the reason shown. The usual one is a variation
	 * that has sold out; leaving would throw the shopper's changes away when they could pick
	 * another option, or go back themselves.
	 *
	 * A design opened from "Saved designs" first asks whether to update the saved design.
	 */
	function save( saveToken, thumbnailUrl ) {
		if ( saving ) {
			return;
		}

		saving = true;
		trackEvent( 'add_to_cart_clicked' );

		var saved = line.saving || {};

		if ( ! saved.sortKey ) {
			send( saveToken, thumbnailUrl, false );

			return;
		}

		hide();
		askUpdate().then( function ( update ) {
			send( saveToken, thumbnailUrl, update );
		} );
	}

	function send( saveToken, thumbnailUrl, update ) {
		var price = lastPriceInfo || {};

		log( 'edit' === line.mode || ! line.mode ? 'Replacing the cart line with the edited design.' : 'Adding the design to the cart.', line.request || line.key, selection );

		window.fetch( line.saveUrl || line.replaceUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce,
			},
			body: JSON.stringify( Object.assign( {}, line.request || { key: line.key, nonce: line.nonce }, {
				save_token: saveToken,
				thumbnail_url: thumbnailUrl || '',
				attributes: selection,
				page_count: price.pageCount || 0,
				form_fields: core.flattenFormFields( price.priceRelevantFormFields ),
				record_count: line.recordQuantity ? core.recordCount( price ) : 0,
				circulation: core.circulationCount( editor, line.circulation, price ),
			} ) ),
		} ).then( function ( response ) {
			return response.json().then( function ( payload ) {
				if ( ! response.ok ) {
					throw new Error( ( payload && payload.message ) || texts.saveFailed );
				}

				return payload;
			} );
		} ).then( function () {
			log( 'edit' === line.mode || ! line.mode ? 'The cart line was replaced.' : 'The design was added to the cart.' );

			return update ? replaceSaved( saveToken, thumbnailUrl ) : null;
		} ).then( function () {
			session.closed();
			window.location.assign( line.afterSaveUrl || line.backUrl );
		} ).catch( function ( error ) {
			saving = false;
			log( 'Saving the design failed.', error );

			// SlimUi is on the page itself: the reason goes into its status line.
			if ( line.slimUi ) {
				status( ( error && error.message ) || texts.saveFailed );
				slimReady();

				return;
			}

			window.alert( ( error && error.message ) || texts.saveFailed );
			show();
		} );
	}

	/* ---------------------------------------------------- saved designs (13) */

	function hide() {
		if ( editor && editor.ui && 'function' === typeof editor.ui.hide ) {
			editor.ui.hide();
		}
	}

	function show() {
		if ( editor && editor.ui && 'function' === typeof editor.ui.show ) {
			editor.ui.show();
		}
	}

	/** The shop's recipe for a cart line, saved with the design. */
	function savedData() {
		var price = lastPriceInfo || {};
		var variation = sellable.length ? core.resolveVariation( sellable, selection ) : null;

		return {
			parentProductId: line.productId,
			variantId: variation ? variation.variation_id : line.variationId,
			options: Object.assign( {}, selection ),
			pageCount: price.pageCount || 0,
			priceRelevantFormFields: core.flattenFormFields( price.priceRelevantFormFields ),
		};
	}

	function saveToAccount( saveToken, thumbnailUrl ) {
		var saved = line.saving || {};

		return Promise.resolve( editor.api.saveTemplateToShop( {
			saveToken: saveToken,
			displayName: saved.displayName || '',
			thumbnailUrl: thumbnailUrl || '',
			shopData: core.shopData( saved.shopId, saved.shopUserId, saved.product, savedData() ),
		} ) );
	}

	/**
	 * Replaces the saved design with the new version: the new one is saved first, and only
	 * then is the old one deleted, so a failure halfway loses nothing (P24). A failure is
	 * reported, but the cart line is already there, so the shopper still goes to the cart.
	 */
	function replaceSaved( saveToken, thumbnailUrl ) {
		var saved = line.saving || {};

		return saveToAccount( saveToken, thumbnailUrl ).then( function () {
			log( 'Saved the new version; deleting the old one.' );

			return window.fetch( saved.deleteUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': config.nonce,
				},
				body: JSON.stringify( { product_id: String( ( saved.product || {} ).id || line.productId ), sort_key: saved.sortKey, quiet: true } ),
			} ).then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'The old version could not be deleted.' );
				}
			} );
		} ).catch( function ( error ) {
			log( 'Updating the saved design failed.', error );
			window.alert( texts.updateFailed );
		} );
	}

	/**
	 * "Update your saved design?", shown over the hidden editor (P4). It cannot be dismissed:
	 * the design goes into the cart either way, and the answer only decides about the saved one.
	 */
	function askUpdate() {
		return new Promise( function ( resolve ) {
			var box = document.createElement( 'dialog' );
			var title = document.createElement( 'h2' );
			var text = document.createElement( 'p' );
			var buttons = document.createElement( 'p' );

			box.className = 'printess-update-dialog';
			box.setAttribute( 'aria-labelledby', 'printess-update-title' );
			title.id = 'printess-update-title';
			title.textContent = texts.updateTitle;
			text.textContent = texts.updateText;
			buttons.className = 'printess-update-dialog__buttons';

			[ [ false, texts.updateNo ], [ true, texts.updateYes ] ].forEach( function ( choice ) {
				var button = document.createElement( 'button' );

				button.type = 'button';
				button.className = choice[ 0 ] ? 'printess-update-dialog__yes' : 'printess-update-dialog__no';
				button.textContent = choice[ 1 ];
				button.addEventListener( 'click', function () {
					box.close();
					box.remove();
					resolve( choice[ 0 ] );
				} );
				buttons.appendChild( button );
			} );

			// Escape would close it without an answer.
			box.addEventListener( 'cancel', function ( event ) {
				event.preventDefault();
			} );

			box.appendChild( title );
			box.appendChild( text );
			box.appendChild( buttons );
			document.body.appendChild( box );
			box.showModal();
		} );
	}

	function savingHooks() {
		var saved = line.saving;

		return {
			user: { loggedIn: true, shopUserId: saved.shopUserId, display: saved.display },
			shopId: saved.shopId,
			product: function () {
				return saved.product;
			},
			data: savedData,
			displayName: function () {
				return saved.displayName;
			},
			onLoaded: function ( loaded ) {
				var data = ( loaded && loaded.shopData && loaded.shopData.data ) || {};

				lastPriceInfo = core.savedPriceInfo( data );
				Object.assign( selection, core.savedOptions( data ) );
				log( 'Took the loaded design\'s options.', selection );
			},

			// Logged in on this page, so the editor never asks for a login.
			onLogin: function () {},

			onSaved: function () {
				session.saved();
				trackEvent( 'design_saved' );
			},
		};
	}

	function start() {
		if ( ! config.shopToken || ! config.loaderUrl ) {
			status( strings.notReady );

			return;
		}

		/*
		 * The save token is the template: the editor opens the design exactly as it is in the
		 * cart. No form fields (but the photobook theme, below), no merge templates (P3), no book
		 * settings and no basket id — nothing that would change the design before the shopper does.
		 */
		var params = Object.assign( core.baseLoadParams( config, line.saveToken, line.editorTheme ), {
			addToBasketCallback: function ( saveToken, thumbnailUrl ) {
				save( saveToken, thumbnailUrl );
			},
			backButtonCallback: function () {
				trackEvent( 'editor_closed_without_add_to_cart' );
				leave();
			},
			priceChangeCallback: function ( priceInfo ) {
				// Kept immediately (P15); answered on the next task (P60).
				lastPriceInfo = priceInfo;

				var requestId = ++priceRequestId;

				window.setTimeout( function () {
					onPriceChanged( priceInfo, requestId );
				}, 0 );
			},
			formFieldChangedCallback: function ( name, value, tag, label, ffLabel ) {
				takeFields( [ { name: name, uiLabel: ffLabel, value: value, label: label } ] );
			},
		} );

		/*
		 * Step 07, the one exception: a photobook theme goes along, as the only form field, so
		 * the editor offers the same theme the design was made with.
		 */
		if ( ( line.book || {} ).theme ) {
			params.formFields = [ { name: 'PHOTOBOOK_THEME', value: line.book.theme } ];
		}

		// Step 13: Save and Load in the editor on the resume page.
		if ( line.saving ) {
			Object.assign( params, core.savingParams( savingHooks(), log ) );
		}

		log( 'edit' === line.mode || ! line.mode ? 'Opening the cart line\'s design.' : 'Opening the design (' + line.mode + ').', line.request || line.key );
		trackEvent( 'editor_opened_save_token' );
		session.opened();

		loading = import( /* webpackIgnore: true */ config.loaderUrl )
			.then( function ( loader ) {
				return loader.load( params );
			} )
			.then( function ( instance ) {
				editor = instance;
				loading = null;
				status( '' );
				log( 'Editor ready.' );

				/*
				 * Step 13, after a login or registration: the anonymous save had no owner, so the
				 * design is saved again under the account (P23). On the next task, as Printess
				 * recommends for calls made right after load.
				 */
				if ( line.saving && line.saving.autoSave ) {
					window.setTimeout( function () {
						saveToAccount( line.saveToken, line.thumbnailUrl ).then( function () {
							log( 'Saved the design under the account.' );
						} ).catch( function ( error ) {
							log( 'The design could not be saved under the account.', error );
						} );
					}, 0 );
				}
			} )
			.catch( function ( error ) {
				loading = null;
				session.closed();
				log( 'The editor failed to load.', error );
				status( texts.loadFailed );
			} );
	}

	/* ------------------------------------------------------------ SlimUi (14) */

	/** The SlimUi instance, once `createSlimUi()` has handed it over. */
	var slimApi = null;

	/** Every form field value SlimUi reported, by name: the price and the save use them. */
	var slimFields = {};

	/** Moves on with every change, so an older price answer is dropped. */
	var slimPriceId = 0;

	function slimReady() {
		var button = document.querySelector( '[data-printess-slim-save]' );

		if ( button ) {
			button.disabled = ! slimApi;
		}
	}

	/**
	 * Reads every form field's current value from SlimUi; true when one changed.
	 *
	 * SlimUi reports a change only for a Price Relevant field, so the rest is read on every
	 * render, where the build offers it (`getFormFields` is not in the typings, P2).
	 */
	function readSlimFields() {
		if ( ! slimApi || 'function' !== typeof slimApi.getFormFields ) {
			return Promise.resolve( false );
		}

		return Promise.resolve().then( function () {
			return slimApi.getFormFields();
		} ).then( function ( values ) {
			var changed = false;

			Object.keys( values || {} ).forEach( function ( name ) {
				var value = values[ name ];

				if ( null !== value && 'object' !== typeof value && slimFields[ name ] !== String( value ) ) {
					slimFields[ name ] = String( value );
					changed = true;
				}
			} );

			return changed;
		} ).catch( function () {
			return false;
		} );
	}

	/** The price on the page, written with DOM calls only. */
	function writeSlimPrice( info ) {
		var node = document.querySelector( '[data-printess-slim-price]' );

		if ( ! node || ! info ) {
			return;
		}

		while ( node.firstChild ) {
			node.removeChild( node.firstChild );
		}

		if ( info.oldPrice ) {
			var del = document.createElement( 'del' );

			del.textContent = info.oldPrice;
			node.appendChild( del );
			node.appendChild( document.createTextNode( ' ' ) );
		}

		node.appendChild( document.createTextNode( info.price ) );

		if ( info.legalNotice ) {
			var suffix = document.createElement( 'small' );

			suffix.textContent = ' ' + info.legalNotice;
			node.appendChild( suffix );
		}
	}

	/** On load and after every change: the variation's price, or the step 08 preview. */
	function slimPrice() {
		var requestId = ++slimPriceId;
		var variation = sellable.length ? core.resolveVariation( sellable, selection ) : null;

		function done( priced ) {
			if ( requestId === slimPriceId ) {
				writeSlimPrice( core.priceDisplay( line.price, priced, config.currency, core.priceQuantity( line, editor, lastPriceInfo ) ) );
			}
		}

		if ( ! line.customPricing ) {
			done( variation );

			return;
		}

		core.pricePreview( config, line.productId, variation ? variation.variation_id : line.variationId, { pageCount: 0, priceRelevantFormFields: slimFields } )
			.then( done )
			.catch( function ( error ) {
				log( 'The price preview failed; showing the line price.', error );
				done( variation );
			} );
	}

	/**
	 * Saves the design in SlimUi and sends it like the full editor's save. A validation
	 * refusal — required text or a photo missing — is shown, never swallowed.
	 */
	function slimSave() {
		if ( ! slimApi || saving ) {
			return;
		}

		var button = document.querySelector( '[data-printess-slim-save]' );

		status( '' );
		button.disabled = true;

		readSlimFields().then( function () {
			return slimApi.createSaveToken();
		} ).then( function ( saved ) {
			// SlimUi has no page count; every field it reported travels with the line.
			lastPriceInfo = { pageCount: 0, priceRelevantFormFields: slimFields };
			save( saved.saveToken, saved.thumbnailUrl );
		} ).catch( function ( error ) {
			var text = Array.isArray( error ) ? error.map( function ( entry ) {
				return entry && entry.errorMessage ? String( entry.errorMessage ) : '';
			} ).filter( Boolean ).join( ' ' ) : '';

			log( 'SlimUi could not save the design.', error );
			status( text || ( error && error.message ) || texts.saveFailed );
			slimReady();
		} );
	}

	/**
	 * A line designed in SlimUi is reopened in SlimUi (step 14), on the page beside a preview
	 * that starts as the line's thumbnail.
	 *
	 * The save token is the template, so never a merge template (P3). The line's options go in
	 * as form fields, in the names the template knows, in case SlimUi only reports changes to
	 * fields it was given. The photobook theme is not sent: a SlimUi product ignores its book
	 * settings.
	 */
	function startSlim() {
		var mount = document.querySelector( '[data-printess-slim-mount]' );
		var preview = document.querySelector( '[data-printess-slim-preview]' );
		var shown = document.querySelector( '[data-printess-slim-shown]' );
		var busy = document.querySelector( '[data-printess-slim-busy]' );
		var button = document.querySelector( '[data-printess-slim-save]' );
		var slim = config.slimUi || {};

		if ( ! config.shopToken || ! slim.loaderUrl || ! mount || ! preview ) {
			status( strings.notReady );

			return;
		}

		function retire() {
			var overlay = mount.querySelector( '[data-printess-slim-overlay]' );

			if ( overlay ) {
				overlay.hidden = true;
			}

			mount.removeAttribute( 'aria-busy' );
		}

		if ( button ) {
			button.addEventListener( 'click', slimSave );
		}

		var params = {
			previewContainer: preview,
			previewImage: preview.querySelector( '[data-printess-slim-preview-image]' ),
			loader: preview.querySelector( '[data-printess-slim-loader]' ),
			uiContainer: mount.querySelector( '[data-printess-slim-ui]' ),
			templateName: line.saveToken,
			shopToken: config.shopToken,
			published: true,
			formFields: core.presetFields( { optionMap: line.optionMap || [] }, selection, null ),

			// SlimUi draws page buttons here for a design with more than one page.
			pageNavigation: document.querySelector( '[data-printess-slim-pages]' ),

			formFieldChangedCallback: function ( name, value, tag, label, ffLabel ) {
				slimFields[ name ] = null === value || undefined === value ? '' : String( value );
				takeFields( [ { name: name, uiLabel: ffLabel, value: String( value ), label: label } ] );
				slimPrice();
			},
			renderPreviewImageCallback: function ( url ) {
				// Typed as `string | []`; in practice one URL (P2).
				url = Array.isArray( url ) ? url[ 0 ] : url;

				if ( url && shown ) {
					shown.src = String( url );
				}

				retire();
				readSlimFields().then( function ( changed ) {
					if ( changed ) {
						slimPrice();
					}
				} );
			},
			progressStateChangedCallback: function ( show ) {
				if ( busy ) {
					busy.hidden = ! show;
				}
			},
		};

		// The product's own editor theme over the shop's (W129).
		if ( line.editorTheme || config.theme ) {
			params.theme = line.editorTheme || config.theme;
		}

		if ( config.language ) {
			params.lang = config.language;
		}

		log( 'Opening the design in SlimUi (' + ( line.mode || 'edit' ) + ').', core.describeParams( params ) );

		import( /* webpackIgnore: true */ slim.loaderUrl )
			.then( function ( loader ) {
				return loader.createSlimUi( params );
			} )
			.then( function ( api ) {
				slimApi = api;
				retire();
				status( '' );
				log( 'SlimUi ready.' );

				// SlimUi reports changes, not where it starts: its starting values are read once.
				return readSlimFields();
			} )
			.then( function () {
				slimReady();
				slimPrice();
			} )
			.catch( function ( error ) {
				log( 'SlimUi failed to load.', error );
				retire();

				if ( busy ) {
					busy.hidden = true;
				}

				status( texts.loadFailed );
			} );
	}

	var begin = line.slimUi ? startSlim : start;

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', begin );
	} else {
		begin();
	}
}() );
