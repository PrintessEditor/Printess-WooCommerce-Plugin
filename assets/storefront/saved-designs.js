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
 * "Saved designs" in the customer account (step 13): search, rename and delete.
 *
 * The list itself is rendered on the server. Search runs here over what is shown: a product
 * whose name matches shows all its designs, otherwise only the designs whose own name
 * matches; products left empty are hidden. Rename and delete go to REST routes that check the
 * design is the customer's own (P22), then the page reloads and shows WooCommerce's notice.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var page = window.printessSavedDesigns || {};
	var strings = page.strings || {};
	var root = document.querySelector( '[data-printess-saved]' );

	if ( ! root ) {
		return;
	}

	function lower( text ) {
		return String( text || '' ).toLocaleLowerCase();
	}

	/* --------------------------------------------------------------- search */

	function filter( term ) {
		var wanted = lower( term ).trim();
		var shown = 0;

		root.querySelectorAll( '[data-printess-saved-product]' ).forEach( function ( product ) {
			var productMatches = '' === wanted || -1 !== lower( product.dataset.name ).indexOf( wanted );
			var visible = 0;

			product.querySelectorAll( '[data-printess-saved-design]' ).forEach( function ( design ) {
				var match = productMatches || -1 !== lower( design.dataset.name ).indexOf( wanted );

				design.hidden = ! match;
				visible += match ? 1 : 0;
			} );

			product.hidden = 0 === visible;
			shown += visible;
		} );

		var none = root.querySelector( '[data-printess-saved-none]' );

		if ( none ) {
			none.hidden = shown > 0;
		}
	}

	var search = root.querySelector( '[data-printess-saved-search]' );

	if ( search ) {
		search.addEventListener( 'input', function () {
			filter( search.value );
		} );
	}

	/* --------------------------------------------------------------- actions */

	function post( url, body ) {
		return window.fetch( url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': page.nonce,
			},
			body: JSON.stringify( body ),
		} ).then( function ( response ) {
			return response.json().then( function ( payload ) {
				if ( ! response.ok ) {
					throw new Error( ( payload && payload.message ) || strings.failed );
				}

				return payload;
			} );
		} );
	}

	var dialog = root.querySelector( '[data-printess-saved-dialog]' );
	var target = null;

	function openRename( button ) {
		if ( ! dialog || 'function' !== typeof dialog.showModal ) {
			return;
		}

		target = button;
		dialog.querySelector( '[data-printess-saved-name]' ).value = button.dataset.name || '';
		dialog.querySelector( '[data-printess-saved-error]' ).hidden = true;
		dialog.showModal();
	}

	if ( dialog ) {
		dialog.querySelector( '[data-printess-saved-cancel]' ).addEventListener( 'click', function () {
			dialog.close();
		} );

		dialog.querySelector( '[data-printess-saved-form]' ).addEventListener( 'submit', function ( event ) {
			var input = dialog.querySelector( '[data-printess-saved-name]' );
			var error = dialog.querySelector( '[data-printess-saved-error]' );
			var name = input.value.trim();

			event.preventDefault();

			if ( ! name || ! target ) {
				input.focus();

				return;
			}

			post( page.renameUrl, {
				product_id: target.dataset.product,
				sort_key: target.dataset.sortKey,
				display_name: name.slice( 0, 255 ),
			} ).then( function () {
				window.location.reload();
			} ).catch( function ( failure ) {
				error.textContent = failure.message || strings.failed;
				error.hidden = false;
			} );
		} );
	}

	root.addEventListener( 'click', function ( event ) {
		var rename = event.target.closest( '[data-printess-saved-rename]' );
		var remove = event.target.closest( '[data-printess-saved-delete]' );

		if ( rename ) {
			openRename( rename );

			return;
		}

		if ( ! remove || ! window.confirm( strings.confirmDelete ) ) {
			return;
		}

		remove.disabled = true;

		post( page.deleteUrl, {
			product_id: remove.dataset.product,
			sort_key: remove.dataset.sortKey,
		} ).then( function () {
			window.location.reload();
		} ).catch( function ( failure ) {
			remove.disabled = false;
			window.alert( failure.message || strings.failed );
		} );
	} );
}() );
