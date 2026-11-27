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
 * The approve, check and restart actions on a personalized order line, "Approve all lines", the
 * question before "Edit design" opens a line that is in production (step 12), and the "Produce
 * again" dialog.
 *
 * "Produce again" replaces Restart on every dropship line, and Approve on a dropship line that
 * has reached a dropshipper before: this line item, all dropship line items or all personalized
 * line items; the same order number or a free copy of the order (see Order\Reproduction). A
 * copy opens in its own order screen once it is made. The step 12 editor page returns here with
 * `printess_reproduce=<line>` to ask the same question.
 *
 * "Approve all lines" approves every waiting line of the order in one request, so the server
 * produces them as one run and links the dropship lines among them into one shipment (step 10).
 * The button and the note that a separately approved dropship line ships on its own are
 * recomputed from all panels after every action, so they stay right as lines are approved.
 *
 * Every action answers with the line's whole state plus the rendered result links, so the
 * panel redraws from the answer rather than guessing what changed. Nothing here builds markup
 * from server data: the links come back as markup from the same partial that rendered the
 * page, which is the only way to be sure the escaping is the same in both.
 *
 * @package PrintessEditorV2
 */
( function () {
	'use strict';

	var config = window.printessOrder || {};
	var strings = config.strings || {};

	/** Which statuses offer which actions. Mirrors the panel's own conditions. */
	var ACTIONS = {
		awaiting_approval: [ 'approve' ],
		in_production: [ 'check' ],
	};

	var LABELS = {
		'': 'Not produced yet',
		awaiting_approval: 'Waiting for your approval',
		in_production: 'In production',
		completed: 'Produced',
		error: 'Production failed',
	};

	var TONES = {
		completed: 'ok',
		error: 'error',
		awaiting_approval: 'warn',
	};

	function orderId() {
		var field = document.getElementById( 'post_ID' ) || document.querySelector( '[name="order_id"], [name="id"]' );

		if ( field && field.value ) {
			return parseInt( field.value, 10 );
		}

		// The HPOS order screen carries the id in the URL rather than in a hidden field.
		var match = window.location.search.match( /[?&]id=(\d+)/ );

		return match ? parseInt( match[ 1 ], 10 ) : 0;
	}

	function format( text, value ) {
		return String( text || '' ).replace( /%[ds]/, String( value ) );
	}

	/** The name WooCommerce shows for the line item a panel belongs to. */
	function lineName( panel ) {
		var cell = panel.closest( 'td.name' );
		var link = cell && cell.querySelector( '.wc-order-item-name' );

		return ( ( cell && cell.dataset.sortValue ) || ( link && link.textContent ) || '' ).trim();
	}

	/** Shows "Approve all N lines" and the dropship note where they still apply. */
	function refreshOrderActions() {
		var panels = Array.prototype.slice.call( document.querySelectorAll( '.printess-order-line' ) );
		var waiting = panels.filter( function ( panel ) {
			return 'awaiting_approval' === panel.dataset.printessLineStatus;
		} );
		var waitingDropship = waiting.filter( function ( panel ) {
			return '1' === panel.dataset.printessDropshipLine;
		} );

		panels.forEach( function ( panel ) {
			var awaiting = 'awaiting_approval' === panel.dataset.printessLineStatus;
			var all = panel.querySelector( '[data-printess-action="approve-all"]' );
			var note = panel.querySelector( '[data-printess-dropship-note]' );

			if ( all ) {
				all.hidden = ! ( awaiting && waiting.length >= 2 );

				if ( strings.approveAll ) {
					all.textContent = format( strings.approveAll, waiting.length );
				}
			}

			if ( note ) {
				note.hidden = ! ( awaiting && '1' === panel.dataset.printessDropshipLine && waitingDropship.length >= 2 );
			}
		} );
	}

	function request( action, lineId, extra ) {
		return window.fetch( config.restBase + '/' + action, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce,
			},
			body: JSON.stringify( Object.assign( { order: orderId(), line: lineId }, extra || {} ) ),
		} ).then( function ( response ) {
			return response.json().then( function ( payload ) {
				if ( ! response.ok ) {
					throw new Error( ( payload && payload.message ) || strings.failed );
				}

				return payload;
			} );
		} );
	}

	/** Redraws one panel from the state the server just returned. */
	function paint( panel, state ) {
		var status = panel.querySelector( '[data-printess-status]' );
		var error = panel.querySelector( '[data-printess-error]' );
		var results = panel.querySelector( '[data-printess-results]' );

		if ( status ) {
			status.textContent = LABELS[ state.status ] !== undefined ? LABELS[ state.status ] : state.status;
			status.className = 'printess-status printess-status--' + ( TONES[ state.status ] || '' );
		}

		if ( error ) {
			error.textContent = state.error || '';
			error.hidden = ! state.error;
		}

		if ( results ) {
			// Server-rendered markup from the same partial as the page. See the file header.
			results.innerHTML = state.resultsHtml || '';
		}

		panel.dataset.printessLineStatus = state.status || '';

		// The dropship record is kept through every reset; once written, the line has been sent.
		if ( state.dropship && ! Array.isArray( state.dropship ) && Object.keys( state.dropship ).length ) {
			panel.dataset.printessDropshipSent = '1';
		}

		paintActions( panel, state.status );
	}

	/** Paints every line an answer carries: `{lines: {lineId: state}}`. */
	function paintLines( lines ) {
		Object.keys( lines || {} ).forEach( function ( lineId ) {
			var each = document.querySelector( '.printess-order-line[data-printess-line="' + lineId + '"]' );

			if ( each ) {
				paint( each, lines[ lineId ] );
			}
		} );
	}

	/**
	 * Whether this action asks "Produce again" first.
	 *
	 * Restart on a dropship line always does: the merchant cannot see whether the line has
	 * reached the dropshipper, and the choice of lines applies either way. Approve does only
	 * for a line sent before; a first production has no order number to repeat.
	 */
	function asksFirst( panel, action ) {
		if ( '1' !== panel.dataset.printessDropshipLine ) {
			return false;
		}

		return 'restart' === action || '1' === panel.dataset.printessDropshipSent;
	}

	/** The panel the dialog is open for. */
	var dialogPanel = null;

	/**
	 * The dialog, moved to the end of the page on first use.
	 *
	 * It is printed inside the order form, so its fields would be posted with the order, and a
	 * refresh of the items table prints it again: one copy is kept, the rest removed.
	 */
	function dialog() {
		var all = Array.prototype.slice.call( document.querySelectorAll( '[data-printess-reproduce-dialog]' ) );
		var kept = all.filter( function ( each ) {
			return each.parentNode === document.body;
		} )[ 0 ] || all[ 0 ] || null;

		all.forEach( function ( each ) {
			if ( each !== kept ) {
				each.remove();
			}
		} );

		if ( kept && kept.parentNode !== document.body ) {
			document.body.appendChild( kept );
		}

		return kept;
	}

	function chosen( box, name ) {
		var input = box.querySelector( 'input[name="' + name + '"]:checked' );

		return input ? input.value : '';
	}

	function showCopyFields( box ) {
		var copy = box.querySelector( '[data-printess-reproduce-copy]' );

		if ( copy ) {
			copy.hidden = 'copy' !== chosen( box, 'printess_v2_reproduce_target' );
		}
	}

	function openDialog( panel ) {
		var box = dialog();

		if ( ! box || 'function' !== typeof box.showModal ) {
			return false;
		}

		var dropship = document.querySelectorAll( '.printess-order-line[data-printess-dropship-line="1"]' ).length;
		var designs = document.querySelectorAll( '.printess-order-line' ).length;
		var scope = box.querySelector( '[data-printess-reproduce-scope]' );
		var error = box.querySelector( '[data-printess-reproduce-error]' );

		/*
		 * The question is always asked: this line item, or all dropship line items. "All
		 * personalized" is offered only when it differs, i.e. some design is not dropshipped.
		 */
		if ( scope ) {
			var name = lineName( panel );
			var labels = {
				line: name ? format( strings.thisLine, name ) : '',
				dropship: format( strings.allDropship, dropship ),
				all: format( strings.allDesigns, designs ),
			};
			var all = scope.querySelector( '[data-printess-reproduce-option="all"]' );

			scope.hidden = false;

			Object.keys( labels ).forEach( function ( key ) {
				var label = scope.querySelector( '[data-printess-reproduce-label="' + key + '"]' );

				if ( label && labels[ key ] ) {
					label.textContent = labels[ key ];
				}
			} );

			if ( all ) {
				all.hidden = designs <= dropship;

				if ( all.hidden && all.querySelector( 'input' ).checked ) {
					scope.querySelector( 'input[value="line"]' ).checked = true;
				}
			}
		}

		if ( error ) {
			error.hidden = true;
		}

		showCopyFields( box );
		dialogPanel = panel;
		box.showModal();

		return true;
	}

	function submitDialog( box ) {
		var panel = dialogPanel;
		var submit = box.querySelector( '[data-printess-reproduce-submit]' );
		var error = box.querySelector( '[data-printess-reproduce-error]' );
		var notice = box.querySelector( '[data-printess-reproduce-notice]' );
		var copy = 'copy' === chosen( box, 'printess_v2_reproduce_target' );

		if ( ! panel ) {
			return;
		}

		submit.dataset.label = submit.dataset.label || submit.textContent.trim();
		submit.disabled = true;
		submit.textContent = strings.working;

		request( 'reproduce', parseInt( panel.dataset.printessLine, 10 ), {
			scope: chosen( box, 'printess_v2_reproduce_scope' ) || 'line',
			copy: copy,
			copy_lines: chosen( box, 'printess_v2_reproduce_copy_lines' ) || 'selected',
			notice: notice ? notice.value : '',
		} ).then( function ( answer ) {
			if ( answer && answer.copy && answer.copy.editUrl ) {
				window.location.assign( answer.copy.editUrl );

				return;
			}

			paintLines( answer && answer.lines );
			box.close();
			refreshOrderActions();
		} ).catch( function ( failure ) {
			if ( error ) {
				error.textContent = failure.message || strings.failed;
				error.hidden = false;
			}
		} ).finally( function () {
			submit.disabled = false;
			submit.textContent = submit.dataset.label;
		} );
	}

	/**
	 * Shows the actions the new status allows.
	 *
	 * Restart is always available and is never rebuilt, so the button the merchant is looking
	 * at stays the same element.
	 */
	function paintActions( panel, status ) {
		var allowed = ACTIONS[ status ] || [];

		panel.querySelectorAll( '[data-printess-action]' ).forEach( function ( button ) {
			var action = button.dataset.printessAction;

			// Restart is always there; "approve all" is the whole order's, see refreshOrderActions().
			if ( 'restart' === action || 'approve-all' === action ) {
				return;
			}

			button.hidden = -1 === allowed.indexOf( action );
		} );
	}

	function run( panel, button ) {
		var action = button.dataset.printessAction;

		if ( ( 'restart' === action || 'approve' === action ) && asksFirst( panel, action ) && openDialog( panel ) ) {
			return;
		}

		if ( button.dataset.printessConfirm && ! window.confirm( strings.confirm ) ) {
			return;
		}

		var busy = panel.querySelector( '[data-printess-busy]' );
		var buttons = Array.prototype.slice.call( panel.querySelectorAll( '[data-printess-action]' ) );

		buttons.forEach( function ( each ) {
			each.disabled = true;
		} );

		if ( busy ) {
			busy.textContent = strings.working;
			busy.hidden = false;
		}

		if ( 'approve-all' === action ) {
			buttons = Array.prototype.slice.call( document.querySelectorAll( '.printess-order-line [data-printess-action]' ) );
			buttons.forEach( function ( each ) {
				each.disabled = true;
			} );
		}

		request( action, parseInt( panel.dataset.printessLine, 10 ) )
			.then( function ( answer ) {
				if ( 'approve-all' !== action ) {
					paint( panel, answer );

					return;
				}

				paintLines( answer && answer.lines );
			} )
			.catch( function ( error ) {
				var field = panel.querySelector( '[data-printess-error]' );

				if ( field ) {
					field.textContent = error.message || strings.failed;
					field.hidden = false;
				}
			} )
			.finally( function () {
				buttons.forEach( function ( each ) {
					each.disabled = false;
				} );

				if ( busy ) {
					busy.hidden = true;
				}

				refreshOrderActions();
			} );
	}

	/*
	 * Delegated, because WooCommerce replaces the whole order items table over AJAX whenever a
	 * line is edited. A handler bound to each button would be lost on the first such refresh.
	 */
	document.addEventListener( 'click', function ( event ) {
		/*
		 * Step 12: "Edit design" is a plain link to a page of its own. Only a line in production
		 * asks first, read from the panel's current status so it stays right after an action.
		 */
		var edit = event.target.closest( '[data-printess-edit]' );

		if ( edit ) {
			var line = edit.closest( '.printess-order-line' );

			if ( line && 'in_production' === line.dataset.printessLineStatus && ! window.confirm( strings.editRunning ) ) {
				event.preventDefault();
			}

			return;
		}

		var box = event.target.closest( '[data-printess-reproduce-dialog]' );

		if ( box ) {
			if ( event.target.closest( '[data-printess-reproduce-cancel]' ) ) {
				box.close();
			} else if ( event.target.closest( '[data-printess-reproduce-submit]' ) ) {
				submitDialog( box );
			}

			return;
		}

		var button = event.target.closest( '[data-printess-action]' );

		if ( ! button ) {
			return;
		}

		var panel = button.closest( '.printess-order-line' );

		if ( panel ) {
			event.preventDefault();
			run( panel, button );
		}
	} );

	document.addEventListener( 'change', function ( event ) {
		var box = event.target.closest && event.target.closest( '[data-printess-reproduce-dialog]' );

		if ( box ) {
			showCopyFields( box );
		}
	} );

	/*
	 * Back from the step 12 editor with "start production now" to ask: open the dialog for that
	 * line, and drop the argument so a reload does not ask again.
	 */
	var asked = window.location.search.match( /[?&]printess_reproduce=(\d+)/ );

	if ( asked ) {
		var params = new URLSearchParams( window.location.search );

		params.delete( 'printess_reproduce' );
		window.history.replaceState( null, '', window.location.pathname + '?' + params.toString() + window.location.hash );

		var target = document.querySelector( '.printess-order-line[data-printess-line="' + asked[ 1 ] + '"]' );

		if ( target ) {
			openDialog( target );
		}
	}
}() );
