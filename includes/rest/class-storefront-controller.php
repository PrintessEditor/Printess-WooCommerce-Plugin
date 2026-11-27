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
 * The routes the storefront calls while a shopper is designing.
 */

namespace Printess\EditorV2\Rest;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Cart_Bridge;
use Printess\EditorV2\Cart\Cart_Exception;
use Printess\EditorV2\Cart\Cart_Line_Editor;
use Printess\EditorV2\Cart\Design_Session;
use Printess\EditorV2\Storefront\Reorder;
use Printess\EditorV2\Support\Logger;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Storefront routes: stage a finished design, and add one to the cart.
 *
 * These are public by necessity — shoppers are not logged in — so they are built to be safe
 * with no identity behind them, rather than guarded by one:
 *
 * - They only ever touch **the caller's own session and cart**. A design reference names
 *   something in that session and nothing else. It is not a capability and cannot reach
 *   another shopper's data.
 * - Nothing here trusts a price, a product's personalizability, or the shape of a save
 *   token. {@see Design_Session} settles all of that on the way in, once.
 *
 * **There is deliberately no nonce**, and that is worth justifying rather than assuming.
 * Both routes already require a secret the caller must possess: `/design` needs a save token
 * that only Printess issues, and `/cart/add` needs a 128-bit reference that exists solely in
 * the caller's own session. A forged cross-site request has neither, so a nonce would add no
 * protection — while a full-page cache serving a stale one is an everyday condition on a
 * shop, and would stop real shoppers from adding their design. WooCommerce reaches the same
 * conclusion for its own add-to-cart, which has no nonce either.
 *
 * `/cart/replace` (step 05) **does** check one, because the reasoning does not carry over. It
 * is posted from the edit page, which is never cached, so the nonce is always fresh; and what
 * it names — a cart line key — is derived from the line's data rather than being a random
 * secret. For guests WooCommerce ties nonces to the shopper's session, so the nonce binds the
 * request to this shopper's own edit page.
 */
final class Storefront_Controller {

	/**
	 * REST namespace, shared with the admin routes.
	 */
	public const NAMESPACE = 'printess/v2';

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
	 * Cart line editor.
	 *
	 * @var Cart_Line_Editor
	 */
	private Cart_Line_Editor $lines;

	/**
	 * Reorder (step 11).
	 *
	 * @var Reorder
	 */
	private Reorder $reorder;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the controller.
	 *
	 * @param Design_Session   $designs Staged designs.
	 * @param Cart_Bridge      $bridge  Cart bridge.
	 * @param Cart_Line_Editor $lines   Cart line editor.
	 * @param Reorder          $reorder Reorder.
	 * @param Logger           $logger  Debug logger.
	 */
	public function __construct( Design_Session $designs, Cart_Bridge $bridge, Cart_Line_Editor $lines, Reorder $reorder, Logger $logger ) {
		$this->designs = $designs;
		$this->bridge  = $bridge;
		$this->lines   = $lines;
		$this->reorder = $reorder;
		$this->logger  = $logger;
	}

