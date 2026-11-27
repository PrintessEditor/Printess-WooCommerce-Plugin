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
 * "Saved designs" in the customer account (step 13).
 */

namespace Printess\EditorV2\Designs;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Compat\Installer;
use Printess\EditorV2\Rest\Storefront_Controller;
use Printess\EditorV2\Storefront\Assets;
use Printess\EditorV2\Support\Logger;
use Printess\EditorV2\Support\View;
use RuntimeException;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Lists a customer's saved designs, and renames, deletes and opens them.
 *
 * - **The address is version 1's**, `my-account/printess_saved_designs/`, so links customers
 *   kept still work. The endpoint is always registered; the menu entry only shows, and the page
 *   only answers, while saving is switched on.
 * - **The list is built on the server** from `shop/products/load` and one `shop/data/load` per
 *   product. Search runs in the browser over what is shown.
 * - **Rename and delete** are REST routes that look the `sortKey` up among the current
 *   customer's own designs first (P22), and report through WooCommerce's notices.
 */
final class Account_Page {

	/**
	 * The account endpoint, version 1's.
	 */
	public const ENDPOINT = 'printess_saved_designs';

	/**
	 * Bumped whenever this class adds a rewrite endpoint, to flush the rules once.
	 */
	private const REWRITE_VERSION = 1;

	/**
	 * Option holding the rewrite version last flushed for.
	 */
	private const REWRITE_OPTION = 'printess_v2_rewrite_version';

	/**
	 * The customer's saving identity.
	 *
	 * @var Shop_User
	 */
	private Shop_User $users;

	/**
	 * Saved designs at Printess.
	 *
	 * @var Saved_Designs
	 */
	private Saved_Designs $saved;

	/**
	 * Storefront assets.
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
	 * Builds the account page.
	 *
	 * @param Shop_User     $users  The customer's saving identity.
	 * @param Saved_Designs $saved  Saved designs at Printess.
	 * @param Assets        $assets Storefront assets.
	 * @param Logger        $logger Debug logger.
	 */
	public function __construct( Shop_User $users, Saved_Designs $saved, Assets $assets, Logger $logger ) {
		$this->users  = $users;
		$this->saved  = $saved;
		$this->assets = $assets;
		$this->logger = $logger;
	}

	/**
	 * Registers the endpoint, the menu entry, the page and its routes.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_get_query_vars', array( $this, 'add_endpoint' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'add_menu_item' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( $this, 'title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'render' ) );
		add_action( 'template_redirect', array( $this, 'guard' ), 6 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// A new endpoint needs its rewrite rule; the installer flushes on the next full load.
		if ( (int) get_option( self::REWRITE_OPTION, 0 ) < self::REWRITE_VERSION ) {
			update_option( self::REWRITE_OPTION, self::REWRITE_VERSION, false );
			update_option( Installer::FLUSH_FLAG, 1, false );
		}
	}

	/**
	 * The page's address.
	 *
	 * @return string
	 */
	public static function url(): string {
		return wc_get_account_endpoint_url( self::ENDPOINT );
	}

	/**
	 * Declares the endpoint to WooCommerce, which registers its rewrite rule.
	 *
	 * @param mixed $vars Endpoint slugs by query variable.
	 * @return mixed
	 */
	public function add_endpoint( $vars ) {
		if ( is_array( $vars ) ) {
			$vars[ self::ENDPOINT ] = self::ENDPOINT;
		}

		return $vars;
	}

	/**
	 * Adds "Saved designs" to the account menu, before "Log out".
	 *
	 * @param mixed $items Menu entries.
	 * @return mixed
	 */
	public function add_menu_item( $items ) {
		if ( ! is_array( $items ) || ! $this->users->saving_enabled() ) {
			return $items;
		}

		$logout = $items['customer-logout'] ?? null;

		unset( $items['customer-logout'] );

		$items[ self::ENDPOINT ] = __( 'Saved designs', 'printess-editor' );

		if ( null !== $logout ) {
			$items['customer-logout'] = $logout;
		}

		return $items;
	}

	/**
	 * The page title.
	 *
	 * @return string
	 */
	public function title(): string {
		return __( 'Saved designs', 'printess-editor' );
	}

