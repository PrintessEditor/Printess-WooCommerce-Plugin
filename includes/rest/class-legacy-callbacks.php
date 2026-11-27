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
 * Version 1's REST routes, answered by version 2.
 */

namespace Printess\EditorV2\Rest;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Order\Production_Service;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Support\Logger;
use Throwable;
use WC_Order;
use WC_Order_Item;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * `printess/v1/*`: the URLs version 1 handed to Printess, and to its own storefront script.
 *
 * Printess calls the URL it was given when a job finishes or a dropship order changes status, and
 * that URL cannot be changed afterwards. A shop that switches engines while jobs are in flight
 * would otherwise lose every one of those answers (P80). So version 2 answers version 1's routes
 * with version 1's checks and version 1's response bodies, and stores what arrives in keys both
 * engines read.
 *
 * - `job/finished`: a version 1 job's result. Authorised by the job id, as in version 1.
 * - `order/status/changed`: dropship tracking and shipping status. Authorised per line by the
 *   nonce version 1 sent with the line.
 * - `order/item/approve`: external approval with a new design. Authorised by version 1's access
 *   token (`printess_access_token`).
 * - `design/add`: version 1's saved designs, called by cached product pages that still run version
 *   1's script. Version 2 keeps saved designs at Printess; the answer says to reload the page.
 */
final class Legacy_Callbacks {

	/**
	 * Version 1's namespace.
	 */
	public const NAMESPACE = 'printess/v1';

	/**
	 * Production service.
	 *
	 * @var Production_Service
	 */
	private Production_Service $production;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Constructor.
	 *
	 * @param Production_Service $production Production service.
	 * @param Logger             $logger     Logger.
	 */
	public function __construct( Production_Service $production, Logger $logger ) {
		$this->production = $production;
		$this->logger     = $logger;
	}

	/**
	 * Hooks the routes in.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the four routes. All are public, as in version 1: each checks its own secret.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$routes = array(
			'job/finished'         => 'job_finished',
			'order/status/changed' => 'status_changed',
			'order/item/approve'   => 'item_approve',
			'design/add'           => 'design_add',
		);

		foreach ( $routes as $route => $method ) {
			register_rest_route(
				self::NAMESPACE,
				$route,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $method ),
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/**
	 * `POST printess/v1/job/finished`.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response Version 1's bodies: the payload, or a sentence saying why not.
	 */
	public function job_finished( WP_REST_Request $request ): WP_REST_Response {
		$payload = (array) $request->get_json_params();
		$meta    = $payload['meta'] ?? array();

		// Sent as a JSON string, and it comes back as one.
		if ( is_string( $meta ) ) {
			$meta = json_decode( $meta, true );
		}

		$meta     = is_array( $meta ) ? $meta : array();
		$order_id = absint( $meta['orderId'] ?? 0 );
		$line_id  = absint( $meta['lineItemId'] ?? 0 );

		if ( 0 === $order_id || 0 === $line_id ) {
			return new WP_REST_Response( 'either orderId or lineItemId are empty' );
		}

		$order = wc_get_order( $order_id );
		$item  = $order instanceof WC_Order ? $order->get_item( $line_id ) : false;

		if ( ! $item instanceof WC_Order_Item ) {
			return new WP_REST_Response( 'cannot find order line item' );
		}

		$job_id = (string) ( $payload['jobId'] ?? '' );
		$stored = (string) $item->get_meta( Meta_Keys::ORDER_JOB_ID, true );

		if ( '' === $job_id || ! hash_equals( $stored, $job_id ) ) {
			$this->logger->error(
				'A version 1 production callback was ignored: the job id is not the one this line is running.',
				array(
					'order' => $order_id,
					'line'  => $line_id,
				)
			);

			return new WP_REST_Response( 'jobId differs' );
		}

		try {
			$this->production->apply_result( $order, $item, $payload );
			$this->store_form_fields( $item, $payload );
		} catch ( Throwable $error ) {
			$this->logger->error(
				'A version 1 production callback could not be handled.',
				array(
					'order' => $order_id,
					'line'  => $line_id,
					'error' => $error->getMessage(),
				)
			);
		}

		return new WP_REST_Response( $payload );
	}

	/**
	 * Stores the design's form fields that a version 1 job links to (`result.ff`), as version 1 did.
	 *
	 * Optional, like in version 1: a failure leaves the result in place. The URL comes in an
	 * unauthenticated request, so it is fetched only over https and through
	 * wp_safe_remote_get(), which refuses local and private addresses.
	 *
	 * @param WC_Order_Item        $item    Order line.
	 * @param array<string, mixed> $payload Callback payload.
	 * @return void
	 */
	private function store_form_fields( WC_Order_Item $item, array $payload ): void {
		$link = $payload['result']['ff'] ?? '';

		if ( ! is_string( $link ) || 'https' !== wp_parse_url( $link, PHP_URL_SCHEME ) ) {
			return;
		}

		$response = wp_safe_remote_get( $link, array( 'timeout' => 15 ) );

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return;
		}

