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
 * "Add to basket" on personalized order lines, and the page that reorders one (step 11).
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Cart_Bridge;
use Printess\EditorV2\Cart\Cart_Exception;
use Printess\EditorV2\Cart\Design_Session;
use Printess\EditorV2\Cart\Variation_Resolver;
use Printess\EditorV2\Order\Order_Line_Data;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Rest\Storefront_Controller;
use Printess\EditorV2\Support\Logger;
use Throwable;
use WC_Order;
use WC_Order_Item;
use WC_Order_Item_Product;
use WC_Product;

/**
 * Lets a customer reopen a design they ordered and buy it again (step 11).
 *
 * Every personalized line on the customer's own order view gets an "Add to basket" button.
 * It opens a **copy** of the ordered design on the same standalone page that edits a cart line
 * (step 05). "Add to basket" in the editor adds a **new** cart line, with the editor's new save
 * token and the ordered quantity. The order is never written to.
 *
 * Three rules hold it together:
 *
 * - **Ownership, on every request** ({@see self::can_reorder()}). A customer's order only for
 *   that customer, logged in. A guest order only with its order key, which WooCommerce itself
 *   puts in the order-received address and which is the only proof a guest has.
 * - **Only while the design can still be opened.** A save token expires (30 days by default)
 *   and this plugin does not extend it, so the button goes once a design is past that — read
 *   from version 1's `_printess-valid-until` where an old order has it.
 * - **WooCommerce's own "Order again" must not sell a blank.** It copies an order's lines into
 *   the cart without going through add-to-cart, so a design never reaches them. Its button is
 *   hidden on orders with a design; where it is used anyway, personalized lines are left out and
 *   the customer is told where to open them instead.
 */
final class Reorder {

	/**
	 * The query argument that names the order line to reopen.
	 */
	public const QUERY_ARG = 'printess-reorder';

	/**
	 * The query argument that names an order line without a design to add to the cart again.
	 */
	public const ADD_ARG = 'printess-add-again';

	/**
	 * The query argument that names its order.
	 */
	public const ORDER_ARG = 'printess-order';

	/**
	 * The query argument that carries a guest order's key.
	 */
	public const KEY_ARG = 'printess-key';

	/**
	 * The days a save token lives unless extended (Printess's default).
	 */
	public const DEFAULT_LIFETIME_DAYS = 30;

	/**
	 * Marks a line WooCommerce's "Order again" is copying, with the address of its order.
	 */
	private const ORDER_AGAIN_FLAG = 'printess-v2-order-again-design';

	/**
	 * Staged designs.
	 *
	 * @var Design_Session
	 */
	private Design_Session $designs;

	/**
	 * Cart bridge.
	 *
	 * @var Cart_Bridge
	 */
	private Cart_Bridge $bridge;

	/**
	 * Variation resolver.
	 *
	 * @var Variation_Resolver
	 */
	private Variation_Resolver $variations;

	/**
	 * The page that reopens a design.
	 *
	 * @var Design_Page
	 */
	private Design_Page $page;

	/**
	 * Theme seam.
	 *
	 * @var Theme_Adapter
	 */
	private Theme_Adapter $theme;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Whether WooCommerce's "Order again" button was taken off for the order being shown.
	 *
	 * @var bool
	 */
	private bool $order_again_hidden = false;

	/**
	 * Whether the notice about left-out designs was already given on this request.
	 *
	 * @var bool
	 */
	private bool $notice_given = false;

	/**
	 * How many lines "Order again" left out because they carry a design.
	 *
	 * @var int
	 */
	private int $left_out = 0;

	/**
	 * Lines "Order again" could not add for its own reasons, once it has finished; null before.
	 *
	 * @var int|null
	 */
	private ?int $really_unavailable = null;

	/**
	 * Builds the reorder integration.
	 *
	 * @param Design_Session     $designs    Staged designs.
	 * @param Cart_Bridge        $bridge     Cart bridge.
	 * @param Variation_Resolver $variations Variation resolver.
	 * @param Design_Page        $page       The page that reopens a design.
	 * @param Theme_Adapter      $theme      Theme seam.
	 * @param Logger             $logger     Debug logger.
	 */
	public function __construct( Design_Session $designs, Cart_Bridge $bridge, Variation_Resolver $variations, Design_Page $page, Theme_Adapter $theme, Logger $logger ) {
		$this->designs    = $designs;
		$this->bridge     = $bridge;
		$this->variations = $variations;
		$this->page       = $page;
		$this->theme      = $theme;
		$this->logger     = $logger;
	}

