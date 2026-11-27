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
 * A design waiting for its shopper to log in, or to be continued (step 13).
 */

namespace Printess\EditorV2\Designs;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Design_Session;

/**
 * Holds one design in the shopper's WooCommerce session until the resume page picks it up.
 *
 * Two ways in:
 *
 * - **`login` / `register`**: an anonymous visitor pressed Save in the editor. The editor has
 *   already saved the design, without an owner, and handed over its token. The record survives
 *   the login, because WooCommerce carries a guest session over to the account that logs in;
 *   the resume page then saves it again under the account (P23).
 * - **`account`**: the customer opened one of their saved designs from "Saved designs". The
 *   record carries the saved entry's `sortKey`, so that adding it to the cart can offer to
 *   update the saved design.
 *
 * Everything is validated on the way in; the record is the only thing the resume page trusts
 * about the product and the variation.
 */
final class Pending_Design {

	/**
	 * Session key.
	 */
	private const KEY = 'printess_v2_pending_design';

	/**
	 * The ways a design becomes pending.
	 */
	public const TYPES = array( 'login', 'register', 'account' );

	/**
	 * Longest display name kept, as the editor's own Save dialog allows.
	 */
	public const MAX_NAME = 255;

	/**
	 * Validates what arrived and keeps it in the session.
	 *
	 * @param Design_Session       $designs Validates the token, the thumbnail and the form fields.
	 * @param array<string, mixed> $input   `product_id`, `variation_id`, `save_token`, `thumbnail_url`,
	 *                                      `display_name`, `options`, `page_count`, `form_fields`, `type`, `sort_key`.
	 * @return array<string, mixed>|null The record kept, or null when it is not usable.
	 */
	public static function store( Design_Session $designs, array $input ): ?array {
		$record = self::clean( $designs, $input );

		if ( null === $record ) {
			return null;
		}

		$session = self::session();

		if ( null === $session ) {
			return null;
		}

		// A guest has no session cookie yet; without one the record is gone on the next page.
		if ( method_exists( $session, 'set_customer_session_cookie' ) ) {
			$session->set_customer_session_cookie( true );
		}

		$session->set( self::KEY, $record );

		return $record;
	}

	/**
	 * The pending design, if any.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get(): ?array {
		$session = self::session();
		$record  = null === $session ? null : $session->get( self::KEY );

		return is_array( $record ) && '' !== (string) ( $record['save_token'] ?? '' ) ? $record : null;
	}

	/**
	 * Forgets the pending design.
	 *
	 * @return void
	 */
	public static function clear(): void {
		$session = self::session();

		if ( null !== $session ) {
			$session->set( self::KEY, null );
		}
	}

	/**
	 * Changes the pending design's type in place, e.g. to `resumed` once it was saved again.
	 *
	 * @param string $type New type.
	 * @return void
	 */
	public static function mark( string $type ): void {
		$record  = self::get();
		$session = self::session();

		if ( null !== $record && null !== $session ) {
			$record['type'] = $type;
			$session->set( self::KEY, $record );
		}
	}

	/**
	 * Whether the pending design is waiting for a login (and so for the redirect to resume).
	 *
	 * @return bool
	 */
	public static function awaits_login(): bool {
		$record = self::get();

		return null !== $record && in_array( $record['type'], array( 'login', 'register' ), true );
	}

	/**
	 * Validates a record.
	 *
	 * @param Design_Session       $designs Validator.
	 * @param array<string, mixed> $input   Raw input.
	 * @return array<string, mixed>|null
	 */
	public static function clean( Design_Session $designs, array $input ): ?array {
		$product_id = absint( $input['product_id'] ?? 0 );
		$token      = $designs->accept_save_token( (string) ( $input['save_token'] ?? '' ) );
		$type       = (string) ( $input['type'] ?? '' );

		if ( 0 === $product_id || '' === $token || ! in_array( $type, self::TYPES, true ) ) {
			return null;
		}

		$options = array();

		foreach ( (array) ( $input['options'] ?? array() ) as $name => $value ) {
			$name = sanitize_text_field( (string) $name );

			// Only the product form's own fields: they are what resolves the variation.
			if ( 0 === strpos( $name, 'attribute_' ) && is_scalar( $value ) ) {
				$options[ $name ] = sanitize_text_field( (string) $value );
			}
		}

		return array(
			'product_id'    => $product_id,
			'variation_id'  => absint( $input['variation_id'] ?? 0 ),
			'save_token'    => $token,
			'thumbnail_url' => $designs->accept_thumbnail_url( (string) ( $input['thumbnail_url'] ?? '' ) ),
			'display_name'  => mb_substr( trim( sanitize_text_field( (string) ( $input['display_name'] ?? '' ) ) ), 0, self::MAX_NAME ),
			'options'       => $options,
			'page_count'    => Design_Session::page_count( $input['page_count'] ?? 0 ),
			'form_fields'   => Design_Session::form_fields( $input['form_fields'] ?? array() ),
			'type'          => $type,
			'sort_key'      => sanitize_text_field( (string) ( $input['sort_key'] ?? '' ) ),
		);
	}

	/**
	 * WooCommerce's session, started if this request has none yet (a REST request does not).
	 *
	 * @return \WC_Session|null
	 */
	private static function session() {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		if ( null === WC()->session && function_exists( 'wc_load_cart' ) && did_action( 'woocommerce_init' ) ) {
			wc_load_cart();
		}

		return WC()->session instanceof \WC_Session ? WC()->session : null;
	}
}
