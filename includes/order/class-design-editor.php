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
 * The merchant's editor for an ordered design (step 12).
 */

namespace Printess\EditorV2\Order;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Design_Session;
use Printess\EditorV2\Rest\Storefront_Controller;
use Printess\EditorV2\Storefront\Assets;
use Printess\EditorV2\Support\Logger;
use Printess\EditorV2\Support\View;
use Throwable;
use WC_Order;
use WC_Order_Item;
use WC_Product;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Lets the merchant open an ordered design in the editor and save it over the line's design.
 *
 * - **The page is a hidden admin page** (`admin.php?page=printess-v2-order-design`) that prints a
 *   document of its own from its `load-` hook, before the admin header. The editor covers the
 *   whole screen, and a real page navigation is the only way to be sure nothing else on the
 *   order screen — WooCommerce's own scripts, a second editor loader (P5) — is still running.
 *   WordPress checks the capability before the hook runs; the link carries a nonce per line.
 * - **The save is a REST route** under the same namespace and capability as the order panel's
 *   production actions. It replaces the line's design and resets its production
 *   ({@see Production_Service::replace_design()}); "Start production now?" is then the panel's
 *   own approve action, called from the page.
 *
 * Only `edit_shop_orders` opens the page: everything it leads to changes the order.
 */
final class Design_Editor {

	/**
	 * Admin page slug.
	 */
	public const PAGE = 'printess-v2-order-design';

	/**
	 * Query argument that names the order.
	 */
	private const ORDER_ARG = 'printess_order';

	/**
	 * Query argument that names the order line.
	 */
	private const LINE_ARG = 'printess_line';

	/**
	 * Production service.
	 *
	 * @var Production_Service
	 */
	private Production_Service $production;

	/**
	 * Validates what the editor hands back.
	 *
	 * @var Design_Session
	 */
	private Design_Session $designs;

	/**
	 * Storefront assets, for the editor's shared configuration.
	 *
	 * @var Assets
	 */
	private Assets $assets;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the editor integration.
	 *
	 * @param Production_Service $production Production service.
	 * @param Design_Session     $designs    Validates the editor's save token and thumbnail.
	 * @param Assets             $assets     Storefront assets.
	 * @param Logger             $logger     Debug logger.
	 */
	public function __construct( Production_Service $production, Design_Session $designs, Assets $assets, Logger $logger ) {
		$this->production = $production;
		$this->designs    = $designs;
		$this->assets     = $assets;
		$this->logger     = $logger;
	}

