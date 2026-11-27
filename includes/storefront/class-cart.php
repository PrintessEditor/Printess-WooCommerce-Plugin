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
 * The design thumbnail wherever a line item shows an image.
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Cart_Item_Data;
use Printess\EditorV2\Cart\Circulation;
use Printess\EditorV2\Order\Order_Line_Data;
use Printess\EditorV2\Pricing\Line_Details;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Settings;
use WC_Order_Item;

/**
 * Replaces the product photo with the shopper's own design, everywhere WooCommerce shows one.
 *
 * "Everywhere" is the point. A shopper who personalized a mug and then sees a stock mug in
 * the cart has no way to tell whether their design was kept, and support tickets follow. The
 * classic cart, the mini-cart, checkout, order history, the order-received page and the
 * emails all render line images through different hooks, so each is covered here and the
 * block-based versions are covered in {@see Blocks}.
 *
 * Two rules throughout:
 *
 * - **Fall back to the product image.** A line with no thumbnail — an unpersonalized product
 *   in the same cart, or a design whose preview failed to render — must show its normal
 *   picture, not a broken one.
 * - **Keep the theme's own markup.** Only the `src` and the responsive attributes change.
 *   Replacing the whole `<img>` loses lazy loading, sizes, classes and whatever the theme
 *   wrapped around it.
 */
final class Cart {

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Builds the display hooks.
	 *
	 * @param Product_Settings $products Product settings resolver.
	 */
	public function __construct( Product_Settings $products ) {
		$this->products = $products;
	}

	/**
	 * Registers the display hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_cart_item_thumbnail', array( $this, 'filter_cart_thumbnail' ), 10, 2 );
		add_filter( 'woocommerce_order_item_thumbnail', array( $this, 'filter_order_thumbnail' ), 10, 2 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'add_cart_item_meta' ), 10, 2 );
	}

	/**
	 * Swaps a cart line's image for its design.
	 *
	 * @param string               $html Image markup.
	 * @param array<string, mixed> $item Cart item.
	 * @return string
	 */
	public function filter_cart_thumbnail( $html, $item ) {
		if ( ! is_string( $html ) || ! is_array( $item ) ) {
			return $html;
		}

		return $this->swap_image( $html, Cart_Item_Data::thumbnail_url( $item ) );
	}

	/**
	 * Swaps an order line's image for its design.
	 *
	 * @param string        $html Image markup.
	 * @param WC_Order_Item $item Order line.
	 * @return string
	 */
	public function filter_order_thumbnail( $html, $item ) {
		if ( ! is_string( $html ) || ! $item instanceof WC_Order_Item ) {
			return $html;
		}

		return $this->swap_image( $html, Order_Line_Data::thumbnail_url( $item ) );
	}

	/**
	 * Adds the design's page count, where the product shows it, and its surcharges to the
	 * line's displayed details ({@see Line_Details}).
	 *
	 * WooCommerce renders this in the classic cart and checkout, and the Cart block reads the
	 * same filter through its own schema, so one implementation covers both. The surcharge
	 * breakdown is the one the last totals calculation stored on the line.
	 *
	 * @param array<int, array<string, mixed>> $data Existing item data.
	 * @param array<string, mixed>             $item Cart item.
	 * @return array<int, array<string, mixed>>
	 */
	public function add_cart_item_meta( $data, $item ) {
		if ( ! is_array( $data ) || ! is_array( $item ) || ! Cart_Item_Data::is_personalized( $item ) ) {
			return $data;
		}

		$product_id = (int) ( $item['variation_id'] ?? 0 ) > 0 ? (int) $item['variation_id'] : (int) ( $item['product_id'] ?? 0 );
		$breakdown  = $item[ Meta_Keys::CART_PRICE_BREAKDOWN ] ?? null;
		$rows       = Line_Details::rows(
			(int) ( $item[ Meta_Keys::CART_PAGE_COUNT ] ?? 0 ),
			$product_id > 0 && $this->products->get_bool( $product_id, Meta_Keys::SHOW_PAGE_COUNT ),
			is_array( $breakdown ) ? $breakdown : null,
			array(),
			Circulation::of_line( $item )
		);

		foreach ( $rows as $row ) {
			$data[] = array(
				'key'     => $row['key'],
				'value'   => $row['value'],
				'display' => '',
			);
		}

		/**
		 * Filters the personalization details shown on a cart line.
		 *
		 * @since 2.0.0
		 *
		 * @param array<int, array<string, mixed>> $data Item data rows.
		 * @param array<string, mixed>             $item Cart item.
		 */
		return apply_filters( 'printess_v2_cart_item_data', $data, $item );
	}

	/**
	 * Points an existing `<img>` at the design, keeping everything else about it.
	 *
	 * The responsive attributes have to go with it. `srcset` and `sizes` still describe the
	 * product photo, and the browser will happily pick one of those over the `src` — which
	 * looks exactly like the design being lost at random widths.
	 *
	 * @param string $html      Image markup.
	 * @param string $thumbnail Design thumbnail URL.
	 * @return string
	 */
	private function swap_image( string $html, string $thumbnail ): string {
		if ( '' === $thumbnail || '' === $html || ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return $html;
		}

		/**
		 * Filters whether the design thumbnail replaces the product image here.
		 *
		 * Switched off while an email renders when the merchant has turned email thumbnails
		 * off, and available to anyone who needs the product photo in a particular context.
		 *
		 * @since 2.0.0
		 *
		 * @param bool   $use       Whether to show the design.
		 * @param string $thumbnail Design thumbnail URL.
		 */
		if ( ! apply_filters( 'printess_v2_use_design_thumbnail', true, $thumbnail ) ) {
			return $html;
		}

		$processor = new \WP_HTML_Tag_Processor( $html );

		if ( ! $processor->next_tag( 'img' ) ) {
			return $html;
		}

		$processor->set_attribute( 'src', $thumbnail );
		$processor->remove_attribute( 'srcset' );
		$processor->remove_attribute( 'sizes' );
		$processor->remove_attribute( 'data-src' );
		$processor->remove_attribute( 'data-srcset' );
		$processor->add_class( 'printess-design-thumbnail' );

		return $processor->get_updated_html();
	}
}
