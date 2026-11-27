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
 * Works out which variation a reopened design ends on.
 */

namespace Printess\EditorV2\Cart;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Support\Logger;
use WC_Product;
use WC_Product_Variable;

/**
 * Resolves the variation a design reopened in the editor stands for (steps 05 and 11).
 *
 * The editor's options are laid over the ones the design started with — a cart line's or an
 * ordered line's. When together they name no variation the product sells, or the product has
 * no variations at all, the design keeps the variation it had.
 */
final class Variation_Resolver {

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the resolver.
	 *
	 * @param Logger $logger Debug logger.
	 */
	public function __construct( Logger $logger ) {
		$this->logger = $logger;
	}

	/**
	 * Returns the variation id and attributes the design should be.
	 *
	 * @param int                                    $product_id Parent product.
	 * @param array{0: int, 1: array<string,string>} $current    The variation id and attributes it started with.
	 * @param array<string, string>                  $attributes Options the editor ended on.
	 * @return array{0: int, 1: array<string,string>}
	 */
	public function resolve( int $product_id, array $current, array $attributes ): array {
		$parent = wc_get_product( $product_id );

		if ( ! $parent instanceof WC_Product_Variable || array() === $attributes ) {
			return $current;
		}

		$wanted = $current[1];

		foreach ( $attributes as $name => $value ) {
			if ( 0 === strpos( (string) $name, 'attribute_' ) && '' !== (string) $value ) {
				$wanted[ (string) $name ] = (string) $value;
			}
		}

		if ( $wanted === $current[1] ) {
			return $current;
		}

		$store        = \WC_Data_Store::load( 'product' );
		$variation_id = (int) $store->find_matching_product_variation( $parent, $wanted );
		$variation    = $variation_id > 0 ? wc_get_product( $variation_id ) : null;

		if ( ! $variation instanceof WC_Product || ! $variation->is_purchasable() ) {
			$this->logger->debug( 'The edited options name no variation the product sells; the design keeps its variation.', array( 'options' => $wanted ) );

			return $current;
		}

		return array( $variation_id, $wanted );
	}
}
