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
 * Continuing a saved or pending design (step 13).
 */

namespace Printess\EditorV2\Designs;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Cart_Bridge;
use Printess\EditorV2\Cart\Cart_Exception;
use Printess\EditorV2\Cart\Design_Session;
use Printess\EditorV2\Cart\Variation_Resolver;
use Printess\EditorV2\Product\Product_Settings;
use Printess\EditorV2\Rest\Storefront_Controller;
use Printess\EditorV2\Storefront\Design_Page;
use Printess\EditorV2\Support\Logger;
use RuntimeException;
use Throwable;
use WC_Product;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The resume page: the editor on a design that is not in the cart yet.
 *
 * It opens on the "Saved designs" account address with `printess-resume=1` (a pending design)
 * or `printess-open=<sortKey>&printess-product=<id>` (a saved design, which becomes the pending
 * one). Like the cart edit page it is a document of its own ({@see Design_Page}), and it needs a
 * login: a visitor who is not logged in is sent to the account page and comes back here after
 * logging in, with the pending design still in the session.
 *
 * - **After a login or registration** the design is saved again under the account as soon as
 *   the editor is up (P23): the anonymous save had no owner. Only once — the record is marked
 *   as resumed when the page is served, so a reload cannot save it a second time.
 * - **From "Saved designs"** nothing is saved on load. Adding it to the cart asks whether to
 *   update the saved design (create the new one, then delete the old — P24).
 * - **Add to basket** always adds a new cart line, quantity 1, with the variation the editor
 *   ended on, and forgets the pending design.
 */
final class Resume_Page {

	/**
	 * Query argument: show the pending design.
	 */
	public const RESUME_ARG = 'printess-resume';

	/**
	 * Query argument: open a saved design by its `sortKey`.
	 */
	public const OPEN_ARG = 'printess-open';

	/**
	 * Query argument: the product the saved design belongs to.
	 */
	public const PRODUCT_ARG = 'printess-product';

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
	 * Validates and stages designs.
	 *
	 * @var Design_Session
	 */
	private Design_Session $designs;

	/**
	 * Server-side cart add.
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
	 * Product settings.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * The page that reopens a design.
	 *
	 * @var Design_Page
	 */
	private Design_Page $page;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the resume page.
	 *
	 * @param Shop_User          $users      The customer's saving identity.
	 * @param Saved_Designs      $saved      Saved designs at Printess.
	 * @param Design_Session     $designs    Validates and stages designs.
	 * @param Cart_Bridge        $bridge     Server-side cart add.
	 * @param Variation_Resolver $variations Variation resolver.
	 * @param Product_Settings   $products   Product settings.
	 * @param Design_Page        $page       The page that reopens a design.
	 * @param Logger             $logger     Debug logger.
	 */
	public function __construct( Shop_User $users, Saved_Designs $saved, Design_Session $designs, Cart_Bridge $bridge, Variation_Resolver $variations, Product_Settings $products, Design_Page $page, Logger $logger ) {
		$this->users      = $users;
		$this->saved      = $saved;
		$this->designs    = $designs;
		$this->bridge     = $bridge;
		$this->variations = $variations;
		$this->products   = $products;
		$this->page       = $page;
		$this->logger     = $logger;
	}

	/**
	 * Registers the page, the routes and the way back after a login.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render' ), 5 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );

		// Back to the design after logging in or registering, however the shop does it.
		add_filter( 'woocommerce_login_redirect', array( $this, 'after_login' ), 20 );
		add_filter( 'woocommerce_registration_redirect', array( $this, 'after_login' ), 20 );
		add_filter( 'login_redirect', array( $this, 'after_login' ), 20 );
	}

	/**
	 * The resume page's address.
	 *
	 * @return string
	 */
	public static function resume_url(): string {
		return add_query_arg( self::RESUME_ARG, '1', Account_Page::url() );
	}

	/**
	 * The address that opens one saved design.
	 *
	 * @param string $product_id Product it was saved under.
	 * @param string $sort_key   The saved entry.
	 * @return string
	 */
	public static function open_url( string $product_id, string $sort_key ): string {
		return add_query_arg(
			array(
				self::OPEN_ARG    => rawurlencode( $sort_key ),
				self::PRODUCT_ARG => rawurlencode( $product_id ),
			),
			Account_Page::url()
		);
	}

