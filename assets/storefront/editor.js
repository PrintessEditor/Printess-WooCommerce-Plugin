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
 * Opens the Printess editor from a product page and gets the finished design into the cart.
 *
 * The shape of this file follows two constraints that are easy to get wrong:
 *
 * **One loader per page, reused.** The Printess loader is a large module and running two of
 * them on one page breaks both. It is imported on the first click and never again; later
 * clicks call `loadTemplateAndFormFields` on the instance that already exists.
 *
 * **The design goes to the server before it goes anywhere near the cart.** The editor hands
 * back a save token and a thumbnail; those are posted once, validated there, and exchanged
 * for a short reference. Only the reference is put into the form. Nothing in this file can
 * decide what a line costs, and a reload cannot lose a design.
 *
 * **Variant options travel both ways without a reload** (step 04). The chosen options open the
 * editor as form fields; an option changed inside the editor is set on the product form, and
 * WooCommerce's own variation script takes it from there — price, stock, image and the
 * `variation_id` the cart will receive. The change callback starts the switch early; the price
 * callback, which carries every price-relevant field, confirms it and is the only moment the
 * editor is told a price (W63).
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var config = window.printessConfig || {};
	var strings = config.strings || {};

	/*
	 * Registered as this script's dependency, so it is always there first. Without it there is
	 * nothing this file could do safely.
	 */
	var core = window.printessV2Core;

	if ( ! core ) {
		return;
	}

	/** The single editor instance, once someone has opened it. */
	var editor = null;

	/** The import promise, so two fast clicks share one load rather than racing. */
	var loading = null;

	/**
	 * The product the open editor belongs to.
	 *
	 * The editor's callbacks are handed over once, with the first load, and live as long as
	 * the page. Anything they close over directly is the product of the *first* click — so a
	 * second product opened later, or the same one after its markup was replaced, would be
	 * added to the cart through a form that is no longer in the page. They read this instead.
	 */
	var current = null;

	/**
	 * The options the editor has asked for since it opened, keyed by attribute input name.
	 *
	 * Written synchronously, before anything waits (pitfall P11). Two quick changes in the
	 * editor must both land, and the second cannot rely on the page having caught up with the
	 * first.
	 */
	var selection = {};

	/** Moves on with every requested switch, so a late answer to an old one is dropped. */
	var switchRequestId = 0;

	/** Settles once the last requested switch has, so an add never races it. */
	var switching = null;

	/** Moves on with every price callback, so an answer that waited is dropped when overtaken. */
	var priceRequestId = 0;

	// Whether the design a version 1 link named has been opened; once per page load.
	var linkedOpened = false;

	var log = core.logger( config );

	/*
	 * The form, its options and the ways into the cart, shared with SlimUi's product page
	 * (step 14) so both add a design the same way.
	 */
	var cart = core.cart( config, log );
	var findForm = cart.findForm;
	var refInput = cart.refInput;
	var variationId = cart.variationId;
	var attributes = cart.attributes;
	var applySelection = cart.applySelection;
	var chooseTransport = cart.chooseTransport;
	var addToCart = cart.add;
	var loadCustomerValues = cart.customerValues;

	/** Hidden page elements, the warning before leaving and the save reminder (W136, W137). */
	var session = core.editorSession( config, function () {
		return editor;
	}, log, !! config.saving );

	/**
	 * Designs waiting in their form for the shopper's own add to cart, per container (W134):
	 * `{ saveToken, variationId }`. Only with "Add to cart when the editor closes" off.
	 */
	var waiting = new WeakMap();

	/* ------------------------------------------------------------- basket id */

	/**
	 * The editor's per-browser id, used to associate uploads between sessions.
	 *
	 * Created once and never changed: a new one loses the shopper's uploaded images. Storage
	 * can throw in a private window or with site data blocked, so a failure here falls back
	 * to a per-page id rather than stopping the editor from opening.
	 */
	function basketId() {
		var key = 'printess-basket-id';

		try {
			var existing = window.localStorage.getItem( key );

			if ( existing ) {
				return existing;
			}

			var created = uuid();
			window.localStorage.setItem( key, created );

			return created;
		} catch ( error ) {
			log( 'localStorage is not available; using a per-page basket id.', error );

			return uuid();
		}
	}

	function uuid() {
		if ( window.crypto && 'function' === typeof window.crypto.randomUUID ) {
			return window.crypto.randomUUID();
		}

		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c ) {
			var r = ( 16 * Math.random() ) | 0;

			return ( 'x' === c ? r : ( r & 0x3 ) | 0x8 ).toString( 16 );
		} );
	}

	/* ----------------------------------------------------------------- DOM */

	/**
	 * Re-finds the markup a context points at (pitfall P12).
	 *
	 * A variation switch, a quick view or a theme's AJAX can replace the product markup while
	 * the editor is open. A context holding the old nodes would stage the design against a
	 * detached form, so it is re-pointed before anything reads it.
	 */
	function refreshContext( context ) {
		if ( ! context.container.isConnected ) {
			var replacement = document.querySelector( '.printess-design[data-printess-product="' + context.productId + '"]' );

			if ( replacement ) {
				context.container = replacement;
			}
		}

		context.form = findForm( context.container );

		return context;
	}

	/* ---------------------------------------------------------------- server */

	/** Posts the finished design and returns the reference it is carried under. */
	function stageDesign( context, saveToken, thumbnailUrl ) {
		var price = context.lastPriceInfo || {};

		return cart.stage( context.productId, {
			variation_id: variationId( context.form ),
			save_token: saveToken,
			thumbnail_url: thumbnailUrl || '',
			page_count: price.pageCount || 0,
			form_fields: core.flattenFormFields( price.priceRelevantFormFields ),
			slim_ui: false,
			record_count: productSettings( context.container ).recordQuantity ? core.recordCount( price ) : 0,

			// Circulation: the server reads the prints from the design; this is its fallback (W139).
			circulation: core.circulationCount( editor, productSettings( context.container ).circulation, price ),
		} );
	}

	/* ----------------------------------------------------------- form fields */

	/** The form fields the editor opens with: the chosen options, then the preset rows (step 04). */
	function formFieldsFor( context, customer ) {
		return core.presetFields( productSettings( context.container ), attributes( context.form ), customer );
	}

	/**
	 * Step 07: the inside pages a new design starts with — the page count option's value when
	 * the product has one and it is chosen, else the fixed page count — or 0 for the template's.
	 */
	function bookPagesFor( context ) {
		return optionPagesFor( context ) || ( productSettings( context.container ).book || {} ).insidePages || 0;
	}

	/** The inside pages the chosen page count option stands for, or 0. */
	function optionPagesFor( context ) {
		var settings = productSettings( context.container );
		var book = settings.book || {};
		var chosen = book.pageCountGroup ? attributes( context.form )[ book.pageCountGroup ] : '';
		var pages = chosen ? core.pagesForOption( settings.optionMap || [], book.pageCountGroup, chosen ) : 0;

		return pages >= 4 ? pages : 0;
	}

	/**
	 * Step 07, on reuse: applies the book settings, then the page count, each awaited, after the
	 * template has loaded (P2). On first open both go in as load parameters instead, which is the
	 * only way `initialFreestylePhotobookPages` takes effect.
	 */
	function applyBook( context ) {
		var book = productSettings( context.container ).book || {};
		var pages = bookPagesFor( context );
		var settings = book.settings && Object.keys( book.settings ).length ? book.settings : null;

		if ( ! settings && ! pages ) {
			return Promise.resolve();
		}

		return new Promise( function ( resolve ) {
			window.setTimeout( resolve, 0 );
		} ).then( function () {
			if ( settings && 'function' === typeof editor.api.adjustBook ) {
				log( 'Adjusting the book.', settings );

				return editor.api.adjustBook( settings );
			}
		} ).then( function () {
			// A second line of defence for the mutual exclusion (the server already sends no fixed count then).
			if ( pages && ! ( settings && 'initialFreestylePhotobookPages' in settings ) && 'function' === typeof editor.api.setBookInsidePages ) {
				log( 'Setting the inside pages.', pages );

				return editor.api.setBookInsidePages( pages );
			}
		} ).catch( function ( error ) {
			log( 'The book settings could not be applied.', error );
		} );
	}

	/* ------------------------------------------------------- variant switch */

	/**
	 * Records the options the editor reports and, if the product form differs, switches it.
	 *
	 * Written into `selection` synchronously (P11). Recording a value the form already has
	 * starts nothing, so the two callbacks can report the same change without a second switch.
	 */
	function takeOptions( context, fields ) {
		var map = productSettings( context.container ).optionMap || [];
		var shown = attributes( refreshContext( context ).form );
		var changed = core.takeOptions( selection, map, fields, shown, log );

		changed.forEach( function ( entry ) {
			log( 'The editor changed an option.', entry.name, '=', entry.value );
		} );

		if ( changed.length ) {
			switching = switchVariation( context, ++switchRequestId );
		}
	}

	/**
	 * One field the shopper changed, reported the moment it changes.
	 *
	 * Kept alongside the price callback, which reports every field but arrives most of a
	 * second later: a shopper who finishes the design inside that second must still get the
	 * variation they chose, and the add only waits for a switch that has been started.
	 */
	function onFormFieldChanged( context, name, value, label, ffLabel ) {
		if ( ! context ) {
			return;
		}

		takeOptions( context, [ { name: name, uiLabel: ffLabel, value: value, label: label } ] );
	}

	/**
	 * The editor has recalculated what the design is and is waiting to be told its price.
	 *
	 * This is the moment to answer, and the only one. The editor fires the callback after the
	 * first load, after every price-relevant change and after a reuse, shows its price as
	 * updating, and keeps showing that until `refreshPriceDisplay` is called — a price sent at
	 * any other time lands in the middle of its update and is replaced by its progress display.
	 * So every call is answered, even when there is nothing better to say than the price
	 * already shown.
	 *
	 * The callback also carries every price-relevant field, which makes it the complete
	 * statement of the options the design stands for. It drives the product form's variation
	 * as well, and the price is worked out from the same record: the form's current options
	 * with the editor's laid over them — ahead of the form, which may still be switching.
	 */
	function onPriceChanged( context, priceInfo, requestId ) {
		if ( ! context || context !== current || requestId !== priceRequestId ) {
			return;
		}

		var fields = core.editorFields( priceInfo && priceInfo.priceRelevantFormFields );
		var book = productSettings( context.container ).book || {};
		var pageField = book.pageCountGroup ? core.pageCountField( productSettings( context.container ).optionMap || [], book.pageCountGroup, priceInfo && priceInfo.pageCount ) : null;

		// Step 07: the book's page count switches the product's page count option.
		if ( pageField ) {
			fields.push( pageField );
		}

		takeOptions( context, fields );

		var form = context.form;
		var variations = variationData( form );

		if ( ! variations ) {
			// Resolved over AJAX: only WooCommerce's answer to the switch can say.
			Promise.resolve( switching ).then( function () {
				answerPrice( context, chosenVariationFor( refreshContext( context ).container ), requestId );
			} );

			return;
		}

		var wanted = Object.assign( {}, attributes( form ), selection );

		/*
		 * No match means the editor asked for a combination the product does not sell; the
		 * form keeps its variation (switchVariation logs why), and so does the price.
		 */
		answerPrice( context, core.resolveVariation( variations, wanted ) || chosenVariationFor( context.container ), requestId );
	}

	/**
	 * Sets the recorded options on the product form and lets WooCommerce resolve the variation.
	 *
	 * Setting the fields and firing one `change` is the whole mechanism: WooCommerce's variation
	 * script already knows how to find the variation — locally, or over `get_variation` for a
	 * product with many — and updates price, stock, image and `variation_id` itself. The page is
	 * never reloaded, because a reload destroys the open editor.
	 */
	function switchVariation( context, requestId ) {
		refreshContext( context );

		var form = context.form;

		if ( ! form ) {
			log( 'No product form to switch the variation on.' );

			return Promise.resolve();
		}

		var applied = applySelection( form, selection );

		if ( applied.missing.length ) {
			log( 'The page does not offer this combination; the editor keeps the shown variation.', applied.missing );
		}

		if ( ! applied.field ) {
			return Promise.resolve();
		}

		// Listening before firing: without AJAX, WooCommerce answers inside the dispatch.
		var result = waitForVariation( form, requestId );

		applied.field.dispatchEvent( new Event( 'change', { bubbles: true } ) );

		return result.then( function ( outcome ) {
			if ( requestId !== switchRequestId ) {
				log( 'Dropped the answer to an earlier variation switch.' );

				return;
			}

			if ( outcome.none ) {
				log( 'No variation matches the options chosen in the editor.' );

				return;
			}

			refreshContext( context );
			updateUrl( context.form );
			log( 'Switched the variation.', outcome.variation ? outcome.variation.variation_id : '(unknown)' );

			/*
			 * For swatch and theme scripts that draw their own controls on top of the real
			 * fields and need to repaint. Nothing in this plugin listens to it.
			 */
			context.container.dispatchEvent( new CustomEvent( 'printess:variation-switched', {
				bubbles: true,
				detail: {
					productId: context.productId,
					variation: outcome.variation || null,
					attributes: attributes( context.form ),
				},
			} ) );
		} );
	}

	/**
	 * Resolves once WooCommerce has settled on a variation, or on none.
	 *
	 * Without jQuery or a classic variation form there is nothing to wait for; the form has
	 * the new values and is left to whatever script drives it.
	 *
	 * Each request listens under its own namespace. When a second switch overtakes the first,
	 * WooCommerce aborts the first lookup and answers once, for both; the first then sees a
	 * newer request id and steps aside. Sharing one namespace would let either request tear
	 * down the other's listeners.
	 */
	function waitForVariation( form, requestId ) {
		if ( ! window.jQuery || ! form.classList.contains( 'variations_form' ) ) {
			return Promise.resolve( {} );
		}

		var $form = window.jQuery( form );
		var namespace = '.printessSwitch' + requestId;

		return new Promise( function ( resolve ) {
			var timer = null;

			function finish( outcome ) {
				window.clearTimeout( timer );
				$form.off( namespace );
				resolve( outcome );
			}

			$form.on( 'found_variation' + namespace, function ( event, variation ) {
				finish( { variation: variation } );
			} );
			$form.on( 'reset_data' + namespace, function () {
				finish( { none: true } );
			} );

			timer = window.setTimeout( function () {
				finish( {} );
			}, 10000 );
		} );
	}

	/**
	 * Puts the options into the address, so a reload or a shared link shows the same variation.
	 *
	 * WooCommerce preselects a variation from `attribute_*` query arguments by itself.
	 */
	function updateUrl( form ) {
		if ( ! form || ! window.history || 'function' !== typeof window.history.replaceState ) {
			return;
		}

		try {
			var url = new URL( window.location.href );
			var chosen = attributes( form );

			Object.keys( chosen ).forEach( function ( name ) {
				url.searchParams.set( name, chosen[ name ] );
			} );

			window.history.replaceState( window.history.state, '', url.toString() );
		} catch ( error ) {
			log( 'Could not update the address.', error );
		}
	}

	/* ---------------------------------------------------------- price display */

	/**
	 * The variation WooCommerce last settled on, per variation form.
	 *
	 * Kept rather than read back from the page, because `display_price` is WooCommerce's own
	 * answer for this customer, currency and tax display, while the price *shown* on the page
	 * is markup the theme owns and not a number anyone should be parsing.
	 *
	 * Keyed by the **form**, not by our container: the variation is the form's, and a form can
	 * hold more than one container — a theme that fires the button hook twice, or a page
	 * builder repeating a block. Keyed by container, the one that opened the editor would miss
	 * the variation another had recorded. A `WeakMap` for the same reason `bound` is a
	 * `WeakSet` (W54): a cloned form is a new node and must not inherit the original's price.
	 */
	var chosenVariation = new WeakMap();

	function chosenVariationFor( container ) {
		var form = findForm( container );

		return ( form && chosenVariation.get( form ) ) || null;
	}

	/**
	 * The variation data WooCommerce printed into the form, or null when it resolves over AJAX.
	 *
	 * A product with more variations than `woocommerce_ajax_variation_threshold` prints
	 * `false` here and asks the server per combination instead.
	 */
	function variationData( form ) {
		var raw = form && form.getAttribute( 'data-product_variations' );

		if ( ! raw ) {
			return null;
		}

		try {
			var parsed = JSON.parse( raw );

			return Array.isArray( parsed ) ? parsed : null;
		} catch ( error ) {
			return null;
		}
	}

	/**
	 * Answers the editor's price callback with the shop's price for a variation.
	 *
	 * Interim, until step 08: this is the price the product page shows for that variation, so
	 * that switching size or colour inside the editor is not a change with an invisible
	 * consequence. It is not a price the design can move. Step 08 replaces the source with the
	 * server's own calculation and keeps this plumbing.
	 *
	 * The first callback can arrive before `load()` has handed over the instance, so an answer
	 * without an editor waits for it.
	 */
	function answerPrice( context, variation, requestId ) {
		if ( context !== current || requestId !== priceRequestId ) {
			log( 'Dropped a price answer that a newer price callback overtook.' );

			return;
		}

		if ( ! editor ) {
			if ( loading ) {
				loading.then( function () {
					answerPrice( context, variation, requestId );
				} );
			}

			return;
		}

		var settings = productSettings( refreshContext( context ).container );
		var own = settings.price;
		var records = core.priceQuantity( settings, editor, context.lastPriceInfo );

		if ( ! settings.customPricing ) {
			context.shownPrice = core.priceAmount( own, variation, records );
			core.showPrice( editor, core.priceDisplay( own, variation, config.currency, records ), log, ( variation || {} ).variation_id || 'the product', config.editorPrice );

			return;
		}

		/*
		 * Step 08: the design itself changes the price, so the server says what it costs. A
		 * newer callback overtakes the answer; a failed one falls back to the variation's own
		 * price, because an unanswered callback leaves the editor's progress display up (P60).
		 */
		var chosen = variation ? variation.variation_id : variationId( context.form );

		core.pricePreview( config, context.productId, chosen, context.lastPriceInfo )
			.then( function ( priced ) {
				if ( context !== current || requestId !== priceRequestId ) {
					log( 'Dropped a price preview that a newer price callback overtook.' );

					return;
				}

				context.shownPrice = core.priceAmount( own, priced, records );
				core.showPrice( editor, core.priceDisplay( own, priced, config.currency, records ), log, priced.explanation || 'the price preview', config.editorPrice );
			} )
			.catch( function ( error ) {
				if ( context !== current || requestId !== priceRequestId ) {
					return;
				}

				log( 'The price preview failed; showing the product price.', error );
				context.shownPrice = core.priceAmount( own, variation, records );
				core.showPrice( editor, core.priceDisplay( own, variation, config.currency, records ), log, ( variation || {} ).variation_id || 'the product', config.editorPrice );
			} );
	}

	/* ----------------------------------------------------------------- editor */

	/**
	 * Builds the parameters the editor loads with: the shared ones, plus the product page's.
	 */
	function loadParams( context, formFields, user ) {
		var params = Object.assign( core.baseLoadParams( config, context.templateName, productSettings( context.container ).editorTheme ), {
			basketId: basketId(),

			// Each reads `current`, never `context`: these outlive the click that made them.
			addToBasketCallback: function ( saveToken, thumbnailUrl ) {
				onAddToBasket( current, saveToken, thumbnailUrl );
			},
			backButtonCallback: function () {
				onBack( current );
			},
			priceChangeCallback: function ( priceInfo ) {
				// Kept immediately, never debounced: a quick add must see current values.
				if ( current ) {
					current.lastPriceInfo = priceInfo;
				}

				/*
				 * Answered on the next task, not inside the callback: the editor is still
				 * finishing the update that raised it, and a display refreshed from within
				 * would be overwritten by the rest of that update.
				 */
				var context = current;
				var requestId = ++priceRequestId;

				window.setTimeout( function () {
					onPriceChanged( context, priceInfo, requestId );
				}, 0 );
			},
			formFieldChangedCallback: function ( name, value, tag, label, ffLabel ) {
				onFormFieldChanged( current, name, value, label, ffLabel );
			},
		} );

		if ( formFields && formFields.length ) {
			params.formFields = formFields;
		}

		if ( context.mergeTemplates ) {
			params.mergeTemplates = context.mergeTemplates;
		}

		/*
		 * Step 07: on first open as load parameters (see applyBook() for reuse). Book settings
		 * go exactly as the merchant set them: a key a template does not use is not harmless
		 * (W75). The page count, from the option or the fixed count, goes as `bookInsidePages`,
		 * within the template's own minimum and maximum, which the editor enforces.
		 */
		var book = productSettings( context.container ).book || {};
		var bookSettings = Object.assign( {}, book.settings || {} );
		var pages = bookPagesFor( context );

		if ( pages && ( optionPagesFor( context ) || ! ( 'initialFreestylePhotobookPages' in bookSettings ) ) ) {
			params.bookInsidePages = pages;

			/*
			 * A Magic Photobook rebuilds its book when the shopper chooses to design it
			 * themselves, from its freestyle starting pages, and ignores `bookInsidePages`
			 * there. Only for a product marked as one (its settings switched on).
			 */
			if ( book.magic ) {
				bookSettings.initialFreestylePhotobookPages = pages;
			}
		}

		if ( Object.keys( bookSettings ).length ) {
			params.bookSettings = bookSettings;
		}

		// Step 13: Save and Load in the editor, when the shop lets customers save designs.
		if ( config.saving ) {
			Object.assign( params, core.savingParams( {
				user: user,
				shopId: config.saving.shopId,
				product: function () {
					return current ? productSettings( current.container ).shopProduct || { id: current.productId } : {};
				},
				data: function () {
					return current ? savedData( current ) : {};
				},
				displayName: function () {
					return current ? ( productSettings( current.container ).shopProduct || {} ).displayName || '' : '';
				},
				onLoaded: function ( saved ) {
					onSavedDesignLoaded( current, saved );
				},
				onLogin: function ( type, saveToken, thumbnailUrl, displayName ) {
					onSaveNeedsLogin( current, type, saveToken, thumbnailUrl, displayName );
				},
				onSaved: function () {
					session.saved();

					if ( current ) {
						trackEvent( current, 'design_saved' );
					}
				},
			}, log ) );
		}

		return params;
	}

	/* ---------------------------------------------------------- saved designs */

	/**
	 * Step 13: the shop's recipe for a cart line, saved with the design.
	 *
	 * The options are the product form's with the editor's laid over them, so the variation
	 * a design was saved on is known even when the editor never changed one.
	 */
	function savedData( context ) {
		refreshContext( context );

		var price = context.lastPriceInfo || {};

		return {
			parentProductId: context.productId,
			variantId: variationId( context.form ),
			options: Object.assign( {}, attributes( context.form ), selection ),
			pageCount: price.pageCount || 0,
			priceRelevantFormFields: core.flattenFormFields( price.priceRelevantFormFields ),
		};
	}

	/**
	 * Step 13: the shopper loaded one of their saved designs from the editor's own list.
	 *
	 * The product form follows the design's options (step 04), and the price report it was
	 * saved with stands until the editor reports again (step 08).
	 */
	function onSavedDesignLoaded( context, saved ) {
		var data = ( saved && saved.shopData && saved.shopData.data ) || {};

		if ( ! context ) {
			return;
		}

		context.lastPriceInfo = core.savedPriceInfo( data );
		Object.assign( selection, core.savedOptions( data ) );

		log( 'Switching to the saved design\'s options.', selection );
		switching = switchVariation( context, ++switchRequestId );
	}

	/**
	 * Step 13: a visitor who is not logged in pressed Save and chose to log in or register.
	 *
	 * The editor has already saved the design, without an owner. It is kept in the session
	 * with everything needed to rebuild it, and the visitor goes to the account page; after the
	 * login the resume page saves it again, under the account (P23).
	 */
	function onSaveNeedsLogin( context, type, saveToken, thumbnailUrl, displayName ) {
		hideEditor();

		if ( ! context ) {
			return;
		}

		var data = savedData( context );

		cart.request( '/saved-designs/pending', {
			product_id: context.productId,
			variation_id: data.variantId,
			save_token: saveToken,
			thumbnail_url: thumbnailUrl || '',
			display_name: displayName || '',
			options: data.options,
			page_count: data.pageCount,
			form_fields: data.priceRelevantFormFields,
			type: 'register' === type ? 'register' : 'login',
		} ).then( function ( answer ) {
			window.location.assign( answer.redirect );
		} ).catch( function ( error ) {
			log( 'The design could not be kept for after the login.', error );
			window.alert( error.message || strings.saveFailed );

			if ( editor && editor.ui && 'function' === typeof editor.ui.show ) {
				editor.ui.show();
			}
		} );
	}

	/**
	 * Removes editor DOM left behind by an earlier instance.
	 *
	 * A second loader on top of a first one's nodes breaks both, and those nodes can survive
	 * a soft navigation in a single-page-ish theme.
	 */
	function clearEditorDom() {
		document.querySelectorAll( '.printess-loader-container, printess-component' ).forEach( function ( node ) {
			node.remove();
		} );
	}

	function open( context ) {
		if ( ! config.shopToken || ! config.loaderUrl ) {
			window.alert( strings.notReady );

			return;
		}

		if ( ! context.templateName ) {
			log( 'No template for this product; not opening.' );

			return;
		}

		if ( loading ) {
			return;
		}

		current = context;
		selection = {};
		switching = null;
		context.shownPrice = null;
		session.opened();

		// As version 1: a save token (a version 1 link) opens a design, anything else a template.
		trackEvent( context, core.isSaveToken( context.templateName ) ? 'editor_opened_save_token' : 'editor_opened_new_design' );

		if ( editor ) {
			reopen( context );

			return;
		}

		log( 'Loading the editor.', context.templateName );
		clearEditorDom();

		loading = Promise.all( [
			import( /* webpackIgnore: true */ config.loaderUrl ),
			loadCustomerValues( productSettings( context.container ) ),

			// Step 13: whether the shopper can save to an account, before the editor is built.
			core.shopUser( config ),
		] )
			.then( function ( results ) {
				var params = loadParams( context, formFieldsFor( context, results[ 1 ] ), results[ 2 ] );

				context.openedWith = params.formFields || [];

				log( 'Form fields:', params.formFields || [] );
				log( 'Merge templates:', params.mergeTemplates || [] );
				log( 'Load parameters:', core.describeParams( params ) );

				return results[ 0 ].load( params );
			} )
			.then( function ( instance ) {
				editor = instance;
				loading = null;
				log( 'Editor ready.' );
				importImageFields( context, context.openedWith );
			} )
			.catch( function ( error ) {
				loading = null;
				session.closed();
				log( 'The editor failed to load.', error );
				window.alert( strings.loadFailed );
			} );
	}

	/**
	 * Shows the editor again for a later click, without loading a second one.
	 *
	 * The design starts fresh from the template, which is what "Design now" means. Editing an
	 * existing design is a different entry point and comes with step 05.
	 */
	function reopen( context ) {
		log( 'Reusing the editor.', context.templateName );

		loadCustomerValues( productSettings( context.container ) ).then( function ( customer ) {
			var fields = formFieldsFor( context, customer );

			log( 'Form fields:', fields );
			log( 'Merge templates:', context.mergeTemplates || [] );

			/*
			 * The last argument matters: this call defaults to the template's *draft* for
			 * backward compatibility, unlike `load()`. Without it every later click in a shop
			 * opens whatever the designer is working on, not what was published.
			 *
			 * The merge templates go in here as well as in `load()`: a later click starts from
			 * the template again, so it needs them again.
			 */
			Promise.resolve(
				editor.api.loadTemplateAndFormFields( context.templateName, context.mergeTemplates, fields.length ? fields : null, null, null, true, 'published' )
			).then( function () {
				return applyBook( context );
			} ).then( function () {
				return importImageFields( context, fields );
			} ).catch( function ( error ) {
				log( 'The template could not be loaded into the editor.', error );
			} );

			editor.ui.show();
		} ).catch( function ( error ) {
			session.closed();
			log( 'Could not reuse the editor.', error );
			window.alert( strings.loadFailed );
		} );
	}

	/**
	 * Version 1's image URL import (W138): preset form fields whose value is an image address get
	 * that image, on the next task after the template has loaded. Only for a design starting from
	 * the template: a save token (a version 1 link, a waiting design) is the shopper's design and
	 * keeps its own images.
	 */
	function importImageFields( context, fields ) {
		if ( false === config.importImageUrls || core.isSaveToken( context.templateName ) || ! core.imageUrlFields( fields ).length ) {
			return Promise.resolve();
		}

		return new Promise( function ( resolve ) {
			window.setTimeout( resolve, 0 );
		} ).then( function () {
			log( 'Importing the images of preset form fields.' );

			return core.importImages( editor, fields, log );
		} );
	}

	function onAddToBasket( context, saveToken, thumbnailUrl ) {
		log( 'The shopper finished a design.', saveToken );

		// Hidden first: anything the shop shows next must not appear behind the editor.
		hideEditor();

		if ( ! context ) {
			window.alert( strings.addFailed );

			return;
		}

		trackEvent( context, 'add_to_cart_clicked' );

		/*
		 * A variation switch the editor asked for may still be resolving. Staging now would
		 * read an empty `variation_id` and put the wrong product, or none, in the cart.
		 */
		Promise.resolve( switching )
			.then( function () {
				return stageDesign( refreshContext( context ), saveToken, thumbnailUrl );
			} )
			.then( function ( ref ) {
				var after = afterAdd( context );

				if ( waitsForShopper( context ) ) {
					keepDesign( context, ref, saveToken );

					return;
				}

				return addToCart( context, ref ).then( after );
			} )
			.catch( function ( error ) {
				log( 'Adding the design failed.', error );
				window.alert( error.message || strings.addFailed );
			} );
	}

	/**
	 * Sends one of version 1's tracking events for the product page's design (W130).
	 *
	 * The price is the last one the editor showed; before the editor has asked, the chosen
	 * variation's or the product's own, as version 1 worked it out from the form.
	 */
	function trackEvent( context, event ) {
		var settings = productSettings( refreshContext( context ).container );

		if ( ! config.tracking || ! settings.tracking ) {
			return;
		}

		var price = null != context.shownPrice
			? context.shownPrice
			: core.priceAmount( settings.price, chosenVariationFor( context.container ), 0 );

		core.track( config, event, {
			productId: context.productId,
			product: settings.tracking,
			entries: context.form,
			designId: context.templateName,
			price: price,
			quantity: cart.quantity( context.form ),
		}, log );
	}

	/**
	 * Where the shopper goes once the design is in the cart (W128), set up before the add.
	 *
	 * The product's "page after add to cart", or the cart for a design a version 1 link opened.
	 * A form post is sent there by the server (`woocommerce_add_to_cart_redirect`); a linked
	 * design's post says so with the field version 1's pages sent. A theme that sends the form
	 * over AJAX stays on the page and announces the add with WooCommerce's `added_to_cart`, so
	 * the page changes then. The other transports change it as soon as the add succeeded.
	 * Returns what to run after the add.
	 */
	function afterAdd( context ) {
		var url = context.linked ? context.linked.afterAddUrl : productSettings( context.container ).redirectUrl;

		if ( ! url ) {
			return function () {};
		}

		if ( 'form' !== chooseTransport( context ) ) {
			return function () {
				log( 'Going to the page after the add:', url );
				window.location.assign( url );
			};
		}

		if ( context.linked && context.form && ! context.form.querySelector( '[name="printess_ignore_redirect"]' ) ) {
			var field = document.createElement( 'input' );

			field.type = 'hidden';
			field.name = 'printess_ignore_redirect';
			field.value = '1';
			context.form.appendChild( field );
		}

		if ( window.jQuery ) {
			window.jQuery( document.body ).one( 'added_to_cart', function () {
				log( 'The theme added over AJAX; going to the page after the add:', url );
				window.location.assign( url );
			} );
		}

		return function () {};
	}

	function onBack( context ) {
		log( 'The shopper left the editor.' );

		if ( ! context ) {
			hideEditor();

			return;
		}

		trackEvent( context, 'editor_closed_without_add_to_cart' );

		var input = refInput( refreshContext( context ).container );

		// A design waiting for the shopper's add to cart stays, whatever happened to a later edit (W134).
		if ( input && ! waiting.has( context.container ) ) {
			input.value = '';
		}

		context.lastPriceInfo = null;
		hideEditor();
	}

	/* ------------------------------------------------- design waiting (W134) */

	/**
	 * Whether the finished design waits in the form for the shopper's own add to cart.
	 *
	 * Version 1's "Add to cart after customization" switched off. Only with the theme's form:
	 * the other transports exist where there is no form, so there is no button to give back,
	 * and the design is added straight away as with the setting on.
	 */
	function waitsForShopper( context ) {
		if ( false !== config.addToCartAfterDesign ) {
			return false;
		}

		if ( 'form' === chooseTransport( context ) && context.form && refInput( context.container ) ) {
			return true;
		}

		log( 'No theme form to wait in; adding the design straight away.' );

		return false;
	}

	/**
	 * Leaves the design in the form and gives the shopper the shop's own add-to-cart button.
	 * The design button becomes "Edit design" and reopens this design, not the template.
	 */
	function keepDesign( context, ref, saveToken ) {
		var container = context.container;
		var input = refInput( container );
		var button = container.querySelector( '[data-printess-open]' );

		input.value = ref;
		waiting.set( container, { saveToken: saveToken, variationId: variationId( context.form ) } );
		container.classList.add( 'printess-design--designed' );

		if ( button && strings.editDesign ) {
			if ( ! button.dataset.printessLabel ) {
				button.dataset.printessLabel = button.textContent.trim();
			}

			button.textContent = strings.editDesign;
		}

		applyState( container, container.classList.contains( 'printess-design--is-active' ) );
		log( 'The design waits in the form for the shop\'s add to cart.', ref );
	}

	/** Drops a waiting design: the shopper chose another variation, which it was not made for. */
	function dropDesign( container ) {
		var input = refInput( container );
		var button = container.querySelector( '[data-printess-open]' );

		if ( ! waiting.has( container ) ) {
			return;
		}

		waiting.delete( container );
		container.classList.remove( 'printess-design--designed' );

		if ( input ) {
			input.value = '';
		}

		if ( button && button.dataset.printessLabel ) {
			button.textContent = button.dataset.printessLabel;
		}

		log( 'Another variation was chosen; the waiting design was made for a different one and is dropped.' );
	}

	function hideEditor() {
		session.closed();

		try {
			if ( editor && editor.ui && 'function' === typeof editor.ui.hide ) {
				editor.ui.hide();
			}
		} catch ( error ) {
			log( 'Could not hide the editor.', error );
		}
	}

	/* ------------------------------------------------------------------ wiring */

	/**
	 * Builds the working state for one personalizable product on the page.
	 */
	function contextFor( container ) {
		var settings = productSettings( container );
		var form = findForm( container );
		var templateName = templateFor( settings, form );

		return {
			container: container,
			productId: parseInt( container.dataset.printessProduct, 10 ),
			form: form,
			templateName: templateName,
			mergeTemplates: mergeFor( settings, form, templateName ),
			lastPriceInfo: null,
		};
	}

	/**
	 * Picks the merge templates (step 06): the chosen variation's own list, or the product's.
	 *
	 * Null when there is nothing to merge, and always null for a save token (pitfall P3). A
	 * variation's entry wins even when it is an empty list, which is how a variation opts out.
	 */
	function mergeFor( settings, form, templateName ) {
		if ( core.isSaveToken( templateName ) ) {
			return null;
		}

		var variation = variationId( form );
		var perVariation = settings.variationMerge || {};
		var list = variation && Object.prototype.hasOwnProperty.call( perVariation, variation )
			? perVariation[ variation ]
			: settings.mergeTemplates;

		return Array.isArray( list ) && list.length ? list : null;
	}

	/**
	 * Picks the template: the chosen variation's own, or the product's.
	 */
	function templateFor( settings, form ) {
		var variation = variationId( form );
		var perVariation = settings.variations || {};

		if ( variation && perVariation[ variation ] ) {
			return perVariation[ variation ];
		}

		return settings.templateName || '';
	}

	/**
	 * Switches a product between "personalize this" and the shop's normal add to cart.
	 *
	 * Active means: this product or variation has a template, and it can actually be bought.
	 * Offering to personalize something that is sold out wastes the shopper's time and then
	 * disappoints them, so availability is part of the condition rather than an afterthought.
	 *
	 * The swap itself is done in CSS, from a sibling rule on this class, so that on a simple
	 * product it has already happened before this script runs. What happens here is the
	 * fallback for layouts the sibling rule cannot reach — a theme that renders the
	 * add-to-cart button outside the personalize markup's parent, for instance.
	 */
	function applyState( container, isActive ) {
		container.classList.toggle( 'printess-design--is-active', isActive );

		var form = findForm( container );

		if ( ! form ) {
			return;
		}

		/*
		 * "Record count is quantity": the design's records set the quantity, so the field is
		 * hidden (never removed: the form still posts it) while the product is personalized.
		 * The server sets the line to the count whatever arrives (Record_Quantity).
		 */
		if ( productSettings( container ).recordQuantity ) {
			form.querySelectorAll( '.quantity' ).forEach( function ( field ) {
				if ( ! container.contains( field ) ) {
					field.classList.toggle( 'printess-hidden-add-to-cart', isActive );
				}
			} );
		}

		if ( '1' !== container.dataset.printessHideCart ) {
			return;
		}

		/*
		 * Hidden, never removed. The button, the quantity field and whatever other
		 * extensions put in this form all stay and keep working; the form is submitted with
		 * all of it once a design exists.
		 */
		// A design waiting for the shopper's add to cart gives the button back (W134).
		var hide = isActive && ! container.classList.contains( 'printess-design--designed' );

		form.querySelectorAll( 'button[type="submit"], input[type="submit"], .single_add_to_cart_button' ).forEach( function ( button ) {
			if ( ! container.contains( button ) ) {
				button.classList.toggle( 'printess-hidden-add-to-cart', hide );
			}
		} );
	}

	function productSettings( container ) {
		return ( window.printessProducts || {} )[ container.dataset.printessProduct ] || {};
	}

	/**
	 * Follows WooCommerce's own variation events to decide what a variable product shows.
	 *
	 * Each variation can carry its own template and its own stock, so neither question can be
	 * answered until one is chosen. WooCommerce already announces the answer — `found_variation`
	 * carries `is_purchasable` and `is_in_stock` — so this reads that rather than asking the
	 * server again or scraping the page.
	 */
	function bindVariations( container ) {
		if ( ! window.jQuery ) {
			return;
		}

		var form = findForm( container );

		if ( ! form || ! form.classList.contains( 'variations_form' ) ) {
			return;
		}

		var $form = window.jQuery( form );

		// Namespaced and cleared first, because re-binding after a DOM swap is routine.
		$form.off( '.printess' );

		$form.on( 'found_variation.printess', function ( event, variation ) {
			var settings = productSettings( container );
			var template = ( settings.variations || {} )[ variation.variation_id ] || settings.templateName || '';
			var available = !! variation.is_purchasable && !! variation.is_in_stock;

			log( 'Variation chosen.', variation.variation_id, 'template:', template, 'available:', available );
			/*
			 * Remembered for the price answer on a product whose variations resolve over AJAX,
			 * which has no variation data in the page to resolve from. Not shown from here:
			 * the editor is only told a price in answer to its own callback.
			 */
			chosenVariation.set( form, variation );

			var design = waiting.get( container );

			if ( design && design.variationId && design.variationId !== parseInt( variation.variation_id, 10 ) ) {
				dropDesign( container );
			}

			applyState( container, '' !== template && available );
		} );

		$form.on( 'reset_data.printess hide_variation.printess', function () {
			// Nothing chosen yet: there is nothing to personalize, and no price either.
			chosenVariation.delete( form );

			if ( ( waiting.get( container ) || {} ).variationId ) {
				dropDesign( container );
			}

			applyState( container, false );
		} );
	}

	/*
	 * Remembered per node rather than as a data attribute: a quick view or a theme script that
	 * clones the product markup would copy the attribute, and the copy would look bound while
	 * having no listener at all.
	 */
	var bound = new WeakSet();

	function bind( container ) {
		if ( bound.has( container ) ) {
			return;
		}

		bound.add( container );

		var button = container.querySelector( '[data-printess-open]' );

		if ( ! button ) {
			return;
		}

		button.addEventListener( 'click', function () {
			// Re-read the DOM on every click: variation switches and quick views replace it.
			var context = contextFor( container );
			var design = waiting.get( container );

			// "Edit design" on a waiting design (W134): the design as it is, never merged (P3).
			if ( design && core.isSaveToken( design.saveToken ) ) {
				context.templateName = design.saveToken;
				context.mergeTemplates = null;
			}

			open( context );
		} );

		bindVariations( container );

		/*
		 * A simple product's state is settled by the server, which is why the class is
		 * already on the container. Re-applying it here costs nothing and makes the fallback
		 * run for themes the sibling rule cannot reach.
		 */
		applyState( container, container.classList.contains( 'printess-design--is-active' ) );

		openLinkedDesign( container );
	}

	/**
	 * Opens the design a version 1 link named (`?printess-save-token=`), as version 1 did on load.
	 *
	 * The server puts it into the main product's settings only. The design opens as it is, never
	 * merged (pitfall P3), and its add to cart is a new cart line.
	 */
	function openLinkedDesign( container ) {
		var linked = productSettings( container ).openDesign;

		if ( linkedOpened || ! linked || ! core.isSaveToken( linked.saveToken ) ) {
			return;
		}

		linkedOpened = true;

		var context = contextFor( container );

		context.templateName = linked.saveToken;
		context.mergeTemplates = null;
		context.linked = linked;

		log( 'Opening the design a link named.', linked.saveToken );
		open( context );
	}

	function bindAll( root ) {
		( root || document ).querySelectorAll( '.printess-design' ).forEach( bind );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			bindAll( document );
		} );
	} else {
		bindAll( document );
	}

	/*
	 * Variation changes, quick views and AJAX filters replace the product markup. Re-binding
	 * is cheap and idempotent, and a page reload is never an option while the editor is open
	 * because the reload destroys it.
	 */
	if ( window.jQuery ) {
		window.jQuery( document.body ).on( 'wc_variation_form found_variation quick-view-displayed', function () {
			bindAll( document );
		} );
	}

	window.printessBindDesignButtons = bindAll;

	// Exposed for the diagnostics the merchant sees on the settings screen.
	window.printessDescribeTransport = function () {
		var container = document.querySelector( '.printess-design' );

		if ( ! container ) {
			return { found: false };
		}

		var context = contextFor( container );

		return {
			found: true,
			productId: context.productId,
			templateName: context.templateName,
			formFound: !! context.form,
			transport: chooseTransport( context ),
		};
	};
}() );