	/**
	 * Registers the button, the page and the "Order again" guard.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_page' ), 5 );
		add_action( 'woocommerce_order_item_meta_end', array( $this, 'render_button' ), 20, 4 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_style' ) );
		add_action( 'woocommerce_order_details_before_order_table', array( $this, 'print_notices' ), 5 );

		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'hide_order_again_button' ), 5 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'restore_order_again_button' ), 11 );
		add_filter( 'woocommerce_order_again_cart_item_data', array( $this, 'flag_order_again_design' ), 10, 3 );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'refuse_order_again_design' ), 99, 6 );
		add_action( 'woocommerce_ordered_again', array( $this, 'count_unavailable' ), 10, 3 );
		add_filter( 'woocommerce_add_error', array( $this, 'correct_unavailable_notice' ) );
	}

	/**
	 * The nonce action for reordering one order line.
	 *
	 * @param int $order_id Order.
	 * @param int $item_id  Order line.
	 * @return string
	 */
	public static function nonce_action( int $order_id, int $item_id ): string {
		return 'printess_v2_reorder_' . $order_id . '_' . $item_id;
	}

	/**
	 * Declares the page's query arguments, so WordPress parses them like any other.
	 *
	 * @param mixed $vars Public query variables.
	 * @return mixed
	 */
	public function add_query_vars( $vars ) {
		if ( is_array( $vars ) ) {
			$vars[] = self::QUERY_ARG;
			$vars[] = self::ADD_ARG;
			$vars[] = self::ORDER_ARG;
			$vars[] = self::KEY_ARG;
		}

		return $vars;
	}

