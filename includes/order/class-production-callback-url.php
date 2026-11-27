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
 * The signed URL Printess posts production results back to.
 */

namespace Printess\EditorV2\Order;

defined( 'ABSPATH' ) || exit;

use WC_Order;
use WC_Order_Item;

/**
 * Builds and checks the callback URL for one order line.
 *
 * The callback has to be reachable without a login — Printess is a third party posting to it
 * — so it cannot lean on a capability or a nonce. Three separate things guard it instead, and
 * each one closes a different hole:
 *
 * 1. **A signature in the URL**, over the order and line ids, keyed with the site's own auth
 *    salt. Without it the route accepts a request naming any line, and anyone who can guess an
 *    order id could mark someone's order completed with a result they chose.
 * 2. **The line named in `meta` must exist and belong to that order.** The signature says the
 *    URL came from here; this says the payload is about the same line the URL was minted for.
 * 3. **The job id has to match the one stored on the line.** This is what makes a replayed or
 *    stale callback — a job that was restarted since — a no-op rather than a regression to an
 *    older result.
 *
 * The signature is derived, not stored. There is nothing to migrate, nothing to clean up, and
 * rotating the site's salts invalidates every outstanding callback, which is the correct
 * behaviour for a credential.
 */
final class Production_Callback_Url {

	/**
	 * Builds the callback URL for one line.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @return string
	 */
	public static function for_line( WC_Order $order, WC_Order_Item $item ): string {
		$order_id = (int) $order->get_id();
		$line_id  = (int) $item->get_id();

		return add_query_arg(
			array(
				'order' => $order_id,
				'line'  => $line_id,
				'token' => self::signature( $order_id, $line_id ),
			),
			rest_url( 'printess/v2/production/callback' )
		);
	}

	/**
	 * Tells whether a token belongs to this order line.
	 *
	 * @param int    $order_id Order id.
	 * @param int    $line_id  Order line id.
	 * @param string $token    Token from the request.
	 * @return bool
	 */
	public static function is_valid( int $order_id, int $line_id, string $token ): bool {
		if ( '' === $token ) {
			return false;
		}

		// Constant time, so the comparison cannot be used to guess a signature byte by byte.
		return hash_equals( self::signature( $order_id, $line_id ), $token );
	}

	/**
	 * Signs an order line.
	 *
	 * @param int $order_id Order id.
	 * @param int $line_id  Order line id.
	 * @return string
	 */
	private static function signature( int $order_id, int $line_id ): string {
		return hash_hmac( 'sha256', $order_id . '|' . $line_id, wp_salt( 'auth' ) );
	}
}
