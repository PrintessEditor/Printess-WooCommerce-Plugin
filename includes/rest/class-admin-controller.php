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
 * Admin-only REST routes that proxy the Printess account.
 */

namespace Printess\EditorV2\Rest;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Api\Catalog;
use Printess\EditorV2\Api\Client;
use Printess\EditorV2\Api\Response as ApiResponse;
use Printess\EditorV2\Designs\Shop_User;
use Printess\EditorV2\Product\Option_Map;
use Printess\EditorV2\Product\Variant_Sync;
use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Storefront\Theme_Report;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WC_Product;

/**
 * Serves the lists the back-office pickers are built from.
 *
 * These exist so that the **service token never reaches the browser**. The browser asks
 * this plugin, this plugin asks Printess. Version 1 called Printess straight from the
 * product edit screen, which meant printing the service token into the page as a bearer
 * header for anyone who could open a product.
 */
final class Admin_Controller {

	/**
	 * REST namespace for every route this plugin registers.
	 */
	public const NAMESPACE = 'printess/v2';

	/**
	 * Account catalog.
	 *
	 * @var Catalog
	 */
	private Catalog $catalog;

	/**
	 * Backend client.
	 *
	 * @var Client
	 */
	private Client $client;

	/**
	 * Global settings accessor.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Theme diagnostics, for the report on the Storefront tab.
	 *
	 * @var Theme_Report
	 */
	private Theme_Report $report;

	/**
	 * Attribute reader, for the product screen's template check.
	 *
	 * @var Option_Map
	 */
	private Option_Map $options;

	/**
	 * Builds product options and variations from a template.
	 *
	 * @var Variant_Sync
	 */
	private Variant_Sync $sync;