	/**
	 * With saving switched off, the page sends the customer to the account home.
	 *
	 * @return void
	 */
	public function guard(): void {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( self::ENDPOINT ) && ! $this->users->saving_enabled() ) {
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}
	}

	/**
	 * Renders the list.
	 *
	 * @return void
	 */
	public function render(): void {
		$products = array();
		$failed   = false;

		try {
			$shop_user = $this->users->current();

			foreach ( $this->saved->products( $shop_user ) as $product ) {
				$designs = $this->saved->designs( $shop_user, $product['id'] );

				if ( array() !== $designs ) {
					$products[] = array(
						'product' => $product,
						'designs' => array_map( array( $this, 'card' ), $designs, array_fill( 0, count( $designs ), $product ) ),
					);
				}
			}
		} catch ( Throwable $error ) {
			$failed = true;
			$this->logger->error( 'Saved designs could not be loaded.', array( 'error' => $error->getMessage() ) );
		}

		// Version 1's designs, until each one's own expiry (P88), also when Printess is down.
		$products = $this->with_legacy( $products );

		$this->assets->enqueue_saved_designs(
			array(
				'renameUrl' => esc_url_raw( rest_url( Storefront_Controller::NAMESPACE . '/saved-designs/rename' ) ),
				'deleteUrl' => esc_url_raw( rest_url( Storefront_Controller::NAMESPACE . '/saved-designs/delete' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'strings'   => array(
					'confirmDelete' => __( 'Delete this saved design? This cannot be undone.', 'printess-editor' ),
					'failed'        => __( 'That did not work. Please try again.', 'printess-editor' ),
				),
			)
		);

		View::render(
			'includes/designs/views/account-designs.php',
			array(
				'products' => $products,
				'failed'   => $failed,
				'button'   => self::button_class(),
			)
		);
	}

	/**
	 * Adds the customer's version 1 designs to the list, under their product's entry.
	 *
	 * @param array<int, array<string, mixed>> $products The list from Printess.
	 * @return array<int, array<string, mixed>>
	 */
	private function with_legacy( array $products ): array {
		$index = array();

		foreach ( $products as $position => $entry ) {
			$index[ (string) $entry['product']['id'] ] = $position;
		}

		foreach ( ( new Legacy_Designs() )->for_customer( get_current_user_id() ) as $row ) {
			$product = wc_get_product( $row['product_id'] );

			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$parent = $product->get_parent_id() > 0 ? wc_get_product( $product->get_parent_id() ) : $product;
			$parent = $parent instanceof \WC_Product ? $parent : $product;
			$id     = (string) $parent->get_id();

			if ( ! isset( $index[ $id ] ) ) {
				$index[ $id ] = count( $products );
				$products[]   = array(
					'product' => Shop_Product::describe( $parent ),
					'designs' => array(),
				);
			}

			$products[ $index[ $id ] ]['designs'][] = $this->card(
				array(
					'displayName'  => $row['display_name'],
					'thumbnailUrl' => $row['thumbnail_url'],
					'savedOn'      => $row['last_updated_at'],
					'expiresOn'    => $row['valid_until'],
					'sortKey'      => Legacy_Designs::key( $row['id'] ),
				),
				$products[ $index[ $id ] ]['product']
			);
		}

		return $products;
	}

	/**
	 * The theme's button classes: WooCommerce's own `button`, plus a block theme's element class.
	 *
	 * @return string
	 */
	private static function button_class(): string {
		$classes = array( 'button' );

		if ( function_exists( 'wc_wp_theme_get_element_class_name' ) ) {
			$element = wc_wp_theme_get_element_class_name( 'button' );

			if ( is_string( $element ) && '' !== $element ) {
				$classes[] = $element;
			}
		}

		return implode( ' ', $classes );
	}

	/**
	 * What one design card shows.
	 *
	 * @param array<string, mixed> $design  Saved design.
	 * @param array<string, mixed> $product Its product.
	 * @return array<string, string>
	 */
	public function card( array $design, array $product ): array {
		$format = function_exists( 'wc_date_format' ) ? wc_date_format() : get_option( 'date_format' );
		$date   = static function ( $raw ) use ( $format ): string {
			$time = is_string( $raw ) && '' !== $raw ? strtotime( $raw ) : false;

			return false === $time ? '' : date_i18n( $format, $time );
		};

		$thumb = (string) ( $design['thumbnailUrl'] ?? '' );
		$name  = trim( (string) ( $design['displayName'] ?? '' ) );

		return array(
			'name'      => '' !== $name ? $name : (string) $product['displayName'],
			'thumbnail' => '' !== $thumb ? $thumb : (string) $product['thumbnailUrl'],
			'savedOn'   => $date( $design['savedOn'] ?? '' ),
			'expiresOn' => $date( $design['expiresOn'] ?? '' ),
			'sortKey'   => (string) $design['sortKey'],
			'productId' => (string) $product['id'],
			'openUrl'   => Resume_Page::open_url( (string) $product['id'], (string) $design['sortKey'] ),
		);
	}

	/**
	 * Declares rename and delete.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$args = array(
			'product_id' => array(
				'type'     => 'string',
				'required' => true,
			),
			'sort_key'   => array(
				'type'     => 'string',
				'required' => true,
			),
		);

		register_rest_route(
			Storefront_Controller::NAMESPACE,
			'/saved-designs/rename',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rename' ),
				'permission_callback' => 'is_user_logged_in',
				'args'                => array_merge(
					$args,
					array(
						'display_name' => array(
							'type'     => 'string',
							'required' => true,
						),
					)
				),
			)
		);

		register_rest_route(
			Storefront_Controller::NAMESPACE,
			'/saved-designs/delete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'delete' ),
				'permission_callback' => 'is_user_logged_in',
				'args'                => array_merge(
					$args,
					array(
						'quiet' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					)
				),
			)
		);
	}

	/**
	 * Renames one of the customer's own saved designs.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rename( WP_REST_Request $request ) {
		$name = mb_substr( trim( sanitize_text_field( (string) $request->get_param( 'display_name' ) ) ), 0, Pending_Design::MAX_NAME );

		if ( '' === $name ) {
			return new WP_Error( 'printess_v2_bad_name', __( 'Please enter a name.', 'printess-editor' ), array( 'status' => 400 ) );
		}

		return $this->act(
			$request,
			function ( string $sort_key ) use ( $name ): void {
				$this->saved->rename( $sort_key, $name );
			},
			static function ( int $id ) use ( $name ): void {
				( new Legacy_Designs() )->rename( $id, $name );
			},
			__( 'Your design was renamed.', 'printess-editor' )
		);
	}

	/**
	 * Deletes one of the customer's own saved designs.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete( WP_REST_Request $request ) {
		return $this->act(
			$request,
			function ( string $sort_key ): void {
				$this->saved->delete( $sort_key );
			},
			static function ( int $id ): void {
				( new Legacy_Designs() )->delete( $id );
			},
			// The resume page deletes the old version after an update and says nothing itself.
			$request->get_param( 'quiet' ) ? '' : __( 'Your design was deleted.', 'printess-editor' )
		);
	}

	/**
	 * Checks ownership (P22), runs the action, and reports.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param callable        $action  Takes the verified `sortKey` of a Printess entry.
	 * @param callable        $legacy  Takes the verified row id of a version 1 design.
	 * @param string          $notice  Success message for the next page, or '' for none.
	 * @return WP_REST_Response|WP_Error
	 */
	private function act( WP_REST_Request $request, callable $action, callable $legacy, string $notice ) {
		if ( ! $this->users->saving_enabled() ) {
			return new WP_Error( 'printess_v2_saving_off', __( 'Saving designs is not available.', 'printess-editor' ), array( 'status' => 400 ) );
		}

		$sort_key = (string) $request->get_param( 'sort_key' );

		// A version 1 design: the row, if it is this customer's own and has not expired.
		if ( Legacy_Designs::is_key( $sort_key ) ) {
			$row = ( new Legacy_Designs() )->owned( get_current_user_id(), $sort_key );

			if ( null === $row ) {
				return new WP_Error( 'printess_v2_not_yours', __( 'This saved design could not be found.', 'printess-editor' ), array( 'status' => 404 ) );
			}

			$legacy( (int) $row['id'] );

			return $this->done( $notice );
		}

		try {
			$design = $this->saved->owned( $this->users->current(), (string) $request->get_param( 'product_id' ), (string) $request->get_param( 'sort_key' ) );

			if ( null === $design ) {
				return new WP_Error( 'printess_v2_not_yours', __( 'This saved design could not be found.', 'printess-editor' ), array( 'status' => 404 ) );
			}

			$action( (string) $design['sortKey'] );
		} catch ( RuntimeException $error ) {
			$this->logger->error( 'A saved design could not be changed.', array( 'error' => $error->getMessage() ) );

			return new WP_Error( 'printess_v2_saved_failed', __( 'That did not work. Please try again.', 'printess-editor' ), array( 'status' => 502 ) );
		}

		return $this->done( $notice );
	}

	/**
	 * Answers a change that worked, with its notice for the next page.
	 *
	 * @param string $notice Notice, or '' for none.
	 * @return WP_REST_Response
	 */
	private function done( string $notice ): WP_REST_Response {
		if ( '' !== $notice && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
			wc_add_notice( $notice, 'success' );
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}
}