	/**
	 * Declares the page's query arguments.
	 *
	 * @param mixed $vars Public query variables.
	 * @return mixed
	 */
	public function add_query_vars( $vars ) {
		if ( is_array( $vars ) ) {
			array_push( $vars, self::RESUME_ARG, self::OPEN_ARG, self::PRODUCT_ARG );
		}

		return $vars;
	}

	/**
	 * Sends a visitor who just logged in to their pending design.
	 *
	 * @param mixed $redirect Where they would go.
	 * @return mixed
	 */
	public function after_login( $redirect ) {
		try {
			if ( $this->users->saving_enabled() && Pending_Design::awaits_login() ) {
				return self::resume_url();
			}
		} catch ( Throwable $error ) {
			$this->logger->error( 'The way back to a pending design could not be worked out.', array( 'error' => $error->getMessage() ) );
		}

		return $redirect;
	}

	/**
	 * Serves the resume page when asked for; on the account page, catches a login that did not
	 * pass one of the redirect filters (a social login plugin, say).
	 *
	 * @return void
	 */
	public function maybe_render(): void {
		if ( ! function_exists( 'is_account_page' ) || ! is_account_page() || ! $this->users->saving_enabled() ) {
			return;
		}

		$resume = (string) get_query_var( self::RESUME_ARG, '' );
		$open   = (string) get_query_var( self::OPEN_ARG, '' );

		if ( '' === $resume && '' === $open ) {
			if ( is_user_logged_in() && Pending_Design::awaits_login() ) {
				wp_safe_redirect( self::resume_url() );
				exit;
			}

			return;
		}

		if ( ! is_user_logged_in() ) {
			// The account page shows the login form; the pending design waits in the session.
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}

		try {
			if ( '' !== $open && ! $this->open( (string) get_query_var( self::PRODUCT_ARG, '' ), $open ) ) {
				$this->leave( __( 'This saved design could not be found.', 'printess-editor' ) );
			}

			$pending = Pending_Design::get();
			$product = null === $pending ? null : wc_get_product( (int) $pending['product_id'] );

			if ( null === $pending || ! $product instanceof WC_Product ) {
				$this->leave( __( 'We could not find the design you were working on. Please open it again.', 'printess-editor' ) );
			}

			$config = $this->config( $pending, $product );

			// Saved under the account on this load only (see the class comment).
			if ( in_array( $pending['type'], array( 'login', 'register' ), true ) ) {
				Pending_Design::mark( 'resumed' );
			}
		} catch ( Throwable $error ) {
			$this->logger->error( 'The resume page could not be prepared.', array( 'error' => $error->getMessage() ) );
			$this->leave( __( 'Your saved designs could not be loaded. Please try again.', 'printess-editor' ) );
		}

		$this->page->render( $config, __( 'Continue your design', 'printess-editor' ), __( 'Back', 'printess-editor' ) );
	}

	/**
	 * Makes one of the customer's saved designs the pending one.
	 *
	 * @param string $product_id Product it was saved under.
	 * @param string $sort_key   The saved entry.
	 * @return bool False when it is not this customer's.
	 * @throws RuntimeException When Printess does not answer.
	 */
	private function open( string $product_id, string $sort_key ): bool {
		if ( Legacy_Designs::is_key( $sort_key ) ) {
			return $this->open_legacy( $sort_key );
		}

		$design = $this->saved->owned( $this->users->current(), $product_id, $sort_key );

		if ( null === $design ) {
			return false;
		}

		$data = (array) ( $design['shopData']['data'] ?? array() );

		return null !== Pending_Design::store(
			$this->designs,
			array(
				'product_id'    => $data['parentProductId'] ?? $product_id,
				'variation_id'  => $data['variantId'] ?? 0,
				'save_token'    => $design['saveToken'],
				'thumbnail_url' => $design['thumbnailUrl'] ?? '',
				'display_name'  => $design['displayName'] ?? '',
				'options'       => $data['options'] ?? array(),
				'page_count'    => $data['pageCount'] ?? 0,
				'form_fields'   => $data['priceRelevantFormFields'] ?? array(),
				'type'          => 'account',
				'sort_key'      => $design['sortKey'],
			)
		);
	}

