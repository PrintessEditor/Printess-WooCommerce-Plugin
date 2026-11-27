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
 * The merge templates and layout snippets editor, on the product screen and in each variation.
 *
 * The rows are rendered on the server as ordinary form fields, so they save even when this
 * script never runs. What it adds:
 *
 * - the template or layout snippet as a picker, chosen by the row's "Merge as" mode — templates
 *   from the account, or layout snippets narrowed by a tag and a keyword, which are only
 *   filters and are never posted;
 * - the merged template's documents as a picker (the document belongs to the **incoming**
 *   template, not to the product's);
 * - the stored snippets' titles and thumbnails instead of their raw ids;
 * - notes for the mistakes that fail silently in the editor: a template name in a snippet mode,
 *   a snippet in template mode, a layout snippet left on spread 0.
 *
 * Inside the variations metabox, adding or removing a row fires a native `change` from a form
 * field of that variation, because WooCommerce only enables its Save button on one.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var strings = window.printessMergeStrings || {};
	var SNIPPET_PREFIX = 'sid~';

	var templatesPromise = null;
	var tagsPromise = null;
	var documentsByTemplate = {};
	var added = 0;

	function request( path, options ) {
		if ( 'function' !== typeof window.printessAdminRequest ) {
			return Promise.reject( new Error( 'printessAdminRequest is missing' ) );
		}

		return window.printessAdminRequest( path, options );
	}

	function post( path, body ) {
		return request( path, { method: 'POST', body: JSON.stringify( body ) } ).then( function ( payload ) {
			return payload.data || [];
		} );
	}

	/** Remembers a list for the page, and forgets it again when loading failed. */
	function once( load, forget ) {
		return load().catch( function ( error ) {
			forget();
			throw error;
		} );
	}

	function templates() {
		if ( ! templatesPromise ) {
			templatesPromise = once( function () {
				return request( '/catalog/templates' ).then( function ( payload ) {
					return payload.data || [];
				} );
			}, function () {
				templatesPromise = null;
			} );
		}

		return templatesPromise;
	}

	function tags() {
		if ( ! tagsPromise ) {
			tagsPromise = once( function () {
				return request( '/catalog/layout-snippet-tags' ).then( function ( payload ) {
					return ( payload.data || [] ).map( function ( tag ) {
						return {
							value: tag.value,
							label: tag.label,
							group: tag.global ? strings.global : strings.account,
						};
					} ).sort( function ( a, b ) {
						// The account's own tags first: those are the ones made for this shop.
						return ( a.group === strings.global ) - ( b.group === strings.global );
					} );
				} );
			}, function () {
				tagsPromise = null;
			} );
		}

		return tagsPromise;
	}

	function documents( template ) {
		if ( ! template || isSnippet( template ) ) {
			return Promise.resolve( [] );
		}

		if ( ! documentsByTemplate[ template ] ) {
			documentsByTemplate[ template ] = once( function () {
				return request( '/catalog/template-form-fields?template=' + encodeURIComponent( template ) ).then( function ( payload ) {
					return ( payload.data && payload.data.documents ) || [];
				} );
			}, function () {
				delete documentsByTemplate[ template ];
			} );
		}

		return documentsByTemplate[ template ];
	}

	function isSnippet( value ) {
		return 0 === String( value || '' ).indexOf( SNIPPET_PREFIX );
	}

	/** The id inside a snippet reference, so `~gid` or its absence cannot make two differ. */
	function snippetId( value ) {
		var parts = String( value || '' ).split( '~' );

		return 'sid' === parts[ 0 ] ? ( parts[ 1 ] || '' ) : parts[ 0 ];
	}

	function part( row, name ) {
		return row.querySelector( '[data-printess-mt="' + name + '"]' );
	}

	function familyOf( mode ) {
		return 'merge' === mode || ! mode ? 'merge' : 'snippet';
	}

	/**
	 * Tells WooCommerce that this variation changed, from a form field it watches.
	 */
	function announce( card ) {
		var marker = card.querySelector( '[data-printess-mt-marker]' );

		if ( marker ) {
			marker.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
	}

	function setNote( row, text ) {
		var notes = part( row, 'notes' );

		if ( ! notes ) {
			return;
		}

		notes.textContent = text || '';
		notes.hidden = ! text;
	}

	function refreshNotes( row ) {
		var family = row.dataset.family;
		var name = part( row, 'name' );
		var spread = part( row, 'spread' );
		var value = name ? String( name.value || '' ).trim() : '';
		var spreadValue = spread ? String( spread.value || '' ).trim() : '';

		if ( 'snippet' === family && value && ! isSnippet( value ) ) {
			setNote( row, strings.notSnippet );
		} else if ( 'merge' === family && isSnippet( value ) ) {
			setNote( row, strings.isSnippet );
		} else if ( 'snippet' === family && ! value && ! row.printessTag ) {
			setNote( row, strings.needsTag );
		} else if ( 'snippet' === family && value && ( '' === spreadValue || '0' === spreadValue ) ) {
			setNote( row, strings.spreadZero );
		} else {
			setNote( row, '' );
		}
	}

	/**
	 * Builds the snippet filters once, the first time a row is in a snippet mode.
	 */
	function filters( row ) {
		var cell = part( row, 'filters' );

		if ( ! cell || cell.dataset.printessBuilt ) {
			return cell;
		}

		cell.dataset.printessBuilt = '1';

		var tag = picker( strings.tag, strings.chooseTag );
		var keyword = picker( strings.keyword, strings.anyKeyword );

		tag.select.loader = tags;
		keyword.select.setAttribute( 'allow-clear', '' );
		keyword.select.setAttribute( 'empty-label', strings.anyKeyword || '' );
		keyword.select.options = [];

		cell.appendChild( tag.wrap );
		cell.appendChild( keyword.wrap );

		tag.select.addEventListener( 'change', function ( event ) {
			if ( event.target !== tag.select || ! event.detail ) {
				return;
			}

			row.printessTag = tag.select.value;
			row.printessKeyword = '';
			keyword.select.value = '';
			keyword.select.options = [];
			part( row, 'name' ).reload();
			refreshNotes( row );
		} );

		keyword.select.addEventListener( 'change', function ( event ) {
			if ( event.target !== keyword.select || ! event.detail ) {
				return;
			}

			row.printessKeyword = keyword.select.value;
			part( row, 'name' ).reload();
		} );

		row.printessKeywordPicker = keyword.select;

		return cell;
	}

	/**
	 * An unnamed picker with its label. Unnamed, so it is never posted.
	 */
	function picker( label, placeholder ) {
		var wrap = document.createElement( 'div' );
		var caption = document.createElement( 'span' );
		var select = document.createElement( 'printess-select' );

		wrap.className = 'printess-mt-row__filter';
		caption.className = 'printess-field__label';
		caption.textContent = label || '';
		select.setAttribute( 'placeholder', placeholder || '' );
		select.setAttribute( 'search-placeholder', placeholder || '' );

		wrap.appendChild( caption );
		wrap.appendChild( select );

		return { wrap: wrap, select: select };
	}

	/**
	 * The snippets for the row's tag and keyword, with the keyword choices refilled from them.
	 */
	function snippets( row ) {
		if ( ! row.printessTag ) {
			return Promise.resolve( row.printessResolved ? [ row.printessResolved ] : [] );
		}

		return post( '/catalog/layout-snippets', {
			tags: [ row.printessTag ],
			keywords: row.printessKeyword ? [ row.printessKeyword ] : [],
		} ).then( function ( list ) {
			if ( ! row.printessKeyword && row.printessKeywordPicker ) {
				var keywords = {};

				list.forEach( function ( snippet ) {
					( snippet.keywords || [] ).forEach( function ( word ) {
						keywords[ word ] = true;
					} );
				} );

				row.printessKeywordPicker.options = Object.keys( keywords ).sort().map( function ( word ) {
					return { value: word, label: word };
				} );
			}

			return list.map( function ( snippet ) {
				return {
					value: snippet.value,
					label: snippet.label,
					thumbnail: snippet.thumbnail,
					description: snippetId( snippet.value ),
				};
			} );
		} );
	}

	/**
	 * Points the row's pickers at the right lists for its mode.
	 */
	function applyFamily( row ) {
		var family = row.dataset.family;
		var name = part( row, 'name' );
		var label = part( row, 'name-label' );
		var cell = 'snippet' === family ? filters( row ) : part( row, 'filters' );

		if ( cell ) {
			cell.hidden = 'snippet' !== family;
		}

		if ( label ) {
			label.textContent = 'snippet' === family ? strings.snippet : strings.template;
		}

		if ( name ) {
			name.setAttribute( 'placeholder', 'snippet' === family ? strings.chooseSnippet : strings.chooseTemplate );
			name.loader = 'snippet' === family
				? function () {
					return snippets( row );
				}
				: templates;

			if ( 'snippet' === family && row.printessResolved && ! row.printessTag ) {
				name.options = [ row.printessResolved ];
			}
		}
	}

	function enhanceRow( card, row ) {
		if ( row.dataset.printessBound ) {
			return;
		}

		row.dataset.printessBound = '1';

		var mode = part( row, 'mode' );
		var name = part( row, 'name' );
		var doc = part( row, 'document' );
		var remove = part( row, 'remove' );

		row.dataset.family = familyOf( mode ? mode.value : '' );
		applyFamily( row );

		if ( doc ) {
			doc.loader = function () {
				return 'merge' === row.dataset.family ? documents( name ? String( name.value || '' ).trim() : '' ) : Promise.resolve( [] );
			};
		}

		if ( mode ) {
			mode.addEventListener( 'change', function () {
				var family = familyOf( mode.value );

				if ( family !== row.dataset.family ) {
					// A template name is not a snippet and the other way round: start the choice over.
					row.dataset.family = family;
					row.printessResolved = null;

					if ( name ) {
						name.value = '';
						name.reload();
					}

					if ( doc ) {
						doc.value = '';
						doc.reload();
					}

					applyFamily( row );
				}

				refreshNotes( row );
			} );
		}

		if ( name ) {
			name.addEventListener( 'change', function ( event ) {
				if ( event.target !== name ) {
					return;
				}

				if ( doc ) {
					doc.reload();
				}

				refreshNotes( row );

				// A snippet picked from the list is already the API's own reference.
				var picked = event.detail && event.detail.option && ! event.detail.option.isCustom;

				if ( 'snippet' === row.dataset.family && ! picked ) {
					canonicalize( row );
				}
			} );
		}

		row.addEventListener( 'input', function ( event ) {
			if ( event.target === part( row, 'spread' ) ) {
				refreshNotes( row );
			}
		} );

		if ( remove ) {
			remove.addEventListener( 'click', function () {
				row.remove();
				announce( card );
			} );
		}

		refreshNotes( row );
	}

	/**
	 * Rewrites a pasted snippet id into the reference the editor needs.
	 *
	 * A bare id, or a global snippet without `~gid`, merges nothing and reports nothing. The
	 * API knows which snippets are global, so it is asked rather than the merchant.
	 */
	function canonicalize( row ) {
		var name = part( row, 'name' );
		var value = name ? String( name.value || '' ).trim() : '';
		var id = snippetId( value );

		if ( ! id || ! /^[A-Za-z0-9_-]{8,}$/.test( id ) ) {
			return Promise.resolve();
		}

		return post( '/catalog/layout-snippets/by-id', { ids: [ id ] } ).then( function ( list ) {
			var found = list[ 0 ];

			// The merchant may have chosen something else while this was on its way.
			if ( ! found || String( name.value || '' ).trim() !== value ) {
				return;
			}

			row.printessResolved = {
				value: found.value,
				label: found.label,
				thumbnail: found.thumbnail,
				description: snippetId( found.value ),
			};

			if ( found.value !== value ) {
				name.value = found.value;
			}

			if ( ! row.printessTag ) {
				name.options = [ row.printessResolved ];
			}

			refreshNotes( row );
		} ).catch( function () {
			// The value stays as typed; the note says what is wrong with it.
		} );
	}

	/**
	 * Shows stored snippets by title and thumbnail, with one request for the whole screen.
	 */
	function resolveSnippets( rows ) {
		var pending = rows.filter( function ( row ) {
			var name = part( row, 'name' );

			return ! row.printessResolveAsked && name && isSnippet( name.value );
		} );

		if ( ! pending.length ) {
			return Promise.resolve();
		}

		pending.forEach( function ( row ) {
			row.printessResolveAsked = true;
		} );

		var ids = pending.map( function ( row ) {
			return part( row, 'name' ).value;
		} );

		return post( '/catalog/layout-snippets/by-id', { ids: ids } ).then( function ( list ) {
			var byId = {};

			list.forEach( function ( snippet ) {
				byId[ snippetId( snippet.value ) ] = snippet;
			} );

			pending.forEach( function ( row ) {
				var name = part( row, 'name' );
				var found = byId[ snippetId( name.value ) ];

				if ( ! found ) {
					return;
				}

				// Under the stored value, which may lack a `~gid` the API now reports.
				row.printessResolved = {
					value: name.value,
					label: found.label,
					thumbnail: found.thumbnail,
					description: snippetId( found.value ),
				};

				if ( 'snippet' === row.dataset.family && ! row.printessTag ) {
					name.options = [ row.printessResolved ];
				}
			} );
		} ).catch( function () {
			// Only cosmetic: the stored value is still shown and still saved.
		} );
	}

	function addRow( card ) {
		var template = card.querySelector( '[data-printess-mt-template]' );
		var list = card.querySelector( '[data-printess-mt-rows]' );

		if ( ! template || ! list ) {
			return;
		}

		added += 1;

		var holder = document.createElement( 'div' );
		holder.innerHTML = template.innerHTML.split( '__INDEX__' ).join( 'new' + added );

		var row = holder.querySelector( '[data-printess-mt-row]' );

		if ( ! row ) {
			return;
		}

		// Inserted before it is enhanced, so the custom elements in it are already upgraded.
		list.append( row );
		enhanceRow( card, row );
		announce( card );

		var button = row.querySelector( '.printess-select__button' );

		if ( button ) {
			button.focus();
		}
	}

	/** Cards already wired, so a second start cannot double every listener. */
	var started = new WeakSet();

	function attach( root ) {
		var rows = [];

		( root || document ).querySelectorAll( '[data-printess-merge]' ).forEach( function ( card ) {
			if ( started.has( card ) ) {
				return;
			}

			started.add( card );

			card.querySelectorAll( '[data-printess-mt-rows] [data-printess-mt-row]' ).forEach( function ( row ) {
				enhanceRow( card, row );
				rows.push( row );
			} );

			var add = card.querySelector( '[data-printess-mt-add]' );

			if ( add ) {
				add.addEventListener( 'click', function () {
					addRow( card );
				} );
			}
		} );

		return resolveSnippets( rows );
	}

	function start() {
		// Properties set on a custom element before it is upgraded shadow its accessors.
		var ready = window.customElements && window.customElements.whenDefined
			? window.customElements.whenDefined( 'printess-select' )
			: Promise.resolve();

		ready.then( function () {
			attach( document );
		} );
	}

	// The variations metabox swaps its rows in later; `product-variations.js` calls this then.
	window.printessMergeAttach = function ( root ) {
		var ready = window.customElements && window.customElements.whenDefined
			? window.customElements.whenDefined( 'printess-select' )
			: Promise.resolve();

		return ready.then( function () {
			return attach( root );
		} );
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
