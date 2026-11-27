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
 * SlimUi on a product page (step 14): the design is made inline, where the variant selector
 * was, and the product's own gallery images show it.
 *
 * Unlike the full editor, SlimUi is loaded at once, with the page. Four rules shape this file:
 *
 * **The variant selector is hidden, never set off** (P27). SlimUi's options are mirrored onto
 * the hidden inputs by setting their values, without an event: an event would start
 * WooCommerce's variation script, which swaps the gallery's first image for the variation's
 * and can re-render the form SlimUi lives in. The variation id the cart needs is resolved here,
 * from the variations the page carries, and written into the form's `variation_id`.
 *
 * **SlimUi has no price callback.** Every form field change is collected, and the price is
 * worked out like on the full editor's product page — the variation's own, or the step 08
 * preview when the product has custom pricing — and written into the page's price.
 *
 * **Gallery images are found by a tag, never by position** (P25). Each image, thumbnail, zoom
 * view and slider clone is tagged with the index of the product image it shows, keyed by that
 * image's original URL, and new ones are tagged as they appear.
 *
 * **A design with several pages shows each page on its own gallery image** (P28): the current
 * page from the render callback, the others fetched with `getPreviewImageInfo()`.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var config = window.printessConfig || {};
	var strings = config.strings || {};
	var core = window.printessV2Core;

	if ( ! core ) {
		return;
	}

	var log = core.logger( config );
	var cart = core.cart( config, log );
	var slimConfig = config.slimUi || {};
	var selectors = slimConfig.selectors || {};

	/** The attribute every gallery image carries: the index of the product image it shows. */
	var MEDIA = 'data-printess-media';

	/** Lists, never-throwing, the elements a configured selector matches inside a root. */
	function all( root, selector ) {
		if ( ! root || ! selector ) {
			return [];
		}

		try {
			return Array.prototype.slice.call( root.querySelectorAll( selector ) );
		} catch ( error ) {
			log( 'A SlimUi selector is not valid CSS.', selector, error );

			return [];
		}
	}

	function matches( element, selector ) {
		try {
			return !! selector && element.matches( selector );
		} catch ( error ) {
			return false;
		}
	}

	function productSettings( container ) {
		return ( window.printessProducts || {} )[ container.dataset.printessProduct ] || {};
	}

	/**
	 * Reads every form field's current value from SlimUi into `fields`; true when one changed.
	 *
	 * SlimUi reports a change only for a field marked Price Relevant, like the full editor, so
	 * the change callback alone misses the rest — a headline, a greeting. Its render callback
	 * fires on every change, and this is read then, where the build offers it (`getFormFields`
	 * is not in the typings, P2). The values are the template's keys, which is what price rules
	 * compare (P67).
	 */
	function readFields( api, fields ) {
		if ( ! api || 'function' !== typeof api.getFormFields ) {
			return Promise.resolve( false );
		}

		return Promise.resolve().then( function () {
			return api.getFormFields();
		} ).then( function ( values ) {
			var changed = false;

			Object.keys( values || {} ).forEach( function ( name ) {
				var value = values[ name ];

				if ( null === value || 'object' === typeof value ) {
					return;
				}

				if ( fields[ name ] !== String( value ) ) {
					fields[ name ] = String( value );
					changed = true;
				}
			} );

			return changed;
		} ).catch( function () {
			return false;
		} );
	}

	/* --------------------------------------------------------------- gallery */

	/**
	 * The product gallery as SlimUi sees it: a numbered list of product images.
	 *
	 * Images are numbered by the main slides in page order, slider clones excluded; every other
	 * image in the gallery — thumbnails, zoom views, clones — gets the number of the slide whose
	 * image it shows, matched by URL. A painted image remembers what it was, so it can be put
	 * back when the design moves on to another image.
	 */
	function gallery( root, onChange ) {
		var sel = selectors.gallery || {};
		var byUrl = {};
		var painted = {};
		var saved = new WeakMap();
		var overlays = [];
		var lastIndex = -1;

		function absolute( url ) {
			try {
				return new URL( String( url ), window.location.href ).href;
			} catch ( error ) {
				return '';
			}
		}

		function srcsetUrls( value ) {
			return String( value || '' ).split( ',' ).map( function ( part ) {
				return part.trim().split( /\s+/ )[ 0 ];
			} ).filter( Boolean );
		}

		function slides() {
			return all( root, sel.slide ).filter( function ( slide ) {
				return ! matches( slide, sel.clone );
			} );
		}

		/** Every URL an image element might show, in the order it is likely to show them. */
		function urlsOf( element ) {
			var urls = [];

			[ 'src', 'data-src', 'data-large_image', 'href', 'data-thumb' ].forEach( function ( name ) {
				if ( element.hasAttribute( name ) ) {
					urls.push( element.getAttribute( name ) );
				}
			} );

			[ 'srcset', 'data-srcset', 'data-thumb-srcset' ].forEach( function ( name ) {
				urls = urls.concat( srcsetUrls( element.getAttribute( name ) ) );
			} );

			return urls.map( absolute ).filter( Boolean );
		}

		/** Learns the URLs of each product image, once, from the untouched slides. */
		function index() {
			slides().forEach( function ( slide, position ) {
				[ slide ].concat( all( slide, 'img, a, source' ) ).forEach( function ( element ) {
					urlsOf( element ).forEach( function ( url ) {
						if ( ! ( url in byUrl ) ) {
							byUrl[ url ] = position;
						}
					} );
				} );
			} );
		}

		/** Tags every image in the gallery that is not tagged yet, and paints it if its image is. */
		function tag() {
			var main = slides();

			all( root, 'img' ).forEach( function ( img ) {
				if ( img.hasAttribute( MEDIA ) ) {
					return;
				}

				var slide = sel.slide ? img.closest( sel.slide ) : null;
				var position = slide ? main.indexOf( slide ) : -1;

				if ( position < 0 ) {
					var known = urlsOf( img ).find( function ( url ) {
						return url in byUrl;
					} );

					position = known ? byUrl[ known ] : -1;
				}

				if ( position < 0 ) {
					return;
				}

				img.setAttribute( MEDIA, String( position ) );

				if ( painted[ position ] ) {
					show( img, painted[ position ] );
				}
			} );
		}

		function remember( element, names ) {
			if ( saved.has( element ) ) {
				return;
			}

			var record = { attributes: {}, sources: [] };

			names.forEach( function ( name ) {
				record.attributes[ name ] = element.getAttribute( name );
			} );

			var picture = element.parentNode && 'PICTURE' === element.parentNode.nodeName ? element.parentNode : null;

			if ( picture ) {
				record.picture = picture;
				record.sources = all( picture, 'source' );
			}

			saved.set( element, record );
		}

		var IMAGE_ATTRIBUTES = [ 'src', 'srcset', 'sizes', 'data-src', 'data-srcset', 'data-large_image', 'data-large_image_width', 'data-large_image_height' ];

		/**
		 * Shows a URL in one image: `src` set, and everything that could bring the product photo
		 * back removed (P26) — `<source>`, `srcset`, `sizes`, `data-src`, `data-srcset`. The zoom
		 * and lightbox URL follows, with the preview's real size once it has loaded.
		 */
		function show( img, url ) {
			remember( img, IMAGE_ATTRIBUTES );

			var record = saved.get( img );

			record.sources.forEach( function ( source ) {
				source.remove();
			} );

			[ 'srcset', 'sizes', 'data-src', 'data-srcset' ].forEach( function ( name ) {
				img.removeAttribute( name );
			} );

			img.setAttribute( 'src', url );

			if ( null !== record.attributes[ 'data-large_image' ] ) {
				img.setAttribute( 'data-large_image', url );
				img.addEventListener( 'load', function sized() {
					img.removeEventListener( 'load', sized );

					if ( img.getAttribute( 'src' ) === url && img.naturalWidth ) {
						img.setAttribute( 'data-large_image_width', String( img.naturalWidth ) );
						img.setAttribute( 'data-large_image_height', String( img.naturalHeight ) );
					}
				} );
			}

			var link = img.closest( 'a[href]' );

			if ( link && root.contains( link ) ) {
				remember( link, [ 'href' ] );
				link.setAttribute( 'href', url );
			}
		}

		function putBack( element ) {
			var record = saved.get( element );

			if ( ! record ) {
				return;
			}

			Object.keys( record.attributes ).forEach( function ( name ) {
				if ( null === record.attributes[ name ] ) {
					element.removeAttribute( name );
				} else {
					element.setAttribute( name, record.attributes[ name ] );
				}
			} );

			if ( record.picture ) {
				record.sources.forEach( function ( source ) {
					record.picture.insertBefore( source, element );
				} );
			}

			saved.delete( element );
		}

		function imagesOf( position ) {
			tag();

			return all( root, 'img[' + MEDIA + '="' + position + '"]' );
		}

		/** Which product image is being viewed: the active slide, or the first. */
		function current() {
			var main = slides();
			var active = main.findIndex( function ( slide ) {
				return matches( slide, sel.active );
			} );

			return active < 0 ? 0 : active;
		}

		index();
		tag();

		/*
		 * Sliders, zoom and lightbox scripts add images after this runs — thumbnails built from
		 * the slides, the zoom view, clones — and a slider that rebuilds replaces them all. Each
		 * is tagged as it appears, and the class changes of the slides tell which one is viewed.
		 */
		if ( window.MutationObserver ) {
			new window.MutationObserver( function ( records ) {
				var added = records.some( function ( record ) {
					return 'childList' === record.type && record.addedNodes.length;
				} );

				if ( added ) {
					tag();
					hideControls();
				}

				var now = current();

				if ( now !== lastIndex ) {
					lastIndex = now;
					onChange( now );
				}
			} ).observe( root, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'class' ] } );
		}

		lastIndex = current();

		var controlsHidden = false;

		function hideControls() {
			if ( controlsHidden ) {
				all( root, sel.controls ).forEach( function ( control ) {
					control.classList.add( 'printess-slim-hidden' );
				} );
			}
		}

		return {
			root: root,

			count: function () {
				return slides().length;
			},

			current: current,

			paint: function ( position, url ) {
				painted[ position ] = url;
				imagesOf( position ).forEach( function ( img ) {
					show( img, url );
				} );
			},

			restore: function ( position ) {
				delete painted[ position ];
				imagesOf( position ).forEach( function ( img ) {
					var link = img.closest( 'a[href]' );

					putBack( img );

					if ( link ) {
						putBack( link );
					}
				} );
			},

			/** Spinner overlays over each main image while SlimUi works. */
			busy: function ( on ) {
				if ( ! overlays.length ) {
					slides().forEach( function ( slide ) {
						var overlay = document.createElement( 'div' );
						var spinner = document.createElement( 'span' );

						overlay.className = 'printess-slim__overlay printess-slim__overlay--image';
						spinner.className = 'printess-spinner';
						overlay.appendChild( spinner );
						slide.classList.add( 'printess-slim-slide' );
						slide.appendChild( overlay );
						overlays.push( overlay );
					} );
				}

				overlays.forEach( function ( overlay ) {
					overlay.hidden = ! on;
				} );
			},

			/** For page buttons: the gallery's own arrows, dots and thumbnails go, images letterbox. */
			paged: function () {
				controlsHidden = true;
				root.classList.add( 'printess-slim-gallery--paged' );
				hideControls();
			},
		};
	}

	/* ------------------------------------------------------------------ page */

	function start( container ) {
		var settings = productSettings( container );
		var slim = settings.slimUi;

		if ( ! slim ) {
			return;
		}

		var features = slim.features || [];
		var paged = -1 !== features.indexOf( 'pageNavigation' );
		var follow = ! paged && -1 !== features.indexOf( 'thumbnailNavigation' );
		var variations = slim.variations || [];
		var form = cart.findForm( container );
		var mount = container.querySelector( '[data-printess-slim-mount]' );
		var button = container.querySelector( '[data-printess-slim-add]' );
		var statusLine = container.querySelector( '[data-printess-slim-status]' );
		var preview = container.querySelector( '[data-printess-slim-preview]' );
		var productRoot = container.closest( '.product' ) || document;

		var state = {
			api: null,

			// Options SlimUi chose, by attribute input name (P11: written before anything waits).
			selection: {},

			// Every form field value SlimUi reported, by name: the price and the cart line use them.
			fields: {},

			pages: [ { previewIndex: 0, pageIndex: 0 } ],

			// The page SlimUi shows, as an index into `pages`.
			page: 0,

			// Set by a gallery click that switched SlimUi's page: the next render paints only it.
			navigating: false,

			renderId: 0,
			priceId: 0,
			priceTimer: null,

			// A render that came before SlimUi had resolved, redone once `previews` is readable.
			early: '',

			// Where a single-page design is shown, so it can move with the viewed image.
			slot: -1,

			adding: false,
		};

		function status( text ) {
			if ( statusLine ) {
				statusLine.textContent = text || '';
			}
		}

		/* --------------------------------------------------------- mounting */

		/*
		 * In place of the variant selector, which stays in the form — hidden — so the chosen
		 * options are still posted with the design.
		 */
		var selector = form && selectors.variations ? all( form, selectors.variations )[ 0 ] : null;

		if ( selector && mount ) {
			selector.parentNode.insertBefore( mount, selector );
			selector.classList.add( 'printess-slim-hidden' );
			selector.setAttribute( 'aria-hidden', 'true' );
		} else if ( form && mount ) {
			/*
			 * No variant selector (a simple product): directly above the form. Left where it is
			 * rendered, it would be squeezed into the row of quantity and button, which a block
			 * theme lays out as one flex line.
			 */
			form.parentNode.insertBefore( mount, form );
		}

		/*
		 * The `<noscript>` note has said all it can by now, and left in place it takes a cell of
		 * the form's grid on a block theme, pushing quantity and button apart.
		 */
		container.querySelectorAll( 'noscript' ).forEach( function ( note ) {
			note.remove();
		} );

		// The status line under the whole form, not as one more item in the button's row.
		if ( form && statusLine ) {
			form.parentNode.insertBefore( statusLine, form.nextSibling );
		}

		if ( form ) {
			form.classList.add( 'printess-slim-form' );
		}

		/*
		 * SlimUi's text fields sit inside the add-to-cart form, where Enter submits the form —
		 * and that would add the product without a design. Only the button adds.
		 */
		if ( mount ) {
			mount.addEventListener( 'keydown', function ( event ) {
				if ( 'Enter' === event.key && event.target && 'INPUT' === event.target.nodeName ) {
					event.preventDefault();
				}
			} );
		}

		// The shop's own button, where the stylesheet's sibling rule cannot reach it.
		if ( form && '1' === container.dataset.printessHideCart ) {
			form.querySelectorAll( 'button[type="submit"], input[type="submit"], .single_add_to_cart_button' ).forEach( function ( shopButton ) {
				if ( ! container.contains( shopButton ) ) {
					shopButton.classList.add( 'printess-hidden-add-to-cart' );
				}
			} );
		}

		var galleryRoot = all( productRoot, ( selectors.gallery || {} ).root )[ 0 ] || all( document, ( selectors.gallery || {} ).root )[ 0 ] || null;
		var images = galleryRoot ? gallery( galleryRoot, onSlideChanged ) : null;

		/*
		 * No gallery to show the design on: SlimUi's own preview is brought on screen instead,
		 * above its controls.
		 */
		if ( ! images && preview && mount ) {
			preview.classList.add( 'printess-slim__preview--inline' );
			mount.parentNode.insertBefore( preview, mount );
		}

		var pageButtons = null;

		if ( paged && galleryRoot ) {
			pageButtons = document.createElement( 'div' );
			pageButtons.className = 'printess-slim-pages';
			galleryRoot.parentNode.insertBefore( pageButtons, galleryRoot );
			images.paged();
		}

		if ( images ) {
			images.busy( true );
		}

		function retireOverlay() {
			var overlay = mount && mount.querySelector( '[data-printess-slim-overlay]' );

			if ( overlay ) {
				overlay.hidden = true;
			}

			if ( mount ) {
				mount.removeAttribute( 'aria-busy' );
			}
		}

		/* --------------------------------------------------------- variation */

		/**
		 * The variation the form's options and SlimUi's stand for, purchasable or not — or null
		 * for a simple product, or a combination the product does not have.
		 */
		function currentVariation() {
			if ( ! variations.length ) {
				return null;
			}

			return core.resolveVariation( variations, Object.assign( {}, cart.attributes( form ), state.selection ) );
		}

		/** Writes the options into the hidden inputs and the variation id, without an event (P27). */
		function mirror() {
			if ( ! form ) {
				return;
			}

			var applied = cart.applySelection( form, state.selection );

			if ( applied.missing.length ) {
				log( 'The product form has no field or value for these options; it keeps its own.', applied.missing );
			}

			var input = form.querySelector( 'input[name="variation_id"]' );
			var variation = currentVariation();

			if ( input ) {
				input.value = variation ? String( variation.variation_id ) : '';
			}

			log( 'Variation now', variation ? variation.variation_id : '(none)', state.selection );
		}

		/**
		 * Before SlimUi loads: a variable product with no variation chosen starts on its first
		 * one the shop sells, so SlimUi opens on options that can be bought and the form already
		 * holds a complete choice. SlimUi does not report its starting values; it reports what
		 * the shopper changes from there.
		 */
		function settleStartingVariation() {
			if ( ! form || ! variations.length || currentVariation() ) {
				return;
			}

			var first = variations.find( function ( variation ) {
				return variation.is_purchasable && variation.is_in_stock;
			} );

			if ( ! first ) {
				return;
			}

			var wanted = {};

			Object.keys( first.attributes || {} ).forEach( function ( name ) {
				var value = first.attributes[ name ];

				// "Any" on the variation: the form's first real value for it.
				if ( '' === value ) {
					var field = form.querySelector( 'select[name="' + name.replace( /"/g, '\\"' ) + '"]' );
					var option = field ? Array.prototype.find.call( field.options, function ( candidate ) {
						return '' !== candidate.value;
					} ) : null;

					value = option ? option.value : '';
				}

				if ( value ) {
					wanted[ name ] = value;
				}
			} );

			cart.applySelection( form, wanted );
			log( 'No variation chosen; SlimUi starts on the first one sold.', first.variation_id );
		}

		/* ------------------------------------------------------------- price */

		function priceTarget() {
			var found = all( productRoot, selectors.price ).filter( function ( element ) {
				return ! element.closest( '.related, .upsells, .cross-sells, .wc-block-product-template, ul.products' );
			} )[ 0 ];

			return found ? ( found.querySelector( '.wc-block-components-product-price' ) || found ) : null;
		}

		function amount( text ) {
			var span = document.createElement( 'span' );

			span.className = 'woocommerce-Price-amount amount';
			span.textContent = text;

			return span;
		}

		/** Writes a price into the page, in WooCommerce's own markup, with DOM calls only. */
		function writePrice( info ) {
			var target = priceTarget();

			if ( ! target || ! info ) {
				return;
			}

			while ( target.firstChild ) {
				target.removeChild( target.firstChild );
			}

			if ( info.oldPrice ) {
				var del = document.createElement( 'del' );
				var ins = document.createElement( 'ins' );

				del.setAttribute( 'aria-hidden', 'true' );
				del.appendChild( amount( info.oldPrice ) );
				ins.appendChild( amount( info.price ) );
				target.appendChild( del );
				target.appendChild( document.createTextNode( ' ' ) );
				target.appendChild( ins );
			} else {
				target.appendChild( amount( info.price ) );
			}

			if ( info.legalNotice ) {
				var suffix = document.createElement( 'small' );

				suffix.className = 'woocommerce-price-suffix';
				suffix.textContent = info.legalNotice;
				target.appendChild( document.createTextNode( ' ' ) );
				target.appendChild( suffix );
			}

			target.setAttribute( 'data-printess-price', info.price );
		}

		/** Works the price out once the shopper pauses; a newer change overtakes an older answer. */
		function schedulePrice() {
			window.clearTimeout( state.priceTimer );
			state.priceTimer = window.setTimeout( updatePrice, 250 );
		}

		function updatePrice() {
			var requestId = ++state.priceId;
			var variation = currentVariation();

			function done( priced, source ) {
				if ( requestId !== state.priceId ) {
					log( 'Dropped a price that a newer change overtook.' );

					return;
				}

				var info = core.priceDisplay( settings.price, priced, config.currency );

				writePrice( info );
				log( 'Price shown on the page.', info && info.price, 'from', source );
			}

			if ( ! settings.customPricing ) {
				done( variation, variation ? variation.variation_id : 'the product' );

				return;
			}

			// Step 08: SlimUi has no page count, and every field it reported may carry a price.
			core.pricePreview( config, parseInt( container.dataset.printessProduct, 10 ), variation ? variation.variation_id : 0, {
				pageCount: 0,
				priceRelevantFormFields: state.fields,
			} ).then( function ( priced ) {
				done( priced, priced.explanation || 'the price preview' );
			} ).catch( function ( error ) {
				log( 'The price preview failed; showing the product price.', error );
				done( variation, 'the product, after a failed preview' );
			} );
		}

		/* ------------------------------------------------------------ fields */

		function onFieldChanged( name, value, tag, label, ffLabel ) {
			state.fields[ name ] = null === value || undefined === value ? '' : String( value );

			var changed = core.takeOptions( state.selection, settings.optionMap || [], [ { name: name, uiLabel: ffLabel, value: String( value ), label: label } ], cart.attributes( form ), log );

			if ( changed.length ) {
				mirror();
			}

			schedulePrice();
		}

		/* ----------------------------------------------------------- preview */

		function pagesOf( previews ) {
			var pages = [];

			( previews || [] ).forEach( function ( entry, previewIndex ) {
				var count = parseInt( ( entry && entry.pageCount ) || 0, 10 ) || 0;

				for ( var pageIndex = 0; pageIndex < count; pageIndex++ ) {
					pages.push( { previewIndex: previewIndex, pageIndex: pageIndex } );
				}
			} );

			return pages.length ? pages : [ { previewIndex: 0, pageIndex: 0 } ];
		}

		/** A one-page design, or one SlimUi pages itself: shown on the image being viewed. */
		function paintViewed( url ) {
			var position = images.current();

			if ( state.slot >= 0 && state.slot !== position ) {
				images.restore( state.slot );
			}

			state.slot = position;
			images.paint( position, url );
		}

		function render( url ) {
			if ( ! images ) {
				var inline = preview && preview.querySelector( '[data-printess-slim-preview-image]' );

				if ( inline ) {
					inline.src = url;
				}

				return;
			}

			if ( paged || state.pages.length < 2 || ! state.api ) {
				paintViewed( url );

				return;
			}

			// Several pages: page N on image N; more pages than images are dropped (P28).
			var count = images.count();

			if ( state.page < count ) {
				images.paint( state.page, url );
			}

			if ( state.navigating ) {
				state.navigating = false;

				return;
			}

			var renderId = ++state.renderId;
			var api = state.api;

			state.pages.forEach( function ( page, position ) {
				if ( position === state.page || position >= count ) {
					return;
				}

				Promise.resolve( api.getPreviewImageInfo( page.previewIndex, page.pageIndex ) ).then( function ( info ) {
					if ( renderId === state.renderId && info && info.url ) {
						images.paint( position, String( info.url ) );
					}
				} ).catch( function ( error ) {
					log( 'A page preview could not be fetched.', position, error );
				} );
			} );
		}

		function onRender( url ) {
			// Typed as `string | []`; in practice one URL (P2).
			url = Array.isArray( url ) ? url[ 0 ] : url;

			if ( ! url ) {
				return;
			}

			retireOverlay();

			if ( ! state.api ) {
				state.early = String( url );
			}

			render( String( url ) );
			readFields( state.api, state.fields ).then( function ( changed ) {
				if ( changed ) {
					schedulePrice();
				}
			} );
		}

		/**
		 * Gallery navigation (feature `thumbnailNavigation`): the shopper chose another image,
		 * so SlimUi shows and edits the page that image stands for. Found by the image's tag,
		 * never by the slider's position.
		 */
		function onSlideChanged( position ) {
			if ( ! follow || ! state.api || state.pages.length < 2 || position >= state.pages.length || position === state.page ) {
				return;
			}

			if ( 'function' !== typeof state.api.setPreview ) {
				log( 'This SlimUi build has no setPreview(); gallery navigation is off.' );

				return;
			}

			var page = state.pages[ position ];

			state.page = position;
			state.navigating = true;
			log( 'The shopper chose image', position, '; SlimUi shows page', page );

			try {
				state.api.setPreview( page.previewIndex, page.pageIndex );
			} catch ( error ) {
				state.navigating = false;
				log( 'setPreview() failed.', error );
			}
		}

		/* ------------------------------------------------------------- basket */

		function validationText( error ) {
			if ( ! Array.isArray( error ) ) {
				return '';
			}

			return error.map( function ( entry ) {
				return entry && entry.errorMessage ? String( entry.errorMessage ) : '';
			} ).filter( Boolean ).join( ' ' );
		}

		function addToBasket() {
			if ( ! state.api || state.adding ) {
				return;
			}

			status( '' );

			var variation = currentVariation();

			if ( variations.length && ! variation ) {
				status( strings.chooseFirst );

				return;
			}

			if ( variation && ! ( variation.is_purchasable && variation.is_in_stock ) ) {
				status( strings.unavailable );

				return;
			}

			state.adding = true;
			button.disabled = true;

			// The fields as they are now, including those SlimUi never reported.
			readFields( state.api, state.fields )
				.then( function () {
					return state.api.createSaveToken();
				} )
				.then( function ( saved ) {
					log( 'SlimUi saved the design.', saved.saveToken );

					return cart.stage( parseInt( container.dataset.printessProduct, 10 ), {
						variation_id: variation ? variation.variation_id : 0,
						save_token: saved.saveToken,
						thumbnail_url: saved.thumbnailUrl || '',
						page_count: 0,
						form_fields: state.fields,
						slim_ui: true,
					} );
				} )
				.then( function ( ref ) {
					return cart.add( { container: container, form: form }, ref );
				} )
				.catch( function ( error ) {
					// Validation: what is missing, in SlimUi's words. Never swallowed.
					var text = validationText( error );

					log( 'Adding the design failed.', error );
					status( text || ( error && error.message ) || strings.addFailed );
				} )
				.then( function () {
					state.adding = false;
					button.disabled = false;
				} );
		}

		if ( button ) {
			button.addEventListener( 'click', addToBasket );
		}

		/* -------------------------------------------------------------- load */

		if ( ! config.shopToken || ! slimConfig.loaderUrl || ! mount ) {
			status( strings.notReady );

			return;
		}

		var templateName = settings.templateName || ( settings.variations || {} )[ cart.variationId( form ) ] || '';

		if ( ! templateName ) {
			log( 'No template for this product; SlimUi not loaded.' );

			return;
		}

		settleStartingVariation();

		Promise.all( [
			import( /* webpackIgnore: true */ slimConfig.loaderUrl ),
			cart.customerValues( settings ),
		] ).then( function ( results ) {
			var params = {
				previewContainer: preview,
				previewImage: preview.querySelector( '[data-printess-slim-preview-image]' ),
				loader: preview.querySelector( '[data-printess-slim-loader]' ),
				uiContainer: mount.querySelector( '[data-printess-slim-ui]' ),
				templateName: templateName,
				shopToken: config.shopToken,
				published: true,
				formFields: core.presetFields( settings, cart.attributes( form ), results[ 1 ] ),
				formFieldChangedCallback: onFieldChanged,
				renderPreviewImageCallback: onRender,
				progressStateChangedCallback: function ( show ) {
					if ( images ) {
						images.busy( !! show );
					}
				},
			};

			// The product's own editor theme over the shop's (W129).
			if ( settings.editorTheme || config.theme ) {
				params.theme = settings.editorTheme || config.theme;
			}

			// SlimUi calls it `lang`, the full editor `translationKey`.
			if ( config.language ) {
				params.lang = config.language;
			}

			// Only for a template, never for a save token (P3): `merge1` changes how SlimUi loads.
			if ( slim.mergeTemplate && ! core.isSaveToken( templateName ) ) {
				params.merge1 = slim.mergeTemplate;
			}

			if ( pageButtons ) {
				params.pageNavigation = pageButtons;
			}

			log( 'Loading SlimUi.', core.describeParams( params ) );

			return results[ 0 ].createSlimUi( params );
		} ).then( function ( api ) {
			state.api = api;
			state.pages = pagesOf( api.previews );
			retireOverlay();
			log( 'SlimUi ready.', state.pages.length, 'page(s).' );

			// SlimUi reports changes, not where it starts: its starting values are read once.
			return readFields( api, state.fields );
		} ).then( function () {
			mirror();
			updatePrice();

			if ( button ) {
				button.disabled = false;
			}

			// A render that arrived before `previews` was readable is done again with all pages.
			if ( state.early && state.pages.length > 1 ) {
				render( state.early );
			}
		} ).catch( function ( error ) {
			log( 'SlimUi failed to load.', error );
			retireOverlay();

			if ( images ) {
				images.busy( false );
			}

			status( strings.slimFailed );
		} );
	}

	function startAll() {
		var containers = document.querySelectorAll( '.printess-design--slim' );

		// One SlimUi per page: the product's own. Others (a quick view behind it) are left alone.
		if ( containers.length > 1 ) {
			log( 'More than one SlimUi product on the page; only the first is loaded.' );
		}

		if ( containers.length ) {
			start( containers[ 0 ] );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', startAll );
	} else {
		startAll();
	}
}() );
