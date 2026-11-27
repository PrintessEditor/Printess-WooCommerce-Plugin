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
 * The circulation picker on the product screen (W139): the template's table form fields. It
 * stays free text (`allow-custom`), so a field the template does not show yet can still be typed;
 * the rendered input saves without this script.
 *
 * The column is always `circulation`, the only one Printess's renderer repeats rows for. The
 * check below warns when the chosen table's default rows have no such column (its columns come
 * from those rows, Catalog::table_columns(): Printess's form field list has no column definitions).
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var strings = window.printessCirculationStrings || {};
	var TEMPLATE_CONTROL = 'printess-v2--printess-v2-template-name';
	var COLUMN = 'circulation';
	var cache = {};

	function format( template, value ) {
		return String( template || '' ).replace( '%s', value );
	}

	function currentTemplate() {
		var control = document.getElementById( TEMPLATE_CONTROL );

		return control ? String( control.value || '' ).trim() : '';
	}

	function loadFields( template ) {
		if ( ! template || 'function' !== typeof window.printessAdminRequest ) {
			return Promise.resolve( [] );
		}

		if ( ! cache[ template ] ) {
			cache[ template ] = window.printessAdminRequest( '/catalog/template-form-fields?template=' + encodeURIComponent( template ) ).then( function ( payload ) {
				return ( payload.data && payload.data.formFields ) || [];
			} ).catch( function ( error ) {
				delete cache[ template ];
				throw error;
			} );
		}

		return cache[ template ];
	}

	function tables( fields ) {
		return fields.filter( function ( field ) {
			return 'table' === field.dataType;
		} );
	}

	/** By name, then by label, as the editor and the server find a field. */
	function findTable( fields, name ) {
		var list = tables( fields );

		return list.find( function ( field ) {
			return field.value === name;
		} ) || list.find( function ( field ) {
			return field.label === name;
		} ) || null;
	}

	function bind( box ) {
		var field = box.querySelector( '[data-printess-circ="field"]' );
		var note = box.querySelector( '[data-printess-circ="note"]' );

		if ( ! field ) {
			return;
		}

		field.loader = function () {
			return loadFields( currentTemplate() ).then( function ( fields ) {
				return tables( fields ).map( function ( table ) {
					return {
						value: table.value,
						label: table.label,
						description: table.description,
						group: table.group
					};
				} );
			} );
		};

		function check() {
			if ( ! note ) {
				return;
			}

			var name = String( field.value || '' ).trim();
			var template = currentTemplate();

			if ( ! name || ! template ) {
				note.hidden = true;
				note.textContent = '';
				return;
			}

			loadFields( template ).then( function ( fields ) {
				var table = findTable( fields, name );
				var message = '';

				if ( ! table ) {
					message = format( strings.noTable, name );
				} else if ( Array.isArray( table.columns ) && table.columns.length && -1 === table.columns.indexOf( COLUMN ) ) {
					// An empty default table has no columns to look at: no warning then.
					message = strings.noColumn || '';
				}

				note.textContent = message;
				note.hidden = '' === message;
			} ).catch( function () {
				note.hidden = true;
			} );
		}

		field.addEventListener( 'change', function ( event ) {
			if ( event.target !== field ) {
				return;
			}

			check();
		} );

		var control = document.getElementById( TEMPLATE_CONTROL );

		if ( control ) {
			control.addEventListener( 'change', function ( event ) {
				if ( event.target !== control ) {
					return;
				}

				field.reload();
				check();
			} );
		}

		check();
	}

	function start() {
		// Properties set on a custom element before it is upgraded shadow its accessors.
		var ready = window.customElements && window.customElements.whenDefined
			? window.customElements.whenDefined( 'printess-select' )
			: Promise.resolve();

		ready.then( function () {
			document.querySelectorAll( '[data-printess-circulation]' ).forEach( bind );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
