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
 * The "build product options from the template" dialog.
 *
 * Everything shown here comes from the server's preview, and applying sends the same choices
 * back — which fields to use and what to keep — never a list of changes. The server computes
 * the plan again from them, so what is applied is what was shown. Every text is set through
 * `textContent`.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var strings = window.printessSyncStrings || {};
	var TEMPLATE_CONTROL = 'printess-v2--printess-v2-template-name';

	function format( template ) {
		var args = Array.prototype.slice.call( arguments, 1 );
		var next = 0;

		return String( template || '' ).replace( /%(?:(\d+)\$)?[sd]/g, function ( match, position ) {
			var index = position ? parseInt( position, 10 ) - 1 : next++;

			return undefined === args[ index ] ? match : String( args[ index ] );
		} );
	}

	function quoted( values ) {
		return values.map( function ( value ) {
			return '“' + value + '”';
		} ).join( ', ' );
	}

	function element( tag, className, text ) {
		var node = document.createElement( tag );

		if ( className ) {
			node.className = className;
		}

		if ( undefined !== text && null !== text ) {
			node.textContent = text;
		}

		return node;
	}

	/** A checkbox row with no `name`: the dialog sits inside the product form. */
	function toggle( label, checked, onChange ) {
		var wrap = element( 'label', 'printess-sync__toggle' );
		var box = document.createElement( 'input' );

		box.type = 'checkbox';
		box.checked = checked;
		box.addEventListener( 'change', function () {
			onChange( box.checked );
		} );

		wrap.append( box, document.createTextNode( ' ' + label ) );

		return wrap;
	}

	/**
	 * The explanation for a group of removal checkboxes, placed directly above them so it is
	 * plain which controls it means.
	 */
	function removalHint( text ) {
		return element( 'p', 'printess-sync__hint', text );
	}

	/**
	 * Why a colour field without a matching product option cannot be selected, and what to do.
	 */
	function openProblem( choice ) {
		var box = element( 'div', 'printess-status printess-status--warn printess-sync__problem' );
		var howTo = choice.label !== choice.name
			? format( strings.openHowTo, choice.label, choice.name )
			: format( strings.openHowToOne, choice.label );

		box.append( element( 'p', '', strings.openWhy ), element( 'p', '', howTo ) );

		return box;
	}

	function currentTemplate() {
		var control = document.getElementById( TEMPLATE_CONTROL );

		return control ? String( control.value || '' ).trim() : '';
	}

	/*
	 * Unsaved changes on the product screen. Applying the sync saves the options on the server and
	 * reloads the page, which throws away everything else not saved yet, a template just assigned
	 * among it. So the dialog does not open while there are any.
	 *
	 * Each part of the screen is judged by the most reliable source for it:
	 * - the product form's named fields, compared with a baseline taken at the merchant's first
	 *   click or key press, so values that scripts write while the screen sets itself up are not
	 *   mistaken for changes. Rows that editors add or remove are caught too, which change events
	 *   would miss. Fields WordPress rewrites by itself (nonces, the post lock) are left out, and so
	 *   are the editors' textareas, which TinyMCE rewrites;
	 * - WordPress's own check for the title, description and short description;
	 * - WooCommerce's own marker on variations with unsaved changes. That panel is loaded and
	 *   replaced by AJAX, so it is left out of the comparison.
	 * Saving the attributes over AJAX takes a new baseline for the attributes panel.
	 */
	var VOLATILE = /nonce|^_wp_http_referer$|^active_post_lock$|^auto_draft$|^content$|^excerpt$/;
	var VARIATIONS = '#variable_product_options';
	var ATTRIBUTES = '#product_attributes';

	function fieldValues( field ) {
		switch ( field.type ) {
			case 'checkbox':
			case 'radio':
				return field.checked ? [ field.value ] : [];
			case 'select-multiple':
				return Array.prototype.map.call( field.selectedOptions, function ( option ) {
					return option.value;
				} );
			case 'file':
				return Array.prototype.map.call( field.files || [], function ( file ) {
					return file.name;
				} );
			case 'button':
			case 'submit':
			case 'reset':
			case 'image':
				return [];
			default:
				return [ field.value ];
		}
	}

	function Unsaved( form ) {
		var self = this;

		this.form = form;
		this.baseline = null;

		function take( event ) {
			if ( event.isTrusted && null === self.baseline ) {
				self.baseline = self.snapshot();
			}
		}

		document.addEventListener( 'pointerdown', take, true );
		document.addEventListener( 'keydown', take, true );

		if ( window.jQuery ) {
			window.jQuery( document.body ).on( 'woocommerce_attributes_saved', function () {
				if ( null !== self.baseline ) {
					self.baseline.attributes = self.snapshot().attributes;
				}
			} );
		}
	}

	Unsaved.prototype.snapshot = function () {
		var parts = { form: [], attributes: [] };

		Array.prototype.forEach.call( this.form.elements, function ( field ) {
			if ( ! field.name || field.disabled || VOLATILE.test( field.name ) || field.closest( VARIATIONS ) ) {
				return;
			}

			var part = field.closest( ATTRIBUTES ) ? parts.attributes : parts.form;

			fieldValues( field ).forEach( function ( value ) {
				part.push( field.name + '=' + value );
			} );
		} );

		return { form: parts.form.join( '\n' ), attributes: parts.attributes.join( '\n' ) };
	};

	Unsaved.prototype.any = function () {
		var autosave = window.wp && window.wp.autosave && window.wp.autosave.server;

		if ( this.form.querySelector( VARIATIONS + ' .variation-needs-update' ) ) {
			return true;
		}

		if ( autosave && 'function' === typeof autosave.postChanged && autosave.postChanged() ) {
			return true;
		}

		if ( null === this.baseline ) {
			return false;
		}

		var now = this.snapshot();

		return now.form !== this.baseline.form || now.attributes !== this.baseline.attributes;
	};

	function Sync( card ) {
		this.card = card;
		this.dialog = card.querySelector( '[data-printess-sync]' );
		this.productId = parseInt( card.getAttribute( 'data-product' ), 10 );
		this.selected = null;
		this.keep = { options: [], values: {}, variations: [] };
		this.requestId = 0;
		this.plan = null;
		this.timer = null;
	}

	Sync.prototype.open = function () {
		this.selected = null;
		this.keep = { options: [], values: {}, variations: [] };
		this.plan = null;
		this.status( strings.loading );
		this.dialog.querySelector( '[data-printess-sync-choices]' ).textContent = '';
		this.dialog.querySelector( '[data-printess-sync-preview]' ).textContent = '';

		if ( 'function' === typeof this.dialog.showModal ) {
			this.dialog.showModal();
		} else {
			this.dialog.setAttribute( 'open', '' );
		}

		this.preview();
	};

	Sync.prototype.close = function () {
		if ( 'function' === typeof this.dialog.close ) {
			this.dialog.close();
		} else {
			this.dialog.removeAttribute( 'open' );
		}
	};

	Sync.prototype.status = function ( text, tone ) {
		var node = this.dialog.querySelector( '[data-printess-sync-status]' );

		node.textContent = text || '';
		node.className = 'printess-sync__status' + ( tone ? ' printess-status printess-status--' + tone : '' );
	};

	Sync.prototype.body = function ( apply ) {
		return JSON.stringify( {
			product: this.productId,
			template: currentTemplate(),
			fields: this.selected || [],
			keep: this.keep,
			apply: !! apply,
		} );
	};

	/**
	 * Asks the server what the current choices would change. Only the newest answer is drawn.
	 */
	Sync.prototype.preview = function () {
		var self = this;
		var id = ++this.requestId;
		var apply = this.dialog.querySelector( '[data-printess-sync-apply]' );

		apply.disabled = true;

		return window.printessAdminRequest( '/product/sync', { method: 'POST', body: this.body( false ) } ).then( function ( payload ) {
			if ( id !== self.requestId ) {
				return;
			}

			var plan = payload.data;

			// First look: preselect the fields that already match one of the product's options.
			if ( null === self.selected ) {
				self.selected = plan.choices.filter( function ( choice ) {
					return null !== choice.matches;
				} ).map( function ( choice ) {
					return choice.name;
				} );

				if ( self.selected.length ) {
					return self.preview();
				}
			}

			self.plan = plan;
			self.status( '' );
			self.render();
		} ).catch( function ( error ) {
			if ( id === self.requestId ) {
				self.status( error.message || strings.failed, 'error' );
			}
		} );
	};

	Sync.prototype.schedule = function () {
		var self = this;

		window.clearTimeout( this.timer );
		this.status( strings.updating );
		this.timer = window.setTimeout( function () {
			self.preview();
		}, 200 );
	};

	Sync.prototype.render = function () {
		this.renderChoices();
		this.renderPreview();

		this.dialog.querySelector( '[data-printess-sync-apply]' ).disabled = ! this.selected.length;
	};

	Sync.prototype.renderChoices = function () {
		var self = this;
		var box = this.dialog.querySelector( '[data-printess-sync-choices]' );

		box.textContent = '';

		if ( ! this.plan.choices.length ) {
			box.append( element( 'p', 'printess-status printess-status--warn', strings.noChoices ) );

			return;
		}

		this.plan.choices.forEach( function ( choice ) {
			var row = element( 'div', 'printess-sync__choice' );
			var title = choice.label + ( choice.label !== choice.name ? ' (' + choice.name + ')' : '' );

			row.append( toggle( title, -1 !== self.selected.indexOf( choice.name ), function ( checked ) {
				self.selected = self.selected.filter( function ( name ) {
					return name !== choice.name;
				} );

				if ( checked ) {
					self.selected.push( choice.name );
				}

				self.schedule();
			} ) );

			// A colour field: writable, but Printess does not say which values it takes.
			if ( choice.open ) {
				if ( null !== choice.matches ) {
					row.append( element( 'span', 'printess-sync__meta', strings.openValues ) );
				} else {
					row.classList.add( 'is-unavailable' );
					row.querySelector( 'input' ).disabled = true;
					row.append( openProblem( choice ) );
				}
			} else {
				row.append( element( 'span', 'printess-sync__meta', format( strings.values, choice.values.length, choice.values.join( ', ' ) ) ) );
			}
			row.append( element(
				'span',
				'printess-sync__meta',
				null !== choice.matches ? format( strings.matches, choice.matches ) : ( choice.open ? '' : strings.newOption )
			) );

			if ( ! choice.isPriceRelevant ) {
				row.append( element( 'span', 'printess-status printess-status--warn', strings.notPriceRelevant ) );
			}

			box.append( row );
		} );
	};

	Sync.prototype.keepValue = function ( option, value, keep ) {
		var list = ( this.keep.values[ option ] || [] ).filter( function ( candidate ) {
			return candidate !== value;
		} );

		if ( keep ) {
			list.push( value );
		}

		this.keep.values[ option ] = list;
		this.schedule();
	};

	Sync.prototype.keepIn = function ( key, item, keep ) {
		this.keep[ key ] = this.keep[ key ].filter( function ( candidate ) {
			return candidate !== item;
		} );

		if ( keep ) {
			this.keep[ key ].push( item );
		}

		this.schedule();
	};

	Sync.prototype.renderPreview = function () {
		var self = this;
		var plan = this.plan;
		var box = this.dialog.querySelector( '[data-printess-sync-preview]' );

		box.textContent = '';

		if ( plan.convert ) {
			box.append( element( 'p', 'printess-status printess-status--warn', strings.convert ) );
		}

		// Options from the template, and what happens to their values.
		plan.options.forEach( function ( option ) {
			var block = element( 'div', 'printess-sync__option' );
			var unchanged = ! option.isNew && ! option.renamedFrom && ! option.added.length && ! option.renamed.length && ! option.removed.length && ! option.kept.length;

			if ( unchanged ) {
				box.append( element( 'p', 'printess-status printess-status--ok', format( strings.optionUnchanged, option.name ) ) );

				return;
			}

			var head = option.isNew ? format( strings.optionNew, option.name )
				: ( option.renamedFrom ? format( strings.optionRenamed, option.renamedFrom, option.name ) : format( strings.optionKept, option.name ) );

			block.append( element( 'p', 'printess-sync__option-title', head ) );

			if ( option.added.length && ! option.isNew ) {
				block.append( element( 'p', 'printess-status printess-status--ok', format( strings.valuesAdded, quoted( option.added ) ) ) );
			}

			if ( option.isNew ) {
				block.append( element( 'p', 'printess-field__help', format( strings.valuesNew, quoted( option.added ) ) ) );
			}

			option.renamed.forEach( function ( pair ) {
				block.append( element( 'p', 'printess-status printess-status--ok', format( strings.valueRenamed, pair[ 0 ], pair[ 1 ] ) ) );
			} );

			if ( option.removed.length || option.kept.length ) {
				block.append( removalHint( strings.hintValues ) );
			}

			option.removed.forEach( function ( value ) {
				block.append( toggle( format( strings.removeValue, value ), true, function ( remove ) {
					self.keepValue( option.name, value, ! remove );
				} ) );
			} );

			option.kept.forEach( function ( value ) {
				block.append( toggle( format( strings.removeValue, value ), false, function ( remove ) {
					self.keepValue( option.name, value, ! remove );
				} ) );
			} );

			if ( option.fromTemplate || option.removed.length || option.kept.length ) {
				box.append( block );
			}
		} );

		// Options no chosen field matches.
		if ( plan.removedOptions.length || plan.keptOptions.length ) {
			var options = element( 'div', 'printess-sync__option' );

			options.append( element( 'p', 'printess-sync__option-title', strings.otherOptions ) );
			options.append( removalHint( strings.hintOptions ) );

			plan.removedOptions.forEach( function ( option ) {
				options.append( toggle( format( strings.removeOption, option.name, option.values.join( ', ' ) ), true, function ( remove ) {
					self.keepIn( 'options', option.name, ! remove );
				} ) );
			} );

			plan.keptOptions.forEach( function ( name ) {
				options.append( toggle( format( strings.removeOption, name, '' ).replace( ' ()', '' ), false, function ( remove ) {
					self.keepIn( 'options', name, ! remove );
				} ) );
			} );

			box.append( options );
		}

		this.renderVariations( box );

		plan.notes.forEach( function ( note ) {
			if ( 'openNew' === note.type ) {
				box.append( element( 'p', 'printess-status printess-status--warn', format( strings.openNew, note.group ) ) );
			}

			if ( 'globalCase' === note.type ) {
				box.append( element( 'p', 'printess-status printess-status--warn', format( strings.globalCase, note.from, note.group, note.to ) ) );
			}
		} );
	};

	Sync.prototype.renderVariations = function ( box ) {
		var self = this;
		var variations = this.plan.variations;
		var block = element( 'div', 'printess-sync__option' );

		block.append( element( 'p', 'printess-sync__option-title', format( strings.variations, variations.existing ) ) );

		if ( variations.create.length ) {
			var created = element( 'details', 'printess-sync__details' );

			created.append( element( 'summary', '', format( strings.create, variations.create.length ) ) );

			var list = element( 'ul' );

			variations.create.forEach( function ( item ) {
				var text = item.label;

				if ( item.copyFrom ) {
					text = format( strings.createFrom, item.label, item.copyFrom );
				} else if ( item.price ) {
					text = format( strings.createPrice, item.label, item.price );
				}

				list.append( element( 'li', '', text ) );
			} );

			created.append( list );
			block.append( created );
		}

		// Without a price WooCommerce shows the product as out of stock: say so before applying.
		if ( variations.noPrice ) {
			var problem = element( 'div', 'printess-status printess-status--warn printess-sync__problem' );

			problem.append( element( 'p', '', this.plan.convert ? strings.noPriceConvert : format( strings.noPrice, variations.noPrice ) ) );
			block.append( problem );
		}

		if ( variations.missing > variations.create.length ) {
			block.append( element( 'p', 'printess-status printess-status--warn', format( strings.limit, variations.create.length, variations.missing ) ) );
		}

		if ( variations.update ) {
			block.append( element( 'p', 'printess-field__help', format( strings.update, variations.update ) ) );
		}

		if ( variations.delete.length || variations.kept.length ) {
			block.append( removalHint( strings.hintVariations ) );
		}

		variations.delete.forEach( function ( item ) {
			block.append( toggle( format( strings.deleteVariation, item.id, item.label ), true, function ( remove ) {
				self.keepIn( 'variations', item.id, ! remove );
			} ) );
		} );

		variations.kept.forEach( function ( item ) {
			block.append( toggle( format( strings.deleteVariation, item.id, item.label ), false, function ( remove ) {
				self.keepIn( 'variations', item.id, ! remove );
			} ) );
		} );

		if ( variations.merged.length ) {
			var merged = element( 'details', 'printess-sync__details' );

			merged.append( element( 'summary', '', format( strings.merged, variations.merged.length ) ) );

			var items = element( 'ul' );

			variations.merged.forEach( function ( item ) {
				items.append( element( 'li', '', format( strings.mergedInto, item.id, item.label, item.mergedInto ) ) );
			} );

			merged.append( items, element( 'p', 'printess-field__help', strings.mergedHelp ) );
			block.append( merged );
		}

		if ( ! variations.create.length && ! variations.update && ! variations.delete.length && ! variations.merged.length ) {
			block.append( element( 'p', 'printess-status printess-status--ok', strings.nothing ) );
		}

		box.append( block );
	};

	Sync.prototype.apply = function () {
		var self = this;
		var button = this.dialog.querySelector( '[data-printess-sync-apply]' );

		if ( ! this.selected || ! this.selected.length ) {
			return Promise.resolve();
		}

		button.disabled = true;
		this.status( strings.applying );

		return window.printessAdminRequest( '/product/sync', { method: 'POST', body: this.body( true ) } ).then( function ( payload ) {
			var done = ( payload.data && payload.data.applied ) || {};

			self.status( format( strings.applied, done.created || 0, done.updated || 0, done.deleted || 0 ), 'ok' );
			self.reload();
		} ).catch( function ( error ) {
			button.disabled = false;
			self.status( error.message || strings.failed, 'error' );
		} );
	};

	/** The attributes and variations panels only show what they were rendered with. */
	Sync.prototype.reload = function () {
		window.setTimeout( function () {
			window.location.reload();
		}, 600 );
	};

	function bind( card ) {
		if ( ! card.querySelector( '[data-printess-sync]' ) || card.printessSync ) {
			return;
		}

		var sync = new Sync( card );
		var actions = card.querySelector( '[data-printess-sync-actions]' );
		var control = document.getElementById( TEMPLATE_CONTROL );
		var warning = card.querySelector( '[data-printess-sync-unsaved]' );
		var form = card.closest( 'form' );
		var unsaved = form ? new Unsaved( form ) : null;

		card.printessSync = sync;

		function visibility() {
			actions.hidden = '' === currentTemplate();

			if ( warning && actions.hidden ) {
				warning.hidden = true;
			}
		}

		if ( control ) {
			control.addEventListener( 'change', function ( event ) {
				if ( event.target === control ) {
					visibility();
				}
			} );
		}

		visibility();

		card.querySelector( '[data-printess-sync-open]' ).addEventListener( 'click', function () {
			var blocked = !! ( unsaved && unsaved.any() );

			if ( warning ) {
				warning.hidden = ! blocked;
			}

			if ( ! blocked ) {
				sync.open();
			}
		} );
		sync.dialog.querySelector( '[data-printess-sync-cancel]' ).addEventListener( 'click', function () {
			sync.close();
		} );
		sync.dialog.querySelector( '[data-printess-sync-apply]' ).addEventListener( 'click', function () {
			sync.apply();
		} );
	}

	function start() {
		var ready = window.customElements && window.customElements.whenDefined
			? window.customElements.whenDefined( 'printess-select' )
			: Promise.resolve();

		ready.then( function () {
			document.querySelectorAll( '[data-printess-form-fields]' ).forEach( bind );
		} );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
