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
 * The preselected form fields editor on the product screen.
 *
 * The rows are rendered on the server as ordinary form fields, so they save even when this
 * script never runs. What it adds is everything that needs the template: the form field names
 * as a picker, a list field's entries as a picker for its value, and a note on each option of
 * the product saying whether the template will actually follow it.
 *
 * The names come from `/template/formFields/list`, through the plugin's admin proxy, for
 * whatever template is currently chosen in the Template card — including one chosen a moment
 * ago and not saved yet.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var strings = window.printessFormFieldStrings || {};
	var TEMPLATE_CONTROL = 'printess-v2--printess-v2-template-name';

	/** Form fields per template, fetched once per page. */
	var fieldsByTemplate = {};

	/** The base template each one is built on, from the same answer as its fields. */
	var baseByTemplate = {};
	var added = 0;

	/**
	 * Fills `%s`, or `%1$s` / `%2$d` and so on, the way the PHP side writes its strings.
	 */
	function format( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var next = 0;

		return String( template || '' ).replace( /%(?:(\d+)\$)?[sd]/g, function ( match, position ) {
			var index = position ? parseInt( position, 10 ) - 1 : next++;

			return undefined === args[ index ] ? match : String( args[ index ] );
		} );
	}

	function quoteList( values ) {
		return values.map( function ( value ) {
			return '\u201c' + value + '\u201d';
		} ).join( ', ' );
	}

	function currentTemplate() {
		var control = document.getElementById( TEMPLATE_CONTROL );

		return control ? String( control.value || '' ).trim() : '';
	}

	/**
	 * The template's form fields, once per page — or again from Printess when `fresh` is set,
	 * skipping the server's cache too, because the point is to see a change just made there.
	 */
	function loadFields( template, fresh ) {
		if ( ! template || 'function' !== typeof window.printessAdminRequest ) {
			return Promise.resolve( [] );
		}

		if ( fresh ) {
			delete fieldsByTemplate[ template ];
		}

		if ( ! fieldsByTemplate[ template ] ) {
			fieldsByTemplate[ template ] = window.printessAdminRequest(
				'/catalog/template-form-fields?template=' + encodeURIComponent( template ) + ( fresh ? '&refresh=1' : '' )
			).then( function ( payload ) {
				baseByTemplate[ template ] = {
					name: ( payload.data && payload.data.baseTemplate ) || '',
					error: ( payload.data && payload.data.baseTemplateError ) || ''
				};

				return ( payload.data && payload.data.formFields ) || [];
			} ).catch( function ( error ) {
				// Not cached, so the next open tries again.
				delete fieldsByTemplate[ template ];
				throw error;
			} );
		}

		return fieldsByTemplate[ template ];
	}

	function readJson( element, attribute ) {
		try {
			var value = JSON.parse( element.getAttribute( attribute ) || '[]' );

			return Array.isArray( value ) ? value : [];
		} catch ( error ) {
			return [];
		}
	}

	function part( row, name ) {
		return row.querySelector( '[data-printess-ff="' + name + '"]' );
	}

	/* ------------------------------------------------------------------ rows */

	function refreshRow( card, row, fields ) {
		var name = part( row, 'name' );
		var source = part( row, 'source' );
		var value = part( row, 'value' );
		var label = part( row, 'value-label' );
		var notes = part( row, 'notes' );
		var picker = row.querySelector( '.printess-ff-row__value-pick' );
		var variableCell = row.querySelector( '[data-printess-ff-when="variable"]' );
		var isVariable = source && 'variable' === source.value;
		var fieldName = name ? String( name.value || '' ) : '';

		if ( variableCell ) {
			variableCell.hidden = ! isVariable;
		}

		if ( label ) {
			label.textContent = isVariable ? strings.fallback : strings.value;
		}

		if ( value ) {
			value.title = isVariable ? ( strings.fallbackHelp || '' ) : '';
		}

		/*
		 * A list field can only take one of its entries, so its value is picked from them;
		 * anything else keeps the free text box. The text box stays the field that is posted
		 * either way, so switching between the two can never lose a value.
		 */
		var field = ( fields || [] ).find( function ( candidate ) {
			return candidate.value === fieldName;
		} );
		var entries = field && Array.isArray( field.entries ) ? field.entries : [];

		if ( picker && value ) {
			if ( entries.length ) {
				picker.options = entries.map( function ( entry ) {
					return { value: entry.value, label: entry.label || entry.value };
				} );
				picker.value = value.value;
				picker.hidden = false;
				value.hidden = true;
			} else {
				picker.hidden = true;
				value.hidden = false;
			}
		}

		var messages = [];
		var isError = false;

		if ( fieldName && -1 !== groupNames( card ).indexOf( fieldName ) ) {
			messages.push( format( strings.collides, fieldName ) );
			isError = true;
		}

		if ( isVariable && ! String( part( row, 'variable' ).value || '' ) ) {
			messages.push( strings.needsVariable );
			isError = true;
		}

		if ( notes ) {
			notes.textContent = messages.join( ' ' );
			notes.hidden = ! messages.length;
			notes.className = 'printess-ff-row__notes' + ( isError ? ' printess-status printess-status--error' : '' );
		}
	}

	function enhanceRow( card, row ) {
		if ( row.dataset.printessBound ) {
			return;
		}

		row.dataset.printessBound = '1';

		var name = part( row, 'name' );
		var variable = part( row, 'variable' );
		var value = part( row, 'value' );
		var remove = part( row, 'remove' );

		if ( name ) {
			name.loader = function () {
				return loadFields( currentTemplate() ).then( function ( fields ) {
					return fields.map( function ( field ) {
						return {
							value: field.value,
							label: field.label,
							description: field.description,
							group: field.group,
						};
					} );
				} );
			};
		}

		if ( variable ) {
			variable.options = readJson( card, 'data-variables' );
		}

		if ( value ) {
			// Unnamed, so it is never posted: it only writes into the text box beside it.
			var picker = document.createElement( 'printess-select' );

			picker.className = 'printess-ff-row__value-pick';
			picker.setAttribute( 'allow-custom', '' );
			picker.setAttribute( 'allow-clear', '' );
			picker.setAttribute( 'placeholder', strings.value || '' );
			picker.hidden = true;
			value.parentNode.insertBefore( picker, value );

			picker.addEventListener( 'change', function ( event ) {
				if ( event.target !== picker || ! event.detail ) {
					return;
				}

				value.value = event.detail.value;
			} );
		}

		if ( remove ) {
			remove.addEventListener( 'click', function () {
				row.remove();
			} );
		}

		row.addEventListener( 'change', function () {
			refresh( card );
		} );
	}

	/* ------------------------------------------------------------------ card */

	/**
	 * The product's options, as rendered with the page and replaced by each re-check.
	 */
	function productOptions( card ) {
		if ( ! card.printessOptions ) {
			card.printessOptions = readJson( card, 'data-options' );
		}

		return card.printessOptions;
	}

	function groupNames( card ) {
		return productOptions( card ).map( function ( option ) {
			return option.name;
		} );
	}

	/**
	 * Finds the template field an option is passed to: by name or label, exactly as the
	 * storefront matches, and failing that ignoring case — which does **not** work on the
	 * storefront, and is looked for only so the merchant can be told what is wrong.
	 */
	function findField( fields, name ) {
		var exact = fields.find( function ( field ) {
			return field.value === name || field.label === name;
		} );

		if ( exact ) {
			return { field: exact, exact: true };
		}

		var lower = name.toLowerCase();
		var loose = fields.find( function ( field ) {
			return String( field.value ).toLowerCase() === lower || String( field.label ).toLowerCase() === lower;
		} );

		if ( ! loose ) {
			return null;
		}

		return {
			field: loose,
			exact: false,
			spelled: String( loose.value ).toLowerCase() === lower ? loose.value : loose.label,
		};
	}

	/**
	 * Pairs the product's values with the template field's list entries.
	 *
	 * A value matches an entry by its key or its label, exactly — both are what the editor and
	 * the storefront compare. What is left is sorted into "differs only in case" and "missing
	 * on one side", so each can be reported for what it is.
	 */
	function compareValues( values, entries ) {
		var used = [];
		var result = { caseOnly: [], onlyInProduct: [], onlyInTemplate: [] };

		function unused( test ) {
			return entries.find( function ( entry ) {
				return -1 === used.indexOf( entry ) && test( entry );
			} );
		}

		values.forEach( function ( value ) {
			var entry = unused( function ( candidate ) {
				return candidate.value === value || candidate.label === value;
			} );

			if ( entry ) {
				used.push( entry );

				return;
			}

			var lower = value.toLowerCase();

			entry = unused( function ( candidate ) {
				return String( candidate.value ).toLowerCase() === lower || String( candidate.label ).toLowerCase() === lower;
			} );

			if ( entry ) {
				used.push( entry );
				result.caseOnly.push( [ value, String( entry.label ).toLowerCase() === lower ? entry.label : entry.value ] );

				return;
			}

			result.onlyInProduct.push( value );
		} );

		entries.forEach( function ( entry ) {
			if ( -1 === used.indexOf( entry ) ) {
				result.onlyInTemplate.push( entry.label || entry.value );
			}
		} );

		return result;
	}

	function line( tone, text ) {
		var node = document.createElement( 'p' );

		node.className = tone ? 'printess-status printess-status--' + tone : 'printess-field__help';
		node.textContent = text;

		return node;
	}

	/**
	 * Tells the merchant, per product option, whether the template will follow it.
	 *
	 * The editor only reports changes to form fields marked Price Relevant, which is not obvious
	 * and not in any error message: a Size field without it opens on the right size and then
	 * silently never switches the variation. This is the one place that can say so before a
	 * shopper finds out. Names and values have to match exactly, so near misses — the same word
	 * in another case, one value too many — are called out rather than left to be found.
	 */
	function checkOption( option, fields ) {
		var block = document.createElement( 'div' );
		var found = findField( fields, option.name );

		block.className = 'printess-ff-check';

		if ( ! found ) {
			block.append( line( 'warn', format( strings.notInTemplate, option.name ) ) );

			return block;
		}

		var field = found.field;
		var entries = Array.isArray( field.entries ) ? field.entries : [];
		var details = [];
		var values = null;

		if ( entries.length ) {
			values = compareValues( option.values || [], entries );

			if ( values.caseOnly.length ) {
				details.push( line( 'warn', format( strings.valueCase, values.caseOnly.map( function ( pair ) {
					return quoteList( pair ).replace( ', ', ' / ' );
				} ).join( ', ' ) ) ) );
			}

			if ( ( option.values || [] ).length !== entries.length ) {
				details.push( line( 'warn', format( strings.countDiffers, ( option.values || [] ).length, option.name, entries.length ) ) );
			}

			if ( values.onlyInProduct.length ) {
				details.push( line( 'warn', format( strings.onlyInProduct, quoteList( values.onlyInProduct ) ) ) );
			}

			if ( values.onlyInTemplate.length ) {
				details.push( line( 'warn', format( strings.onlyInTemplate, quoteList( values.onlyInTemplate ) ) ) );
			}
		} else if ( field.isList ) {
			/*
			 * A colour field: a list in the editor, whose colours the API does not enumerate.
			 * It reads and writes values like any other field, so there is nothing to warn about.
			 */
		} else {
			details.push( line( '', format( strings.freeField, option.name ) ) );
		}

		var valuesDiffer = !! values && ( values.caseOnly.length || values.onlyInProduct.length || values.onlyInTemplate.length );

		// The headline is the most fundamental problem; everything else is listed under it.
		if ( ! found.exact ) {
			block.append( line( 'warn', format( strings.nameCase, option.name, found.spelled ) ) );
		} else if ( ! field.isPriceRelevant ) {
			block.append( line( 'warn', format( strings.notPriceImpact, option.name ) ) );
		} else if ( valuesDiffer ) {
			block.append( line( 'warn', format( strings.valuesDiffer, option.name ) ) );
		} else {
			block.append( line( 'ok', format( strings.synced, option.name ) ) );
		}

		if ( ! found.exact && ! field.isPriceRelevant ) {
			details.unshift( line( 'warn', format( strings.notPriceImpact, found.spelled ) ) );
		}

		if ( details.length ) {
			var list = document.createElement( 'div' );

			list.className = 'printess-ff-check__details';
			details.forEach( function ( detail ) {
				list.append( detail );
			} );
			block.append( list );
		}

		return block;
	}

	function refreshSync( card, fields, template ) {
		var box = card.querySelector( '[data-printess-ff-sync]' );
		var options = productOptions( card );

		if ( ! box ) {
			return;
		}

		var list = box.querySelector( '[data-printess-ff-sync-list]' ) || box;

		list.textContent = '';
		box.hidden = ! template || ! options.length;

		if ( box.hidden ) {
			return;
		}

		if ( null === fields ) {
			list.append( line( 'error', strings.checkFailed ) );

			return;
		}

		var base = baseByTemplate[ template ] || {};

		// The template's form fields alone are not what the product page shows when the template
		// is built on a base template, so the check says which one it read along with it.
		if ( base.name ) {
			list.append( line( '', format( strings.baseTemplate, base.name ) ) );
		}

		if ( base.error ) {
			list.append( line( 'warn', base.name
				? format( strings.baseFailed, base.name, base.error )
				: format( strings.baseUnknown, base.error ) ) );
		}

		options.forEach( function ( option ) {
			list.append( checkOption( option, fields ) );
		} );
	}

	/**
	 * Reads the template's form fields again, past every cache, for the pickers in the rows.
	 *
	 * The list is fetched once per page; a field added to the template in Printess after that
	 * is missing until it is read again. Does not need the product to have options, unlike the
	 * template check, so it has a button of its own next to the rows' heading.
	 */
	function refreshFields( card, button ) {
		var template = currentTemplate();
		var stamp = card.querySelector( '[data-printess-ff-refresh-stamp]' );
		var label = button.textContent;

		button.disabled = true;
		button.textContent = strings.refreshing || label;

		return loadFields( template, true ).then( function ( fields ) {
			card.querySelectorAll( '[data-printess-ff="name"]' ).forEach( function ( name ) {
				if ( 'function' === typeof name.reload ) {
					name.reload();
				}
			} );

			refresh( card );

			if ( stamp ) {
				stamp.textContent = format( strings.refreshed, fields.length );
			}
		} ).catch( function () {
			if ( stamp ) {
				stamp.textContent = strings.refreshFailed || '';
			}
		} ).finally( function () {
			button.disabled = false;
			button.textContent = label;
		} );
	}

	/**
	 * Re-reads both sides — the template from Printess, the options from what is saved — so a
	 * merchant can fix either and see the result without reloading the product screen.
	 */
	function recheck( card, button ) {
		var template = currentTemplate();
		var stamp = card.querySelector( '[data-printess-ff-stamp]' );
		var label = button.textContent;
		var productId = parseInt( card.getAttribute( 'data-product' ), 10 );

		button.disabled = true;
		button.textContent = strings.rechecking || label;

		var options = productId > 0
			? window.printessAdminRequest( '/product/options?product=' + productId ).then( function ( payload ) {
				card.printessOptions = ( payload.data && payload.data.options ) || [];
			} )
			: Promise.resolve();

		return Promise.all( [ options, loadFields( template, true ) ] ).then( function () {
			card.querySelectorAll( '[data-printess-ff="name"]' ).forEach( function ( name ) {
				if ( 'function' === typeof name.reload ) {
					name.reload();
				}
			} );

			refresh( card );

			if ( stamp ) {
				stamp.textContent = format( strings.checkedAt, new Date().toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit', second: '2-digit' } ) );
			}
		} ).catch( function () {
			refreshSync( card, null, template );
		} ).finally( function () {
			button.disabled = false;
			button.textContent = label;
		} );
	}

	function refresh( card ) {
		var template = currentTemplate();
		var rows = card.querySelectorAll( '[data-printess-ff-row]' );

		// Rows are drawn straight away and again once the template's fields arrive.
		rows.forEach( function ( row ) {
			refreshRow( card, row, null );
		} );

		loadFields( template ).then( function ( fields ) {
			if ( template !== currentTemplate() ) {
				return;
			}

			rows.forEach( function ( row ) {
				refreshRow( card, row, fields );
			} );
			refreshSync( card, fields, template );
		} ).catch( function () {
			refreshSync( card, null, template );
		} );
	}

	function addRow( card ) {
		var template = card.querySelector( '[data-printess-ff-template]' );
		var list = card.querySelector( '[data-printess-ff-rows]' );

		if ( ! template || ! list ) {
			return;
		}

		added += 1;

		var holder = document.createElement( 'div' );
		holder.innerHTML = template.innerHTML.split( '__INDEX__' ).join( 'new' + added );

		var row = holder.querySelector( '[data-printess-ff-row]' );

		if ( ! row ) {
			return;
		}

		// Inserted before it is enhanced, so the custom elements in it are already upgraded.
		list.append( row );
		enhanceRow( card, row );
		refresh( card );

		var button = row.querySelector( '.printess-select__button' );

		if ( button ) {
			button.focus();
		}
	}

	/** Cards already wired, so a second start cannot double every listener. */
	var started = new WeakSet();

	function init() {
		document.querySelectorAll( '[data-printess-form-fields]' ).forEach( function ( card ) {
			if ( started.has( card ) ) {
				return;
			}

			started.add( card );

			card.querySelectorAll( '[data-printess-ff-rows] [data-printess-ff-row]' ).forEach( function ( row ) {
				enhanceRow( card, row );
			} );

			var again = card.querySelector( '[data-printess-ff-recheck]' );

			if ( again ) {
				again.addEventListener( 'click', function () {
					recheck( card, again );
				} );
			}

			var reread = card.querySelector( '[data-printess-ff-refresh]' );

			if ( reread ) {
				reread.addEventListener( 'click', function () {
					refreshFields( card, reread );
				} );
			}

			var add = card.querySelector( '[data-printess-ff-add]' );

			if ( add ) {
				add.addEventListener( 'click', function () {
					addRow( card );
				} );
			}

			var control = document.getElementById( TEMPLATE_CONTROL );

			if ( control ) {
				control.addEventListener( 'change', function ( event ) {
					if ( event.target !== control ) {
						return;
					}

					card.querySelectorAll( '[data-printess-ff="name"]' ).forEach( function ( name ) {
						if ( 'function' === typeof name.reload ) {
							name.reload();
						}
					} );
					refresh( card );
				} );
			}

			refresh( card );
		} );
	}

	function start() {
		// Properties set on a custom element before it is upgraded shadow its accessors.
		var ready = window.customElements && window.customElements.whenDefined
			? window.customElements.whenDefined( 'printess-select' )
			: Promise.resolve();

		ready.then( init );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
