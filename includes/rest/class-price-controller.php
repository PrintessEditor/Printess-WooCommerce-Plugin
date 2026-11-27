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
 * The price preview the editor shows while a design changes (step 08).
 */

namespace Printess\EditorV2\Rest;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Pricing\Cart_Pricing;
use Printess\EditorV2\Product\Product_Settings;
use Printess\EditorV2\Support\Logger;
use Throwable;
use WC_Product;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `GET /printess/v2/price` — what one unit of this design costs, for display.
 *
 * Parameters: `product`, `variation` (0 for none), `pageCount`, `formFields` (a JSON object of
 * name => value). The answer is `{productId, display, regular, surcharge, breakdown}` in the
 * shop's display prices; the browser formats it with the shop's rules (pitfall P59).
 *
 * Public, without a nonce, and read-only: it tells anyone what the product page could tell
 * them, and it never decides a price. The cart computes its own with the same calculator
 * ({@see Cart_Pricing}). The variation is resolved by the page, which already knows it; one
 * that does not belong to the product is ignored rather than trusted.
 */
final class Price_Controller {

	/**
	 * Cart pricing, whose preview this serves.
	 *
	 * @var Cart_Pricing
	 */
	private Cart_Pricing $pricing;

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the controller.
	 *
	 * @param Cart_Pricing     $pricing  Cart pricing.
	 * @param Product_Settings $products Product settings resolver.
	 * @param Logger           $logger   Debug logger.
	 */
	public function __construct( Cart_Pricing $pricing, Product_Settings $products, Logger $logger ) {
		$this->pricing  = $pricing;
		$this->products = $products;
		$this->logger   = $logger;
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Declares the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			Storefront_Controller::NAMESPACE,
			'/price',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'product'    => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'variation'  => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'pageCount'  => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'formFields' => array(
						'type'    => 'string',
						'default' => '{}',
					),
				),
			)
		);
	}

	/**
	 * Answers the preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function preview( WP_REST_Request $request ) {
		try {
			$product = $this->product( (int) $request->get_param( 'product' ), (int) $request->get_param( 'variation' ) );

			if ( null === $product ) {
				return new WP_Error( 'printess_v2_not_personalizable', __( 'This product cannot be personalized.', 'printess-editor' ), array( 'status' => 404 ) );
			}

			// Tax display follows the shopper's location, which lives in the customer object.
			if ( function_exists( 'wc_load_cart' ) ) {
				wc_load_cart();
			}

			$response = new WP_REST_Response( $this->pricing->preview( $product, $request->get_param( 'pageCount' ), (string) $request->get_param( 'formFields' ) ) );
			$response->header( 'Cache-Control', 'no-store' );

			return $response;
		} catch ( Throwable $error ) {
			$this->logger->error( 'The price preview failed.', array( 'error' => $error->getMessage() ) );

			return new WP_Error( 'printess_v2_price_failed', __( 'The price could not be calculated.', 'printess-editor' ), array( 'status' => 500 ) );
		}
	}

	/**
	 * The product to price: the variation when it belongs to the product, else the product.
	 *
	 * @param int $product_id   Product id.
	 * @param int $variation_id Variation id, or 0.
	 * @return WC_Product|null Null when the product does not exist, is not visible or is not personalizable.
	 */
	private function product( int $product_id, int $variation_id ): ?WC_Product {
		$product = wc_get_product( $product_id );

		if ( ! $product instanceof WC_Product || 'publish' !== $product->get_status() || ! $this->products->is_personalizable( $product_id ) ) {
			return null;
		}

		if ( $variation_id > 0 ) {
			$variation = wc_get_product( $variation_id );

			if ( $variation instanceof WC_Product && $variation->get_parent_id() === $product_id ) {
				return $variation;
			}
		}

		return $product;
	}
}