	/**
	 * Loads the stylesheet the button needs on the pages that show orders to customers.
	 *
	 * My Account (its order view is an endpoint of that page) and the order-received page, in
	 * the head. Anywhere else that prints order details, {@see self::render_button()} queues it
	 * itself, and it arrives in the footer.
	 *
	 * @return void
	 */
	public function enqueue_style(): void {
		if ( ( function_exists( 'is_account_page' ) && is_account_page() ) || ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) ) {
			$this->page->enqueue_style();
		}
	}

	/**
	 * Prints waiting notices above the order on the order-received page.
	 *
	 * "Add to basket" on a plain line returns the customer to the page they clicked it on, with
	 * WooCommerce's "added to your cart". My Account prints notices; the Order Confirmation
	 * block does not, so without this the customer would see nothing happen there, and the
	 * notice would turn up later in the cart. `wc_print_notices()` clears what it prints, so a
	 * page that prints them itself never shows them twice.
	 *
	 * @return void
	 */
	public function print_notices(): void {
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() && function_exists( 'wc_notice_count' ) && wc_notice_count() > 0 ) {
			wc_print_notices();
		}
	}

	/**
	 * Prints "Add to basket" under a personalized line of the customer's order view.
	 *
	 * `woocommerce_order_item_meta_end` is printed by the classic order details (My Account and
	 * the order-received page) and by the Order Confirmation block alike, so one hook reaches
	 * both. It is printed by the order emails too, where a button that needs the customer's
	 * login or the order key has no place.
	 *
	 * @param mixed $item_id    Order line id.
	 * @param mixed $item       Order line.
	 * @param mixed $order      Order.
	 * @param mixed $plain_text Whether this is a plain text rendering.
	 * @return void
	 */
	public function render_button( $item_id, $item, $order, $plain_text = false ): void {
		if ( $plain_text || doing_action( 'woocommerce_email_order_details' ) || doing_action( 'woocommerce_email_order_items' ) ) {
			return;
		}

		if ( ! $order instanceof WC_Order || ! $item instanceof WC_Order_Item_Product ) {
			return;
		}

		try {
			$key = $this->current_key( $order );

			if ( $this->is_offered( $order, $item, $key ) ) {
				$url = $this->reorder_url( $order, $item );
			} elseif ( $this->is_plain_offered( $order, $item, $key ) ) {
				$url = $this->add_again_url( $order, $item );
			} else {
				return;
			}

			if ( ! $this->theme->shows_reorder_button( $item, $order ) ) {
				return;
			}

			$this->page->enqueue_style();

			printf(
				'<p class="printess-reorder"><a class="%1$s" href="%2$s">%3$s</a></p>',
				esc_attr( $this->button_classes() ),
				esc_url( $url ),
				esc_html( $this->theme->reorder_button_label() )
			);
		} catch ( Throwable $error ) {
			// An order view must render even when this button cannot.
			$this->logger->error( 'The "Add to basket" button could not be added to an order line.', array( 'error' => $error->getMessage() ) );
		}
	}

	/**
	 * Where "Add to basket" leads for one order line.
	 *
	 * A query argument on the cart page, like "Edit design": it works with any permalink
	 * setup and behind page caches, which leave the cart page alone. A guest order carries its
	 * key, the same key WooCommerce puts in the order-received address.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @return string
	 */
	public function reorder_url( WC_Order $order, WC_Order_Item $item ): string {
		$args = array(
			self::QUERY_ARG => $item->get_id(),
			self::ORDER_ARG => $order->get_id(),
		);

		if ( 0 === (int) $order->get_customer_id() ) {
			$args[ self::KEY_ARG ] = $order->get_order_key();
		}

		return add_query_arg( $args, wc_get_cart_url() );
	}

	/**
	 * Where "Add to basket" leads for an order line without a design.
	 *
	 * Straight into the cart, so the address carries a nonce, like WooCommerce's own "Order
	 * again" link.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @return string
	 */
	public function add_again_url( WC_Order $order, WC_Order_Item $item ): string {
		$args = array(
			self::ADD_ARG   => $item->get_id(),
			self::ORDER_ARG => $order->get_id(),
			'_wpnonce'      => wp_create_nonce( self::nonce_action( $order->get_id(), $item->get_id() ) ),
		);

		if ( 0 === (int) $order->get_customer_id() ) {
			$args[ self::KEY_ARG ] = $order->get_order_key();
		}

		return add_query_arg( $args, wc_get_cart_url() );
	}

	/**
	 * Tells whether the current visitor may reopen this order line.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @param string        $key   Order key the request carries, for a guest order.
	 * @return bool
	 */
	public function can_reorder( WC_Order $order, WC_Order_Item $item, string $key ): bool {
		if ( ! $item instanceof WC_Order_Item_Product || (int) $item->get_order_id() !== (int) $order->get_id() ) {
			return false;
		}

		return Order_Line_Data::is_personalized( $item ) && $this->owns( $order, $key );
	}

	/**
	 * Tells whether the current visitor is the one the order belongs to.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $key   Order key the request carries, for a guest order.
	 * @return bool
	 */
	private function owns( WC_Order $order, string $key ): bool {
		$customer = (int) $order->get_customer_id();

		if ( $customer > 0 ) {
			// A customer's order is that customer's alone, and only while logged in.
			return get_current_user_id() === $customer;
		}

		// A guest order: the order key is the guest's only proof, as on the order-received page.
		return '' !== $key && hash_equals( (string) $order->get_order_key(), $key );
	}

	/**
	 * Tells whether "Add to basket" is offered on this order line.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @param string        $key   Order key the request carries, for a guest order.
	 * @return bool
	 */
	public function is_offered( WC_Order $order, WC_Order_Item $item, string $key ): bool {
		if ( ! $this->can_reorder( $order, $item, $key ) ) {
			return false;
		}

		if ( ! $order->has_status( $this->statuses( $order ) ) ) {
			return false;
		}

		$product = $item instanceof WC_Order_Item_Product ? $item->get_product() : null;

		if ( ! $product instanceof WC_Product || ! $product->is_purchasable() ) {
			return false;
		}

		$expires = $this->expires_at( $order, $item );

		return 0 === $expires || time() < $expires;
	}

	/**
	 * Tells whether a line **without** a design gets "Add to basket".
	 *
	 * Only on orders whose WooCommerce "Order again" this plugin hides: there the customer would
	 * otherwise have no way to buy the plain lines again. It adds the line straight to the cart,
	 * as "Order again" would have.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @param string        $key   Order key the request carries, for a guest order.
	 * @return bool
	 */
	public function is_plain_offered( WC_Order $order, WC_Order_Item $item, string $key ): bool {
		if ( ! $item instanceof WC_Order_Item_Product || (int) $item->get_order_id() !== (int) $order->get_id() || Order_Line_Data::is_personalized( $item ) ) {
			return false;
		}

		if ( ! $this->owns( $order, $key ) || ! $this->replaces_order_again( $order ) || ! $order->has_status( $this->statuses( $order ) ) ) {
			return false;
		}

		$product = $item->get_product();

		return $product instanceof WC_Product && $product->is_purchasable() && $product->is_in_stock();
	}

	/**
	 * When the design of an order line can no longer be opened, as a timestamp.
	 *
	 * Version 1 extended ordered designs and wrote the date on the line, so that date wins.
	 * Otherwise the save token is as old as the order, give or take the time it sat in the cart,
	 * and lives the default lifetime from then.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @return int 0 when it does not expire.
	 */
	public function expires_at( WC_Order $order, WC_Order_Item $item ): int {
		$valid_until = trim( (string) $item->get_meta( Meta_Keys::ORDER_VALID_UNTIL, true ) );

		if ( '' !== $valid_until ) {
			$time = strtotime( $valid_until . ' UTC' );

			if ( false !== $time ) {
				return $time;
			}
		}

		/**
		 * Filters how many days after the order a design can still be reopened.
		 *
		 * Match it to the save token lifetime of the Printess account. 0 for no limit.
		 *
		 * @since 2.0.0
		 *
		 * @param int      $days  Days. Default 30, Printess's default save token lifetime.
		 * @param WC_Order $order Order.
		 */
		$days    = (int) apply_filters( 'printess_v2_reorder_design_lifetime_days', self::DEFAULT_LIFETIME_DAYS, $order );
		$created = $order->get_date_created();

		if ( $days <= 0 || null === $created ) {
			return 0;
		}

		return $created->getTimestamp() + $days * DAY_IN_SECONDS;
	}

	/**
	 * Serves the reorder page when the request asks for one.
	 *
	 * @return void
	 */
	public function maybe_render_page(): void {
		if ( absint( get_query_var( self::ADD_ARG, 0 ) ) > 0 ) {
			$this->add_again();
		}

		$item_id = absint( get_query_var( self::QUERY_ARG, 0 ) );

		if ( 0 === $item_id ) {
			return;
		}

		$order_id = absint( get_query_var( self::ORDER_ARG, 0 ) );
		$key      = $this->requested_key();

		try {
			$found = $this->find( $order_id, $item_id, $key );

			if ( null === $found || ! $this->is_offered( $found[0], $found[1], $key ) ) {
				// Someone else's order, a wrong key, an expired design or a made-up id: nothing.
				wp_safe_redirect( $this->fallback_url() );
				exit;
			}

			$config = $this->config( $found[0], $found[1], $key );
		} catch ( Throwable $error ) {
			$this->logger->error( 'The reorder page could not be prepared.', array( 'error' => $error->getMessage() ) );
			wp_safe_redirect( $this->fallback_url() );
			exit;
		}

		$this->page->render( $config, __( 'Open your design', 'printess-editor' ), __( 'Back to your order', 'printess-editor' ) );
	}

	/**
	 * Adds an order line without a design to the cart again, then returns the customer.
	 *
	 * The ordered product, variation, attributes and quantity, through WooCommerce's own
	 * add-to-cart, so its stock checks and notices apply. Back to the order with WooCommerce's
	 * "added to your cart" notice (with its "View cart" link), or to the cart when the shop is
	 * set to go there after an add.
	 *
	 * @return void
	 */
	private function add_again(): void {
		$item_id  = absint( get_query_var( self::ADD_ARG, 0 ) );
		$order_id = absint( get_query_var( self::ORDER_ARG, 0 ) );
		$key      = $this->requested_key();
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';

		try {
			$order = $order_id > 0 ? wc_get_order( $order_id ) : null;
			$item  = $order instanceof WC_Order ? $order->get_item( $item_id ) : null;

			if ( ! wp_verify_nonce( $nonce, self::nonce_action( $order_id, $item_id ) ) || ! $order instanceof WC_Order || ! $item instanceof WC_Order_Item_Product || ! $this->is_plain_offered( $order, $item, $key ) ) {
				// Someone else's order, a stale link or a made-up id: nothing, and nothing said.
				wp_safe_redirect( $this->fallback_url() );
				exit;
			}

			$quantity = max( 1, (int) $item->get_quantity() );
			$added    = WC()->cart->add_to_cart( (int) $item->get_product_id(), $quantity, (int) $item->get_variation_id(), self::ordered_attributes( $item ) );

			if ( is_string( $added ) && '' !== $added ) {
				wc_add_to_cart_message( array( (int) $item->get_product_id() => $quantity ), true );
			}

			$back = 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ? wc_get_cart_url() : $this->back_url( $order );
		} catch ( Throwable $error ) {
			$this->logger->error( 'An order line could not be added to the cart again.', array( 'error' => $error->getMessage() ) );
			$back = wc_get_cart_url();
		}

		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Adds a reopened design to the cart as a new line.
	 *
	 * Nothing about the ordered line is copied but its product, its options and its quantity
	 * (and the SlimUi flag, step 14): the design is the one the editor just saved.
	 *
	 * @param int                   $order_id   Order.
	 * @param int                   $item_id    Order line.
	 * @param string                $key        Order key, for a guest order.
	 * @param array<string, mixed>  $design     `save_token`, `thumbnail_url`, `page_count`, `form_fields`.
	 * @param array<string, string> $attributes Options the editor ended on, `{attribute_*: value}`.
	 * @return string The new cart line's key.
	 * @throws Cart_Exception When the line may not be reordered or the cart refuses it.
	 */
	public function add_to_cart( int $order_id, int $item_id, string $key, array $design, array $attributes ): string {
		$found = $this->find( $order_id, $item_id, $key );

		if ( null === $found || ! $this->is_offered( $found[0], $found[1], $key ) ) {
			// 403: not this visitor's to reorder, or no longer offered. Nothing says which.
			throw new Cart_Exception( esc_html__( 'This design cannot be ordered again.', 'printess-editor' ), 403 );
		}

		$item       = $found[1];
		$save_token = trim( (string) ( $design['save_token'] ?? '' ) );

		// The editor always saves a new design; the ordered one belongs to the order.
		if ( '' === $save_token || Order_Line_Data::save_token( $item ) === $save_token ) {
			throw new Cart_Exception( esc_html__( 'Your design could not be added to the cart. Please try again.', 'printess-editor' ) );
		}

		$product_id = (int) $item->get_product_id();
		$resolved   = $this->variations->resolve(
			$product_id,
			array( (int) $item->get_variation_id(), self::ordered_attributes( $item ) ),
			$attributes
		);

		$ref = $this->designs->stage(
			array(
				'product_id'    => $product_id,
				'variation_id'  => $resolved[0],
				'save_token'    => $save_token,
				'thumbnail_url' => $design['thumbnail_url'] ?? '',
				'page_count'    => $design['page_count'] ?? 0,
				'form_fields'   => $design['form_fields'] ?? array(),
				'slim_ui'       => (bool) $item->get_meta( Meta_Keys::ORDER_SLIM_UI_ITEM, true ),

				// The editor's count, or the ordered one when the editor reported none.
				'record_count'  => absint( $design['record_count'] ?? 0 ) > 0 ? $design['record_count'] : (int) $item->get_meta( Meta_Keys::ORDER_RECORD_COUNT, true ),

				// Circulation: read from the design on the server; this is only the fallback (W139).
				'circulation'   => absint( $design['circulation'] ?? 0 ) > 0 ? $design['circulation'] : (int) $item->get_meta( Meta_Keys::ORDER_CIRCULATION, true ),
			)
		);

		if ( '' === $ref ) {
			throw new Cart_Exception( esc_html__( 'Your design could not be added to the cart. Please try again.', 'printess-editor' ) );
		}

		$new_key = $this->bridge->add( $ref, max( 1, (int) $item->get_quantity() ), $resolved[1] );

		$this->logger->debug(
			'Added a reopened ordered design to the cart.',
			array(
				'order'     => $order_id,
				'line'      => $item_id,
				'variation' => $resolved[0],
				'key'       => $new_key,
			)
		);

		return $new_key;
	}

	/**
	 * Takes WooCommerce's "Order again" button off an order that has a design.
	 *
	 * @param mixed $order Order being shown.
	 * @return void
	 */
	public function hide_order_again_button( $order ): void {
		$this->order_again_hidden = false;

		if ( ! $order instanceof WC_Order || ! $this->replaces_order_again( $order ) ) {
			return;
		}

		$this->order_again_hidden = false !== remove_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' );
	}

	/**
	 * Puts the button back for whatever order is shown next on the same request.
	 *
	 * @return void
	 */
	public function restore_order_again_button(): void {
		if ( $this->order_again_hidden ) {
			add_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' );
			$this->order_again_hidden = false;
		}
	}

	/**
	 * Marks a personalized line that WooCommerce's "Order again" is about to copy.
	 *
	 * @param mixed $data  Cart item data for the copy.
	 * @param mixed $item  Order line.
	 * @param mixed $order Order.
	 * @return mixed
	 */
	public function flag_order_again_design( $data, $item, $order ) {
		if ( ! is_array( $data ) || ! $item instanceof WC_Order_Item || ! Order_Line_Data::is_personalized( $item ) ) {
			return $data;
		}

		$data[ self::ORDER_AGAIN_FLAG ] = $order instanceof WC_Order ? $order->get_view_order_url() : '';

		return $data;
	}

	/**
	 * Leaves a marked line out of "Order again", and tells the customer where to open it.
	 *
	 * WooCommerce runs this validation for every line it copies, and skips a line that fails,
	 * so the lines without a design still reach the cart.
	 *
	 * @param mixed $passed         Whether the line may be added.
	 * @param mixed $product_id     Product.
	 * @param mixed $quantity       Quantity.
	 * @param mixed $variation_id   Variation.
	 * @param mixed $variations     Attributes.
	 * @param mixed $cart_item_data Cart item data for the copy.
	 * @return mixed
	 */
	public function refuse_order_again_design( $passed, $product_id = 0, $quantity = 0, $variation_id = 0, $variations = array(), $cart_item_data = array() ) {
		if ( ! is_array( $cart_item_data ) || ! array_key_exists( self::ORDER_AGAIN_FLAG, $cart_item_data ) ) {
			return $passed;
		}

		if ( ! $this->notice_given && function_exists( 'wc_add_notice' ) ) {
			$this->notice_given = true;
			$order_url          = (string) $cart_item_data[ self::ORDER_AGAIN_FLAG ];
			$label              = $this->theme->reorder_button_label();

			$message = '' !== $order_url
				? sprintf(
					/* translators: 1: address of the order, 2: label of the button that opens a design. */
					__( 'Personalized items can’t be reordered this way. Use “%2$s” next to each of them in <a href="%1$s">your order</a>: it opens the design in the editor, where you can add it to the cart.', 'printess-editor' ),
					esc_url( $order_url ),
					esc_html( $label )
				)
				: sprintf(
					/* translators: %s: label of the button that opens a design. */
					__( 'Personalized items can’t be reordered this way. Use “%s” next to each of them in your order: it opens the design in the editor, where you can add it to the cart.', 'printess-editor' ),
					esc_html( $label )
				);

			wc_add_notice( $message, 'notice' );
		}

		++$this->left_out;

		return false;
	}

	/**
	 * Counts the lines "Order again" could not add for reasons of its own, once it has finished.
	 *
	 * WooCommerce then reports every line it did not add as "currently unavailable", the ones
	 * left out here included. Counted from what reached the cart, so that report can be put
	 * right ({@see self::correct_unavailable_notice()}).
	 *
	 * @param mixed $order_id Order.
	 * @param mixed $items    The order's lines.
	 * @param mixed $cart     The cart as "Order again" built it.
	 * @return void
	 */
	public function count_unavailable( $order_id, $items, $cart ): void {
		if ( 0 === $this->left_out || ! is_array( $items ) || ! is_array( $cart ) ) {
			return;
		}

		$missing = 0;

		foreach ( $items as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product || Order_Line_Data::is_personalized( $item ) ) {
				continue;
			}

			$added = false;

			foreach ( $cart as $line ) {
				if ( is_array( $line ) && (int) ( $line['product_id'] ?? 0 ) === (int) $item->get_product_id() && (int) ( $line['variation_id'] ?? 0 ) === (int) $item->get_variation_id() ) {
					$added = true;
					break;
				}
			}

			$missing += $added ? 0 : 1;
		}

		$this->really_unavailable = $missing;
	}

	/**
	 * Puts right WooCommerce's "N items … are currently unavailable" after "Order again".
	 *
	 * The designs left out are not unavailable, and the customer has already been told where
	 * to open them. WooCommerce adds this error straight after `woocommerce_ordered_again`, so
	 * the first error after it is that one: dropped when designs were all that was missing,
	 * else restated with the lines that really were unavailable.
	 *
	 * @param mixed $message Error message.
	 * @return mixed
	 */
	public function correct_unavailable_notice( $message ) {
		if ( null === $this->really_unavailable ) {
			return $message;
		}

		$missing                  = $this->really_unavailable;
		$this->really_unavailable = null;

		if ( 0 === $missing ) {
			return '';
		}

		return sprintf(
			/* translators: %d: number of order lines that could not be added to the cart. */
			_n(
				'%d item from your previous order is currently unavailable and could not be added to your cart.',
				'%d items from your previous order are currently unavailable and could not be added to your cart.',
				$missing,
				'printess-editor'
			),
			$missing
		);
	}

	/**
	 * The variation attributes an ordered line was sold with, `{attribute_*: value}`.
	 *
	 * Read from the line's meta the way WooCommerce's own "Order again" reads them, because a
	 * variation set to "any" for an attribute carries the chosen value only there.
	 *
	 * @param WC_Order_Item_Product $item Order line.
	 * @return array<string, string>
	 */
	public static function ordered_attributes( WC_Order_Item_Product $item ): array {
		$product_id = (int) $item->get_product_id();
		$attributes = array();

		foreach ( $item->get_meta_data() as $meta ) {
			$name  = (string) $meta->key;
			$value = $meta->value;

			if ( ! is_scalar( $value ) ) {
				continue;
			}

			if ( taxonomy_is_product_attribute( $name ) ) {
				$attributes[ 'attribute_' . sanitize_title( $name ) ] = sanitize_title( (string) $value );
			} elseif ( meta_is_product_attribute( $name, (string) $value, $product_id ) ) {
				$attributes[ 'attribute_' . sanitize_title( $name ) ] = html_entity_decode( wc_clean( (string) $value ), ENT_QUOTES, get_bloginfo( 'charset' ) );
			}
		}

		return $attributes;
	}

	/**
	 * What the page's script needs to know about the ordered line.
	 *
	 * @param WC_Order              $order Order.
	 * @param WC_Order_Item_Product $item  Order line.
	 * @param string                $key   Order key, for a guest order.
	 * @return array<string, mixed>
	 */
	private function config( WC_Order $order, WC_Order_Item_Product $item, string $key ): array {
		$request = array(
			'order_id' => $order->get_id(),
			'item_id'  => $item->get_id(),
			'nonce'    => wp_create_nonce( self::nonce_action( $order->get_id(), $item->get_id() ) ),
		);

		if ( 0 === (int) $order->get_customer_id() ) {
			$request['order_key'] = $key;
		}

		return array_merge(
			$this->page->product_config( (int) $item->get_product_id(), $item->get_product() ),
			array(
				'mode'         => 'reorder',
				'request'      => (object) $request,
				'saveUrl'      => esc_url_raw( rest_url( Storefront_Controller::NAMESPACE . '/cart/reorder' ) ),
				'backUrl'      => $this->back_url( $order ),
				'afterSaveUrl' => wc_get_cart_url(),
				'saveToken'    => Order_Line_Data::save_token( $item ),
				'thumbnailUrl' => Order_Line_Data::thumbnail_url( $item ),
				'variationId'  => (int) $item->get_variation_id(),

				// The ordered quantity, for the tracking events (W130).
				'quantity'     => (int) $item->get_quantity(),

				// Step 14: a line designed in SlimUi is reopened in SlimUi.
				'slimUi'       => (bool) $item->get_meta( Meta_Keys::ORDER_SLIM_UI_ITEM, true ),

				// An object even when empty, so the script can lay the editor's options over it.
				'attributes'   => (object) self::ordered_attributes( $item ),
				'strings'      => array(
					'loadFailed' => __( 'This design could not be opened. Ordered designs are kept for a limited time; it may no longer be available.', 'printess-editor' ),
					'saveFailed' => __( 'Your design could not be added to the cart. Please try again.', 'printess-editor' ),
				),
			)
		);
	}

	/**
	 * Finds an order and one of its product lines.
	 *
	 * @param int    $order_id Order.
	 * @param int    $item_id  Order line.
	 * @param string $key      Order key, for a guest order.
	 * @return array{0: WC_Order, 1: WC_Order_Item_Product}|null Null unless the visitor may reorder it.
	 */
	private function find( int $order_id, int $item_id, string $key ): ?array {
		if ( $order_id <= 0 || $item_id <= 0 ) {
			return null;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order || 'shop_order' !== $order->get_type() ) {
			return null;
		}

		$item = $order->get_item( $item_id );

		if ( ! $item instanceof WC_Order_Item_Product || ! $this->can_reorder( $order, $item, $key ) ) {
			return null;
		}

		return array( $order, $item );
	}

	/**
	 * The order statuses whose lines can be bought again.
	 *
	 * @param WC_Order $order Order.
	 * @return string[]
	 */
	private function statuses( WC_Order $order ): array {
		/**
		 * Filters the order statuses whose lines can be reopened and bought again.
		 *
		 * @since 2.0.0
		 *
		 * @param string[] $statuses Statuses without the `wc-` prefix. Default: the paid ones.
		 * @param WC_Order $order    Order.
		 */
		return (array) apply_filters( 'printess_v2_reorder_statuses', wc_get_is_paid_statuses(), $order );
	}

	/**
	 * Tells whether this plugin hides WooCommerce's "Order again" on an order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private function replaces_order_again( WC_Order $order ): bool {
		if ( ! $this->has_design( $order ) ) {
			return false;
		}

		/**
		 * Filters whether WooCommerce's "Order again" button is hidden on an order with designs.
		 *
		 * "Order again" copies lines without their designs, so personalized lines are left out
		 * of it either way. Where it is hidden, every line gets this plugin's "Add to basket"
		 * instead: a design opens in the editor, a plain line goes straight to the cart.
		 *
		 * @since 2.0.0
		 *
		 * @param bool     $hide  Whether to hide it.
		 * @param WC_Order $order Order.
		 */
		return (bool) apply_filters( 'printess_v2_hide_order_again_button', true, $order );
	}

	/**
	 * Tells whether an order has a personalized line.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private function has_design( WC_Order $order ): bool {
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item && Order_Line_Data::is_personalized( $item ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The order key the button may vouch for while an order view is being printed.
	 *
	 * WooCommerce prints a guest order's lines only to a visitor it has already let in: the
	 * order-received page and the Order Confirmation block check the order key from the
	 * address, the tracking form checks the email address. Printing the lines is the
	 * permission, so the button carries the order's own key; the reorder page and the save
	 * check that key again.
	 *
	 * @param WC_Order $order Order being shown.
	 * @return string Empty for a customer's order, which needs the login instead.
	 */
	private function current_key( WC_Order $order ): string {
		return (int) $order->get_customer_id() > 0 ? '' : (string) $order->get_order_key();
	}

	/**
	 * The order key on the reorder page's address.
	 *
	 * @return string
	 */
	private function requested_key(): string {
		$key = get_query_var( self::KEY_ARG, '' );

		return is_string( $key ) ? sanitize_text_field( $key ) : '';
	}

	/**
	 * Where the shopper returns to: the page they came from, if it is this shop's, or the order.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private function back_url( WC_Order $order ): string {
		$order_url = (int) $order->get_customer_id() > 0 ? $order->get_view_order_url() : $order->get_checkout_order_received_url();
		$referer   = wp_get_referer();

		if ( ! is_string( $referer ) || '' === $referer || false !== strpos( $referer, self::QUERY_ARG ) ) {
			return $order_url;
		}

		return wp_validate_redirect( $referer, $order_url );
	}

	/**
	 * Where a refused reorder page leads.
	 *
	 * @return string
	 */
	private function fallback_url(): string {
		$account = wc_get_page_permalink( 'myaccount' );

		return is_user_logged_in() && '' !== $account ? $account : wc_get_page_permalink( 'shop' );
	}

	/**
	 * The button's classes, matched to the theme's own buttons.
	 *
	 * @return string
	 */
	private function button_classes(): string {
		$classes = array( 'button', 'printess-reorder__button' );

		if ( function_exists( 'wc_wp_theme_get_element_class_name' ) ) {
			$theme_class = wc_wp_theme_get_element_class_name( 'button' );

			if ( is_string( $theme_class ) && '' !== $theme_class ) {
				$classes[] = $theme_class;
			}
		}

		return implode( ' ', $classes );
	}
}
