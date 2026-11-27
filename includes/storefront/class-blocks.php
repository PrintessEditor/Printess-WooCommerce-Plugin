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
 * The Cart and Checkout blocks, served entirely from the server.
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema;
use Printess\EditorV2\Cart\Cart_Bridge;
use Printess\EditorV2\Cart\Cart_Exception;
use Printess\EditorV2\Cart\Cart_Item_Data;
use Printess\EditorV2\Support\Logger;
use Throwable;

/**
 * Makes personalized lines work in the block cart and checkout, with no build step.
 *
 * Everything here is server-side on purpose. Version 1 "supported" the Cart block by
 * scraping the rendered DOM in polling loops of up to a hundred attempts, and it imported a
 * Store API namespace that WooCommerce removed in 7.2 — so it had both the fragility of
 * reading someone else's markup and a hard dependency on their internals.
 *
 * The three things a personalized line needs in the block world each have a supported
 * server-side hook:
 *
 * - the **design thumbnail** instead of the product photo, through
 *   `woocommerce_store_api_cart_item_images`;
 * - the **design data** for anything on the client that wants it, through
 *   `woocommerce_store_api_register_endpoint_data`;
 * - an **add-to-cart path** for block contexts with no usable form, through
 *   `woocommerce_store_api_register_update_callback`.
 *
 * Every registration is feature-detected. A WooCommerce without one of these functions gets
 * the classic behaviour rather than a fatal error, which matters because this plugin has to
 * survive WooCommerce changing its block internals again.
 */
final class Blocks {

	/**
	 * Store API namespace this plugin owns.
	 */
	private const NAMESPACE = 'printess-editor-v2';

	/**
	 * Cart bridge.
	 *
	 * @var Cart_Bridge
	 */
	private Cart_Bridge $bridge;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the block integration.
	 *
	 * @param Cart_Bridge $bridge Cart bridge.
	 * @param Logger      $logger Debug logger.
	 */
	public function __construct( Cart_Bridge $bridge, Logger $logger ) {
		$this->bridge = $bridge;
		$this->logger = $logger;
	}

	/**
	 * Registers everything the blocks need.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_store_api_cart_item_images', array( $this, 'filter_cart_item_images' ), 10, 2 );
		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api' ) );
	}

	/**
	 * Registers the Store API extensions once WooCommerce Blocks is ready.
	 *
	 * @return void
	 */
	public function register_store_api(): void {
		try {
			$this->register_endpoint_data();
			$this->register_update_callback();
		} catch ( Throwable $error ) {
			// A shop whose blocks cannot be extended still has to sell things.
			$this->logger->error( 'The Printess Store API extensions could not be registered.', array( 'error' => $error->getMessage() ) );
		}
	}

	/**
	 * Shows the design instead of the product photo in the Cart and Checkout blocks.
	 *
	 * @param array<int, object>   $images Image objects the Store API will return.
	 * @param array<string, mixed> $item   Cart item.
	 * @return array<int, object>
	 */
	public function filter_cart_item_images( $images, $item ) {
		if ( ! is_array( $item ) || ! is_array( $images ) ) {
			return $images;
		}

		$thumbnail = Cart_Item_Data::thumbnail_url( $item );

		if ( '' === $thumbnail ) {
			return $images;
		}

		$design = (object) array(
			'id'        => 0,
			'src'       => $thumbnail,
			'thumbnail' => $thumbnail,
			'srcset'    => '',
			'sizes'     => '',
			'name'      => __( 'Your design', 'printess-editor' ),
			'alt'       => __( 'Your design', 'printess-editor' ),
		);

		/*
		 * Replaces rather than prepends. The block shows the first image, and leaving the
		 * product photo behind it only means a shopper sees the stock picture if anything
		 * about the design image fails to load.
		 */
		return array( $design );
	}

	/**
	 * Exposes the line's design data under this plugin's namespace.
	 *
	 * @return void
	 */
	private function register_endpoint_data(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( CartItemSchema::class ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartItemSchema::IDENTIFIER,
				'namespace'       => self::NAMESPACE,
				'data_callback'   => array( $this, 'cart_item_data' ),
				'schema_callback' => array( $this, 'cart_item_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Registers the add-to-cart path for block contexts with no usable form.
	 *
	 * @return void
	 */
	private function register_update_callback(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}

		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::NAMESPACE,
				'callback'  => array( $this, 'handle_update' ),
			)
		);
	}

	/**
	 * Returns one cart line's design data.
	 *
	 * @param array<string, mixed> $item Cart item.
	 * @return array<string, mixed>
	 */
	public function cart_item_data( $item ): array {
		$item = is_array( $item ) ? $item : array();

		return array(
			'isPersonalized' => Cart_Item_Data::is_personalized( $item ),
			'thumbnailUrl'   => Cart_Item_Data::thumbnail_url( $item ),

			/**
			 * Filters, or asks for, the "Edit design" address of one cart line.
			 *
			 * The plugin answers it itself. A theme with a cart of its own calls
			 * `apply_filters( 'printess_v2_edit_design_url', '', $cart_item_key )` and gets the
			 * address, or an empty string for a line without a design.
			 *
			 * @since 2.0.0
			 *
			 * @param string $url Edit page address; empty on the way in.
			 * @param string $key Cart item key.
			 */
			'editUrl'        => (string) apply_filters( 'printess_v2_edit_design_url', '', (string) ( $item['key'] ?? '' ) ),
		);
	}

	/**
	 * Declares the shape of that data.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function cart_item_schema(): array {
		return array(
			'isPersonalized' => array(
				'description' => __( 'Whether this line carries a Printess design.', 'printess-editor' ),
				'type'        => 'boolean',
				'readonly'    => true,
			),
			'thumbnailUrl'   => array(
				'description' => __( 'Preview image of the design on this line.', 'printess-editor' ),
				'type'        => 'string',
				'readonly'    => true,
			),
			'editUrl'        => array(
				'description' => __( 'Address of the page that edits the design on this line.', 'printess-editor' ),
				'type'        => 'string',
				'readonly'    => true,
			),
		);
	}

	/**
	 * Handles a Store API cart update from this plugin's namespace.
	 *
	 * @param array<string, mixed> $data Payload sent by the storefront.
	 * @return void
	 * @throws \WC_REST_Exception When the design cannot be added, so the block shows the reason.
	 */
	public function handle_update( $data ): void {
		$data = is_array( $data ) ? $data : array();

		if ( 'add' !== ( $data['action'] ?? '' ) ) {
			return;
		}

		try {
			$this->bridge->add(
				(string) ( $data['ref'] ?? '' ),
				(int) ( $data['quantity'] ?? 1 ),
				$this->attributes( $data['attributes'] ?? array() )
			);
		} catch ( Cart_Exception $error ) {
			/*
			 * The Store API turns this into a response the block displays. Anything else
			 * would leave the shopper looking at an unchanged cart with no explanation.
			 */
			throw new \WC_REST_Exception( 'printess_v2_add_failed', esc_html( $error->getMessage() ), 400 );
		}
	}

	/**
	 * Cleans variation attributes from the payload.
	 *
	 * @param mixed $raw Raw attributes.
	 * @return array<string, string>
	 */
	private function attributes( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$attributes = array();

		foreach ( $raw as $name => $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}

			$name = sanitize_text_field( (string) $name );

			if ( '' !== $name ) {
				$attributes[ $name ] = sanitize_text_field( (string) $value );
			}
		}

		return $attributes;
	}
}
