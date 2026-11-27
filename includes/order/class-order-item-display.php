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
 * Page count and surcharges under a personalized order line.
 */

namespace Printess\EditorV2\Order;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Cart_Item_Data;
use Printess\EditorV2\Pricing\Line_Details;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Settings;
use stdClass;
use WC_Order;
use WC_Order_Item;
use WC_Order_Item_Product;

/**
 * Shows an order line the same details its cart line showed ({@see Line_Details}).
 *
 * The raw Printess meta is hidden from WooCommerce's own list, so these rows are added to the
 * line's **formatted** meta instead. That one filter reaches every place an order line is
 * printed: the order received page, My Account, the emails and the admin order screen.
 *
 * Whether the page count is shown is decided **at checkout** and kept on the line
 * ({@see Meta_Keys::ORDER_SHOW_PAGE_COUNT}), so an order keeps saying what the shopper saw even
 * if the product's setting changes later.
 */
final class Order_Item_Display {

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Builds the display.
	 *
	 * @param Product_Settings $products Product settings resolver.
	 */
	public function __construct( Product_Settings $products ) {
		$this->products = $products;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'remember_page_count_choice' ), 20, 3 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'add_rows' ), 10, 2 );
	}

	/**
	 * Keeps the product's "show the page count" choice on the order line.
	 *
	 * @param WC_Order_Item_Product $item      Order line.
	 * @param string                $cart_key  Cart item key, unused.
	 * @param array<string, mixed>  $cart_item Cart item.
	 * @return void
	 */
	public function remember_page_count_choice( $item, $cart_key, $cart_item ): void {
		if ( ! $item instanceof WC_Order_Item_Product || ! is_array( $cart_item ) || ! Cart_Item_Data::is_personalized( $cart_item ) ) {
			return;
		}

		$product_id = (int) ( $cart_item['variation_id'] ?? 0 ) > 0 ? (int) $cart_item['variation_id'] : (int) ( $cart_item['product_id'] ?? 0 );

		if ( $product_id > 0 && $this->products->get_bool( $product_id, Meta_Keys::SHOW_PAGE_COUNT ) ) {
			$item->add_meta_data( Meta_Keys::ORDER_SHOW_PAGE_COUNT, 'yes', true );
		}
	}

	/**
	 * Adds the rows to an order line's formatted meta.
	 *
	 * @param array<int|string, object> $formatted Formatted meta.
	 * @param WC_Order_Item             $item      Order line.
	 * @return array<int|string, object>
	 */
	public function add_rows( $formatted, $item ) {
		if ( ! is_array( $formatted ) || ! $item instanceof WC_Order_Item || ! Order_Line_Data::is_personalized( $item ) ) {
			return $formatted;
		}

		$breakdown = $item->get_meta( Meta_Keys::ORDER_PRICE_BREAKDOWN, true );
		$order     = $item->get_order();
		$args      = $order instanceof WC_Order ? array( 'currency' => $order->get_currency() ) : array();

		$rows = Line_Details::rows(
			(int) $item->get_meta( Meta_Keys::ORDER_PAGE_COUNT, true ),
			'yes' === $item->get_meta( Meta_Keys::ORDER_SHOW_PAGE_COUNT, true ),
			is_array( $breakdown ) ? $breakdown : null,
			$args,
			max( 0, (int) $item->get_meta( Meta_Keys::ORDER_CIRCULATION, true ) )
		);

		foreach ( $rows as $index => $row ) {
			$meta                = new stdClass();
			$meta->key           = 'printess_v2_detail_' . $index;
			$meta->value         = $row['value'];
			$meta->display_key   = $row['key'];
			$meta->display_value = esc_html( $row['value'] );

			$formatted[ 'printess_v2_detail_' . $index ] = $meta;
		}

		// Version 1's one key without an underscore is raw data the shopper's browser sent;
		// version 1 listed it as a row everywhere, JSON and all.
		foreach ( $formatted as $index => $meta ) {
			if ( is_object( $meta ) && 'printess-additional-settings' === ( $meta->key ?? '' ) ) {
				unset( $formatted[ $index ] );
			}
		}

		foreach ( self::v1_rows( $item ) as $key => $row ) {
			$meta                = new stdClass();
			$meta->key           = $key;
			$meta->value         = $row['value'];
			$meta->display_key   = $row['key'];
			$meta->display_value = $row['html'];

			$formatted[ $key ] = $meta;
		}

		return $formatted;
	}

	/**
	 * What version 1 showed customers about a line it ordered: the design name, and for dropshipped
	 * lines the tracking and shipping status its status callback wrote. Version 1 put them in its
	 * own "Personalized products" table; here they are rows of the line, so the order view, the
	 * emails and the order screen show them alike. Empty for lines without them.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return array<string, array{key: string, value: string, html: string}>
	 */
	public static function v1_rows( WC_Order_Item $item ): array {
		$rows     = array();
		$name     = trim( (string) $item->get_meta( '_printess-design-name', true ) );
		$tracking = trim( (string) $item->get_meta( Meta_Keys::ORDER_DROPSHIP_TRACKING_ID, true ) );
		$url      = trim( (string) $item->get_meta( Meta_Keys::ORDER_DROPSHIP_TRACKING_URL, true ) );
		$status   = trim( (string) $item->get_meta( Meta_Keys::ORDER_SHIPPING_STATUS, true ) );

		if ( '' !== $name ) {
			$rows['printess_v2_v1_design_name'] = array(
				'key'   => __( 'Design Name', 'printess-editor' ),
				'value' => $name,
				'html'  => esc_html( $name ),
			);
		}

		if ( '' !== $tracking || '' !== $url ) {
			$label = '' !== $tracking ? $tracking : $url;

			$rows['printess_v2_v1_tracking'] = array(
				'key'   => __( 'Tracking', 'printess-editor' ),
				'value' => $label,
				'html'  => in_array( wp_parse_url( $url, PHP_URL_SCHEME ), array( 'http', 'https' ), true )
					? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>'
					: esc_html( $label ),
			);
		}

		if ( '' !== $status ) {
			$rows['printess_v2_v1_shipping_status'] = array(
				'key'   => __( 'Shipping status', 'printess-editor' ),
				'value' => $status,
				'html'  => esc_html( 'shipped' === $status ? __( 'Shipped', 'printess-editor' ) : $status ),
			);
		}

		return $rows;
	}
}