	/**
	 * Registers the page and the save route.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Declares the page without a menu entry; it is reached only from an order line.
	 *
	 * @return void
	 */
	public function register_page(): void {
		$hook = add_submenu_page(
			'',
			__( 'Edit design', 'printess-editor' ),
			'',
			'edit_shop_orders',
			self::PAGE,
			'__return_null'
		);

		if ( is_string( $hook ) && '' !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'render_page' ) );
		}
	}

	/**
	 * The page's address for one order line.
	 *
	 * @param int $order_id Order id.
	 * @param int $line_id  Order line id.
	 * @return string
	 */
	public static function url( int $order_id, int $line_id ): string {
		// Not wp_nonce_url(): it returns the address HTML-escaped, and this one is escaped on output.
		return add_query_arg(
			array(
				'page'          => self::PAGE,
				self::ORDER_ARG => $order_id,
				self::LINE_ARG  => $line_id,
				'_wpnonce'      => wp_create_nonce( self::nonce_action( $order_id, $line_id ) ),
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * The nonce action of one line's link.
	 *
	 * @param int $order_id Order id.
	 * @param int $line_id  Order line id.
	 * @return string
	 */
	private static function nonce_action( int $order_id, int $line_id ): string {
		return 'printess_v2_order_design_' . $order_id . '_' . $line_id;
	}

	/**
	 * Sends the page and ends the request.
	 *
	 * @return void
	 */
	public function render_page(): void {
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		$order_id = isset( $_GET[ self::ORDER_ARG ] ) ? absint( $_GET[ self::ORDER_ARG ] ) : 0;
		$line_id  = isset( $_GET[ self::LINE_ARG ] ) ? absint( $_GET[ self::LINE_ARG ] ) : 0;

		if ( ! wp_verify_nonce( $nonce, self::nonce_action( $order_id, $line_id ) ) ) {
			$this->refuse( __( 'This link has expired. Reload the order and choose “Edit design” again.', 'printess-editor' ), 403 );
		}

		try {
			$order = wc_get_order( $order_id );
			$item  = $order instanceof WC_Order ? $order->get_item( $line_id ) : false;

			if ( ! $order instanceof WC_Order || ! $item instanceof WC_Order_Item || ! Order_Line_Data::is_personalized( $item ) ) {
				$this->refuse( __( 'That order line does not exist, or it has no design.', 'printess-editor' ), 404 );
			}

			$config = $this->config( $order, $item );
		} catch ( Throwable $error ) {
			$this->logger->error(
				'The editor for an ordered design could not be prepared.',
				array(
					'order' => $order_id,
					'line'  => $line_id,
					'error' => $error->getMessage(),
				)
			);

			$this->refuse( __( 'The design could not be opened. Switch on Printess logging to see why.', 'printess-editor' ), 500 );
		}

		$handles = $this->assets->enqueue_order_design( $config );

		nocache_headers();
		status_header( 200 );

		View::render(
			'includes/storefront/views/cart-edit-page.php',
			array(
				'script'      => $handles['script'],
				'style'       => $handles['style'],
				'back_url'    => (string) $config['backUrl'],
				'title'       => __( 'Edit design', 'printess-editor' ),
				'back_label'  => __( 'Back to the order', 'printess-editor' ),
				'status_text' => __( 'Opening the design…', 'printess-editor' ),

				// Never the theme's head: this is the back office, and it has no storefront theme.
				'theme_head'  => false,
			)
		);

		exit;
	}

	/**
	 * Stops with a message and a way back.
	 *
	 * @param string $message What went wrong.
	 * @param int    $status  HTTP status.
	 * @return never
	 */
	private function refuse( string $message, int $status ): void {
		wp_die(
			esc_html( $message ),
			esc_html__( 'Edit design', 'printess-editor' ),
			array(
				'response'  => (int) $status,
				'back_link' => true,
			)
		);
	}

	/**
	 * What the page's script needs.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @return array<string, mixed>
	 */
	private function config( WC_Order $order, WC_Order_Item $item ): array {
		$product = method_exists( $item, 'get_product_id' ) ? wc_get_product( (int) $item->get_product_id() ) : null;
		$book    = $product instanceof WC_Product ? $this->assets->book_config( $product ) : array();

		return array(
			'order'       => $order->get_id(),
			'line'        => $item->get_id(),
			'saveToken'   => Order_Line_Data::save_token( $item ),
			'saveUrl'     => esc_url_raw( rest_url( Storefront_Controller::NAMESPACE . '/production/design' ) ),
			'approveUrl'  => esc_url_raw( rest_url( Storefront_Controller::NAMESPACE . '/production/approve' ) ),
			'backUrl'     => esc_url_raw( $order->get_edit_order_url() ),

			// Step 07: the photobook theme is the one form field the design is opened with.
			'bookTheme'   => (string) ( $book['theme'] ?? '' ),

			// The product's own editor theme, as the shopper saw it (W129).
			'editorTheme' => $product instanceof WC_Product ? $this->assets->editor_theme( $product->get_id() ) : '',

			/*
			 * The editor waits for every price callback to be answered (P60). The answer is the
			 * price the customer paid, because a merchant edit changes neither price nor quantity.
			 */
			'price'       => array(
				'price'       => $this->line_price( $order, $item ),
				'legalNotice' => sprintf(
					/* translators: %d: ordered quantity. */
					__( 'As ordered, quantity %d. Editing the design does not change the order.', 'printess-editor' ),
					(int) $item->get_quantity()
				),
			),

			'strings'     => array(
				'saveFailed'       => __( 'The design could not be saved. The order line still has the design it had.', 'printess-editor' ),
				'startNow'         => __( 'The design is saved, and the line now waits for your approval. Start production now?', 'printess-editor' ),
				'startNowDropship' => __( 'The design is saved, and the line now waits for your approval. Start production now? The line is then sent as a dropship order of its own.', 'printess-editor' ),
				'starting'         => __( 'Starting production…', 'printess-editor' ),
				'startFailed'      => __( 'The design is saved, but production could not be started:', 'printess-editor' ),
			),
		);
	}

	/**
	 * The line's price as the order shows it, as plain text.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @return string
	 */
	private function line_price( WC_Order $order, WC_Order_Item $item ): string {
		$html = (string) $order->get_formatted_line_subtotal( $item );

		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Declares the save route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			Storefront_Controller::NAMESPACE,
			'/production/design',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save' ),
				'permission_callback' => array( $this, 'may_edit_orders' ),
				'args'                => array(
					'order'         => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'line'          => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'save_token'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'thumbnail_url' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Tells whether the caller may change orders.
	 *
	 * @return bool
	 */
	public function may_edit_orders(): bool {
		return current_user_can( 'edit_shop_orders' );
	}

	/**
	 * Replaces the line's design with the one the editor saved.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error The line's state, plus whether to offer "Start production now?".
	 */
	public function save( WP_REST_Request $request ) {
		$save_token = $this->designs->accept_save_token( (string) $request->get_param( 'save_token' ) );

		if ( '' === $save_token ) {
			return new WP_Error( 'printess_v2_bad_design', __( 'The editor did not return a usable design.', 'printess-editor' ), array( 'status' => 400 ) );
		}

		$order = wc_get_order( (int) $request->get_param( 'order' ) );

		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'printess_v2_no_order', __( 'That order does not exist.', 'printess-editor' ), array( 'status' => 404 ) );
		}

		$item = $order->get_item( (int) $request->get_param( 'line' ) );

		if ( ! $item instanceof WC_Order_Item ) {
			return new WP_Error( 'printess_v2_no_line', __( 'That order line does not exist.', 'printess-editor' ), array( 'status' => 404 ) );
		}

		try {
			$state = $this->production->replace_design(
				$order,
				$item,
				$save_token,
				$this->designs->accept_thumbnail_url( (string) $request->get_param( 'thumbnail_url' ) )
			);
		} catch ( Production_Exception $error ) {
			return new WP_Error( 'printess_v2_refused', $error->getMessage(), array( 'status' => 409 ) );
		} catch ( Throwable $error ) {
			$this->logger->error(
				'Saving an edited order design failed.',
				array(
					'order' => $order->get_id(),
					'line'  => $item->get_id(),
					'error' => $error->getMessage(),
				)
			);

			return new WP_Error(
				'printess_v2_action_failed',
				__( 'Something went wrong. Switch on Printess logging to see why.', 'printess-editor' ),
				array( 'status' => 500 )
			);
		}

		$state['askToStart']  = Production_Service::STATUS_AWAITING_APPROVAL === $state['status'];
		$state['dropshipped'] = $this->production->is_dropshipped( $item );

		// A line that reached a dropshipper is started from the order screen's "Produce again".
		$state['reproduceUrl'] = $state['askToStart'] && $state['dropshipped'] && $this->production->sent_to_dropshipper( $item )
			? esc_url_raw( add_query_arg( 'printess_reproduce', $item->get_id(), $order->get_edit_order_url() ) )
			: '';

		return new WP_REST_Response( $state, 200 );
	}
}