		$fields = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( is_array( $fields ) && array_key_exists( 'environment', $fields ) ) {
			$item->update_meta_data( Meta_Keys::ORDER_V1_FORM_FIELDS, wp_json_encode( $fields['environment'] ) );
			$item->save_meta_data();
		}
	}

	/**
	 * `POST printess/v1/order/status/changed`: a version 1 dropship order moved on.
	 *
	 * Each line named must quote the nonce version 1 sent with it. When every line version 1 sent
	 * to the dropshipper reports `shipped`, the order is completed, as in version 1. Version 1
	 * counted dropship lines by their product setting at checkout, which missed lines of products
	 * whose setting was never saved (W115); the nonce marks exactly the lines it sent.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response Version 1's bodies.
	 */
	public function status_changed( WP_REST_Request $request ): WP_REST_Response {
		$payload = (array) $request->get_json_params();
		$status  = isset( $payload['orderStatus'] ) && is_scalar( $payload['orderStatus'] ) ? (string) $payload['orderStatus'] : '';
		$lines   = $payload['lineItems'] ?? null;

		if ( empty( $payload['orderId'] ) || '' === $status || ! is_array( $lines ) ) {
			return new WP_REST_Response( 'Invalid order id or status' );
		}

		$order = wc_get_order( absint( $payload['orderId'] ) );

		if ( ! $order instanceof WC_Order ) {
			return new WP_REST_Response( 'Invalid order' );
		}

		if ( array() === $lines ) {
			return new WP_REST_Response( 'Invalid order status' );
		}

		$updates = array();

		// Every line is checked before anything is written, so a bad nonce changes nothing.
		foreach ( $lines as $line ) {
			$line_id = is_array( $line ) ? absint( $line['lineItemId'] ?? 0 ) : 0;
			$item    = 0 !== $line_id ? $order->get_item( $line_id ) : false;
			$nonce   = $item instanceof WC_Order_Item ? (string) $item->get_meta( Meta_Keys::ORDER_DROPSHIP_NONCE, true ) : '';

			if ( 0 === $line_id ) {
				return new WP_REST_Response( 'Invalid line item' );
			}

			if ( '' === $nonce || ! hash_equals( $nonce, (string) ( $line['nonce'] ?? '' ) ) ) {
				return new WP_REST_Response( 'Invalid line item ' . $line_id );
			}

			$updates[] = array( $item, $line );
		}

		foreach ( $updates as list( $item, $line ) ) {
			foreach ( array(
				'trackingId'  => Meta_Keys::ORDER_DROPSHIP_TRACKING_ID,
				'trackingUrl' => Meta_Keys::ORDER_DROPSHIP_TRACKING_URL,
			) as $field => $key ) {
				if ( ! empty( $line[ $field ] ) && is_scalar( $line[ $field ] ) ) {
					$value = 'trackingUrl' === $field ? esc_url_raw( (string) $line[ $field ] ) : sanitize_text_field( (string) $line[ $field ] );
					$item->update_meta_data( $key, $value );
				}
			}

			$item->update_meta_data( Meta_Keys::ORDER_SHIPPING_STATUS, sanitize_key( $status ) );
			$item->save_meta_data();
		}

		$sent    = 0;
		$shipped = 0;

		foreach ( $order->get_items() as $item ) {
			if ( '' !== (string) $item->get_meta( Meta_Keys::ORDER_DROPSHIP_NONCE, true ) ) {
				++$sent;
				$shipped += 'shipped' === $item->get_meta( Meta_Keys::ORDER_SHIPPING_STATUS, true ) ? 1 : 0;
			}
		}

		if ( $sent > 0 && $sent === $shipped && ! $order->has_status( 'completed' ) ) {
			$order->update_status( 'completed', __( 'Printess: every dropshipped item has shipped.', 'printess-editor' ) );
		}

		return new WP_REST_Response( $payload );
	}

	/**
	 * `POST printess/v1/order/item/approve`: approved outside the shop, with the design to produce.
	 *
	 * Version 1 replaced the line's design and produced it at once. Version 2 does the same through
	 * its own steps: replace the design (the customer's original is kept), then approve.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response Version 1's bodies.
	 */
	public function item_approve( WP_REST_Request $request ): WP_REST_Response {
		$payload    = (array) $request->get_json_params();
		$order_id   = absint( $payload['orderId'] ?? 0 );
		$line_id    = absint( $payload['lineItemId'] ?? 0 );
		$save_token = isset( $payload['saveToken'] ) && is_string( $payload['saveToken'] ) ? trim( $payload['saveToken'] ) : '';
		$access     = isset( $payload['accessToken'] ) && is_string( $payload['accessToken'] ) ? $payload['accessToken'] : '';

		if ( 0 === $order_id || 0 === $line_id || '' === $save_token || '' === $access ) {
			return new WP_REST_Response( 'either orderId / lineItemId / saveToken / accessToken are empty' );
		}

		$expected = (string) get_option( 'printess_access_token', '' );

		if ( '' === $expected || ! hash_equals( $expected, $access ) ) {
			return new WP_REST_Response( 'access tokens do not match' );
		}

		$order = wc_get_order( $order_id );
		$item  = $order instanceof WC_Order ? $order->get_item( $line_id ) : false;

		if ( ! $item instanceof WC_Order_Item ) {
			return new WP_REST_Response( 'cannot find order line item' );
		}

		try {
			$this->production->replace_design( $order, $item, $save_token, '' );

			if ( Production_Service::STATUS_AWAITING_APPROVAL === $this->production->status( $item ) ) {
				$this->production->approve( $order, $item );
			}
		} catch ( Throwable $error ) {
			$this->logger->error(
				'An external approval could not be handled.',
				array(
					'order' => $order_id,
					'line'  => $line_id,
					'error' => $error->getMessage(),
				)
			);

			return new WP_REST_Response( 'cannot approve order line item' );
		}

		return new WP_REST_Response( 'ok' );
	}

	/**
	 * `POST printess/v1/design/add`: version 1's script saving a design, on a page cached before
	 * the switch. Answered in version 1's error shape, which its script shows to the shopper.
	 *
	 * @return WP_REST_Response
	 */
	public function design_add(): WP_REST_Response {
		return new WP_REST_Response(
			array( 'error' => __( 'This page is out of date. Please reload it and save your design again.', 'printess-editor' ) )
		);
	}
}
