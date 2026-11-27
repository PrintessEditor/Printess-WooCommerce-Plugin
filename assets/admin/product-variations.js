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
 * Keeps the Printess controls working inside the variations metabox.
 *
 * WooCommerce renders variation rows on the server and swaps them into the page over AJAX:
 * on first load, on every save, on each pagination step and whenever a variation is added.
 * Custom elements upgrade by themselves when they are inserted, so the picker builds itself
 * without help — but the loader that fills it with templates is attached by a script, and
 * the rows that arrive later have never been through it.
 *
 * This is the whole reason the file exists: re-run the binder after each of those swaps.
 * `printessAdminAttach` marks what it has already bound, so running it again over the whole
 * metabox is cheap and cannot double-bind.
 *
 * The events are jQuery custom events, which is why this is the one admin script that needs
 * jQuery. WooCommerce fires `woocommerce_variations_loaded` on `#woocommerce-product-data`
 * and `woocommerce_variations_added` on `#variable_product_options`.
 *
 * @package PrintessEditorV2
 */
( function ( $ ) {
	'use strict';

	if ( ! $ || 'function' !== typeof window.printessAdminAttach ) {
		return;
	}

	function attach() {
		var metabox = document.getElementById( 'variable_product_options' );

		if ( metabox ) {
			window.printessAdminAttach( metabox );

			if ( 'function' === typeof window.printessMergeAttach ) {
				window.printessMergeAttach( metabox );
			}
		}
	}

	$( function () {
		$( '#woocommerce-product-data' ).on( 'woocommerce_variations_loaded', attach );
		$( '#variable_product_options' ).on( 'woocommerce_variations_added', attach );

		/*
		 * Saving re-renders the rows too. WooCommerce announces that as
		 * `woocommerce_variations_saved` on the same element as the load event.
		 */
		$( '#woocommerce-product-data' ).on( 'woocommerce_variations_saved', attach );

		attach();
	} );
}( window.jQuery ) );
