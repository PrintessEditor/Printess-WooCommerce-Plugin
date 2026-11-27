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
 * Turns a staged design into a cart line, and keeps it there.
 */

namespace Printess\EditorV2\Cart;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Support\Logger;

/**
 * The one place a personalized cart line is built and read.
 *
 * Whichever transport the storefront used — the theme's own form, the Store API, or this
 * plugin's add endpoint — the add arrives at `woocommerce_add_cart_item_data` carrying
 * nothing but a design reference. This class exchanges that reference for the validated
 * design and writes the line-item data contract onto the line.
 *
 * Two WooCommerce details make this more than a one-liner:
 *
 * - **A cart line's identity is a hash of its item data.** Because the save token is part of
 *   that data, two different designs of the same product cannot collapse into one line,
 *   which is the bug that silently loses a design on shops that stack identical lines. Two
 *   adds of the *same* design still merge, and that is correct: it is one design, quantity two.
 * - **Cart contents are restored from the session on every request**, and only through
 *   `woocommerce_get_cart_item_from_session`. Data written at add time is not automatically
 *   present later, so it is put back there explicitly.
 */
final class Cart_Item_Data {

	/**
	 * Request field the design reference travels in.
	 */
	public const REF_FIELD = 'printess_v2_design_ref';

	/**
	 * Staged designs.
	 *
	 * @var Design_Session
	 */
	private Design_Session $designs;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Reference to use for the next add, when the caller is not a form post.
	 *
	 * The Store API and the plugin's own add endpoint know the reference directly; setting
	 * it here means they still go through the same `add_cart_item_data` path as a form post
	 * rather than assembling a line themselves.
	 *
	 * @var string
	 */
	private string $pending_ref = '';

	/**
	 * Builds the cart line writer.
	 *
	 * @param Design_Session $designs Staged designs.
	 * @param Logger         $logger  Debug logger.
	 */
	public function __construct( Design_Session $designs, Logger $logger ) {
		$this->designs = $designs;
		$this->logger  = $logger;
	}

	/**
	 * Registers the cart hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'add_cart_item_data' ), 10, 3 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( $this, 'restore_from_session' ), 10, 2 );
	}

	/**
	 * Names the reference the next add should use.
	 *
	 * @param string $ref Design reference, or an empty string to clear it.
	 * @return void
	 */
	public function set_pending_ref( string $ref ): void {
		$this->pending_ref = $ref;
	}

	/**
	 * Attaches the design to a line being added to the cart.
	 *
	 * @param array<string, mixed> $item_data    Cart item data so far.
	 * @param int                  $product_id   Product being added.
	 * @param int                  $variation_id Variation being added, or 0.
	 * @return array<string, mixed>
	 */
	public function add_cart_item_data( $item_data, $product_id, $variation_id ) {
		$item_data = is_array( $item_data ) ? $item_data : array();
		$ref       = $this->reference_for_this_add();

		if ( '' === $ref ) {
			$legacy = $this->legacy_design_from_post();

			return null === $legacy ? $item_data : array_merge( $item_data, $this->line_data( $legacy ) );
		}

		$design = $this->designs->get( $ref );

		if ( null === $design ) {
			/*
			 * An expired or unknown reference is not a reason to refuse the add. The shopper
			 * gets the product they asked for, unpersonalized, rather than an error page they
			 * can do nothing about — and the log says why.
			 */
			$this->logger->error( 'An add to cart carried a design reference that is no longer staged.', array( 'ref' => $ref ) );

			return $item_data;
		}

		if ( ! $this->design_matches( $design, (int) $product_id, (int) $variation_id ) ) {
			$this->logger->error(
				'An add to cart carried a design staged for a different product.',
				array(
					'ref'        => $ref,
					'added'      => $product_id . '/' . $variation_id,
					'staged_for' => $design['product_id'] . '/' . $design['variation_id'],
				)
			);

			return $item_data;
		}

		$this->logger->debug(
			'Personalizing a cart line.',
			array(
				'product' => $product_id,
				'ref'     => $ref,
			)
		);

		return array_merge( $item_data, $this->line_data( $design ) );
	}

	/**
	 * Puts the design back on the line when the cart is rebuilt from the session.
	 *
	 * @param array<string, mixed> $item    Cart item being restored.
	 * @param array<string, mixed> $session Stored session values for that item.
	 * @return array<string, mixed>
	 */
	public function restore_from_session( $item, $session ) {
		if ( ! is_array( $item ) || ! is_array( $session ) ) {
			return $item;
		}

		foreach ( self::keys() as $key ) {
			if ( isset( $session[ $key ] ) ) {
				$item[ $key ] = $session[ $key ];
			}
		}

		return $item;
	}

	/**
	 * Tells whether a cart line carries a design.
	 *
	 * @param array<string, mixed> $item Cart item.
	 * @return bool
	 */
	public static function is_personalized( array $item ): bool {
		return '' !== (string) ( $item[ Meta_Keys::CART_SAVE_TOKEN ] ?? '' );
	}

	/**
	 * Returns a cart line's design thumbnail.
	 *
	 * @param array<string, mixed> $item Cart item.
	 * @return string Empty when the line has none.
	 */
	public static function thumbnail_url( array $item ): string {
		return (string) ( $item[ Meta_Keys::CART_THUMBNAIL_URL ] ?? '' );
	}

