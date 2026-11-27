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
 * What every page that opens the editor shares: the product page and the cart line edit page.
 *
 * Kept to pure functions of their arguments — no page state, no form, no DOM — so both pages
 * run the same code for the parts that must agree: how a price is written, which variation a
 * set of options stands for, how an editor field is matched to a product option, how the
 * editor is told a price, and which load parameters every editor gets.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	/** Logs `[Printess] …` lines when the shop's debug setting is on. */
	function logger( config ) {
		return function () {
			if ( ! config.debug || ! window.console ) {
				return;
			}

			var args = Array.prototype.slice.call( arguments );
			args.unshift( '[Printess]' );
			window.console.log.apply( window.console, args );
		};
	}

	/**
	 * Writes an amount the way this shop writes one.
	 *
	 * The editor's price display takes a finished string, so the formatting has to happen here;
	 * the shop's symbol, position, separators and decimals come from the page configuration so
	 * that the editor and the product page cannot disagree about how a price looks (P59).
	 */
	function formatAmount( amount, currency ) {
		currency = currency || {};

		var value = Number( amount );

		if ( ! window.isFinite( value ) ) {
			return '';
		}

		var decimals = 'number' === typeof currency.decimals ? currency.decimals : 2;

		/*
		 * Rounded by shifting the exponent, not by `toFixed` alone. `toFixed` rounds the binary
		 * value, so 1.005 becomes "1.00" where PHP's `number_format()` — and so the product
		 * page — says "1.01". A price with tax added lands on such values more often than one
		 * would think.
		 */
		var rounded = Number( Math.round( Number( Math.abs( value ) + 'e' + decimals ) ) + 'e-' + decimals );

		if ( ! window.isFinite( rounded ) ) {
			rounded = Math.abs( value );
		}

		var parts = rounded.toFixed( decimals ).split( '.' );
		var fraction = parts[ 1 ] || '';

		if ( currency.trimZeros && /^0*$/.test( fraction ) ) {
			fraction = '';
		}

		var number = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, currency.thousand || '' ) +
			( fraction ? ( currency.decimal || '.' ) + fraction : '' );

		/*
		 * Replaced through functions rather than strings: in a replacement string `$&`, `$'`
		 * and the like are patterns, and the symbol is shop data that a filter can make
		 * anything. A function's return value is always taken literally.
		 */
		var written = ( currency.format || '%1$s%2$s' )
			.replace( '%1$s', function () {
				return currency.symbol || '';
			} )
			.replace( '%2$s', function () {
				return number;
			} );

		return ( value < 0 ? '-' : '' ) + written;
	}

	/**
	 * Picks the variation a set of options stands for, the way WooCommerce does.
	 *
	 * An empty value on a variation means "any" for that attribute. Every attribute the
	 * variation names must be chosen.
	 */
	function resolveVariation( variations, chosen ) {
		return ( variations || [] ).find( function ( variation ) {
			var wanted = variation.attributes || {};

			return Object.keys( wanted ).every( function ( name ) {
				return !! chosen[ name ] && ( '' === wanted[ name ] || wanted[ name ] === chosen[ name ] );
			} );
		} ) || null;
	}

	/**
	 * The editor's price-relevant form fields, as a list of field descriptions.
	 *
	 * The typings say `{value, tag}`; the running editor also sends `label` and `uiLabel`
	 * (P2). A bare string per field is accepted too, and so is the whole thing as JSON (P8).
	 */
	function editorFields( raw ) {
		if ( 'string' === typeof raw ) {
			try {
				raw = JSON.parse( raw );
			} catch ( error ) {
				raw = null;
			}
		}

		if ( ! raw || 'object' !== typeof raw ) {
			return [];
		}

		return Object.keys( raw ).map( function ( name ) {
			var entry = raw[ name ];

			if ( ! entry || 'object' !== typeof entry ) {
				return { name: name, value: null === entry || undefined === entry ? '' : String( entry ) };
			}

			return { name: name, uiLabel: entry.uiLabel || '', value: String( entry.value || '' ), label: entry.label || '' };
		} );
	}

	/** Turns the editor's `{name: {value, tag}}` into the flat map the contract stores. */
	function flattenFormFields( raw ) {
		var flat = {};

		editorFields( raw ).forEach( function ( field ) {
			flat[ field.name ] = field.value;
		} );

		return flat;
	}

	/**
	 * Finds the product option an editor form field stands for, if it stands for one.
	 *
	 * Both editor callbacks describe a field the same way: its name, its label in the editor
	 * (`uiLabel`, "Size" for a field named `DOCUMENT_SIZE`), its value and, for a list, the
	 * entry's label ("75cm x 300cm" for the value `75x300`). The option map holds the product's
	 * names, which may match either.
	 *
	 * Only form fields marked "Price Relevant" are reported by the editor at all, so a
	 * template's option fields have to be marked that way; the product screen says so. A
	 * field that matches no option is the normal case — a headline, a photo — and is ignored.
	 */
	function optionFor( map, field, log ) {
		var named = function ( candidate ) {
			return candidate.name === field.name || ( !! field.uiLabel && candidate.name === field.uiLabel );
		};
		var entry = ( map || [] ).find( function ( candidate ) {
			return named( candidate ) && ( candidate.value === field.value || ( !! field.label && candidate.value === field.label ) );
		} );

		if ( entry ) {
			return entry;
		}

		/*
		 * A field that *is* one of the product's options, with a value the product does not
		 * have, is almost always a spelling difference — "Grey green" in the template, "Gray
		 * green" in the shop — and the back office cannot see it for colour fields, whose
		 * colours the API does not list. Said in the debug log, where a merchant testing the
		 * product will look.
		 */
		var group = ( map || [] ).find( named );

		if ( group && log ) {
			log( 'The editor chose "' + ( field.label || field.value ) + '" for "' + group.name + '", which is not one of the product\'s values for it, so the product keeps its variation. Values have to match exactly.' );
		}

		return null;
	}

	/**
	 * Lays the options the editor reports over a selection record, `{groupId: optionId}`.
	 *
	 * Written synchronously (P11). Returns the entries that differ from `shown`, so a caller
	 * can tell whether anything has to switch.
	 */
	function takeOptions( selection, map, fields, shown, log ) {
		var changed = [];

		fields.forEach( function ( field ) {
			var entry = optionFor( map, field, log );

			if ( ! entry ) {
				return;
			}

			selection[ entry.groupId ] = entry.optionId;

			if ( ( shown || {} )[ entry.groupId ] !== entry.optionId ) {
				changed.push( entry );
			}
		} );

		return changed;
	}

	/**
	 * What the editor should show: the given variation's price, or the product's own.
	 */
	function priceDisplay( own, variation, currency, quantity ) {
		own = own || {};

		var display = variation ? variation.display_price : own.display;
		var regular = variation ? variation.display_regular_price : own.regular;

		// "Record count is quantity": the price for every record, as the cart will charge it.
		if ( quantity > 1 ) {
			display = '' === display || null == display ? display : Number( display ) * quantity;
			regular = '' === regular || null == regular ? regular : Number( regular ) * quantity;
		}

		var price = formatAmount( display, currency );

		if ( '' === price ) {
			return null;
		}

		var info = { price: price };

		// On sale: the editor crosses the old price out itself.
		if ( Number( regular ) > Number( display ) ) {
			info.oldPrice = formatAmount( regular, currency );
		}

		if ( own.suffix ) {
			info.legalNotice = own.suffix;
		}

		// "Product name in the editor" (W137): sent only when on, so the editor keeps the template's title otherwise.
		if ( own.name ) {
			info.productName = own.name;
		}

		return info;
	}

	/**
	 * The number of records in the design's data table, from a price callback; 0 when there is
	 * none. With "record count is quantity" it is the cart quantity (Record_Quantity on the
	 * server) and multiplies the price shown in the editor, as in version 1.
	 */
	function recordCount( priceInfo ) {
		var count = parseInt( ( priceInfo && priceInfo.pureRecordsCount ) || 0, 10 ) || 0;

		return count > 0 ? count : 0;
	}

	var CIRCULATION_COLUMN = 'circulation';
	var MAX_PRINTS = 99999;

	/**
	 * How often one table row is printed, as the server counts it (Circulation::row_prints()):
	 * a number that many times (0 or less: not at all), anything else once.
	 */
	function rowPrints( value ) {
		var number = 'number' === typeof value ? value : ( 'string' === typeof value && /^\s*[+-]?(\d+\.?\d*|\.\d+)\s*$/.test( value ) ? Number( value ) : NaN );

		return isFinite( number ) ? Math.max( 0, Math.floor( number ) ) : 1;
	}

	/** The prints of a table's rows, given as an array or as the editor's JSON (W139). */
	function countPrints( rows, column ) {
		if ( 'string' === typeof rows ) {
			try {
				rows = rows.trim() ? JSON.parse( rows ) : [];
			} catch ( error ) {
				return 0;
			}
		}

		if ( ! Array.isArray( rows ) ) {
			return 0;
		}

		var total = 0;

		for ( var i = 0; i < rows.length; i++ ) {
			if ( rows[ i ] && 'object' === typeof rows[ i ] && ! Array.isArray( rows[ i ] ) ) {
				total += rowPrints( rows[ i ][ column ] );
			}
		}

		return Math.min( MAX_PRINTS, total );
	}

	/**
	 * Circulation (W139): the design's prints, for the price shown in the editor; 0 for a product
	 * without circulation. Read live from the table form field (`getFormFieldValue`, P2:
	 * feature-detected), column `circulation`; without it, the editor's own count. The cart
	 * counts again on the server, from the saved design.
	 */
	function circulationCount( editor, circulation, priceInfo ) {
		if ( ! circulation || ! circulation.field ) {
			return 0;
		}

		var api = editor && editor.api;

		if ( api && 'function' === typeof api.getFormFieldValue ) {
			try {
				var rows = api.getFormFieldValue( circulation.field );

				if ( undefined !== rows ) {
					return countPrints( rows, CIRCULATION_COLUMN );
				}
			} catch ( error ) {
				// Falls through to the editor's own count.
			}
		}

		if ( priceInfo && priceInfo.hasCirculationColumn ) {
			return Math.min( MAX_PRINTS, Math.max( 0, parseInt( priceInfo.printedRecordsCount || 0, 10 ) || 0 ) );
		}

		return 0;
	}

	/**
	 * What the price shown in the editor is multiplied by: the records with "record count is
	 * quantity", the prints with circulation, else nothing (0).
	 */
	function priceQuantity( settings, editor, priceInfo ) {
		settings = settings || {};

		if ( settings.circulation ) {
			return circulationCount( editor, settings.circulation, priceInfo );
		}

		return settings.recordQuantity ? recordCount( priceInfo ) : 0;
	}

	/**
	 * Hands the editor its price, in answer to its price callback — and only then (P60).
	 *
	 * `refreshPriceDisplay` is feature-detected rather than assumed (P2), and every failure is
	 * swallowed into the log: a price that cannot be shown must never stop someone designing.
	 */
	function showPrice( editor, info, log, source, options ) {
		if ( ! info || ! editor || ! editor.ui || 'function' !== typeof editor.ui.refreshPriceDisplay ) {
			return false;
		}

		options = options || {};

		// The shop's own legal notice replaces WooCommerce's tax note, in the editor only (W137).
		if ( options.legalNotice ) {
			info = Object.assign( {}, info, { legalNotice: options.legalNotice } );
		}

		try {
			/*
			 * "Price in the editor" off (W137): the editor's own panel setting hides the price
			 * block. The callback is still answered, or the editor keeps showing the price as
			 * updating (P60); version 1 never answered it instead.
			 */
			if ( false === options.show && 'function' === typeof editor.ui.writeSetting ) {
				editor.ui.writeSetting( 'pricing', 'hide' );
			}

			editor.ui.refreshPriceDisplay( info );
			log( 'Price shown in the editor.', info.price, 'from', source );

			return true;
		} catch ( error ) {
			log( 'Could not show the price in the editor.', error );

			return false;
		}
	}

	/**
	 * The load parameters every editor gets, whatever it opens.
	 *
	 * Every optional parameter is **omitted rather than sent empty**. An empty theme or
	 * translation key is not the same as no theme: the editor looks for one by that name and
	 * finds nothing.
	 *
	 * `theme` is the product's own editor theme (W129); without one, the shop's applies.
	 */
	function baseLoadParams( config, templateName, theme ) {
		var params = {
			token: config.shopToken,
			templateName: templateName,
			templateVersion: 'published',
			usePublishedVersion: true,
		};

		if ( theme || config.theme ) {
			params.theme = theme || config.theme;
		}

		if ( config.language ) {
			params.translationKey = config.language;
		}

		var thumbnail = config.thumbnail || {};

		if ( thumbnail.width > 0 ) {
			params.basketThumbnailMaxWidth = thumbnail.width + 'px';
		}

		if ( thumbnail.height > 0 ) {
			params.basketThumbnailMaxHeight = thumbnail.height + 'px';
		}

		return params;
	}

	/**
	 * The page count an option value stands for: its first whole number ("36 pages" → 36), or 0.
	 */
	function pagesOf( entry ) {
		var match = /(\d+)/.exec( String( ( entry && ( entry.value || entry.optionId ) ) || '' ) );

		return match ? parseInt( match[ 1 ], 10 ) : 0;
	}

	/**
	 * Step 07: the inside pages the chosen page count option opens the book with, or 0.
	 */
	function pagesForOption( map, groupId, optionId ) {
		var entry = ( map || [] ).find( function ( candidate ) {
			return candidate.groupId === groupId && candidate.optionId === optionId;
		} );

		return pagesOf( entry );
	}

	/**
	 * Step 07: the page count the editor reports, as the option field it stands for.
	 *
	 * Returned in the shape of an editor form field, so the option is recorded and the product
	 * switched by the same code as any other option. Null when no value of the option has that
	 * many pages: the product keeps its variation, as for any combination it does not sell.
	 */
	function pageCountField( map, groupId, pageCount ) {
		var pages = parseInt( pageCount, 10 ) || 0;

		if ( ! groupId || pages <= 0 ) {
			return null;
		}

		var entry = ( map || [] ).find( function ( candidate ) {
			return candidate.groupId === groupId && pagesOf( candidate ) === pages;
		} );

		return entry ? { name: entry.name, value: entry.value, label: entry.value, uiLabel: entry.name } : null;
	}

	/** Price previews already asked for on this page, by what they were asked for. */
	var previews = {};
	var previewCount = 0;

	/**
	 * Asks the server what one unit of this design costs (step 08), for display only.
	 *
	 * The cart computes its own price with the same calculator; this only shows it in advance.
	 * The answer has the shape of a WooCommerce variation's prices, so `priceDisplay()` takes it
	 * as it takes a variation. The same question is asked once per page: a callback that
	 * changes nothing price-relevant reuses the last answer. A failed answer is forgotten, so
	 * the next callback asks again.
	 */
	function pricePreview( config, productId, variationId, priceInfo ) {
		var fields = flattenFormFields( priceInfo && priceInfo.priceRelevantFormFields );
		var pageCount = Math.max( 0, parseInt( ( priceInfo && priceInfo.pageCount ) || 0, 10 ) || 0 );
		var key = [ productId, variationId || 0, pageCount, JSON.stringify( fields ) ].join( '|' );

		if ( previews[ key ] ) {
			return previews[ key ];
		}

		// A bound, not a cache policy: a long session of typing must not grow without limit.
		if ( ++previewCount > 100 ) {
			previews = {};
			previewCount = 1;
		}

		var url = new URL( String( config.restBase || '' ) + '/price', window.location.href );

		url.searchParams.set( 'product', String( productId ) );
		url.searchParams.set( 'variation', String( variationId || 0 ) );
		url.searchParams.set( 'pageCount', String( pageCount ) );
		url.searchParams.set( 'formFields', JSON.stringify( fields ) );

		previews[ key ] = window.fetch( url.toString(), { credentials: 'same-origin', cache: 'no-store' } )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'Price preview answered ' + response.status );
				}

				return response.json();
			} )
			.then( function ( data ) {
				var breakdown = data.breakdown || {};

				return {
					variation_id: data.productId,
					display_price: data.display,
					display_regular_price: data.regular,
					surcharge: data.surcharge,

					// For the debug log: why the price is what it is.
					explanation: 'the price preview (' + pageCount + ' pages, ' + ( breakdown.billablePageCount || 0 ) + ' charged; surcharge ' + ( data.surcharge || 0 ) + ')',
				};
			} )
			.catch( function ( error ) {
				delete previews[ key ];
				throw error;
			} );

		return previews[ key ];
	}

	/**
	 * Whether the editor is about to load a saved design rather than a template.
	 *
	 * Merge templates must never go with a save token (pitfall P3): the merge overwrites
	 * exactly what the shopper personalized, and the design already holds the merged content.
	 */
	function isSaveToken( templateName ) {
		return 0 === String( templateName || '' ).trim().indexOf( 'st:' );
	}

	/**
	 * The load parameters without the callbacks, for the debug log.
	 */
	function describeParams( params ) {
		var plain = {};

		Object.keys( params ).forEach( function ( key ) {
			if ( 'function' !== typeof params[ key ] ) {
				plain[ key ] = params[ key ];
			}
		} );

		return plain;
	}

	/* ------------------------------------------------------- saved designs */

	/** The shopper's saving identity, asked once per page. */
	var shopUserAnswer = null;

	/**
	 * Step 13: who the shopper is to Printess's saved designs.
	 *
	 * From an uncached endpoint, never from the page, which may come from a full-page cache
	 * (P30). Anything but a clear answer counts as logged out, and never stops the editor.
	 */
	function shopUser( config ) {
		var saving = config.saving || null;

		if ( ! saving || ! saving.userUrl ) {
			return Promise.resolve( { loggedIn: false } );
		}

		if ( ! shopUserAnswer ) {
			var answer = window.fetch( saving.userUrl, { credentials: 'same-origin', cache: 'no-store' } )
				.then( function ( response ) {
					return response.ok ? response.json() : {};
				} )
				.then( function ( payload ) {
					var data = ( payload && payload.success && payload.data ) || {};

					return data.loggedIn && data.shopUserId ? data : { loggedIn: false };
				} );

			var patience = new Promise( function ( resolve ) {
				window.setTimeout( function () {
					resolve( { loggedIn: false, timedOut: true } );
				}, 5000 );
			} );

			shopUserAnswer = Promise.race( [ answer, patience ] ).catch( function () {
				shopUserAnswer = null;

				return { loggedIn: false };
			} );
		}

		return shopUserAnswer;
	}

	/**
	 * Step 13: the `IShopData` a design is saved with.
	 *
	 * `data` is the shop's own recipe for a cart line: the parent product, the variation, the
	 * product form's options with the editor's laid over them, and the page count and fields
	 * the price depends on. So a design saved without touching anything still records its
	 * variation.
	 */
	function shopData( shopId, shopUserId, product, data ) {
		return {
			shopId: String( shopId || '' ),
			shopUserId: String( shopUserId || '' ),
			product: Object.assign( {}, product || {}, { id: String( ( product || {} ).id || data.parentProductId || '' ) } ),
			data: data,
		};
	}

	/** The product form options a saved design recorded: only `attribute_*` entries. */
	function savedOptions( data ) {
		var options = {};
		var raw = ( data && data.options ) || {};

		Object.keys( raw ).forEach( function ( name ) {
			if ( 0 === name.indexOf( 'attribute_' ) && null !== raw[ name ] && 'object' !== typeof raw[ name ] ) {
				options[ name ] = String( raw[ name ] );
			}
		} );

		return options;
	}

	/** A price report rebuilt from a saved design, for the price and the cart line (step 08). */
	function savedPriceInfo( data ) {
		return {
			pageCount: parseInt( ( data && data.pageCount ) || 0, 10 ) || 0,
			priceRelevantFormFields: ( data && data.priceRelevantFormFields ) || {},
		};
	}

	/* -------------------------------------------------------- tracking events */

	/**
	 * The numeric price `priceDisplay()` shows, or null: for version 1's tracking events (W130).
	 */
	function priceAmount( own, variation, quantity ) {
		var display = variation ? variation.display_price : ( own || {} ).display;

		if ( '' === display || null == display || ! isFinite( Number( display ) ) ) {
			return null;
		}

		return quantity > 1 ? Number( display ) * quantity : Number( display );
	}

	/**
	 * Version 1's `variant` text: "Label: value | Label: value" from what the product form
	 * posts, without WooCommerce's and this plugin's own fields. `entries` is the form or a
	 * plain object of name => value (a design page has no form); `labels` names the attribute
	 * fields (`attribute_<key>` => label).
	 */
	function trackedVariant( entries, labels ) {
		var skip = { 'add-to-cart': true, product_id: true, quantity: true, variation_id: true };
		var values = {};

		if ( entries && 'function' === typeof entries.querySelector ) {
			try {
				new window.FormData( entries ).forEach( function ( value, name ) {
					if ( 'string' === typeof value ) {
						values[ name ] = value;
					}
				} );
			} catch ( error ) {
				values = {};
			}
		} else if ( entries ) {
			values = entries;
		}

		return Object.keys( values ).filter( function ( name ) {
			return ! skip[ name ] && '_' !== name.charAt( 0 ) && 0 !== name.indexOf( 'printess' );
		} ).map( function ( name ) {
			var label = labels && labels[ name ] ? labels[ name ] : name.replace( /^attribute_/, '' );

			return label + ': ' + values[ name ];
		} ).join( ' | ' );
	}

	/**
	 * Version 1's tracking events (W130), when the shop has them on (`config.tracking`).
	 *
	 * Pushed to Google Tag Manager's `dataLayer` as `{ event, ecommerce: { items: [ item ] } }`
	 * when the page has one, otherwise dispatched on `window` as `printess:<event>` with the item
	 * as `detail` — one or the other, as in version 1. The item keeps version 1's names:
	 * `item_id` (the product), `item_name`, `variant`, `designId` (the template or save token
	 * the editor opened), `price` (as shown in the editor), `quantity`, `currency` (the shop's
	 * currency symbol). Never in the shopper's way: a failing listener is logged, not thrown.
	 *
	 * `item`: `productId`, `product` (the configuration's `tracking`: name and labels),
	 * `entries` (form or object), `designId`, `price`, `quantity`.
	 */
	function track( config, event, item, log ) {
		if ( ! config || ! config.tracking || ! item ) {
			return;
		}

		try {
			var product = item.product || {};
			var params = {
				item_id: item.productId,
				item_name: product.name || '',
				variant: trackedVariant( item.entries, product.labels ),
				designId: item.designId || '',
				price: Number( item.price ) || 0,
				quantity: item.quantity > 0 ? item.quantity : 1,
				currency: ( config.currency || {} ).symbol || '',
			};
			var layer = window.dataLayer;

			if ( layer && 'function' === typeof layer.push ) {
				layer.push( { event: event, ecommerce: { items: [ params ] } } );
			} else {
				window.dispatchEvent( new window.CustomEvent( 'printess:' + event, { detail: params } ) );
			}

			if ( log ) {
				log( 'Tracking event:', event, params );
			}
		} catch ( error ) {
			if ( log ) {
				log( 'A tracking event failed.', event, error );
			}
		}
	}

	/**
	 * Step 13: the editor's save and load callbacks.
	 *
	 * The editor shows its Save and Load buttons only when every one of these is present. Two
	 * names differ from the typings (P1, P2): the login callback works as `shopLoginCallback`
	 * (the typings say `getShopLoginCallback`, so both are passed), and `getShopSavedDataCallback`
	 * fires on **save**, while the load event is `shopDataLoadedCallback`.
	 *
	 * `hooks`: `user` ({loggedIn, shopUserId, display}), `shopId`, and functions `product()`,
	 * `data()`, `displayName()`, `onLoaded( savedData )`, `onLogin( type, token, thumbnail, name )`,
	 * and optionally `onSaved()` (a tracking event, W130).
	 */
	function savingParams( hooks, log ) {
		var user = hooks.user || {};
		var params = {
			isShopUserLoggedInCallback: function () {
				return Promise.resolve( !! user.loggedIn );
			},
			getShopProjectDisplayNameCallback: function () {
				return Promise.resolve( String( hooks.displayName() || '' ) );
			},
			getShopDataCallback: function () {
				return Promise.resolve( shopData( hooks.shopId, user.shopUserId, hooks.product(), hooks.data() ) );
			},
			getShopSavedDataCallback: function ( saved ) {
				log( 'The shopper saved the design to their account.', saved );

				if ( 'function' === typeof hooks.onSaved ) {
					hooks.onSaved( saved );
				}
			},
			shopDataLoadedCallback: function ( saved ) {
				log( 'The shopper loaded a saved design.', saved );
				hooks.onLoaded( saved || {} );
			},
		};

		var login = function ( type, saveToken, thumbnailUrl, displayName ) {
			log( 'The shopper wants to save but is not logged in.', type );
			hooks.onLogin( type, saveToken, thumbnailUrl, displayName );
		};

		params.shopLoginCallback = login;
		params.getShopLoginCallback = login;

		if ( user.loggedIn && user.shopUserId ) {
			params.shopUserId = user.shopUserId;

			if ( user.display ) {
				params.shopUserDisplay = user.display;
			}
		}

		return params;
	}

	/* -------------------------------------------------- product page and cart */

	/**
	 * The product page's side of a design: its form, its options, and the ways into the cart.
	 *
	 * Shared by the full editor's product page and SlimUi's (step 14), so both put a design into
	 * the cart the same way. Everything reads the DOM it is handed and nothing is cached, because
	 * a variation switch, a quick view or a theme's AJAX can replace the nodes at any time (P12).
	 */
	function cart( config, log ) {
		var strings = config.strings || {};

		/** The shopper's own preset values: fetched once, only if a product asks for them. */
		var customerAnswer = null;

		/**
		 * Finds the add-to-cart form for a product block.
		 *
		 * Tried in the order the server configured, most specific first.
		 */
		function findForm( root ) {
			var selectors = config.selectors || [];

			for ( var i = 0; i < selectors.length; i++ ) {
				var found = root.closest( selectors[ i ] );

				if ( found ) {
					return found;
				}

				found = document.querySelector( selectors[ i ] );

				if ( found && found.contains( root ) ) {
					return found;
				}
			}

			return null;
		}

		function refInput( container ) {
			return container.querySelector( '[data-printess-ref]' );
		}

		/**
		 * Reads the quantity the shopper asked for, from the shop's own field.
		 *
		 * The quantity is never ours to decide. When the theme has no quantity field — a single
		 * add-to-cart button, a bundle — one is the right answer.
		 */
		function quantity( form ) {
			var field = form && form.querySelector( 'input.qty, input[name="quantity"]' );
			var value = field ? parseInt( field.value, 10 ) : 1;

			return value > 0 ? value : 1;
		}

		/** Reads the chosen variation, when the theme's form tracks one. */
		function variationId( form ) {
			var field = form && form.querySelector( 'input[name="variation_id"]' );
			var value = field ? parseInt( field.value, 10 ) : 0;

			return value > 0 ? value : 0;
		}

		/** Collects the variation attributes a variable product needs to be added. */
		function attributes( form ) {
			var chosen = {};

			if ( ! form ) {
				return chosen;
			}

			form.querySelectorAll( '[name^="attribute_"]' ).forEach( function ( field ) {
				if ( 'radio' === field.type && ! field.checked ) {
					return;
				}

				if ( field.value ) {
					chosen[ field.name ] = field.value;
				}
			} );

			return chosen;
		}

		/**
		 * Writes options into the form's attribute fields, without firing any event.
		 *
		 * Matched by `name` rather than through a CSS selector, because WooCommerce input names
		 * carry whatever the attribute was called, and escaping that correctly is not worth it.
		 * Returns the last field that changed, for a caller that does want to announce it, and
		 * the options the form has no field or value for.
		 */
		function applySelection( form, wanted ) {
			var last = null;
			var missing = [];
			var fields = Array.prototype.slice.call( form.querySelectorAll( '[name^="attribute_"]' ) );

			Object.keys( wanted ).forEach( function ( groupId ) {
				var optionId = wanted[ groupId ];
				var matching = fields.filter( function ( field ) {
					return field.name === groupId;
				} );

				if ( ! matching.length ) {
					missing.push( groupId );

					return;
				}

				matching.forEach( function ( field ) {
					if ( 'radio' === field.type || 'checkbox' === field.type ) {
						if ( field.value === optionId && ! field.checked ) {
							field.checked = true;
							last = field;
						}

						return;
					}

					if ( field.value === optionId ) {
						return;
					}

					field.value = optionId;

					// A select only takes a value it has an option for.
					if ( field.value !== optionId ) {
						missing.push( groupId );

						return;
					}

					last = field;
				} );
			} );

			return { field: last, missing: missing };
		}

		function request( path, body ) {
			return window.fetch( config.restBase + path, {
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
						throw new Error( ( payload && payload.message ) || strings.addFailed );
					}

					return payload;
				} );
			} );
		}

		/**
		 * Posts a finished design and returns the reference it is carried under.
		 *
		 * `design`: `variation_id`, `save_token`, `thumbnail_url`, `page_count`, `form_fields`
		 * (flat) and `slim_ui`.
		 */
		function stage( productId, design ) {
			return request( '/design', Object.assign( { product_id: productId }, design ) ).then( function ( payload ) {
				return payload.ref;
			} );
		}

		/**
		 * Decides how a design reaches the cart.
		 *
		 * The theme's own form is preferred wherever one exists, because a real post is what
		 * every other add-to-cart extension needs in order to see its own fields. The others are
		 * for the cases where no usable form is in the page at all — the block with its
		 * compatibility layer switched off, a page builder, a quick-view modal.
		 */
		function chooseTransport( context ) {
			var forced = config.transport || 'auto';

			if ( 'auto' !== forced ) {
				return forced;
			}

			if ( context.form && refInput( context.container ) ) {
				return 'form';
			}

			return window.wc && window.wc.blocksCheckout && window.wc.blocksCheckout.extensionCartUpdate
				? 'store-api'
				: 'direct';
		}

		function addViaForm( context, ref ) {
			var input = refInput( context.container );

			if ( ! input || ! context.form ) {
				return Promise.reject( new Error( strings.addFailed ) );
			}

			input.value = ref;
			log( 'Submitting the theme form with the design reference.', ref );

			/*
			 * `requestSubmit` runs the form's own validation and fires `submit`, so the theme's
			 * and other extensions' handlers all still get their turn. `submit()` would skip
			 * them. Older browsers without it fall back to clicking the real button, which is
			 * why that button is hidden rather than removed.
			 *
			 * The shop's button is passed as the submitter. On a simple product it is the only
			 * thing that names the product (`name="add-to-cart" value="<id>"`), and a submit
			 * without a submitter leaves it out: the page reloads and nothing is added, without
			 * a notice. A variable product carries a hidden `add-to-cart` input instead, which is
			 * why this only ever shows on simple products.
			 */
			var button = context.form.querySelector( '[type="submit"][name="add-to-cart"]' ) ||
				context.form.querySelector( '[type="submit"]' );

			var canRequest = 'function' === typeof context.form.requestSubmit;

			if ( canRequest && button ) {
				context.form.requestSubmit( button );
			} else if ( canRequest ) {
				context.form.requestSubmit();
			} else if ( button ) {
				button.click();
			} else {
				context.form.submit();
			}

			return Promise.resolve();
		}

		function addViaStoreApi( context, ref ) {
			log( 'Adding through the Store API.', ref );

			return window.wc.blocksCheckout.extensionCartUpdate( {
				namespace: 'printess-editor-v2',
				data: {
					action: 'add',
					ref: ref,
					quantity: quantity( context.form ),
					attributes: attributes( context.form ),
				},
			} );
		}

		function addViaDirect( context, ref ) {
			log( 'Adding through the plugin endpoint.', ref );

			return request( '/cart/add', {
				ref: ref,
				quantity: quantity( context.form ),
				attributes: attributes( context.form ),
			} ).then( function () {
				/*
				 * Themes refresh their cart widgets from WooCommerce's own fragment mechanism.
				 * Triggering it is far better than rebuilding the markup here, and it is what a
				 * normal AJAX add does.
				 */
				if ( window.jQuery ) {
					window.jQuery( document.body ).trigger( 'wc_fragment_refresh' );
					window.jQuery( document.body ).trigger( 'added_to_cart' );
				}
			} );
		}

		/** Puts a staged design into the cart; `context` has the `container` and its `form`. */
		function add( context, ref ) {
			var transport = chooseTransport( context );

			log( 'Transport:', transport );

			if ( 'form' === transport ) {
				return addViaForm( context, ref );
			}

			if ( 'store-api' === transport ) {
				return addViaStoreApi( context, ref );
			}

			return addViaDirect( context, ref );
		}

		/**
		 * Fetches the shopper's own values for the preset form fields that ask for them.
		 *
		 * From an uncached endpoint, never from the page: the page may be served from a
		 * full-page cache to somebody else (P30). A failure or a slow answer is not an error —
		 * the rows fall back to the values the merchant set for guests — and it must never be
		 * the reason the editor does not open.
		 */
		function customerValues( settings ) {
			if ( ! settings.hasCustomerFields || ! config.customer ) {
				return Promise.resolve( {} );
			}

			if ( ! customerAnswer ) {
				var answer = window.fetch( config.customer, { credentials: 'same-origin', cache: 'no-store' } )
					.then( function ( response ) {
						return response.ok ? response.json() : {};
					} )
					.then( function ( payload ) {
						return ( payload && payload.success && payload.data ) || {};
					} );

				var patience = new Promise( function ( resolve, reject ) {
					window.setTimeout( function () {
						reject( new Error( 'timeout' ) );
					}, 5000 );
				} );

				customerAnswer = Promise.race( [ answer, patience ] ).catch( function ( error ) {
					log( 'The shopper\'s own values could not be fetched; using the fallbacks.', error );

					// Not remembered, so the next click tries again.
					customerAnswer = null;

					return {};
				} );
			}

			return customerAnswer;
		}

		return {
			findForm: findForm,
			refInput: refInput,
			quantity: quantity,
			variationId: variationId,
			attributes: attributes,
			applySelection: applySelection,
			request: request,
			stage: stage,
			chooseTransport: chooseTransport,
			add: add,
			customerValues: customerValues,
		};
	}

	/**
	 * Builds the form fields a new design opens with (step 04).
	 *
	 * The chosen options come first, in the names the template knows — the shop's default
	 * language, whatever the page is shown in (P10). Preset rows follow and never override an
	 * option: the option decides what is bought. Nothing is sent empty unless the merchant set
	 * an empty value on purpose.
	 *
	 * `settings` is the product's page config, `chosen` its form's options by input name, and
	 * `customer` the shopper's own values, if any.
	 */
	function presetFields( settings, chosen, customer ) {
		var map = settings.optionMap || [];
		var reserved = settings.groupNames || [];
		var list = [];
		var seen = {};

		function add( name, value ) {
			if ( ! name || null === value || undefined === value || seen[ name ] ) {
				return;
			}

			seen[ name ] = true;
			list.push( { name: name, value: String( value ) } );
		}

		Object.keys( chosen || {} ).forEach( function ( groupId ) {
			var entry = map.find( function ( candidate ) {
				return candidate.groupId === groupId && candidate.optionId === chosen[ groupId ];
			} );

			if ( entry ) {
				add( entry.name, entry.value );
			}
		} );

		( settings.preselected || [] ).forEach( function ( row ) {
			if ( -1 !== reserved.indexOf( row.name ) ) {
				return;
			}

			var value = row.value;

			if ( row.variable && customer && customer[ row.variable ] ) {
				value = customer[ row.variable ];
			}

			add( row.name, value );
		} );

		// Step 07: the photobook theme, unless an option of the product is named like it.
		var book = settings.book || {};

		if ( book.theme && -1 === reserved.indexOf( 'PHOTOBOOK_THEME' ) ) {
			add( 'PHOTOBOOK_THEME', book.theme );
		}

		return list;
	}

	/**
	 * The file types a preset form field value is imported as an image for (W138): version 1's
	 * list, with `jpeg` and `heif`, which it missed.
	 */
	var IMAGE_TYPES = [ 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'heic', 'heif' ];

	/** The file name at the end of a URL, without query or fragment. */
	function fileNameOf( url ) {
		return String( url ).split( '#' )[ 0 ].split( '?' )[ 0 ].split( '/' ).pop() || '';
	}

	/**
	 * The form fields whose value is the address of an image: `http(s)://…/name.<image type>`.
	 * Version 1 only recognised names with exactly one dot; the last one counts here.
	 */
	function imageUrlFields( fields ) {
		return ( fields || [] ).filter( function ( field ) {
			var value = String( ( field && field.value ) || '' ).trim();
			var name = fileNameOf( value ).toLowerCase();
			var dot = name.lastIndexOf( '.' );

			return !! field.name && /^https?:\/\//i.test( value ) && dot > 0 && -1 !== IMAGE_TYPES.indexOf( name.slice( dot + 1 ) );
		} );
	}

	/**
	 * Puts one image into the editor and points its form field at it, as version 1 did: the
	 * browser downloads it and `api.uploadImage()` uploads it (still in the editor, though no
	 * longer in its typings), and the form field gets the image's name. An image the browser may
	 * not read (another site without CORS) goes through `api.importImageFromUrl()` instead, which
	 * Printess fetches itself. A failure leaves the field as it was and is only logged.
	 */
	function importImage( editor, field, log ) {
		var api = editor.api;
		var url = String( field.value ).trim();
		var download = 'function' === typeof api.uploadImage && 'function' === typeof window.fetch
			? window.fetch( url ).then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'HTTP ' + response.status );
				}

				return response.blob();
			} ).then( function ( blob ) {
				return api.uploadImage( new window.File( [ blob ], fileNameOf( url ) || 'image', { type: blob.type } ), null, false );
			} )
			: Promise.reject( new Error( 'The editor has no uploadImage().' ) );

		return download.catch( function ( error ) {
			if ( 'function' !== typeof api.importImageFromUrl ) {
				throw error;
			}

			log( 'The browser could not upload the image; Printess fetches it instead.', url, error );

			return api.importImageFromUrl( url, false );
		} ).then( function ( image ) {
			var value = image && ( image.name || image.id );

			if ( ! value ) {
				throw new Error( 'The editor returned no image.' );
			}

			return Promise.resolve( api.setFormFieldValue( field.name, value ) ).then( function () {
				log( 'Imported the image for form field "' + field.name + '".', url );
			} );
		} ).catch( function ( error ) {
			log( 'The image for form field "' + field.name + '" could not be imported; the field keeps its address.', url, error );
		} );
	}

	/**
	 * Version 1's image URL import for preset form fields (W138): every field whose value is an
	 * image address, one after the other. Resolves with the number of fields tried; never rejects.
	 */
	function importImages( editor, fields, log ) {
		var images = imageUrlFields( fields );

		if ( ! images.length || ! editor || ! editor.api || 'function' !== typeof editor.api.setFormFieldValue ) {
			return Promise.resolve( 0 );
		}

		return images.reduce( function ( chain, field ) {
			return chain.then( function () {
				return importImage( editor, field, log );
			} );
		}, Promise.resolve() ).then( function () {
			return images.length;
		} );
	}

	/**
	 * What happens on the page while an editor is open (W136, W137): version 1's ids and
	 * classes hidden, the browser's warning before leaving with unsaved changes, and the save
	 * reminder. `opened()` when the editor opens, `closed()` before it closes or the page
	 * changes (a warning on the shop's own navigation would be wrong), `saved()` after a save.
	 *
	 * The reminder cannot save by itself: the editor's save dialog belongs to its Save button
	 * and has no API. It says where Save is, in the editor's own dialog.
	 */
	function editorSession( config, getEditor, log, canSave ) {
		var strings = config.strings || {};
		var hide = config.hideWhileEditing || {};
		var minutes = canSave ? parseInt( config.saveReminder || 0, 10 ) || 0 : 0;
		var hidden = [];
		var timer = null;
		var since = 0;
		var open = false;

		function unsaved() {
			var editor = getEditor();

			if ( editor && editor.api && 'function' === typeof editor.api.hasUnsavedChanges ) {
				try {
					return !! editor.api.hasUnsavedChanges();
				} catch ( error ) {
					return true;
				}
			}

			return true;
		}

		function warn( event ) {
			if ( ! open || ! unsaved() ) {
				return;
			}

			event.preventDefault();
			event.returnValue = '';

			return '';
		}

		function hideElements() {
			var nodes = [];

			( hide.ids || [] ).forEach( function ( id ) {
				var node = document.getElementById( id );

				if ( node ) {
					nodes.push( node );
				}
			} );

			( hide.classes || [] ).forEach( function ( name ) {
				Array.prototype.push.apply( nodes, document.getElementsByClassName( name ) );
			} );

			nodes.forEach( function ( node ) {
				// The editor's own nodes never: a class like `page` can be anywhere.
				if ( node.closest && node.closest( 'printess-component, .printess-loader-container' ) ) {
					return;
				}

				if ( ! node.classList.contains( 'printess-hide' ) ) {
					node.classList.add( 'printess-hide' );
					hidden.push( node );
				}
			} );
		}

		function remind() {
			if ( ! open || Date.now() - since < minutes * 60000 ) {
				return;
			}

			since = Date.now();

			var editor = getEditor();

			if ( ! unsaved() || ! editor || ! editor.ui || 'function' !== typeof editor.ui.openGenericDialog ) {
				return;
			}

			log( 'Reminding the shopper to save.' );

			Promise.resolve( editor.ui.openGenericDialog( {
				headline: strings.reminderTitle || '',
				message: strings.reminderText || '',
				okLabel: strings.reminderOk || 'OK',
				callback: function () {},
			} ) ).catch( function ( error ) {
				log( 'The save reminder could not be shown.', error );
			} );
		}

		return {
			opened: function () {
				if ( open ) {
					return;
				}

				open = true;
				hideElements();

				if ( config.warnOnLeave ) {
					window.addEventListener( 'beforeunload', warn );
				}

				if ( minutes > 0 ) {
					since = Date.now();
					timer = window.setInterval( remind, 30000 );
				}
			},
			closed: function () {
				open = false;

				hidden.forEach( function ( node ) {
					node.classList.remove( 'printess-hide' );
				} );
				hidden = [];

				window.removeEventListener( 'beforeunload', warn );

				if ( timer ) {
					window.clearInterval( timer );
					timer = null;
				}
			},
			saved: function () {
				since = Date.now();
			},
		};
	}

	window.printessV2Core = {
		editorSession: editorSession,
		imageUrlFields: imageUrlFields,
		importImages: importImages,
		cart: cart,
		presetFields: presetFields,
		logger: logger,
		formatAmount: formatAmount,
		resolveVariation: resolveVariation,
		editorFields: editorFields,
		flattenFormFields: flattenFormFields,
		optionFor: optionFor,
		takeOptions: takeOptions,
		priceDisplay: priceDisplay,
		recordCount: recordCount,
		countPrints: countPrints,
		circulationCount: circulationCount,
		priceQuantity: priceQuantity,
		showPrice: showPrice,
		baseLoadParams: baseLoadParams,
		isSaveToken: isSaveToken,
		pricePreview: pricePreview,
		pagesForOption: pagesForOption,
		pageCountField: pageCountField,
		describeParams: describeParams,
		shopUser: shopUser,
		shopData: shopData,
		savedOptions: savedOptions,
		savedPriceInfo: savedPriceInfo,
		savingParams: savingParams,
		priceAmount: priceAmount,
		trackedVariant: trackedVariant,
		track: track,
	};
}() );