	/**
	 * Constructor.
	 *
	 * @param Catalog           $catalog  Account catalog.
	 * @param Client            $client   Backend client.
	 * @param Settings          $settings Global settings accessor.
	 * @param Theme_Report      $report   Theme diagnostics for the Storefront tab.
	 * @param Option_Map|null   $options  Attribute reader; a default one when not injected.
	 * @param Variant_Sync|null $sync     Template sync; a default one when not injected.
	 */
	public function __construct( Catalog $catalog, Client $client, Settings $settings, Theme_Report $report, ?Option_Map $options = null, ?Variant_Sync $sync = null ) {
		$this->catalog  = $catalog;
		$this->client   = $client;
		$this->settings = $settings;
		$this->report   = $report;
		$this->options  = $options instanceof Option_Map ? $options : new Option_Map();
		$this->sync     = $sync instanceof Variant_Sync ? $sync : new Variant_Sync();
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
	 * Declares every admin route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/diagnostics/theme',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( $this, 'can_manage' ),
				'callback'            => function (): WP_REST_Response {
					return new WP_REST_Response( $this->report->build(), 200 );
				},
			)
		);

		$lists = array(
			'templates'                    => array( $this->catalog, 'templates' ),
			'editor-themes'                => array( $this->catalog, 'editor_themes' ),
			'editor-languages'             => array( $this->catalog, 'editor_languages' ),
			'print-settings'               => array( $this->catalog, 'print_settings' ),
			'photobook-themes'             => array( $this->catalog, 'photobook_themes' ),
			'impositions'                  => array( $this->catalog, 'impositions' ),
			'dropship-product-definitions' => array( $this->catalog, 'dropship_product_definitions' ),
			'layout-snippet-tags'          => array( $this->catalog, 'layout_snippet_tags' ),
		);

		foreach ( $lists as $route => $producer ) {
			register_rest_route(
				self::NAMESPACE,
				'/catalog/' . $route,
				array(
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => array( $this, 'can_manage' ),
					'callback'            => function () use ( $producer ): WP_REST_Response {
						return $this->guard( $producer );
					},
				)
			);
		}

		register_rest_route(
			self::NAMESPACE,
			'/catalog/template-form-fields',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'template' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'refresh'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'callback'            => function ( WP_REST_Request $request ): WP_REST_Response {
					return $this->guard(
						function () use ( $request ): ApiResponse {
							return $this->catalog->template_form_fields(
								(string) $request->get_param( 'template' ),
								(bool) $request->get_param( 'refresh' )
							);
						}
					);
				},
			)
		);

		/*
		 * Builds the product's options and variations from the template's list fields.
		 *
		 * One route for preview and apply, and both compute the plan from the same choices on
		 * the server: the browser sends which fields to use and what to keep, never the changes
		 * themselves, so nothing can be applied that was not shown.
		 */
		register_rest_route(
			self::NAMESPACE,
			'/product/sync',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => function ( WP_REST_Request $request ): bool {
					return $this->can_manage() && current_user_can( 'edit_product', (int) $request->get_param( 'product' ) );
				},
				'args'                => array(
					'product'  => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
					'template' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'fields'   => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
					'keep'     => array(
						'type'    => 'object',
						'default' => array(),
					),
					'apply'    => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'callback'            => array( $this, 'sync_product' ),
			)
		);

		/*
		 * The product's own options, read again from what is saved. WooCommerce saves the
		 * attributes tab over AJAX without reloading the screen, so "check again" after fixing
		 * an attribute has to ask the server rather than trust what the page was rendered with.
		 */
		register_rest_route(
			self::NAMESPACE,
			'/product/options',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => function ( WP_REST_Request $request ): bool {
					return $this->can_manage() && current_user_can( 'edit_product', (int) $request->get_param( 'product' ) );
				},
				'args'                => array(
					'product' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
				),
				'callback'            => function ( WP_REST_Request $request ): WP_REST_Response {
					return $this->guard(
						function () use ( $request ): ApiResponse {
							$product = wc_get_product( (int) $request->get_param( 'product' ) );

							if ( ! $product instanceof WC_Product ) {
								return ApiResponse::failure( __( 'This product no longer exists.', 'printess-editor' ), 404 );
							}

							return ApiResponse::success( array( 'options' => $this->options->options( $product ) ) );
						}
					);
				},
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/catalog/layout-snippets',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( $this, 'can_manage' ),
				'callback'            => function ( WP_REST_Request $request ): WP_REST_Response {
					return $this->guard(
						function () use ( $request ): ApiResponse {
							return $this->catalog->layout_snippets(
								$this->string_list( $request->get_param( 'tags' ) ),
								$this->string_list( $request->get_param( 'keywords' ) )
							);
						}
					);
				},
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/catalog/layout-snippets/by-id',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( $this, 'can_manage' ),
				'callback'            => function ( WP_REST_Request $request ): WP_REST_Response {
					return $this->guard(
						function () use ( $request ): ApiResponse {
							return $this->catalog->layout_snippets_by_id( $this->string_list( $request->get_param( 'ids' ) ) );
						}
					);
				},
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/catalog/refresh',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( $this, 'can_manage' ),
				'callback'            => function (): WP_REST_Response {
					$this->catalog->flush_cache();

					return new WP_REST_Response( array( 'ok' => true ) );
				},
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/connection/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => array( $this, 'can_manage' ),
				'callback'            => array( $this, 'test_connection' ),
			)
		);
	}

	/**
	 * Permission check for every admin route.
	 *
	 * A nonce proves intent, this proves permission; the REST cookie handler enforces the
	 * nonce, and both are needed.
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Reports whether each token works.
	 *
	 * Printess has no endpoint that validates a token, so each one is probed with the
	 * cheapest call that requires it: the template list for the service token, and a
	 * saved-design lookup for the shop token. A saved-design lookup for an id that owns
	 * nothing answers successfully with an empty list, which is exactly the signal wanted —
	 * it separates "the token is wrong" from "there is nothing there".
	 *
	 * @return WP_REST_Response
	 */
	public function test_connection(): WP_REST_Response {
		$result = array(
			'apiDomain'    => $this->settings->api_base_url(),
			'editorLoader' => $this->settings->editor_loader_url(),
		);

		$service_token = (string) $this->settings->get( Defaults::SERVICE_TOKEN );
		$shop_token    = (string) $this->settings->get( Defaults::SHOP_TOKEN );

		if ( '' === $service_token ) {
			$result['service'] = $this->probe_result( 'missing', __( 'No service token is set.', 'printess-editor' ) );
		} else {
			$templates         = $this->catalog->templates();
			$result['service'] = $templates->ok()
				? $this->probe_result(
					'ok',
					sprintf(
						/* translators: %d: number of templates found in the Printess account. */
						_n( '%d template found.', '%d templates found.', count( $templates->to_array() ), 'printess-editor' ),
						count( $templates->to_array() )
					)
				)
				: $this->probe_result( 'error', $templates->error() );
		}

		if ( '' === $shop_token ) {
			$result['shop'] = $this->probe_result( 'missing', __( 'No shop token is set.', 'printess-editor' ) );
		} else {
			$probe          = $this->client->post_with_shop_token(
				'/shop/products/load',
				array(
					'shopId'     => Shop_User::shop_id(),
					'shopUserId' => str_repeat( '0', 64 ),
				)
			);
			$result['shop'] = $probe->ok()
				? $this->probe_result( 'ok', __( 'The shop token was accepted.', 'printess-editor' ) )
				: $this->probe_result( 'error', $probe->error() );
		}

		return new WP_REST_Response( $result );
	}

	/**
	 * Shapes one probe outcome.
	 *
	 * @param string $status  One of `ok`, `error`, `missing`.
	 * @param string $message Human readable detail.
	 * @return array<string, string>
	 */
	private function probe_result( string $status, string $message ): array {
		return array(
			'status'  => $status,
			'message' => $message,
		);
	}

	/**
	 * Previews or applies the template sync for one product.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function sync_product( WP_REST_Request $request ): WP_REST_Response {
		return $this->guard(
			function () use ( $request ): ApiResponse {
				$product = wc_get_product( (int) $request->get_param( 'product' ) );

				if ( ! $product instanceof WC_Product || $product->is_type( 'variation' ) ) {
					return ApiResponse::failure( __( 'This product no longer exists.', 'printess-editor' ) );
				}

				$template = $this->catalog->template_form_fields( (string) $request->get_param( 'template' ) );

				if ( ! $template->ok() ) {
					return $template;
				}

				$fields   = (array) ( $template->data()['formFields'] ?? array() );
				$selected = array_map( 'sanitize_text_field', (array) $request->get_param( 'fields' ) );
				$keep     = $this->keep_choices( $request->get_param( 'keep' ) );

				if ( ! $request->get_param( 'apply' ) ) {
					return ApiResponse::success( $this->sync->plan( $product, $fields, $selected, $keep ) );
				}

				if ( array() === $selected ) {
					return ApiResponse::failure( __( 'Choose at least one template field to build the options from.', 'printess-editor' ) );
				}

				return ApiResponse::success( array( 'applied' => $this->sync->apply( $product, $fields, $selected, $keep ) ) );
			}
		);
	}

	/**
	 * Sanitizes what the merchant chose to keep.
	 *
	 * @param mixed $raw Posted keep choices.
	 * @return array{options: string[], values: array<string, string[]>, variations: int[]}
	 */
	private function keep_choices( $raw ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$values = array();

		foreach ( (array) ( $raw['values'] ?? array() ) as $option => $list ) {
			$values[ sanitize_text_field( (string) $option ) ] = array_map( 'sanitize_text_field', array_map( 'strval', (array) $list ) );
		}

		return array(
			'options'    => array_map( 'sanitize_text_field', array_map( 'strval', (array) ( $raw['options'] ?? array() ) ) ),
			'values'     => $values,
			'variations' => array_map( 'absint', (array) ( $raw['variations'] ?? array() ) ),
		);
	}

	/**
	 * Runs a producer and converts whatever happens into a REST response.
	 *
	 * An uncaught error here would reach the browser as a bare 500 and leave the picker
	 * showing nothing at all. Reported as a message, the picker says what went wrong and the
	 * screen around it keeps working.
	 *
	 * @param callable $producer Returns an ApiResponse.
	 * @return WP_REST_Response
	 */
	private function guard( callable $producer ): WP_REST_Response {
		try {
			return $this->respond( $producer() );
		} catch ( \Throwable $error ) {
			return new WP_REST_Response( array( 'error' => $error->getMessage() ), 502 );
		}
	}

	/**
	 * Converts an API response into a REST response.
	 *
	 * A failure is reported as HTTP 502 rather than 500: the shop is fine, the upstream
	 * call is not, and the browser shows the message in the picker rather than a generic
	 * error.
	 *
	 * @param ApiResponse $response API response.
	 * @return WP_REST_Response
	 */
	private function respond( ApiResponse $response ): WP_REST_Response {
		if ( ! $response->ok() ) {
			return new WP_REST_Response(
				array(
					'error' => $response->error(),
				),
				502
			);
		}

		return new WP_REST_Response( array( 'data' => $response->data() ) );
	}

	/**
	 * Coerces a request parameter into a list of non-empty strings.
	 *
	 * @param mixed $value Raw parameter.
	 * @return string[]
	 */
	private function string_list( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$list = array();

		foreach ( $value as $item ) {
			$item = sanitize_text_field( (string) $item );

			if ( '' !== $item ) {
				$list[] = $item;
			}
		}

		return $list;
	}
}
