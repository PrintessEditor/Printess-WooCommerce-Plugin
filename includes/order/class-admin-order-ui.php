<?php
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
 *
 * @package PrintessEditorV2
 */

/**
 * The Printess panel on an order line in the back office.
 */

namespace Printess\EditorV2\Order;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Rest\Storefront_Controller;
use Printess\EditorV2\Support\Logger;
use Printess\EditorV2\Support\View;
use Throwable;
use WC_Order;
use WC_Order_Item;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Shows a personalized line's design and production state, and the actions that change it.
 *
 * Rendered through `woocommerce_after_order_itemmeta`, which is the one hook that fires for
 * every order line on both the classic order screen and the HPOS one, so there is a single
 * implementation rather than one per storage backend.
 *
 * "Edit design" (step 12) leads to a page of its own, {@see Design_Editor}.
 *
 * The three actions are REST routes rather than `admin-ajax` handlers: they need a capability
 * check and a nonce either way, and this keeps every server call in the plugin under one
 * namespace with one shape. Each returns the line's whole state, so the panel redraws from
 * the answer instead of guessing what changed or reloading the page.
 *
 * Every entry point is wrapped. An order screen that throws is an order nobody can process,
 * and a personalization panel is never worth that.
 */
final class Admin_Order_UI {

	/**
	 * Production service.
	 *
	 * @var Production_Service
	 */
	private Production_Service $production;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Lines waiting for approval, per order, for this request.
	 *
	 * @var array<int, array{lines: int, dropship: int}>
	 */
	private array $waiting = array();

	/**
	 * Builds the order screen integration.
	 *
	 * @param Production_Service $production Production service.
	 * @param Logger             $logger     Debug logger.
	 */
	public function __construct( Production_Service $production, Logger $logger ) {
		$this->production = $production;
		$this->logger     = $logger;
	}

	/**
	 * Registers the screen and its routes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'render_panel' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Renders the Printess panel under one order line.
	 *
	 * @param int           $item_id Order line id.
	 * @param WC_Order_Item $item    Order line.
	 * @return void
	 */
	public function render_panel( $item_id, $item ): void {
		try {
			if ( ! $item instanceof WC_Order_Item || ! Order_Line_Data::is_personalized( $item ) ) {
				return;
			}

			$order = $item->get_order();

			View::render(
				'includes/order/views/production-panel.php',
				array(
					'item_id'     => (int) $item_id,
					'save_token'  => Order_Line_Data::save_token( $item ),
					'original'    => trim( (string) $item->get_meta( Meta_Keys::ORDER_ORIGINAL_SAVE_TOKEN, true ) ),

					// Version 1 lines: what version 1's panel showed admins beyond the design.
					'v1'          => self::v1_details( $item ),

					// Step 12. Empty where the line cannot be edited: no order to return to.
					'edit_url'    => $order instanceof WC_Order ? Design_Editor::url( $order->get_id(), (int) $item_id ) : '',
					'thumbnail'   => Order_Line_Data::thumbnail_url( $item ),
					'state'       => $this->production->state( $item ),
					'dropshipped' => $this->production->is_dropshipped( $item ),

					// Asked before producing again: same order number or a copy (Reproduction).
					'sent'        => $this->production->sent_to_dropshipper( $item ),
					'waiting'     => $order instanceof WC_Order ? $this->waiting( $order ) : array(
						'lines'    => 0,
						'dropship' => 0,
					),
				)
			);
		} catch ( Throwable $error ) {
			$this->logger->error( 'The Printess order panel could not be rendered.', array( 'error' => $error->getMessage() ) );
		}
	}

	/**
	 * How many of the order's lines wait for approval, and how many of those are dropshipped.
	 *
	 * Counted once per order and request: the panel is rendered once per line.
	 *
	 * @param WC_Order $order Order.
	 * @return array{lines: int, dropship: int}
	 */
	private function waiting( WC_Order $order ): array {
		$id = $order->get_id();

		if ( ! isset( $this->waiting[ $id ] ) ) {
			$lines = $this->production->awaiting_approval( $order );

			$this->waiting[ $id ] = array(
				'lines'    => count( $lines ),
				'dropship' => count( array_filter( $lines, array( $this->production, 'is_dropshipped' ) ) ),
			);
		}

		return $this->waiting[ $id ];
	}

