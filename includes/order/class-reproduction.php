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
 * Producing dropshipped lines again: on the same order, or on a free copy of it.
 */

namespace Printess\EditorV2\Order;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Rest\Storefront_Controller;
use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Support\Logger;
use Printess\EditorV2\Support\View;
use Throwable;
use WC_Order;
use WC_Order_Item;
use WC_Order_Item_Fee;
use WC_Order_Item_Product;
use WC_Order_Item_Shipping;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Asks how a dropshipped line is produced again, and does it.
 *
 * A dropship line is not simply restarted. The merchant chooses:
 *
 * - **which line items**: this one, every dropship line item as one shipment, or every
 *   personalized line item of the order;
 * - **which order number**: the same, or a **copy** of the order with a new number. Some
 *   dropshippers (SiteFlow, for one) refuse an order number they have already received.
 *
 * A copy holds either the line items selected for production or every line item of the order
 * (stock items the dropshipper also ships). It keeps the real prices, and one discount line brings its
 * total to zero. It sits in the customer's account like any order, so it carries a notice
 * saying why — a default from the settings, reworded by the merchant before the copy is made.
 * No email goes out for it: WooCommerce's order emails are off for copies, and the notice is
 * added without its "note added" email. Copied personalized lines that are not produced again
 * wait for approval, so nothing in the copy is produced without the merchant choosing it.
 *
 * The question itself is a dialog on the order screen (`order.js`), asked on "Restart
 * production" of any dropship line, and on "Approve" of one that has been sent to a dropshipper
 * before — the latter is the step 12 case of a merchant edit being started.
 */
final class Reproduction {

	/**
	 * WooCommerce emails that never go out for a copy.
	 */
	private const SILENT_EMAILS = array( 'new_order', 'customer_processing_order', 'customer_completed_order', 'customer_on_hold_order' );

	/**
	 * Line meta a copied line does not take over: the production state of the original.
	 */
	private const NOT_COPIED = array(
		Meta_Keys::ORDER_JOB_ID,
		Meta_Keys::ORDER_RESULT,
		Meta_Keys::ORDER_PRODUCTION_STATUS,
		Meta_Keys::ORDER_PRODUCTION_ERROR,
		Meta_Keys::ORDER_DROPSHIPPING,
		Meta_Keys::ORDER_DROPSHIP_RECORD,
		Meta_Keys::ORDER_DROPSHIP_NONCE,
		Meta_Keys::ORDER_DROPSHIP_TRACKING_ID,
		Meta_Keys::ORDER_DROPSHIP_TRACKING_URL,
		Meta_Keys::ORDER_SHIPPING_STATUS,
		Meta_Keys::ORDER_VALID_UNTIL,
		'_reduced_stock',
		'_restock_refunded_items',
	);

	/**
	 * Production service.
	 *
	 * @var Production_Service
	 */
	private Production_Service $production;

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Orders whose dialog has been printed in this request.
	 *
	 * @var array<int, bool>
	 */
	private array $printed = array();

	/**
	 * The copy created in this request, whose customer notice is not emailed.
	 *
	 * @var int
	 */
	private int $creating = 0;

	/**
	 * Builds the reproduction integration.
	 *
	 * @param Production_Service $production Production service.
	 * @param Settings           $settings   Global settings.
	 * @param Logger             $logger     Debug logger.
	 */
	public function __construct( Production_Service $production, Settings $settings, Logger $logger ) {
		$this->production = $production;
		$this->settings   = $settings;
		$this->logger     = $logger;
	}

	/**
	 * Registers the route, the dialog and the email guard.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// After the panel, so the dialog follows the first panel of the order.
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'render_dialog' ), 20, 2 );

		foreach ( self::SILENT_EMAILS as $email ) {
			add_filter( 'woocommerce_email_enabled_' . $email, array( $this, 'silence_copy' ), 10, 2 );
		}

		add_filter( 'woocommerce_email_enabled_customer_note', array( $this, 'silence_notice' ), 10, 2 );
	}

	/**
	 * The notice a copy carries when the merchant has set none, in the site's language.
	 *
	 * @return string
	 */
	public static function builtin_notice(): string {
		/* translators: {order} is replaced by the original order number; keep it as it is. */
		return __( 'This order is a free reproduction of your order #{order}. We are producing these items again for you. You will not be charged for it.', 'printess-editor' );
	}

	/**
	 * The notice proposed for a copy of an order.
	 *
	 * @param WC_Order $order The order being copied.
	 * @return string
	 */
	public function default_notice( WC_Order $order ): string {
		$text = trim( (string) $this->settings->get( Defaults::REPRODUCTION_NOTICE ) );

		return str_replace( '{order}', (string) $order->get_order_number(), '' !== $text ? $text : self::builtin_notice() );
	}

