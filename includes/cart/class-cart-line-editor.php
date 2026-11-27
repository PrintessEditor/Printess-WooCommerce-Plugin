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
 * The cart side of "Edit design": find a personalized line, and replace it with the edit.
 */

namespace Printess\EditorV2\Cart;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Support\Logger;

/**
 * Replaces a personalized cart line with its edited design (step 05).
 *
 * WooCommerce cannot change the product, the variation or the item data of an existing line:
 * the line's key *is* a hash of those. So an edit is a replacement — the line is cloned with
 * the new design and, where the editor changed an option, the new variation, and the clone
 * takes the original's place. Three things make that more than `remove` plus `add`:
 *
 * - **Everything else about the line survives** (P9). The quantity, and every key another
 *   extension put on the line — gift wrap, a subscription scheme, a booking date — travel with
 *   the clone. Only WooCommerce's own computed keys are left for it to rebuild.
 * - **The original is taken out before the clone goes in, and put back if the clone is
 *   refused.** With managed stock WooCommerce counts what is already in the cart against the
 *   stock, so adding first would refuse the last units a shopper already holds; and a refused
 *   add must never cost the shopper the line they had.
 * - **The line keeps its place.** A cart that reshuffles when one line is edited looks like
 *   something went wrong.
 *
 * Only the caller's own cart is ever read: a line key names a line in this session's cart and
 * nothing else, which is the whole of the ownership check.
 */
final class Cart_Line_Editor {

	/**
	 * Cart line keys WooCommerce computes itself, and so must not be carried to the clone.
	 */
	private const COMPUTED_KEYS = array(
		'key',
		'product_id',
		'variation_id',
		'variation',
		'quantity',
		'data',
		'data_hash',
		'line_tax_data',
		'line_subtotal',
		'line_subtotal_tax',
		'line_total',
		'line_tax',
	);

	/**
	 * Staged-design validation, shared with a new line.
	 *
	 * @var Design_Session
	 */
	private Design_Session $designs;

	/**
	 * Variation resolver, shared with a reorder.
	 *
	 * @var Variation_Resolver
	 */
	private Variation_Resolver $variations;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the line editor.
	 *
	 * @param Design_Session     $designs    Staged-design validation.
	 * @param Variation_Resolver $variations Variation resolver.
	 * @param Logger             $logger     Debug logger.
	 */
	public function __construct( Design_Session $designs, Variation_Resolver $variations, Logger $logger ) {
		$this->designs    = $designs;
		$this->variations = $variations;
		$this->logger     = $logger;
	}

	/**
	 * Returns a personalized line of the current cart.
	 *
	 * @param string $key Cart item key.
	 * @return array<string, mixed>|null Null when this cart has no such personalized line.
	 */
	public function find( string $key ): ?array {
		$cart = $this->cart();
		$key  = self::normalize_key( $key );

		if ( null === $cart || '' === $key ) {
			return null;
		}

		$item = $cart->get_cart_item( $key );

		if ( ! is_array( $item ) || array() === $item || ! Cart_Item_Data::is_personalized( $item ) ) {
			return null;
		}

		return $item;
	}

	/**
	 * Replaces a personalized line with its edited design.
	 *
	 * @param string                $key        Cart item key of the line being edited.
	 * @param array<string, mixed>  $edit       `save_token`, `thumbnail_url`, `page_count`, `form_fields`.
	 * @param array<string, string> $attributes Options the editor ended on, `{attribute_*: value}`.
	 * @return string The replacement line's key.
	 * @throws Cart_Exception When the line, the design or the product is not usable.
	 */
	public function replace( string $key, array $edit, array $attributes ): string {
		$item = $this->find( $key );
		$cart = $this->cart();

		if ( null === $item || null === $cart ) {
			throw new Cart_Exception( esc_html__( 'This design is no longer in your cart.', 'printess-editor' ) );
		}

		$key          = (string) $item['key'];
		$product_id   = (int) $item['product_id'];
		$current      = array( (int) $item['variation_id'], (array) ( $item['variation'] ?? array() ) );
		$resolved     = $this->variations->resolve( $product_id, $current, $attributes );
		$variation_id = $resolved[0];
		$variation    = $resolved[1];

		// The same checks a new line gets, against the product the line is about to be.
		$design = $this->designs->validate(
			array(
				'product_id'    => $product_id,
				'variation_id'  => $variation_id,
				'save_token'    => $edit['save_token'] ?? '',
				'thumbnail_url' => $edit['thumbnail_url'] ?? '',
				'page_count'    => $edit['page_count'] ?? 0,
				'form_fields'   => $edit['form_fields'] ?? array(),
				'record_count'  => $edit['record_count'] ?? 0,
				'circulation'   => $edit['circulation'] ?? 0,
			)
		);

		if ( null === $design ) {
			throw new Cart_Exception( esc_html__( 'Your changes could not be saved. Please try again.', 'printess-editor' ) );
		}

		$data = $this->cloned_data( $item, $design );

		// Nothing that identifies the line changed: the edit is already what the cart holds.
		if ( $cart->generate_cart_id( $product_id, $variation_id, $variation, $data ) === $key ) {
			return $key;
		}

		$before  = $cart->get_cart_contents();
		$without = $before;
		unset( $without[ $key ] );

		/*
		 * `set_cart_contents()` rather than `remove_cart_item()`: this is not a removal the
		 * shopper asked for, so there must be no "removed — undo?" notice and nothing for
		 * other extensions to treat as the line leaving the cart.
		 */
		$cart->set_cart_contents( $without );

		$new_key = $cart->add_to_cart( $product_id, (int) $item['quantity'], $variation_id, $variation, $data );

		if ( ! is_string( $new_key ) || '' === $new_key ) {
			$reason = Cart_Bridge::refusal_reason();

			$cart->set_cart_contents( $before );
			$cart->calculate_totals();

			$this->logger->error(
				'An edited design could not replace its cart line; the original was kept.',
				array(
					'key'    => $key,
					'reason' => $reason,
				)
			);

			throw new Cart_Exception( esc_html( $reason ) );
		}

		$cart->set_cart_contents( $this->in_place_of( $cart->get_cart_contents(), $before, $key, $new_key ) );
		$cart->calculate_totals();

		$this->logger->debug(
			'Replaced a cart line with its edited design.',
			array(
				'old'       => $key,
				'new'       => $new_key,
				'variation' => $variation_id,
			)
		);

		return $new_key;
	}

