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
 * The Photobook card on the product screen (step 07): the two book modes and their switches.
 *
 * A mode's fields are read-only while its switch is off. Two pairs exclude each other, and while
 * one side is set the other is unavailable and says why:
 *
 * - the Magic Photobook settings and the fixed inside page count;
 * - a product option for the page count and the fixed inside page count.
 *
 * The server enforces the same, so this only saves the merchant a refused save.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var OTHER = { magic: 'pages', pages: 'magic' };

	function bind( card ) {
		if ( card.dataset.printessBound ) {
			return;
		}

		card.dataset.printessBound = '1';

		function control( name, mode ) {
			return card.querySelector( '[' + name + '="' + mode + '"]' );
		}

		var option = card.querySelector( '[data-printess-book-option]' );
		var byOption = card.querySelector( '[data-printess-book-blocked-by-option]' );

		function apply() {
			var optionSet = !! ( option && option.value );
			var pagesOn = !! ( control( 'data-printess-book-switch', 'pages' ) || {} ).checked;

			Object.keys( OTHER ).forEach( function ( mode ) {
				var toggle = control( 'data-printess-book-switch', mode );
				var other = control( 'data-printess-book-switch', OTHER[ mode ] );
				var fields = control( 'data-printess-book-fields', mode );
				var blocked = control( 'data-printess-book-blocked', mode );

				if ( ! toggle ) {
					return;
				}

				var otherOn = !! ( other && other.checked );
				var blockedByOption = 'pages' === mode && optionSet;

				toggle.disabled = ( otherOn || blockedByOption ) && ! toggle.checked;

				if ( fields ) {
					fields.disabled = ! toggle.checked;
				}

				if ( blocked ) {
					blocked.hidden = ! ( toggle.disabled && otherOn );
				}
			} );

			var pages = control( 'data-printess-book-switch', 'pages' );

			if ( byOption ) {
				byOption.hidden = ! ( pages && pages.disabled && optionSet && ! ( control( 'data-printess-book-switch', 'magic' ) || {} ).checked );
			}

			if ( option ) {
				// Only while the fixed count is on; an option already set stays editable to be cleared.
				option.disabled = pagesOn && ! optionSet;
			}

			var optionBlocked = control( 'data-printess-book-blocked', 'option' );

			if ( optionBlocked ) {
				optionBlocked.hidden = ! ( option && option.disabled );
			}
		}

		card.addEventListener( 'change', function ( event ) {
			if ( event.target && ( event.target.hasAttribute( 'data-printess-book-switch' ) || event.target.hasAttribute( 'data-printess-book-option' ) ) ) {
				apply();
			}
		} );

		apply();
	}

	function start() {
		document.querySelectorAll( '[data-printess-book]' ).forEach( bind );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
