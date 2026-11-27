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
 * Who a customer is to Printess's saved designs (step 13).
 */

namespace Printess\EditorV2\Designs;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use WP_User;

/**
 * The customer's `shopUserId`, and the uncached endpoint that hands it to the storefront.
 *
 * - **Stored, never derived.** 32 random bytes as 64 hex characters, created the first time it
 *   is needed and kept in user meta. Derived from anything (a secret, the user id) it would be
 *   lost with that secret, or guessable: the shop token is public in every product page, and
 *   with it anyone can list the designs of any `shopUserId` they can guess. Version 1 passed
 *   the plain WordPress user id; that is exactly the guessable case, so it is not carried over.
 * - **Only for a logged-in account.** A guest who checked out without one, and every anonymous
 *   visitor, has none and counts as logged out for saving.
 * - **Never printed into a page.** A product page may come from a full-page cache, served to
 *   somebody else (P30). The id comes from `admin-ajax.php`, which identifies the visitor by the
 *   login cookie alone and is never cached — the same reasoning as `Storefront\Customer_Fields`.
 */
final class Shop_User {

	/**
	 * The admin-ajax action name.
	 */
	public const ACTION = 'printess_v2_shop_user';

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Builds the accessor.
	 *
	 * @param Settings $settings Global settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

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
	 * The id this shop uses towards the saved-design endpoints. The same everywhere.
	 *
	 * @return string
	 */
	public static function shop_id(): string {
		return (string) get_current_blog_id();
	}

	/**
	 * The URL the storefront asks.
	 *
	 * @return string
	 */
	public static function url(): string {
		return add_query_arg( 'action', self::ACTION, admin_url( 'admin-ajax.php' ) );
	}

	/**
	 * Whether customers may save designs at all.
	 *
	 * @return bool
	 */
	public function saving_enabled(): bool {
		return (bool) $this->settings->get( Defaults::ENABLE_DESIGN_SAVE );
	}

	/**
	 * A customer's `shopUserId`, created on first use.
	 *
	 * @param int $user_id WordPress user id.
	 * @return string Empty for no user.
	 */
	public function id_for( int $user_id ): string {
		if ( $user_id <= 0 || ! get_userdata( $user_id ) instanceof WP_User ) {
			return '';
		}

		$stored = (string) get_user_meta( $user_id, Meta_Keys::CUSTOMER_SHOP_USER_ID, true );

		if ( 1 === preg_match( '/^[0-9a-f]{64}$/', $stored ) ) {
			return $stored;
		}

		$created = bin2hex( random_bytes( 32 ) );

		update_user_meta( $user_id, Meta_Keys::CUSTOMER_SHOP_USER_ID, $created );

		return $created;
	}

	/**
	 * The current visitor's `shopUserId`, or empty when nobody is logged in or saving is off.
	 *
	 * @return string
	 */
	public function current(): string {
		return $this->saving_enabled() ? $this->id_for( get_current_user_id() ) : '';
	}

	/**
	 * How the editor names a customer: first and last name, else the display name.
	 *
	 * @param int $user_id WordPress user id.
	 * @return string
	 */
	public static function display( int $user_id ): string {
		$user = get_userdata( $user_id );

		if ( ! $user instanceof WP_User ) {
			return '';
		}

		$name = trim( $user->first_name . ' ' . $user->last_name );

		return '' !== $name ? $name : (string) $user->display_name;
	}

	/**
	 * Sends the current visitor's saving identity. `{loggedIn: false}` for anyone without one.
	 *
	 * @return void
	 */
	public function respond(): void {
		nocache_headers();

		$id = $this->current();

		wp_send_json_success(
			'' === $id
				? array( 'loggedIn' => false )
				: array(
					'loggedIn'   => true,
					'shopUserId' => $id,
					'display'    => self::display( get_current_user_id() ),
				)
		);
	}
}