	/**
	 * Reduces a cart item key to the shape WooCommerce issues.
	 *
	 * @param string $key Raw key.
	 * @return string Empty when it cannot be one.
	 */
	public static function normalize_key( string $key ): string {
		$key = strtolower( trim( $key ) );

		return 1 === preg_match( '/^[0-9a-f]{32}$/', $key ) ? $key : '';
	}

	/**
	 * Builds the clone's item data: everything the line carried, with the new design on it.
	 *
	 * @param array<string, mixed> $item   Original line.
	 * @param array<string, mixed> $design Validated edit.
	 * @return array<string, mixed>
	 */
	private function cloned_data( array $item, array $design ): array {
		$data = array_diff_key( $item, array_flip( self::COMPUTED_KEYS ) );

		$data[ Meta_Keys::CART_SAVE_TOKEN ]  = (string) $design['save_token'];
		$data[ Meta_Keys::CART_PAGE_COUNT ]  = (int) $design['page_count'];
		$data[ Meta_Keys::CART_FORM_FIELDS ] = (array) $design['form_fields'];

		// The edited design's record count, which Record_Quantity makes the quantity again.
		unset( $data[ Meta_Keys::CART_RECORD_COUNT ] );

		if ( (int) ( $design['record_count'] ?? 0 ) > 0 ) {
			$data[ Meta_Keys::CART_RECORD_COUNT ] = (int) $design['record_count'];
		}

		// The edited design's prints (W139), which Cart_Pricing charges again.
		unset( $data[ Meta_Keys::CART_CIRCULATION ] );

		if ( (int) ( $design['circulation'] ?? 0 ) > 0 ) {
			$data[ Meta_Keys::CART_CIRCULATION ] = (int) $design['circulation'];
		}

		// A new thumbnail only if the editor sent one; an edit without a preview keeps the old.
		if ( '' !== (string) $design['thumbnail_url'] ) {
			$data[ Meta_Keys::CART_THUMBNAIL_URL ] = (string) $design['thumbnail_url'];
		}

		// Recomputed by the price calculation (step 08) for the new design. A version 1 line's
		// item counts belong to the old design; the new one's are in its form fields (W127).
		unset( $data[ Meta_Keys::CART_PRICE_BREAKDOWN ], $data[ Meta_Keys::CART_V1_ITEM_USAGE ] );

		return $data;
	}

	/**
	 * Puts the replacement where the original was.
	 *
	 * @param array<string, array<string, mixed>> $contents Cart after the add.
	 * @param array<string, array<string, mixed>> $before   Cart before the edit.
	 * @param string                              $old_key  Original line.
	 * @param string                              $new_key  Replacement line.
	 * @return array<string, array<string, mixed>>
	 */
	private function in_place_of( array $contents, array $before, string $old_key, string $new_key ): array {
		if ( ! isset( $contents[ $new_key ] ) ) {
			return $contents;
		}

		$ordered = array();

		foreach ( array_keys( $before ) as $key ) {
			$take = $key === $old_key ? $new_key : $key;

			if ( isset( $contents[ $take ] ) ) {
				$ordered[ $take ] = $contents[ $take ];
			}
		}

		// Anything the add brought along that was not there before — a linked item — follows.
		return $ordered + $contents;
	}

	/**
	 * Returns the live cart, with its contents loaded.
	 *
	 * **On a REST request the cart is empty until someone asks for it (W64).** WooCommerce
	 * loads a cart's lines from the session on `wp_loaded`; a cart created later — which is
	 * what `wc_load_cart()` does during REST dispatch — misses that and loads lazily, and only
	 * `get_cart()` triggers it. `get_cart_item()` and `get_cart_contents()` read the lines
	 * directly, so without this call the line being edited is "not in the cart" on exactly the
	 * request that edits it.
	 *
	 * @return \WC_Cart|null
	 */
	private function cart(): ?\WC_Cart {
		$cart = function_exists( 'WC' ) ? WC()->cart : null;

		if ( ! $cart instanceof \WC_Cart ) {
			return null;
		}

		$cart->get_cart();

		return $cart;
	}
}
