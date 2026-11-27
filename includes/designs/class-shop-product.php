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
 * How a product is described to Printess's saved designs (step 13).
 */

namespace Printess\EditorV2\Designs;

defined( 'ABSPATH' ) || exit;

use WC_Product;

/**
 * The `product` part of `IShopData`: what "Saved designs" shows for a product.
 *
 * Always the **parent** product: saved designs are listed per product, and the variation is
 * part of the design's own data. Printess keeps this with each saved design, so a product
 * renamed later still shows its old name there until the design is saved again.
 */
final class Shop_Product {

	/**
	 * Describes a product.
	 *
	 * @param WC_Product $product The parent product.
	 * @return array{id: string, displayName: string, thumbnailUrl: string, shopUrl: string}
	 */
	public static function describe( WC_Product $product ): array {
		$image = (int) $product->get_image_id();
		$thumb = $image > 0 ? wp_get_attachment_image_url( $image, 'woocommerce_thumbnail' ) : '';

		return array(
			'id'           => (string) $product->get_id(),
			'displayName'  => wp_strip_all_tags( $product->get_name() ),
			'thumbnailUrl' => is_string( $thumb ) ? $thumb : '',
			'shopUrl'      => (string) get_permalink( $product->get_id() ),
		);
	}
}
