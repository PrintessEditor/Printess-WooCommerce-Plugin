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
 * The Pricing card on the product screen (step 08): price rules and their conditions.
 *
 * The rules are rendered on the server as ordinary form fields, so they save even when this
 * script never runs. What it adds:
 *
 * - adding and removing rules, conditions and prices per item;
 * - the template's form fields as a picker for a condition's field, with the ones the editor
 *   will never report (not "Price Relevant") marked, and a list field's entries as a picker for
 *   its value;
 * - only the operators that mean something for the comparison: "is" and "is not" for a value,
 *   all six for a length.
 *
 * Form fields come from `/template/formFields/list` through the plugin's admin proxy, for the
 * template chosen in the Template card, including one chosen a moment ago and not yet saved.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var strings = window.printessPricingStrings || {};
	var TEMPLATE_CONTROL = 'printess-v2--printess-v2-template-name';

	var fieldsByTemplate = {};
	var added = 0;

	function format( template, value ) {
		return String( template || '' ).replace( '%s', String( value ) );
	}

	function currentTemplate() {
		var control = document.getElementById( TEMPLATE_CONTROL );

		return control ? String( control.value || '' ).trim() : '';
	}

	function loadFields( template ) {
		if ( ! template || 'function' !== typeof window.printessAdminRequest ) {
			return Promise.resolve( [] );
		}

		if ( ! fieldsByTemplate[ template ] ) {
			fieldsByTemplate[ template ] = window.printessAdminRequest(
				'/catalog/template-form-fields?template=' + encodeURIComponent( template )
			).then( function ( payload ) {
				return ( payload.data && payload.data.formFields ) || [];
			} ).catch( function ( error ) {
				delete fieldsByTemplate[ template ];
				throw error;
			} );
		}

		return fieldsByTemplate[ template ];
	}

	function part( root, name ) {
		return root.querySelector( '[data-printess-pr="' + name + '"]' );
	}

	/** The rule's index in the posted names: a stored number or `new<n>`. */
	function ruleIndex( rule ) {
		var named = rule.querySelector( '[name*="[formFieldPrices]["]' );
		var match = named ? /\[formFieldPrices\]\[([^\]]+)\]/.exec( named.getAttribute( 'name' ) ) : null;

		return match ? match[ 1 ] : '';
	}

	function setNote( condition, text ) {
		var notes = part( condition, 'notes' );

		if ( notes ) {
			notes.textContent = text || '';
			notes.hidden = ! text;
		}
	}

	/**
	 * Shows the operators that apply, the value picker for a list field, and the notes.
	 */
	function refreshCondition( condition ) {
		var compare = part( condition, 'compare' );
		var operator = part( condition, 'operator' );
		var label = part( condition, 'value-label' );
		var value = part( condition, 'value' );
		var picker = condition.querySelector( '.printess-pr-condition__value-pick' );
		var byLength = compare && 'length' === compare.value;

		if ( operator ) {
			Array.prototype.forEach.call( operator.options, function ( option ) {
				option.hidden = ! byLength && '1' === option.dataset.numeric;
				option.disabled = option.hidden;
			} );

			if ( operator.selectedOptions[ 0 ] && operator.selectedOptions[ 0 ].disabled ) {
				operator.value = 'equals';
			}
		}

		if ( label ) {
			label.textContent = byLength ? strings.characters : strings.value;
		}

		if ( value ) {
			value.setAttribute( 'inputmode', byLength ? 'numeric' : 'text' );
		}

		var name = part( condition, 'name' );
		var field = name ? String( name.value || '' ).trim() : '';
		var template = currentTemplate();

		if ( ! field || ! template ) {
			if ( picker ) {
				picker.hidden = true;
			}
			if ( value ) {
				value.hidden = false;
			}
			setNote( condition, field && ! template ? strings.noTemplate : '' );

			return;
		}

		loadFields( template ).then( function ( fields ) {
			var found = fields.filter( function ( entry ) {
				return entry.value === field;
			} )[ 0 ];
			var list = ! byLength && found && found.entries && found.entries.length ? found.entries : null;

			if ( picker ) {
				picker.hidden = ! list;

				if ( list ) {
					picker.options = list.map( function ( entry ) {
						return { value: entry.value, label: entry.label, description: entry.label !== entry.value ? entry.value : '' };
					} );
					picker.value = value ? value.value : '';
				}
			}

			if ( value ) {
				value.hidden = !! list;
			}

			if ( ! found ) {
				setNote( condition, format( strings.notInTemplate, field ) );
			} else if ( ! found.isPriceRelevant ) {
				setNote( condition, format( strings.notPriceRelevant, field ) );
			} else {
				setNote( condition, '' );
			}
		} ).catch( function () {
			setNote( condition, '' );
		} );
	}

	/** The template's form fields for a field picker, the ones the editor reports first. */
	function fieldOptions() {
		return loadFields( currentTemplate() ).then( function ( fields ) {
			return fields.map( function ( field ) {
				return {
					value: field.value,
					label: field.label,
					description: field.isPriceRelevant ? field.description : strings.notReported,
					group: field.isPriceRelevant ? strings.priceRelevant : strings.otherFields,
				};
			} ).sort( function ( a, b ) {
				return ( a.group === strings.otherFields ) - ( b.group === strings.otherFields );
			} );
		} );
	}

	/** A price per item's note: a field the template lacks, or one the editor never reports. */
	function refreshUnit( unit ) {
		var name = part( unit, 'name' );
		var field = name ? String( name.value || '' ).trim() : '';
		var template = currentTemplate();

		if ( ! field || ! template ) {
			setNote( unit, field && ! template ? strings.noTemplate : '' );

			return;
		}

		loadFields( template ).then( function ( fields ) {
			var found = fields.filter( function ( entry ) {
				return entry.value === field;
			} )[ 0 ];

			if ( ! found ) {
				setNote( unit, format( strings.unitNotInTemplate, field ) );
			} else if ( ! found.isPriceRelevant ) {
				setNote( unit, format( strings.unitNotPriceRelevant, field ) );
			} else {
				setNote( unit, '' );
			}
		} ).catch( function () {
			setNote( unit, '' );
		} );
	}

	function enhanceUnit( unit ) {
		if ( unit.dataset.printessBound ) {
			return;
		}

		unit.dataset.printessBound = '1';

		var name = part( unit, 'name' );

		if ( name ) {
			name.loader = fieldOptions;
		}

		var remove = part( unit, 'remove-unit' );

		if ( remove ) {
			remove.addEventListener( 'click', function () {
				unit.remove();
			} );
		}

		unit.addEventListener( 'change', function () {
			refreshUnit( unit );
		} );

		refreshUnit( unit );
	}

	function addUnit( card ) {
		var template = card.querySelector( '[data-printess-pr-unit-template]' );
		var list = card.querySelector( '[data-printess-pr-units]' );

		if ( ! template || ! list ) {
			return;
		}

		added += 1;

		var holder = document.createElement( 'div' );
		holder.innerHTML = template.innerHTML.split( '__UNIT__' ).join( 'new' + added );

		var unit = holder.querySelector( '[data-printess-pr-unit]' );

		if ( ! unit ) {
			return;
		}

		list.append( unit );
		enhanceUnit( unit );

		var button = unit.querySelector( '.printess-select__button' );

		if ( button ) {
			button.focus();
		}
	}

	function enhanceCondition( rule, condition ) {
		if ( condition.dataset.printessBound ) {
			return;
		}

		condition.dataset.printessBound = '1';

		var name = part( condition, 'name' );
		var value = part( condition, 'value' );

		if ( name ) {
			name.loader = fieldOptions;
		}

		if ( value ) {
			// Unnamed, so it is never posted: it only writes into the text box it replaces.
			var picker = document.createElement( 'printess-select' );

			picker.className = 'printess-pr-condition__value-pick';
			picker.setAttribute( 'allow-custom', '' );
			picker.setAttribute( 'placeholder', strings.chooseValue || '' );
			picker.hidden = true;
			value.parentNode.insertBefore( picker, value );

			picker.addEventListener( 'change', function ( event ) {
				if ( event.target === picker && event.detail ) {
					value.value = event.detail.value;
				}
			} );
		}

		var remove = part( condition, 'remove-condition' );

		if ( remove ) {
			remove.addEventListener( 'click', function () {
				var list = rule.querySelector( '[data-printess-pr-conditions]' );

				// A rule without a condition would never match, so it goes with its last one.
				if ( list && 1 >= list.querySelectorAll( '[data-printess-pr-condition]' ).length ) {
					rule.remove();
				} else {
					condition.remove();
				}
			} );
		}

		condition.addEventListener( 'change', function ( event ) {
			if ( event.target && event.target.closest && event.target.closest( '.printess-pr-condition__value-pick' ) ) {
				return;
			}

			refreshCondition( condition );
		} );

		refreshCondition( condition );
	}

	function enhanceRule( card, rule ) {
		if ( rule.dataset.printessBound ) {
			return;
		}

		rule.dataset.printessBound = '1';

		rule.querySelectorAll( '[data-printess-pr-condition]' ).forEach( function ( condition ) {
			enhanceCondition( rule, condition );
		} );

		var remove = part( rule, 'remove-rule' );

		if ( remove ) {
			remove.addEventListener( 'click', function () {
				rule.remove();
			} );
		}

		var addCondition = part( rule, 'add-condition' );

		if ( addCondition ) {
			addCondition.addEventListener( 'click', function () {
				var template = card.querySelector( '[data-printess-pr-condition-template]' );
				var list = rule.querySelector( '[data-printess-pr-conditions]' );

				if ( ! template || ! list ) {
					return;
				}

				added += 1;

				var holder = document.createElement( 'div' );
				holder.innerHTML = template.innerHTML.split( '__RULE__' ).join( ruleIndex( rule ) ).split( '__COND__' ).join( 'n' + added );

				var condition = holder.querySelector( '[data-printess-pr-condition]' );

				if ( condition ) {
					// Inserted before it is enhanced, so the picker in it is already upgraded.
					list.append( condition );
					enhanceCondition( rule, condition );
				}
			} );
		}
	}

	function addRule( card ) {
		var template = card.querySelector( '[data-printess-pr-rule-template]' );
		var list = card.querySelector( '[data-printess-pr-rules]' );

		if ( ! template || ! list ) {
			return;
		}

		added += 1;

		var holder = document.createElement( 'div' );
		holder.innerHTML = template.innerHTML.split( '__RULE__' ).join( 'new' + added );

		var rule = holder.querySelector( '[data-printess-pr-rule]' );

		if ( ! rule ) {
			return;
		}

		list.append( rule );
		enhanceRule( card, rule );

		var button = rule.querySelector( '.printess-select__button' );

		if ( button ) {
			button.focus();
		}
	}

	var started = new WeakSet();

	function init() {
		document.querySelectorAll( '[data-printess-pricing]' ).forEach( function ( card ) {
			if ( started.has( card ) ) {
				return;
			}

			started.add( card );

			card.querySelectorAll( '[data-printess-pr-rules] [data-printess-pr-rule]' ).forEach( function ( rule ) {
				enhanceRule( card, rule );
			} );

			var add = card.querySelector( '[data-printess-pr-add-rule]' );

			if ( add ) {
				add.addEventListener( 'click', function () {
					addRule( card );
				} );
			}

			card.querySelectorAll( '[data-printess-pr-units] [data-printess-pr-unit]' ).forEach( enhanceUnit );

			var addPerItem = card.querySelector( '[data-printess-pr-add-unit]' );

			if ( addPerItem ) {
				addPerItem.addEventListener( 'click', function () {
					addUnit( card );
				} );
			}

			var control = document.getElementById( TEMPLATE_CONTROL );

			if ( control ) {
				control.addEventListener( 'change', function ( event ) {
					if ( event.target !== control ) {
						return;
					}

					card.querySelectorAll( '[data-printess-pr="name"]' ).forEach( function ( name ) {
						if ( 'function' === typeof name.reload ) {
							name.reload();
						}
					} );
					card.querySelectorAll( '[data-printess-pr-condition]' ).forEach( refreshCondition );
					card.querySelectorAll( '[data-printess-pr-unit]' ).forEach( refreshUnit );
				} );
			}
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
