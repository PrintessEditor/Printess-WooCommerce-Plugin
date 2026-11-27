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
 * The uncached endpoint that hands a shopper their own preset values.
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Preselected_Fields;

/**
 * Answers "what is my name and address", for the preselected form fields that ask for it.
 *
 * This is deliberately an admin-ajax action and not a REST route, and the difference is the
 * whole point:
 *
 * - The REST API only recognises a logged-in visitor when the request carries a valid
 *   `X-WP-Nonce`. The only place the storefront could take one from is the page — and a page
 *   served from a full-page cache carries a nonce minted for somebody else, hours ago. The
 *   request would then quietly run as a guest.
 * - admin-ajax identifies the visitor from the login cookie alone, and page caches do not
 *   cache it. WordPress sends `nocache_headers()` for every admin-ajax response, and this
 *   handler sends them again so the guarantee does not rest on a core detail.
 *
 * No nonce is checked, and none is needed: it takes no input, changes nothing, and returns only
 * the caller's own data. A foreign site can make a logged-in visitor's browser send the
 * request, but the same-origin policy stops it from reading the answer.
 *
 * The product page is never personalised on the server, so it stays safe to cache (P30).
 */
final class Customer_Fields {

	/**
	 * The admin-ajax action name.
	 */
	public const ACTION = 'printess_v2_customer_fields';

	/**
	 * Registers the action for visitors who are logged in, and for those who are not.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'respond' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( $this, 'respond' ) );
	}

	/**
	 * The URL the storefront calls.
	 *
	 * @return string
	 */
	public static function url(): string {
		return add_query_arg( 'action', self::ACTION, admin_url( 'admin-ajax.php' ) );
	}

	/**
	 * Sends the current visitor's resolved variables. Empty for a guest.
	 *
	 * @return void
	 */
	public function respond(): void {
		nocache_headers();

		wp_send_json_success( (object) Preselected_Fields::resolve_customer( get_current_user_id() ) );
	}
}
