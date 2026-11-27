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
 * <printess-select> — a searchable dropdown whose search box lives inside the popup.
 *
 * A native <select> cannot hold a search field, and a search box parked above a closed
 * dropdown reads as a filter for the whole page rather than for the list. So the control
 * is a button that opens a panel, and the panel starts with its own search field.
 *
 * Markup:
 *   <printess-select name="..." value="..." placeholder="..." layout="list|grid"></printess-select>
 *
 * Options come from either:
 *   - element.options = [ { value, label, description, thumbnail, group } ]
 *   - element.loader  = async () => [ ... ]   (called on first open, re-callable via reload())
 *
 * Attributes:
 *   name              name of the hidden input that carries the value on submit
 *   value             current value
 *   placeholder       button text while nothing is selected
 *   search-placeholder  search field placeholder
 *   layout            "list" (default) or "grid" for thumbnail tiles
 *   allow-clear       show a "no selection" entry
 *   allow-custom      offer the typed term as a choice of its own, for values the
 *                     account list does not know yet
 *   empty-label       label of the "no selection" entry
 *   empty-value       the stored value that means "no selection" (e.g. "auto"), when the
 *                     absence of a choice is itself a value the server understands
 *   disabled
 *
 * Events:
 *   change  detail: { value, option }
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var MAX_RENDERED = 150;

	/**
	 * How long to wait after a keystroke before filtering.
	 *
	 * Short enough to feel immediate, long enough that a burst of typing produces one pass
	 * instead of one per character. The input itself is never blocked — it is native, and
	 * only the filtering and repaint are deferred.
	 */
	var SEARCH_DEBOUNCE_MS = 120;

	var uid = 0;

	function text( value ) {
		return null === value || undefined === value ? '' : String( value );
	}

	/**
	 * The text one option is searched against.
	 *
	 * Built once per option and kept in a Map rather than recomputed on every keystroke.
	 * Concatenating and lower-casing four fields is cheap for one option and the dominant
	 * cost of a search once a list runs to thousands of them, which is exactly when a
	 * merchant is relying on the search box.
	 */
	function haystack( cache, option ) {
		var value = cache.get( option );

		if ( undefined === value ) {
			value = ( text( option.label ) + ' ' + text( option.value ) + ' ' + text( option.description ) + ' ' + text( option.group ) ).toLowerCase();
			cache.set( option, value );
		}

		return value;
	}

	function matches( cache, option, words ) {
		if ( 0 === words.length ) {
			return true;
		}

		var text_ = haystack( cache, option );

		for ( var i = 0; i < words.length; i++ ) {
			if ( -1 === text_.indexOf( words[ i ] ) ) {
				return false;
			}
		}

		return true;
	}

	class PrintessSelect extends HTMLElement {
		constructor() {
			super();

			this._options = [];
			this._loader = null;
			this._loaded = false;
			this._loading = false;
			this._error = '';
			this._open = false;
			this._term = '';
			this._pendingTerm = '';
			this._rawTerm = '';
			this._pendingRaw = '';
			this._filterHandle = null;
			this._haystacks = new Map();
			this._activeIndex = -1;
			this._visible = [];
			this._id = 'printess-select-' + ( ++uid );
		}

		static get observedAttributes() {
			return [ 'value', 'placeholder', 'disabled' ];
		}

		/* ---------------------------------------------------------------- data */

		get options() {
			return this._options;
		}

		set options( list ) {
			this._options = Array.isArray( list ) ? list : [];
			this._haystacks = new Map();
			this._loaded = true;
			this._error = '';
			this.render();
		}

		get loader() {
			return this._loader;
		}

		set loader( fn ) {
			this._loader = 'function' === typeof fn ? fn : null;
			this._loaded = false;
		}

		get value() {
			return text( this.getAttribute( 'value' ) );
		}

		set value( next ) {
			if ( text( next ) === this.value ) {
				return;
			}

			this.setAttribute( 'value', text( next ) );
		}

		/**
		 * The stored value that stands for "nothing selected", if there is one.
		 *
		 * Some settings express "let the system decide" as a real value rather than as an
		 * empty string: the editor language stores "auto". Without this the control would
		 * render "auto" as an unrecognised stored value instead of as the empty choice.
		 */
		get emptyValue() {
			return this.hasAttribute( 'empty-value' ) ? text( this.getAttribute( 'empty-value' ) ) : '';
		}

		get isEmptySelection() {
			return this.value === this.emptyValue || '' === this.value;
		}

		get selectedOption() {
			if ( this.isEmptySelection ) {
				return null;
			}

			var value = this.value;

			return this._options.find( function ( option ) {
				return text( option.value ) === value;
			} ) || null;
		}

		/** Forces the loader to run again the next time the panel opens. */
		reload() {
			this._loaded = false;
			this._options = [];
			this._haystacks = new Map();
			this._error = '';

			if ( this._open ) {
				this.ensureLoaded();
			}
		}

		/* --------------------------------------------------------- lifecycle */

		connectedCallback() {
			if ( this._built ) {
				return;
			}

			this._built = true;
			this.build();

			if ( ! this.hasAttribute( 'value' ) && this._input.value ) {
				this.setAttribute( 'value', this._input.value );
			}

			this.render();
		}

		attributeChangedCallback() {
			if ( this._built ) {
				this.render();
			}
		}

		/**
		 * Lets go of everything outside the element when it is taken out of the document.
		 *
		 * The variations metabox replaces its rows wholesale on every load, save and page
		 * change, so this happens routinely rather than exceptionally. An element removed
		 * while open would otherwise leave a document-level pointer listener behind and a
		 * timer pointing at a list nobody can see.
		 */
		disconnectedCallback() {
			if ( this._built ) {
				this.close();
			}
		}

		build() {
			this.classList.add( 'printess-select' );

			/*
			 * Progressive enhancement. The server renders a real text input inside the
			 * element; if this script never runs — a JS error elsewhere on the page, a
			 * blocked asset — that input stays visible and the field remains editable and
			 * saveable. Here it is demoted to the hidden carrier of the value.
			 */
			this._input = this.querySelector( 'input[data-printess-value]' );

			if ( this._input ) {
				this._input.removeAttribute( 'class' );
			} else {
				this._input = document.createElement( 'input' );
				this._input.name = this.getAttribute( 'name' ) || '';
			}

			/*
			 * Read before the input is hidden: `labels` is null for a hidden input, and the
			 * label has to be repointed below.
			 */
			var labels = this._input.labels ? Array.prototype.slice.call( this._input.labels ) : [];

			this._input.type = 'hidden';

			this._button = document.createElement( 'button' );
			this._button.type = 'button';
			this._button.className = 'printess-select__button';
			this._button.setAttribute( 'aria-haspopup', 'listbox' );
			this._button.setAttribute( 'aria-expanded', 'false' );

			/*
			 * The server puts the id on the text input, so a label works before this script
			 * runs. Once the input is hidden that id has to go somewhere focusable, but it
			 * must not go on the button: other code looks a control up by id and then reads
			 * `.value` and listens for `change`, and a button answers neither. So the id
			 * moves to the element itself — which does have both — the button gets a derived
			 * one, and the label is repointed at the button.
			 */
			if ( this._input.id ) {
				var fieldId = this._input.id;

				this._input.removeAttribute( 'id' );
				this.id = fieldId;
				this._button.id = fieldId + '-button';

				labels.forEach( function ( label ) {
					label.htmlFor = this._button.id;
				}.bind( this ) );
			}

			this._panel = document.createElement( 'div' );
			this._panel.className = 'printess-select__panel';
			this._panel.hidden = true;

			this._search = document.createElement( 'input' );
			this._search.type = 'search';
			this._search.className = 'printess-select__search';
			this._search.setAttribute( 'autocomplete', 'off' );
			this._search.setAttribute( 'aria-controls', this._id );
			this._search.placeholder = this.getAttribute( 'search-placeholder' ) || 'Search';

			this._list = document.createElement( 'div' );
			this._list.className = 'printess-select__list';
			this._list.id = this._id;
			this._list.setAttribute( 'role', 'listbox' );

			this._status = document.createElement( 'p' );
			this._status.className = 'printess-select__status';

			this._panel.append( this._search, this._list, this._status );

			if ( ! this._input.parentNode ) {
				this.append( this._input );
			}

			this.append( this._button, this._panel );

			this._button.addEventListener( 'click', this.toggle.bind( this ) );
			this._button.addEventListener( 'keydown', this.onButtonKeydown.bind( this ) );
			this._search.addEventListener( 'input', this.onSearch.bind( this ) );
			this._search.addEventListener( 'keydown', this.onSearchKeydown.bind( this ) );
			this._list.addEventListener( 'click', this.onListClick.bind( this ) );

			this._onDocumentPointer = this.onDocumentPointer.bind( this );
		}

		/* ------------------------------------------------------------- opening */

		toggle() {
			if ( this._open ) {
				this.close();
			} else {
				this.open();
			}
		}

		open() {
			if ( this._open || this.hasAttribute( 'disabled' ) ) {
				return;
			}

			this._open = true;
			this._panel.hidden = false;
			this._button.setAttribute( 'aria-expanded', 'true' );
			this.classList.add( 'is-open' );
			document.addEventListener( 'pointerdown', this._onDocumentPointer, true );

			this.ensureLoaded();
			this._term = '';
			this._pendingTerm = '';
			this._rawTerm = '';
			this._pendingRaw = '';
			this.render();
			this.place( true );

			// The search field takes focus, so typing filters immediately on open. It is
			// cleared rather than preselected, so what it shows always matches what is listed.
			this._search.value = '';
			this._search.focus();
		}

		close() {
			if ( ! this._open ) {
				return;
			}

			if ( null !== this._filterHandle ) {
				window.clearTimeout( this._filterHandle );
				this._filterHandle = null;
			}

			this._open = false;
			this._panel.hidden = true;
			this.classList.remove( 'is-above' );
			this._button.setAttribute( 'aria-expanded', 'false' );
			this._button.removeAttribute( 'aria-activedescendant' );
			this.classList.remove( 'is-open' );
			this._activeIndex = -1;
			document.removeEventListener( 'pointerdown', this._onDocumentPointer, true );
		}

		onDocumentPointer( event ) {
			if ( ! this.contains( event.target ) ) {
				this.close();
			}
		}

		ensureLoaded() {
			if ( this._loaded || this._loading || ! this._loader ) {
				return;
			}

			this._loading = true;
			this._error = '';
			this.render();

			Promise.resolve()
				.then( this._loader )
				.then( function ( list ) {
					this._options = Array.isArray( list ) ? list : [];
					this._haystacks = new Map();
					this._loaded = true;
				}.bind( this ) )
				.catch( function ( error ) {
					this._error = error && error.message ? error.message : 'Could not load the list.';
				}.bind( this ) )
				.finally( function () {
					this._loading = false;
					this.render();

					// The list has its real height now; the direction chosen on open stays.
					this.place( false );
				}.bind( this ) );
		}

		/**
		 * Keeps the open panel inside what can actually be seen.
		 *
		 * The panel is absolutely positioned, so any ancestor with `overflow: hidden` cuts it
		 * off — WooCommerce's product data box is one (`.panel-wrap.product_data`), and a
		 * control near its bottom opened into nothing. So the space is measured against the
		 * viewport and every clipping ancestor, the panel opens upwards when there is more
		 * room above, and the list is shortened to fit whichever side it opens on.
		 *
		 * The direction is decided when the panel opens and kept while it is open, so the
		 * list does not jump from one side to the other as the merchant types.
		 *
		 * @param {boolean} decide Whether to choose the direction, or only fit the height.
		 */
		place( decide ) {
			if ( ! this._open || ! this._list ) {
				return;
			}

			var top = 0;
			var bottom = window.innerHeight;

			for ( var node = this.parentElement; node && node !== document.documentElement; node = node.parentElement ) {
				var style = window.getComputedStyle( node );

				if ( /(hidden|clip|auto|scroll)/.test( style.overflowY + ' ' + style.overflow ) ) {
					var box = node.getBoundingClientRect();

					top = Math.max( top, box.top );
					bottom = Math.min( bottom, box.bottom );
				}
			}

			var button = this._button.getBoundingClientRect();
			var gap = 8;
			var below = bottom - button.bottom - gap;
			var above = button.top - top - gap;

			this._list.style.maxHeight = '';

			var chrome = this._panel.offsetHeight - this._list.offsetHeight;

			if ( decide ) {
				this.classList.toggle( 'is-above', this._panel.offsetHeight > below && above > below );
			}

			var room = this.classList.contains( 'is-above' ) ? above : below;

			this._list.style.maxHeight = Math.max( 120, Math.min( 320, room - chrome ) ) + 'px';
		}

		/* ------------------------------------------------------------ keyboard */

		onButtonKeydown( event ) {
			if ( 'ArrowDown' === event.key || 'Enter' === event.key || ' ' === event.key ) {
				event.preventDefault();
				this.open();
			}
		}

		onSearch() {
			this.scheduleFilter();
		}

		/**
		 * Queues a filter pass, collapsing everything typed in the meantime into one.
		 *
		 * While a pass is already pending, further keystrokes only update the term — they do
		 * not queue more work and they do not push the pending pass further out. The pass
		 * that eventually runs reads whatever was typed last, so a burst of typing costs one
		 * pass per interval rather than one per character, and the list cannot fall further
		 * behind the faster someone types.
		 *
		 * Note this is a throttle, not a debounce: the difference matters here because a
		 * debounce shows nothing at all until typing stops, which on a long list reads as the
		 * control having hung.
		 */
		scheduleFilter() {
			this._pendingRaw = this._search.value.trim();
			this._pendingTerm = this._pendingRaw.toLowerCase();

			if ( null !== this._filterHandle || this._pendingTerm === this._term ) {
				return;
			}

			this._filterHandle = window.setTimeout( this.runFilter.bind( this ), SEARCH_DEBOUNCE_MS );
		}

		runFilter() {
			this._filterHandle = null;
			this._term = this._pendingTerm;
			this._rawTerm = this._pendingRaw;

			this._activeIndex = -1;
			this.paintPanel();
			this._activeIndex = this._visible.length ? 0 : -1;
			this.paintActive();
		}

		/**
		 * Runs any pending filter right now.
		 *
		 * Pressing Enter or an arrow key must act on what the term says, not on the list as
		 * it was two hundred milliseconds ago, so those paths flush first.
		 */
		flushFilter() {
			if ( null === this._filterHandle ) {
				return;
			}

			window.clearTimeout( this._filterHandle );
			this.runFilter();
		}

		onSearchKeydown( event ) {
			if ( -1 !== [ 'ArrowDown', 'ArrowUp', 'Home', 'End', 'Enter' ].indexOf( event.key ) ) {
				this.flushFilter();
			}

			switch ( event.key ) {
				case 'ArrowDown':
					event.preventDefault();
					this.moveActive( 1 );
					break;

				case 'ArrowUp':
					event.preventDefault();
					this.moveActive( -1 );
					break;

				case 'Home':
					event.preventDefault();
					this.setActive( 0 );
					break;

				case 'End':
					event.preventDefault();
					this.setActive( this._visible.length - 1 );
					break;

				case 'Enter':
					event.preventDefault();
					this.commitActive();
					break;

				case 'Escape':
					event.preventDefault();
					this.close();
					this._button.focus();
					break;

				case 'Tab':
					this.close();
					break;
			}
		}

		moveActive( delta ) {
			if ( ! this._visible.length ) {
				return;
			}

			var next = this._activeIndex + delta;

			if ( next < 0 ) {
				next = this._visible.length - 1;
			} else if ( next >= this._visible.length ) {
				next = 0;
			}

			this.setActive( next );
		}

		setActive( index ) {
			this._activeIndex = index;
			this.paintActive();
		}

		commitActive() {
			var option = this._visible[ this._activeIndex ];

			if ( option ) {
				this.select( option );
			}
		}

		onListClick( event ) {
			var row = event.target.closest( '[data-index]' );

			if ( ! row ) {
				return;
			}

			var option = this._visible[ Number( row.dataset.index ) ];

			if ( option ) {
				this.select( option );
			}
		}

		select( option ) {
			this.value = option.isEmpty ? this.emptyValue : text( option.value );
			this.close();
			this._button.focus();

			/*
			 * A native `change` from the input that actually carries the value, as well as
			 * the element's own event.
			 *
			 * Host screens listen for form events on form controls, not on custom elements.
			 * WooCommerce's variations metabox is the case that forced this: it enables its
			 * Save button from a delegated `change input` handler bound to `:input` inside a
			 * variation row. Setting `.value` from script fires nothing, so without this the
			 * merchant picks a template, the Save button stays disabled, and the choice is
			 * silently discarded.
			 */
			this._input.dispatchEvent( new Event( 'change', { bubbles: true } ) );

			this.dispatchEvent( new CustomEvent( 'change', {
				bubbles: true,
				detail: { value: this.value, option: option },
			} ) );
		}

		/* ------------------------------------------------------------ painting */

		render() {
			if ( ! this._built ) {
				return;
			}

			this._input.name = this.getAttribute( 'name' ) || '';
			this._input.value = this.value;
			this._button.disabled = this.hasAttribute( 'disabled' );

			this.paintButton();

			if ( this._open ) {
				this.paintPanel();
			}
		}

		paintButton() {
			var selected = this.selectedOption;
			var placeholder = this.getAttribute( 'placeholder' ) || 'Choose…';

			this._button.textContent = '';

			if ( selected && selected.thumbnail ) {
				var thumb = document.createElement( 'img' );
				thumb.className = 'printess-select__thumb';
				thumb.src = selected.thumbnail;
				thumb.alt = '';
				thumb.loading = 'lazy';
				this._button.append( thumb );
			}

			var label = document.createElement( 'span' );
			label.className = 'printess-select__label';

			if ( selected ) {
				label.textContent = text( selected.label || selected.value );
			} else if ( ! this.isEmptySelection ) {
				// A stored value whose option is not in the list — a template that was
				// renamed or deleted in Printess. Show it rather than looking empty.
				label.textContent = this.value;
				label.classList.add( 'is-unknown' );
			} else {
				label.textContent = placeholder;
				label.classList.add( 'is-placeholder' );
			}

			this._button.append( label );
		}

		/**
		 * The typed term offered as a value of its own, for `allow-custom` controls.
		 *
		 * Accepting the term on Enter alone is not a feature anyone can find: the list says
		 * nothing matches, and there is no reason to believe the key would do anything. So
		 * the term becomes an ordinary row at the top of the list, clickable and reachable
		 * with the arrow keys like every other entry.
		 *
		 * @return {?Object} The row, or null when there is nothing to offer.
		 */
		customOption() {
			if ( ! this.hasAttribute( 'allow-custom' ) || '' === this._rawTerm ) {
				return null;
			}

			var term = this._term;
			var known = this._options.some( function ( option ) {
				return text( option.value ).toLowerCase() === term;
			} );

			if ( known ) {
				return null;
			}

			var strings = window.printessSelectStrings || {};

			return {
				value: this._rawTerm,
				label: ( strings.useTyped || 'Use “%s”' ).replace( '%s', this._rawTerm ),
				isCustom: true,
			};
		}

		paintPanel() {
			var self = this;
			var words = '' === this._term ? [] : this._term.split( /\s+/ );
			var cache = this._haystacks;

			this._visible = this._options.filter( function ( option ) {
				return matches( cache, option, words );
			} );

			// The current selection always stays reachable, even when the term excludes it.
			var selected = this.selectedOption;


			if ( selected && -1 === this._visible.indexOf( selected ) ) {
				this._visible.unshift( selected );
			}

			var custom = this.customOption();

			if ( custom ) {
				this._visible.unshift( custom );
			}

			// The clear entry belongs to the unfiltered list. While a term is being typed it
			// matches nothing that was typed, and leaving it at the top would make Enter
			// clear the field just as someone finishes typing a name.
			if ( this.hasAttribute( 'allow-clear' ) && '' === this._term ) {
				this._visible.unshift( {
					value: '',
					label: this.getAttribute( 'empty-label' ) || 'No selection',
					isEmpty: true,
				} );
			}

			var total = this._visible.length;
			var shown = this._visible.slice( 0, MAX_RENDERED );

			this._list.textContent = '';
			this._list.dataset.layout = this.getAttribute( 'layout' ) || 'list';

			var lastGroup = null;

			shown.forEach( function ( option, index ) {
				if ( option.group && option.group !== lastGroup ) {
					lastGroup = option.group;

					var heading = document.createElement( 'div' );
					heading.className = 'printess-select__group';
					heading.textContent = text( option.group );
					self._list.append( heading );
				}

				self._list.append( self.buildRow( option, index ) );
			} );

			this._visible = shown;
			this.paintStatus( total, shown.length );

			if ( this._activeIndex >= shown.length ) {
				this._activeIndex = shown.length ? 0 : -1;
			}

			this.paintActive();
		}

		buildRow( option, index ) {
			var row = document.createElement( 'div' );
			row.className = 'printess-select__option';
			row.dataset.index = String( index );
			row.id = this._id + '-option-' + index;
			row.setAttribute( 'role', 'option' );
			row.setAttribute(
				'aria-selected',
				( option.isEmpty ? this.isEmptySelection : text( option.value ) === this.value ) ? 'true' : 'false'
			);

			if ( option.isEmpty ) {
				row.classList.add( 'is-empty-choice' );
			}

			if ( option.isCustom ) {
				row.classList.add( 'is-custom-choice' );
			}

			if ( option.thumbnail ) {
				var thumb = document.createElement( 'img' );
				thumb.className = 'printess-select__thumb';
				thumb.src = option.thumbnail;
				thumb.alt = '';
				thumb.loading = 'lazy';
				row.append( thumb );
			}

			var body = document.createElement( 'span' );
			body.className = 'printess-select__option-body';

			var label = document.createElement( 'span' );
			label.className = 'printess-select__option-label';
			label.textContent = text( option.label || option.value );
			body.append( label );

			if ( option.description ) {
				var description = document.createElement( 'span' );
				description.className = 'printess-select__option-description';
				description.textContent = text( option.description );
				body.append( description );
			}

			row.append( body );

			return row;
		}

		paintStatus( total, shown ) {
			var strings = window.printessSelectStrings || {};

			if ( this._loading ) {
				this._status.textContent = strings.loading || 'Loading…';
				this._status.hidden = false;

				return;
			}

			if ( this._error ) {
				this._status.textContent = this._error;
				this._status.hidden = false;
				this._status.classList.add( 'is-error' );

				return;
			}

			this._status.classList.remove( 'is-error' );

			if ( 0 === total ) {
				this._status.textContent = strings.noResults || 'Nothing matches your search.';
				this._status.hidden = false;

				return;
			}

			if ( shown < total ) {
				this._status.textContent = ( strings.truncated || 'Showing %1$d of %2$d. Keep typing to narrow it down.' )
					.replace( '%1$d', shown )
					.replace( '%2$d', total );
				this._status.hidden = false;

				return;
			}

			this._status.hidden = true;
		}

		paintActive() {
			var rows = this._list.querySelectorAll( '[data-index]' );

			rows.forEach( function ( row, index ) {
				row.classList.toggle( 'is-active', index === this._activeIndex );
			}.bind( this ) );

			var active = rows[ this._activeIndex ];

			if ( active ) {
				this._search.setAttribute( 'aria-activedescendant', active.id );

				// Keeping the highlighted row in view is a nicety; it must never be the
				// reason the list fails to paint.
				if ( 'function' === typeof active.scrollIntoView ) {
					active.scrollIntoView( { block: 'nearest' } );
				}
			} else {
				this._search.removeAttribute( 'aria-activedescendant' );
			}
		}
	}

	if ( ! window.customElements.get( 'printess-select' ) ) {
		window.customElements.define( 'printess-select', PrintessSelect );
	}
}() );