	/**
	 * The nonce action for editing one cart line.
	 *
	 * @param string $key Cart item key.
	 * @return string
	 */
	public static function edit_nonce_action( string $key ): string {
		return 'printess_v2_edit_line_' . $key;
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Declares the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/design',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'stage_design' ),
				'permission_callback' => '__return_true',
				'args'                => $this->design_args(),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cart/add',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_to_cart' ),
				'permission_callback' => '__return_true',
				'args'                => $this->add_args(),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cart/replace',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'replace_line' ),
				'permission_callback' => '__return_true',
				'args'                => $this->replace_args(),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/cart/reorder',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reorder_line' ),
				'permission_callback' => '__return_true',
				'args'                => $this->reorder_args(),
			)
		);
	}

	/**
	 * Stages a finished design and returns its reference.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function stage_design( WP_REST_Request $request ) {
		try {
			$this->ensure_cart();

			$ref = $this->designs->stage(
				array(
					'product_id'    => $request->get_param( 'product_id' ),
					'variation_id'  => $request->get_param( 'variation_id' ),
					'save_token'    => $request->get_param( 'save_token' ),
					'thumbnail_url' => $request->get_param( 'thumbnail_url' ),
					'page_count'    => $request->get_param( 'page_count' ),
					'form_fields'   => $request->get_param( 'form_fields' ),
					'record_count'  => $request->get_param( 'record_count' ),
					'circulation'   => $request->get_param( 'circulation' ),
					'slim_ui'       => $request->get_param( 'slim_ui' ),
				)
			);
		} catch ( Throwable $error ) {
			return $this->failure( 'printess_v2_design_failed', $error );
		}

		if ( '' === $ref ) {
			return new WP_Error(
				'printess_v2_design_rejected',
				__( 'This design could not be saved. Please try personalizing the product again.', 'printess-editor' ),
				array( 'status' => 400 )
			);
		}

		return new WP_REST_Response( array( 'ref' => $ref ), 201 );
	}

	/**
	 * Adds a staged design to the cart, for storefronts with no usable add-to-cart form.
	 *
	 * The response deliberately carries no cart fragments. Rebuilding them here would mean
	 * reimplementing WooCommerce's own refresh; the storefront triggers `wc_fragment_refresh`
	 * instead, so the theme's cart widgets update through the path they already use.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function add_to_cart( WP_REST_Request $request ) {
		try {
			$this->ensure_cart();

			$key = $this->bridge->add(
				(string) $request->get_param( 'ref' ),
				(int) $request->get_param( 'quantity' ),
				$this->attributes( $request->get_param( 'attributes' ) )
			);
		} catch ( Cart_Exception $error ) {
			// Written for a shopper, so it is shown rather than swallowed.
			return new WP_Error( 'printess_v2_add_failed', $error->getMessage(), array( 'status' => 409 ) );
		} catch ( Throwable $error ) {
			return $this->failure( 'printess_v2_add_failed', $error );
		}

		return new WP_REST_Response(
			array(
				'cart_item_key' => $key,
				'cart_hash'     => $this->cart_hash(),
			),
			201
		);
	}

	/**
	 * Replaces a personalized cart line with its edited design (step 05).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function replace_line( WP_REST_Request $request ) {
		try {
			$this->ensure_cart();

			$key = Cart_Line_Editor::normalize_key( (string) $request->get_param( 'key' ) );

			if ( '' === $key || ! wp_verify_nonce( (string) $request->get_param( 'nonce' ), self::edit_nonce_action( $key ) ) ) {
				return new WP_Error(
					'printess_v2_edit_expired',
					__( 'This edit page has expired. Please open "Edit design" from your cart again.', 'printess-editor' ),
					array( 'status' => 403 )
				);
			}

			$new_key = $this->lines->replace(
				$key,
				array(
					'save_token'    => $request->get_param( 'save_token' ),
					'thumbnail_url' => $request->get_param( 'thumbnail_url' ),
					'page_count'    => $request->get_param( 'page_count' ),
					'form_fields'   => $request->get_param( 'form_fields' ),
					'record_count'  => $request->get_param( 'record_count' ),
					'circulation'   => $request->get_param( 'circulation' ),
				),
				$this->attributes( $request->get_param( 'attributes' ) )
			);
		} catch ( Cart_Exception $error ) {
			return new WP_Error( 'printess_v2_replace_failed', $error->getMessage(), array( 'status' => 409 ) );
		} catch ( Throwable $error ) {
			return $this->failure( 'printess_v2_replace_failed', $error );
		}

		return new WP_REST_Response(
			array(
				'cart_item_key' => $new_key,
				'redirect'      => esc_url_raw( wc_get_cart_url() ),
			),
			200
		);
	}

	/**
	 * Adds a reopened ordered design to the cart as a new line (step 11).
	 *
	 * The order is only read. Who may reorder is checked again here, on top of the nonce: a
	 * guest's nonce is shared by every guest without a session, so it proves nothing about the
	 * order; the order key does.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reorder_line( WP_REST_Request $request ) {
		$order_id = (int) $request->get_param( 'order_id' );
		$item_id  = (int) $request->get_param( 'item_id' );

		try {
			$this->ensure_cart();

			if ( ! wp_verify_nonce( (string) $request->get_param( 'nonce' ), Reorder::nonce_action( $order_id, $item_id ) ) ) {
				return new WP_Error(
					'printess_v2_reorder_expired',
					__( 'This page has expired. Please open the design from your order again.', 'printess-editor' ),
					array( 'status' => 403 )
				);
			}

			$key = $this->reorder->add_to_cart(
				$order_id,
				$item_id,
				(string) $request->get_param( 'order_key' ),
				array(
					'save_token'    => $request->get_param( 'save_token' ),
					'thumbnail_url' => $request->get_param( 'thumbnail_url' ),
					'page_count'    => $request->get_param( 'page_count' ),
					'form_fields'   => $request->get_param( 'form_fields' ),
					'record_count'  => $request->get_param( 'record_count' ),
					'circulation'   => $request->get_param( 'circulation' ),
				),
				$this->attributes( $request->get_param( 'attributes' ) )
			);
		} catch ( Cart_Exception $error ) {
			// A refused cart add is a conflict; a line this visitor may not reorder is forbidden.
			return new WP_Error( 'printess_v2_reorder_failed', $error->getMessage(), array( 'status' => 403 === $error->getCode() ? 403 : 409 ) );
		} catch ( Throwable $error ) {
			return $this->failure( 'printess_v2_reorder_failed', $error );
		}

		return new WP_REST_Response(
			array(
				'cart_item_key' => $key,
				'cart_hash'     => $this->cart_hash(),
				'redirect'      => esc_url_raw( wc_get_cart_url() ),
			),
			201
		);
	}

	/**
	 * Makes sure this request has a shopper session and a cart.
	 *
	 * **WooCommerce loads neither on a REST request.** `WC()->is_rest_api_request()` makes
	 * `is_request( 'frontend' )` false, so the session handler and the cart are never
	 * initialised — `WC()->session` is null and `WC()->cart` is null. Every route here works
	 * on exactly those two things, so each one asks for them first.
	 *
	 * `wc_load_cart()` is WooCommerce's own function for this and is idempotent, so calling it
	 * per route is free after the first. It must not be called before `woocommerce_init`;
	 * REST dispatch is far later than that.
	 *
	 * **And then the cart has to be loaded, not just created (W64).** A cart reads its lines
	 * from the session on `wp_loaded`, which on a REST request has already passed when
	 * `wc_load_cart()` creates it. From then on only `get_cart()` loads them. `add_to_cart()`
	 * does not call it for a product without managed stock, so an add on an unloaded cart
	 * saved a cart holding nothing but the new line: every other line the shopper had was
	 * silently gone. Found over real HTTP; an in-process test builds its cart in memory and
	 * cannot see it.
	 *
	 * @return void
	 */
	private function ensure_cart(): void {
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}

		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		if ( $cart instanceof \WC_Cart ) {
			$cart->get_cart();
		}
	}

	/**
	 * Declares the design payload.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function design_args(): array {
		return array(
			'product_id'    => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
			'variation_id'  => array(
				'type'              => 'integer',
				'default'           => 0,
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
			'page_count'    => array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
			'form_fields'   => array(
				'default' => array(),
			),
			'slim_ui'       => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'record_count'  => array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
			// Circulation: the page's count, a fallback only (W139).
			'circulation'   => array(
				'type'              => 'integer',
				'default'           => 0,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Declares the add-to-cart payload.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function add_args(): array {
		return array(
			'ref'        => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_key',
			),
			'quantity'   => array(
				'type'              => 'integer',
				'default'           => 1,
				'sanitize_callback' => 'absint',
			),
			'attributes' => array(
				'default' => array(),
			),
		);
	}

	/**
	 * Declares the replace payload.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function replace_args(): array {
		$args = $this->design_args();

		unset( $args['product_id'], $args['variation_id'], $args['slim_ui'] );

		return array_merge(
			$args,
			array(
				'key'        => array(
					'type'     => 'string',
					'required' => true,
				),
				'nonce'      => array(
					'type'     => 'string',
					'required' => true,
				),
				'attributes' => array(
					'default' => array(),
				),
			)
		);
	}

	/**
	 * Declares the reorder payload.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function reorder_args(): array {
		$args = $this->design_args();

		unset( $args['product_id'], $args['variation_id'], $args['slim_ui'] );

		return array_merge(
			$args,
			array(
				'order_id'   => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'item_id'    => array(
					'type'              => 'integer',
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
				'order_key'  => array(
					'type'              => 'string',
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'nonce'      => array(
					'type'     => 'string',
					'required' => true,
				),
				'attributes' => array(
					'default' => array(),
				),
			)
		);
	}

	/**
	 * Cleans the variation attributes a variable product needs.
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

	/**
	 * Returns the cart hash WooCommerce uses to detect a changed cart.
	 *
	 * @return string
	 */
	private function cart_hash(): string {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		return $cart instanceof \WC_Cart ? (string) $cart->get_cart_hash() : '';
	}

	/**
	 * Turns an unexpected failure into a response, with the detail kept out of the browser.
	 *
	 * @param string    $code  Error code.
	 * @param Throwable $error What went wrong.
	 * @return WP_Error
	 */
	private function failure( string $code, Throwable $error ): WP_Error {
		$this->logger->error(
			'A storefront request failed.',
			array(
				'code'  => $code,
				'error' => $error->getMessage(),
			)
		);

		return new WP_Error(
			$code,
			__( 'Something went wrong. Please try again.', 'printess-editor' ),
			array( 'status' => 500 )
		);
	}
}