	/**
	 * Every cart key this plugin writes.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array(
			Meta_Keys::CART_SAVE_TOKEN,
			Meta_Keys::CART_THUMBNAIL_URL,
			Meta_Keys::CART_PAGE_COUNT,
			Meta_Keys::CART_FORM_FIELDS,
			Meta_Keys::CART_PRICE_BREAKDOWN,
			Meta_Keys::CART_SLIM_UI_ITEM,
			Meta_Keys::CART_RECORD_COUNT,
			Meta_Keys::CART_CIRCULATION,
		);
	}

	/**
	 * Maps a staged design onto the line-item data contract.
	 *
	 * @param array<string, mixed> $design Staged design.
	 * @return array<string, mixed>
	 */
	private function line_data( array $design ): array {
		$data = array(
			Meta_Keys::CART_SAVE_TOKEN    => (string) $design['save_token'],
			Meta_Keys::CART_THUMBNAIL_URL => (string) $design['thumbnail_url'],
			Meta_Keys::CART_PAGE_COUNT    => (int) $design['page_count'],
			Meta_Keys::CART_FORM_FIELDS   => (array) $design['form_fields'],
			Meta_Keys::CART_SLIM_UI_ITEM  => (bool) $design['slim_ui'],
		);

		// "Record count is quantity": Record_Quantity makes it the line's quantity.
		if ( (int) ( $design['record_count'] ?? 0 ) > 0 ) {
			$data[ Meta_Keys::CART_RECORD_COUNT ] = (int) $design['record_count'];
		}

		// Circulation: the prints per item, Cart_Pricing's multiplier (W139).
		if ( (int) ( $design['circulation'] ?? 0 ) > 0 ) {
			$data[ Meta_Keys::CART_CIRCULATION ] = (int) $design['circulation'];
		}

		return $data;
	}

	/**
	 * Finds the design reference for the add being handled.
	 *
	 * @return string
	 */
	private function reference_for_this_add(): string {
		if ( '' !== $this->pending_ref ) {
			return $this->pending_ref;
		}

		/*
		 * A form post. WooCommerce has already verified this is an add-to-cart request; the
		 * reference itself is not a capability, it only names something in this shopper's own
		 * session, and `Design_Session` rejects anything that is not one of its own ids.
		 */
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Add-to-cart has no nonce in WooCommerce by design; this names something in the caller's own session and grants nothing. See PITFALLS W35.
		if ( ! isset( $_POST[ self::REF_FIELD ] ) || ! is_string( $_POST[ self::REF_FIELD ] ) ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Same read as above.
		return sanitize_key( wp_unslash( $_POST[ self::REF_FIELD ] ) );
	}

	/**
	 * A design posted the way version 1's script posts it, by a product page cached before the
	 * switch: `printess-save-token` and `printess-thumbnail-url` in the add-to-cart form.
	 *
	 * Without this, such a page would put the product into the cart without its design, and the
	 * shopper would order it unpersonalized without noticing. The token is the shopper's own
	 * design, as with the staging endpoint, which also takes it from the browser; only its shape
	 * is checked, and a thumbnail only over https. Version 1 sent no page count or form fields.
	 *
	 * @return array<string, mixed>|null The design, or null when the post carries none.
	 */
	private function legacy_design_from_post(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Add-to-cart has no nonce in WooCommerce by design; see PITFALLS W35 and W123.
		$token = isset( $_POST['printess-save-token'] ) && is_string( $_POST['printess-save-token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['printess-save-token'] ) ) ) : '';

		if ( 1 !== preg_match( '/^st:[A-Za-z0-9_-]{20,200}$/', $token ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Same read as above.
		$thumbnail = isset( $_POST['printess-thumbnail-url'] ) && is_string( $_POST['printess-thumbnail-url'] ) ? esc_url_raw( wp_unslash( $_POST['printess-thumbnail-url'] ), array( 'https' ) ) : '';

		/*
		 * Version 1's item counts, `{"<field>": count}`, for its "Item Usage" pricing. They
		 * stand in for the price relevant form fields; the price itself is still worked out
		 * here from the product (W127).
		 */
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Same read as above; Design_Session::form_fields() sanitizes it.
		$usage = isset( $_POST['printess_item_usage'] ) && is_string( $_POST['printess_item_usage'] ) ? sanitize_text_field( wp_unslash( $_POST['printess_item_usage'] ) ) : '';

		$this->logger->debug( 'Personalizing a cart line from a version 1 form post.', array( 'token' => $token ) );

		return array(
			'save_token'    => $token,
			'thumbnail_url' => $thumbnail,
			'page_count'    => 0,
			'form_fields'   => Design_Session::form_fields( $usage ),
			'slim_ui'       => false,
		);
	}

	/**
	 * Tells whether a staged design belongs to the product being added.
	 *
	 * @param array<string, mixed> $design       Staged design.
	 * @param int                  $product_id   Product being added.
	 * @param int                  $variation_id Variation being added, or 0.
	 * @return bool
	 */
	private function design_matches( array $design, int $product_id, int $variation_id ): bool {
		if ( (int) $design['product_id'] !== $product_id ) {
			return false;
		}

		/*
		 * A design staged against the parent applies to any variation of it: with variable
		 * products the shopper often personalizes before choosing a variant. A design staged
		 * against a specific variation may only be added as that variation.
		 */
		$staged_variation = (int) $design['variation_id'];

		return 0 === $staged_variation || $staged_variation === $variation_id;
	}
}
