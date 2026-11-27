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
 * The route Printess posts finished production results to.
 */

namespace Printess\EditorV2\Rest;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Order\Production_Callback_Url;
use Printess\EditorV2\Order\Production_Service;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Support\Logger;
use Throwable;
use WC_Order;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Receives production results from Printess.
 *
 * Public by necessity: the caller is Printess, not a shopper, and it has no session here.
 * What it is not is unguarded — see {@see Production_Callback_Url} for the three checks and
 * why each one is needed.
 *
 * **It always answers `200 {"status":"ok"}`**, including when it rejects the payload, and that
 * is deliberate. A callback endpoint that returns errors invites the sender to retry, and a
 * retry loop against a rejected payload is noise at best. Anything refused is logged here,
 * where the merchant's own debug log can show it, rather than reported back to a third party
 * who can do nothing about it. It also gives a prober no signal to work from.
 */
final class Production_Callback {

	/**
	 * Production service.
	 *
	 * @var Production_Service
	 */
	private Production_Service $production;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the callback route.
	 *
	 * @param Production_Service $production Production service.
	 * @param Logger             $logger     Debug logger.
	 */
	public function __construct( Production_Service $production, Logger $logger ) {
		$this->production = $production;
		$this->logger     = $logger;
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
			'/production/callback',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'order' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'line'  => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'token' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Handles one production result.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response Always `200 {"status":"ok"}`.
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response {
		try {
			$this->apply( $request );
		} catch ( Throwable $error ) {
			$this->logger->error( 'A production callback could not be handled.', array( 'error' => $error->getMessage() ) );
		}

		return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
	}

	/**
	 * Checks the callback and applies it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return void
	 */
	private function apply( WP_REST_Request $request ): void {
		$order_id = (int) $request->get_param( 'order' );
		$line_id  = (int) $request->get_param( 'line' );

		if ( ! Production_Callback_Url::is_valid( $order_id, $line_id, (string) $request->get_param( 'token' ) ) ) {
			$this->reject( 'the signature does not match', $order_id, $line_id );

			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			$this->reject( 'the order does not exist', $order_id, $line_id );

			return;
		}

		$item = $order->get_item( $line_id );

		if ( ! $item ) {
			$this->reject( 'the line does not belong to that order', $order_id, $line_id );

			return;
		}

		$payload = (array) $request->get_json_params();

		/*
		 * The payload names the line as well, in the `meta` string Printess echoes back. When
		 * it disagrees with the URL, something has been tampered with or crossed over, and the
		 * safe answer is to do nothing.
		 */
		$claimed = $this->claimed_line( $payload );

		if ( 0 !== $claimed && $claimed !== $line_id ) {
			$this->reject( 'the payload names a different line', $order_id, $line_id );

			return;
		}

		$stored_job = (string) $item->get_meta( Meta_Keys::ORDER_JOB_ID, true );
		$job_id     = (string) ( $payload['jobId'] ?? '' );

		/*
		 * A result for a job this line is no longer running is stale — the merchant restarted
		 * production in the meantime — and applying it would overwrite the current run with an
		 * older answer.
		 */
		if ( '' === $stored_job || $stored_job !== $job_id ) {
			$this->reject( 'the job id is not the one this line is running', $order_id, $line_id );

			return;
		}

		$this->logger->debug(
			'Applying a production callback.',
			array(
				'order' => $order_id,
				'line'  => $line_id,
				'job'   => $job_id,
			)
		);

		$this->production->apply_result( $order, $item, $payload );
	}

	/**
	 * Reads the line id out of the `meta` string Printess echoes back.
	 *
	 * @param array<string, mixed> $payload Callback payload.
	 * @return int Zero when the payload does not name one.
	 */
	private function claimed_line( array $payload ): int {
		$meta = $payload['meta'] ?? '';

		// A JSON string, not an object: that is how it was sent and how it comes back.
		if ( is_string( $meta ) ) {
			$meta = json_decode( $meta, true );
		}

		return is_array( $meta ) ? absint( $meta['orderLineItemId'] ?? 0 ) : 0;
	}

	/**
	 * Logs a refused callback.
	 *
	 * @param string $reason   Why it was refused.
	 * @param int    $order_id Order id from the URL.
	 * @param int    $line_id  Line id from the URL.
	 * @return void
	 */
	private function reject( string $reason, int $order_id, int $line_id ): void {
		$this->logger->error(
			'A production callback was ignored.',
			array(
				'reason' => $reason,
				'order'  => $order_id,
				'line'   => $line_id,
			)
		);
	}
}