	/**
	 * Loads the order screen assets.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! $this->is_order_screen( $hook_suffix ) ) {
			return;
		}

		wp_enqueue_style(
			'printess-v2-order',
			PRINTESS_V2_URL . 'assets/admin/order.css',
			array(),
			PRINTESS_V2_VERSION
		);

		wp_enqueue_script(
			'printess-v2-order',
			PRINTESS_V2_URL . 'assets/admin/order.js',
			array(),
			PRINTESS_V2_VERSION,
			true
		);

		wp_localize_script(
			'printess-v2-order',
			'printessOrder',
			array(
				'restBase' => esc_url_raw( rest_url( Storefront_Controller::NAMESPACE . '/production' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'strings'  => array(
					'working'     => __( 'Working…', 'printess-editor' ),
					'failed'      => __( 'That did not work. Please try again.', 'printess-editor' ),
					'confirm'     => __( 'Start production again for this line?', 'printess-editor' ),
					'editRunning' => __( 'This line is in production right now. Saving a changed design does not stop that job: its result will no longer be recorded, but anything Printess produces or ships for it still happens. Edit the design anyway?', 'printess-editor' ),
					/* translators: %d: number of order lines waiting for approval. */
					'approveAll'  => __( 'Approve all %d lines', 'printess-editor' ),
					'documents'   => __( 'Print files', 'printess-editor' ),
					'pages'       => __( 'Pages', 'printess-editor' ),
					/* translators: %s: name of the order line item the merchant clicked. */
					'thisLine'    => __( 'Only this line item: %s', 'printess-editor' ),
					/* translators: %d: number of dropshipped line items in the order. */
					'allDropship' => __( 'All dropship line items of this order (%d), as one shipment', 'printess-editor' ),
					/* translators: %d: number of personalized line items in the order. */
					'allDesigns'  => __( 'All personalized line items of this order (%d)', 'printess-editor' ),
				),
			)
		);
	}

	/**
	 * Declares the three production actions.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		foreach ( array( 'approve', 'check', 'restart' ) as $action ) {
			register_rest_route(
				Storefront_Controller::NAMESPACE,
				'/production/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => function ( WP_REST_Request $request ) use ( $action ) {
						return $this->run( $action, $request );
					},
					'permission_callback' => array( $this, 'may_manage_orders' ),
					'args'                => array(
						'order' => array(
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'line'  => array(
							'type'              => 'integer',
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
					),
				)
			);
		}

		register_rest_route(
			Storefront_Controller::NAMESPACE,
			'/production/approve-all',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'approve_all' ),
				'permission_callback' => array( $this, 'may_manage_orders' ),
				'args'                => array(
					'order' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * Approves every waiting line of an order in one run (step 10: one dropship shipment).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error `{lines: {lineId: state}}`.
	 */
	public function approve_all( WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request->get_param( 'order' ) );

		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'printess_v2_no_order', __( 'That order does not exist.', 'printess-editor' ), array( 'status' => 404 ) );
		}

		try {
			$states = $this->production->approve_all( $order );
		} catch ( Production_Exception $error ) {
			return new WP_Error( 'printess_v2_refused', $error->getMessage(), array( 'status' => 409 ) );
		} catch ( Throwable $error ) {
			$this->logger->error(
				'Approving all lines failed.',
				array(
					'order' => $order->get_id(),
					'error' => $error->getMessage(),
				)
			);

			return new WP_Error(
				'printess_v2_action_failed',
				__( 'Something went wrong. Switch on Printess logging to see why.', 'printess-editor' ),
				array( 'status' => 500 )
			);
		}

		foreach ( $states as $line_id => $state ) {
			$states[ $line_id ]['resultsHtml'] = View::capture(
				'includes/order/views/production-results.php',
				array( 'result' => $state['result'] )
			);
		}

		return new WP_REST_Response( array( 'lines' => (object) $states ), 200 );
	}

	/**
	 * Tells whether the caller may act on orders.
	 *
	 * @return bool
	 */
	public function may_manage_orders(): bool {
		return current_user_can( 'edit_shop_orders' );
	}

	/**
	 * Runs one production action against one line.
	 *
	 * @param string          $action  One of `approve`, `check`, `restart`.
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	private function run( string $action, WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request->get_param( 'order' ) );

		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'printess_v2_no_order', __( 'That order does not exist.', 'printess-editor' ), array( 'status' => 404 ) );
		}

		$item = $order->get_item( (int) $request->get_param( 'line' ) );

		if ( ! $item instanceof WC_Order_Item ) {
			return new WP_Error( 'printess_v2_no_line', __( 'That order line does not exist.', 'printess-editor' ), array( 'status' => 404 ) );
		}

		try {
			switch ( $action ) {
				case 'approve':
					$state = $this->production->approve( $order, $item );
					break;

				case 'restart':
					$state = $this->production->restart( $order, $item );
					break;

				default:
					$state = $this->production->check_status( $order, $item );
					break;
			}
		} catch ( Production_Exception $error ) {
			// Written for a merchant, so it is shown rather than swallowed.
			return new WP_Error( 'printess_v2_refused', $error->getMessage(), array( 'status' => 409 ) );
		} catch ( Throwable $error ) {
			$this->logger->error(
				'A production action failed.',
				array(
					'action' => $action,
					'order'  => $order->get_id(),
					'error'  => $error->getMessage(),
				)
			);

			return new WP_Error(
				'printess_v2_action_failed',
				__( 'Something went wrong. Switch on Printess logging to see why.', 'printess-editor' ),
				array( 'status' => 500 )
			);
		}

		/*
		 * The result links go back as markup from the same partial the page uses, rather than
		 * as data for the browser to build. One renderer, one place where escaping happens.
		 */
		$state['resultsHtml'] = View::capture(
			'includes/order/views/production-results.php',
			array( 'result' => $state['result'] )
		);

		return new WP_REST_Response( $state, 200 );
	}

	/**
	 * Tells whether the current admin screen is an order.
	 *
	 * Both storage backends have to be recognised: with HPOS the order screen is an admin page
	 * rather than a post edit screen, so checking only for `post.php` silently drops the panel
	 * on every modern shop.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return bool
	 */
	private function is_order_screen( string $hook_suffix ): bool {
		if ( in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			$screen = get_current_screen();

			return null !== $screen && 'shop_order' === $screen->post_type;
		}

		$screen = get_current_screen();

		return null !== $screen && isset( $screen->id ) && false !== strpos( (string) $screen->id, 'wc-orders' );
	}

	/**
	 * The design id and form fields version 1 recorded on a line, for the panel.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return array{design_id: string, form_fields: array<string, string>}
	 */
	public static function v1_details( WC_Order_Item $item ): array {
		$fields = json_decode( (string) $item->get_meta( Meta_Keys::ORDER_V1_FORM_FIELDS, true ), true );
		$flat   = array();

		foreach ( is_array( $fields ) ? $fields : array() as $name => $value ) {
			if ( is_scalar( $value ) ) {
				$flat[ (string) $name ] = (string) $value;
			}
		}

		return array(
			'design_id'   => trim( (string) $item->get_meta( '_printess-design-id', true ) ),
			'form_fields' => $flat,
		);
	}

	/**
	 * Every order meta key this panel owns, so WooCommerce does not also list them raw.
	 *
	 * @return string[]
	 */
	public static function hidden_order_item_meta(): array {
		return array(
			Meta_Keys::ORDER_SAVE_TOKEN,
			Meta_Keys::ORDER_THUMBNAIL_URL,
			Meta_Keys::ORDER_JOB_ID,
			Meta_Keys::ORDER_RESULT,
			Meta_Keys::ORDER_DROPSHIPPING,
			Meta_Keys::ORDER_PRODUCTION_STATUS,
			Meta_Keys::ORDER_PRODUCTION_ERROR,
			Meta_Keys::ORDER_PAGE_COUNT,
			Meta_Keys::ORDER_FORM_FIELDS,
			Meta_Keys::ORDER_PRICE_BREAKDOWN,
			Meta_Keys::ORDER_SLIM_UI_ITEM,
			Meta_Keys::ORDER_SHOW_PAGE_COUNT,
			Meta_Keys::ORDER_RECORD_COUNT,
			Meta_Keys::ORDER_CIRCULATION,
			Meta_Keys::ORDER_VALID_UNTIL,
			Meta_Keys::ORDER_ORIGINAL_SAVE_TOKEN,
			Meta_Keys::ORDER_DROPSHIP_RECORD,
			Meta_Keys::ORDER_DROPSHIP_NONCE,
			Meta_Keys::ORDER_DROPSHIP_TRACKING_ID,
			Meta_Keys::ORDER_DROPSHIP_TRACKING_URL,
			Meta_Keys::ORDER_SHIPPING_STATUS,
			Meta_Keys::ORDER_V1_FORM_FIELDS,
			// Version 1's one key without an underscore: data the shopper's browser sent.
			'printess-additional-settings',
		);
	}
}