	/**
	 * Prints the dialog once per order, after the first personalized line's panel.
	 *
	 * @param int           $item_id Order line id.
	 * @param WC_Order_Item $item    Order line.
	 * @return void
	 */
	public function render_dialog( $item_id, $item ): void {
		try {
			if ( ! $item instanceof WC_Order_Item || ! Order_Line_Data::is_personalized( $item ) ) {
				return;
			}

			$order = $item->get_order();

			if ( ! $order instanceof WC_Order || isset( $this->printed[ $order->get_id() ] ) ) {
				return;
			}

			$this->printed[ $order->get_id() ] = true;

			View::render(
				'includes/order/views/reproduce-dialog.php',
				array(
					'order_number' => (string) $order->get_order_number(),
					'notice'       => $this->default_notice( $order ),
				)
			);
		} catch ( Throwable $error ) {
			$this->logger->error( 'The reproduction dialog could not be rendered.', array( 'error' => $error->getMessage() ) );
		}
	}

	/**
	 * Keeps WooCommerce's order emails from going out for a copy.
	 *
	 * @param mixed $enabled Whether the email is on.
	 * @param mixed $order   The email's object.
	 * @return mixed
	 */
	public function silence_copy( $enabled, $order = null ) {
		if ( $order instanceof WC_Order && '' !== (string) $order->get_meta( Meta_Keys::ORDER_REPRODUCTION_OF, true ) ) {
			return false;
		}

		return $enabled;
	}

	/**
	 * Keeps the copy's notice from being emailed while the copy is made.
	 *
	 * A customer note the merchant adds to the copy later is emailed as usual.
	 *
	 * @param mixed $enabled Whether the email is on.
	 * @param mixed $order   The email's object.
	 * @return mixed
	 */
	public function silence_notice( $enabled, $order = null ) {
		if ( 0 !== $this->creating && $order instanceof WC_Order && $order->get_id() === $this->creating ) {
			return false;
		}

		return $enabled;
	}

	/**
	 * Declares the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			Storefront_Controller::NAMESPACE,
			'/production/reproduce',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reproduce' ),
				'permission_callback' => array( $this, 'may_edit_orders' ),
				'args'                => array(
					'order'      => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'line'       => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'scope'      => array(
						'type'    => 'string',
						'enum'    => array( 'line', 'dropship', 'all' ),
						'default' => 'line',
					),
					'copy'       => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'copy_lines' => array(
						'type'    => 'string',
						'enum'    => array( 'selected', 'all' ),
						'default' => 'selected',
					),
					'notice'     => array(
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
	 * Produces the chosen lines again, on this order or on a copy.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error `{lines: {lineId: state}}`, or `{copy: {id, number, editUrl, lines}}`.
	 */
	public function reproduce( WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request->get_param( 'order' ) );

		if ( ! $order instanceof WC_Order ) {
			return new WP_Error( 'printess_v2_no_order', __( 'That order does not exist.', 'printess-editor' ), array( 'status' => 404 ) );
		}

		$item = $order->get_item( (int) $request->get_param( 'line' ) );

		if ( ! $item instanceof WC_Order_Item || ! Order_Line_Data::is_personalized( $item ) ) {
			return new WP_Error( 'printess_v2_no_line', __( 'That order line does not exist, or it has no design.', 'printess-editor' ), array( 'status' => 404 ) );
		}

		$lines = $this->selected_lines( $order, $item, (string) $request->get_param( 'scope' ) );