	/**
	 * Makes one of the customer's version 1 designs the pending one (P88).
	 *
	 * Version 1 saved the product (or a variation) and every form value; the `attribute_*` ones
	 * pick the variation again, as they do for a version 2 design.
	 *
	 * @param string $sort_key `v1-<row id>`.
	 * @return bool False when it is not this customer's, or has expired.
	 */
	private function open_legacy( string $sort_key ): bool {
		$row     = ( new Legacy_Designs() )->owned( get_current_user_id(), $sort_key );
		$product = null === $row ? null : wc_get_product( $row['product_id'] );

		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		$variation = $product->is_type( 'variation' ) ? $product->get_id() : 0;

		return null !== Pending_Design::store(
			$this->designs,
			array(
				'product_id'    => $variation > 0 ? $product->get_parent_id() : $product->get_id(),
				'variation_id'  => $variation,
				'save_token'    => $row['save_token'],
				'thumbnail_url' => $row['thumbnail_url'],
				'display_name'  => $row['display_name'],
				'options'       => Legacy_Designs::options( $row ),
				'type'          => 'account',
				'sort_key'      => $sort_key,
			)
		);
	}

	/**
	 * Back to the saved designs, with a message.
	 *
	 * @param string $message What went wrong.
	 * @return never
	 */
	private function leave( string $message ): void {
		wc_add_notice( $message, 'error' );
		wp_safe_redirect( Account_Page::url() );
		exit;
	}

	/**
	 * What the page's script needs.
	 *
	 * @param array<string, mixed> $pending The pending design.
	 * @param WC_Product           $product Its parent product.
	 * @return array<string, mixed>
	 */
	private function config( array $pending, WC_Product $product ): array {
		$variation = (int) $pending['variation_id'] > 0 ? wc_get_product( (int) $pending['variation_id'] ) : null;
		$from_list = 'account' === $pending['type'];
		$described = Shop_Product::describe( $product );

		return array_merge(
			$this->page->product_config( $product->get_id(), $variation instanceof WC_Product ? $variation : $product ),
			array(
				'mode'         => 'resume',
				'request'      => (object) array(),
				'saveUrl'      => esc_url_raw( rest_url( Storefront_Controller::NAMESPACE . '/saved-designs/resume' ) ),
				'backUrl'      => $from_list ? Account_Page::url() : $described['shopUrl'],
				'afterSaveUrl' => wc_get_cart_url(),
				'saveToken'    => (string) $pending['save_token'],
				'thumbnailUrl' => (string) $pending['thumbnail_url'],
				'variationId'  => (int) $pending['variation_id'],
				'attributes'   => (object) $pending['options'],
				'pageCount'    => (int) $pending['page_count'],
				'formFields'   => (object) $pending['form_fields'],
				'saving'       => array(
					'shopId'      => Shop_User::shop_id(),
					'shopUserId'  => $this->users->current(),
					'display'     => Shop_User::display( get_current_user_id() ),
					'product'     => $described,
					'displayName' => '' !== $pending['display_name'] ? $pending['display_name'] : $described['displayName'],

					// After a login: save it under the account once the editor is up (P23).
					'autoSave'    => in_array( $pending['type'], array( 'login', 'register' ), true ),

					// From the list: offer to update the saved design on add to basket (P24). Not for
					// a version 1 design: saving it again creates a version 2 design, and its row
					// keeps its own, longer life (P88).
					'sortKey'     => $from_list && ! Legacy_Designs::is_key( (string) $pending['sort_key'] ) ? (string) $pending['sort_key'] : '',
					'deleteUrl'   => esc_url_raw( rest_url( Storefront_Controller::NAMESPACE . '/saved-designs/delete' ) ),
				),
				'strings'      => array(
					'loadFailed'   => __( 'This design could not be opened. Saved designs are kept for a limited time; it may no longer be available.', 'printess-editor' ),
					'saveFailed'   => __( 'Your design could not be added to the cart. Please try again.', 'printess-editor' ),
					'updateTitle'  => __( 'Update your saved design?', 'printess-editor' ),
					'updateText'   => __( 'Your design will be added to the cart. Do you also want to replace your saved design with this version?', 'printess-editor' ),
					'updateYes'    => __( 'Yes, update my saved design', 'printess-editor' ),
					'updateNo'     => __( 'No, just add to basket', 'printess-editor' ),
					'updateFailed' => __( 'Your design is in the cart, but the saved design could not be updated.', 'printess-editor' ),
				),
			)
		);
	}

