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
 * Version 2's production callback, answered while version 1 runs.
 */

namespace Printess\EditorV2\Engine;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Order\Production_Callback_Url;
use WC_Order;
use WC_Order_Item;
use WP_REST_Request;
use WP_REST_Response;

/**
 * `printess/v2/production/callback` in legacy mode.
 *
 * Jobs version 2 started carry this URL. When the merchant switches back to version 1 while such
 * a job renders, its answer must still land (P80). Version 1 has no such route, so the bootstrap
 * loads this one in legacy mode. It checks what version 2 checks (the URL's signature and the
 * line's job id) and stores the result the way version 1 stores its own: the whole payload as
 * JSON in `_printess-result`, which version 1's order screen reads. It also sets version 2's
 * status, so the line is right again after switching forward.
 *
 * Runs on version 1's minimums, like everything the bootstrap loads in legacy mode.
 */
final class V2_Callback_Bridge {

	/**
	 * Hooks the route in.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	/**
	 * Registers the route, with version 2's arguments.
	 *
	 * @return void
	 */
	public function register_route(): void {
		register_rest_route(
			'printess/v2',
			'/production/callback',
			array(
				'methods'             => 'POST',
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
	 * Stores a version 2 job's result. Always answers 200, as version 2 does: Printess has nothing
	 * to retry, and a refusal is logged instead.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function handle( WP_REST_Request $request ): WP_REST_Response {
		$order_id = (int) $request->get_param( 'order' );
		$line_id  = (int) $request->get_param( 'line' );
		$order    = Production_Callback_Url::is_valid( $order_id, $line_id, (string) $request->get_param( 'token' ) ) ? wc_get_order( $order_id ) : null;
		$item     = $order instanceof WC_Order ? $order->get_item( $line_id ) : false;
		$payload  = (array) $request->get_json_params();
		$job_id   = (string) ( $payload['jobId'] ?? '' );

		if ( ! $item instanceof WC_Order_Item || '' === $job_id || ! hash_equals( (string) $item->get_meta( '_printess-job-id', true ), $job_id ) ) {
			self::log( 'A version 2 production callback was ignored while version 1 runs.', $order_id, $line_id );

			return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
		}

		// An explicit "not finished yet" writes nothing, as in version 2.
		if ( array_key_exists( 'isFinalStatus', $payload ) && ! $payload['isFinalStatus'] ) {
			return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
		}

		$failed = ! empty( $payload['isFailure'] );

		$item->update_meta_data( '_printess-result', wp_json_encode( $payload ) );
		$item->update_meta_data( '_printess-production-status', $failed ? 'error' : 'completed' );

		if ( $failed ) {
			$item->update_meta_data( '_printess-production-error', sanitize_text_field( (string) ( $payload['failureDetails'] ?? '' ) ) );
		} else {
			$item->delete_meta_data( '_printess-production-error' );
		}

		$item->save_meta_data();

		return new WP_REST_Response( array( 'status' => 'ok' ), 200 );
	}

	/**
	 * Writes a refusal to WooCommerce's log under version 2's source.
	 *
	 * @param string $message  What happened.
	 * @param int    $order_id Order id from the URL.
	 * @param int    $line_id  Line id from the URL.
	 * @return void
	 */
	private static function log( string $message, int $order_id, int $line_id ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning(
				$message,
				array(
					'source' => 'printess-editor-v2',
					'order'  => $order_id,
					'line'   => $line_id,
				)
			);
		}
	}
}