		try {
			if ( ! $request->get_param( 'copy' ) ) {
				return new WP_REST_Response( array( 'lines' => (object) $this->with_results( $this->production->reproduce( $order, $lines ) ) ), 200 );
			}

			$notice = trim( sanitize_textarea_field( (string) $request->get_param( 'notice' ) ) );
			$copied = 'all' === $request->get_param( 'copy_lines' ) ? array_values( $order->get_items() ) : $lines;
			$copy   = $this->copy( $order, $copied, $lines, '' !== $notice ? $notice : $this->default_notice( $order ) );
		} catch ( Production_Exception $error ) {
			return new WP_Error( 'printess_v2_refused', $error->getMessage(), array( 'status' => 409 ) );
		} catch ( Throwable $error ) {
			$this->logger->error(
				'Producing lines again failed.',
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

		return new WP_REST_Response(
			array(
				'copy' => array(
					'id'      => $copy['order']->get_id(),
					'number'  => (string) $copy['order']->get_order_number(),
					'editUrl' => esc_url_raw( $copy['order']->get_edit_order_url() ),
					'lines'   => (object) $copy['states'],
				),
			),
			200
		);
	}

	/**
	 * The line items a scope stands for.
	 *
	 * - `line`: the one the merchant clicked;
	 * - `dropship`: every dropship line item, produced as one run and so one shipment — or just
	 *   the clicked one, if it is not dropshipped itself;
	 * - `all`: every personalized line item, dropshipped or not; its dropship ones still ship
	 *   together.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  The line item the merchant clicked.
	 * @param string        $scope `line`, `dropship` or `all`.
	 * @return array<int, WC_Order_Item>
	 */
	private function selected_lines( WC_Order $order, WC_Order_Item $item, string $scope ): array {
		if ( 'all' === $scope ) {
			return array_values(
				array_filter(
					$order->get_items(),
					static function ( $line ) {
						return $line instanceof WC_Order_Item && Order_Line_Data::is_personalized( $line );
					}
				)
			);
		}

		if ( 'dropship' === $scope && $this->production->is_dropshipped( $item ) ) {
			return $this->production->dropship_lines( $order );
		}

		return array( $item );
	}

	/**
	 * Adds the rendered result links to each state, as the panel's other actions do.
	 *
	 * @param array<int, array<string, mixed>> $states States by line id.
	 * @return array<int, array<string, mixed>>
	 */
	private function with_results( array $states ): array {
		foreach ( $states as $line_id => $state ) {
			$states[ $line_id ]['resultsHtml'] = View::capture(
				'includes/order/views/production-results.php',
				array( 'result' => $state['result'] )
			);
		}

		return $states;
	}

	/**
	 * Copies an order free of charge and produces the chosen lines on the copy.
	 *
	 * Production happens before the copy is set to processing, so the lines are claimed by the
	 * time the paid status reaches the automatic production (step 09), which then finds nothing
	 * left to do — whatever the approval setting.
	 *
	 * @param WC_Order                  $source   The order copied.
	 * @param array<int, WC_Order_Item> $copied   Its lines that go into the copy.
	 * @param array<int, WC_Order_Item> $produced Its lines produced again on the copy.
	 * @param string                    $notice   Shown to the customer on the copy.
	 * @return array{order: WC_Order, states: array<int, array<string, mixed>>}
	 * @throws Production_Exception When there is nothing to copy.
	 */
	public function copy( WC_Order $source, array $copied, array $produced, string $notice ): array {
		$produce_ids = array_map(
			static function ( WC_Order_Item $item ): int {
				return $item->get_id();
			},
			$produced
		);

		$copy = wc_create_order(
			array(
				'customer_id' => $source->get_customer_id(),
				'created_via' => 'printess-reproduction',
			)
		);

		if ( ! $copy instanceof WC_Order ) {
			throw new Production_Exception( esc_html__( 'The order could not be copied.', 'printess-editor' ) );
		}

		// First, so no email can go out for the copy from here on.
		$copy->update_meta_data( Meta_Keys::ORDER_REPRODUCTION_OF, (string) $source->get_id() );
		$copy->set_currency( $source->get_currency() );
		$copy->set_prices_include_tax( $source->get_prices_include_tax() );
		$copy->set_address( $source->get_address( 'billing' ), 'billing' );
		$copy->set_address( $source->get_address( 'shipping' ), 'shipping' );
		$copy->set_payment_method_title( __( 'No charge (reproduction)', 'printess-editor' ) );

		$map = array();

		foreach ( $copied as $item ) {
			if ( $item instanceof WC_Order_Item_Product ) {
				$map[ $item->get_id() ] = $this->copy_product_line( $copy, $item );
			}
		}

		// The shipping method goes along: its name is part of the address a dropshipper gets.
		foreach ( $source->get_items( 'shipping' ) as $shipping ) {
			if ( $shipping instanceof WC_Order_Item_Shipping ) {
				$this->copy_shipping_line( $copy, $shipping );
			}
		}

		$this->add_no_charge( $copy );
		$copy->save();

		$to_produce = array();

		foreach ( $map as $source_id => $line ) {
			if ( ! Order_Line_Data::is_personalized( $line ) ) {
				continue;
			}

			if ( in_array( $source_id, $produce_ids, true ) ) {
				$to_produce[] = $line;
			} else {
				$this->production->hold_for_approval( $copy, $line );
			}
		}

		$copy->add_order_note(
			sprintf(
				/* translators: %s: original order number. */
				__( 'Printess: free copy of order #%s, made to produce its lines again under a new order number.', 'printess-editor' ),
				$source->get_order_number()
			),
			0,
			true
		);

		/*
		 * Kept for the rest of the request rather than reset after the note: a shop that defers
		 * transactional emails sends this one at shutdown, and it must still find the flag.
		 */
		$this->creating = $copy->get_id();
		$copy->add_order_note( $notice, 1, true );

		$source->add_order_note(
			sprintf(
				/* translators: 1: number of lines produced again, 2: number of the copy. */
				_n( 'Printess: %1$d line produced again as the free copy #%2$s.', 'Printess: %1$d lines produced again as the free copy #%2$s.', count( $to_produce ), 'printess-editor' ),
				count( $to_produce ),
				$copy->get_order_number()
			),
			0,
			true
		);

		$states = $this->production->reproduce( $copy, $to_produce );

		$copy->set_status( 'processing' );
		$copy->save();

		$this->logger->debug(
			'Copied an order to produce lines again.',
			array(
				'order' => $source->get_id(),
				'copy'  => $copy->get_id(),
				'lines' => array_keys( $states ),
			)
		);

		return array(
			'order'  => wc_get_order( $copy->get_id() ),
			'states' => $states,
		);
	}

	/**
	 * Copies one product line, with its price, design and attributes but not its production.
	 *
	 * @param WC_Order              $copy The copy.
	 * @param WC_Order_Item_Product $item The line copied.
	 * @return WC_Order_Item_Product The new line, saved.
	 */
	private function copy_product_line( WC_Order $copy, WC_Order_Item_Product $item ): WC_Order_Item_Product {
		$line = new WC_Order_Item_Product();

		$line->set_props(
			array(
				'name'         => $item->get_name(),
				'product_id'   => $item->get_product_id(),
				'variation_id' => $item->get_variation_id(),
				'quantity'     => $item->get_quantity(),
				'tax_class'    => $item->get_tax_class(),
				'subtotal'     => $item->get_subtotal(),
				'subtotal_tax' => $item->get_subtotal_tax(),
				'total'        => $item->get_total(),
				'total_tax'    => $item->get_total_tax(),
				'taxes'        => $item->get_taxes(),
			)
		);

		foreach ( $item->get_meta_data() as $meta ) {
			$data = $meta->get_data();

			if ( ! in_array( $data['key'], self::NOT_COPIED, true ) ) {
				$line->add_meta_data( $data['key'], $data['value'], false );
			}
		}

		$copy->add_item( $line );
		$line->save();

		return $line;
	}

	/**
	 * Copies one shipping line, with its cost; the discount covers it.
	 *
	 * @param WC_Order               $copy     The copy.
	 * @param WC_Order_Item_Shipping $shipping The line copied.
	 * @return void
	 */
	private function copy_shipping_line( WC_Order $copy, WC_Order_Item_Shipping $shipping ): void {
		$line = new WC_Order_Item_Shipping();

		$line->set_props(
			array(
				'method_title' => $shipping->get_method_title(),
				'method_id'    => $shipping->get_method_id(),
				'instance_id'  => $shipping->get_instance_id(),
				'total'        => $shipping->get_total(),
				'taxes'        => $shipping->get_taxes(),
			)
		);

		foreach ( $shipping->get_meta_data() as $meta ) {
			$data = $meta->get_data();
			$line->add_meta_data( $data['key'], $data['value'], false );
		}

		$copy->add_item( $line );
	}

	/**
	 * Adds the discount line that brings the copy's total to zero, tax included.
	 *
	 * A negative fee, with each tax rate negated exactly, so the copy keeps the real prices of
	 * what it contains and still costs nothing.
	 *
	 * @param WC_Order $copy The copy, with its lines.
	 * @return void
	 */
	private function add_no_charge( WC_Order $copy ): void {
		$net   = 0.0;
		$taxes = array();

		foreach ( $copy->get_items( array( 'line_item', 'shipping' ) ) as $line ) {
			$net += (float) $line->get_total();

			foreach ( (array) ( $line->get_taxes()['total'] ?? array() ) as $rate => $amount ) {
				$taxes[ $rate ] = ( $taxes[ $rate ] ?? 0.0 ) + (float) $amount;
			}
		}

		$fee = new WC_Order_Item_Fee();
		$fee->set_name( __( 'Reproduction – no charge', 'printess-editor' ) );
		$fee->set_amount( (string) -$net );
		$fee->set_total( (string) -$net );
		$fee->set_taxes(
			array(
				'total' => array_map(
					static function ( $amount ) {
						return (string) -$amount;
					},
					$taxes
				),
			)
		);

		$copy->add_item( $fee );
		$copy->update_taxes();
		$copy->calculate_totals( false );
	}
}