	/**
	 * Declares the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			Storefront_Controller::NAMESPACE,
			'/saved-designs/pending',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'store_pending' ),

				// Public: the visitor is not logged in yet. It only writes their own session.
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			Storefront_Controller::NAMESPACE,
			'/saved-designs/resume',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_to_cart' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	/**
	 * Keeps the design an anonymous visitor wants to save, and says where to log in.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error `{redirect}`: the account page.
	 */
	public function store_pending( WP_REST_Request $request ) {
		if ( ! $this->users->saving_enabled() ) {
			return new WP_Error( 'printess_v2_saving_off', __( 'Saving designs is not available.', 'printess-editor' ), array( 'status' => 400 ) );
		}

		$input   = (array) $request->get_json_params();
		$product = absint( $input['product_id'] ?? 0 );
		$variant = absint( $input['variation_id'] ?? 0 );

		if ( 0 === $product || ! $this->products->is_personalizable( $variant > 0 ? $variant : $product ) ) {
			return new WP_Error( 'printess_v2_bad_design', __( 'This design cannot be saved.', 'printess-editor' ), array( 'status' => 400 ) );
		}

		$type = (string) ( $input['type'] ?? '' );

		$record = Pending_Design::store(
			$this->designs,
			array_merge( $input, array( 'type' => in_array( $type, array( 'login', 'register' ), true ) ? $type : 'login' ) )
		);

		if ( null === $record ) {
			return new WP_Error( 'printess_v2_bad_design', __( 'This design cannot be saved.', 'printess-editor' ), array( 'status' => 400 ) );
		}

		return new WP_REST_Response( array( 'redirect' => esc_url_raw( wc_get_page_permalink( 'myaccount' ) ) ), 200 );
	}

	/**
	 * Adds the pending design, as the editor left it, to the cart.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error `{redirect}`: the cart.
	 */
	public function add_to_cart( WP_REST_Request $request ) {
		$pending = Pending_Design::get();

		if ( null === $pending ) {
			return new WP_Error( 'printess_v2_no_pending', __( 'We could not find the design you were working on. Please open it again.', 'printess-editor' ), array( 'status' => 409 ) );
		}

		$input = (array) $request->get_json_params();

		try {
			if ( function_exists( 'wc_load_cart' ) ) {
				wc_load_cart();
				WC()->cart->get_cart();
			}

			$attributes = array();

			foreach ( (array) ( $input['attributes'] ?? array() ) as $name => $value ) {
				if ( is_scalar( $value ) && 0 === strpos( (string) $name, 'attribute_' ) ) {
					$attributes[ sanitize_text_field( (string) $name ) ] = sanitize_text_field( (string) $value );
				}
			}

			$product_id = (int) $pending['product_id'];
			$resolved   = $this->variations->resolve( $product_id, array( (int) $pending['variation_id'], (array) $pending['options'] ), $attributes );

			$ref = $this->designs->stage(
				array(
					'product_id'    => $product_id,
					'variation_id'  => $resolved[0],
					'save_token'    => '' !== (string) ( $input['save_token'] ?? '' ) ? $input['save_token'] : $pending['save_token'],
					'thumbnail_url' => $input['thumbnail_url'] ?? $pending['thumbnail_url'],
					'page_count'    => $input['page_count'] ?? $pending['page_count'],
					'form_fields'   => $input['form_fields'] ?? $pending['form_fields'],
					'slim_ui'       => false,
					'record_count'  => $input['record_count'] ?? 0,
					'circulation'   => $input['circulation'] ?? 0,
				)
			);

			if ( '' === $ref ) {
				return new WP_Error( 'printess_v2_resume_failed', __( 'Your design could not be added to the cart. Please try again.', 'printess-editor' ), array( 'status' => 409 ) );
			}

			$key = $this->bridge->add( $ref, 1, $resolved[1] );
		} catch ( Cart_Exception $error ) {
			return new WP_Error( 'printess_v2_resume_failed', $error->getMessage(), array( 'status' => 409 ) );
		} catch ( Throwable $error ) {
			$this->logger->error( 'A resumed design could not be added to the cart.', array( 'error' => $error->getMessage() ) );

			return new WP_Error( 'printess_v2_resume_failed', __( 'Your design could not be added to the cart. Please try again.', 'printess-editor' ), array( 'status' => 500 ) );
		}

		Pending_Design::clear();

		return new WP_REST_Response(
			array(
				'cart_item_key' => $key,
				'redirect'      => esc_url_raw( wc_get_cart_url() ),
			),
			201
		);
	}
}
