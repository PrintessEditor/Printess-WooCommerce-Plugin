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
 * The single reader for every Printess product setting.
 */

namespace Printess\EditorV2\Product;

defined( 'ABSPATH' ) || exit;

use WC_Product;

/**
 * Resolves a Printess setting for a product, with variation to parent fallback.
 *
 * Everything that reads a product setting goes through here: the product screen, the
 * storefront, the price calculator and production. Settings are stored once and apply in
 * every language; WordPress has no built-in notion of a per-language option, and the
 * multilingual plugins that do translate a shop do it by duplicating products, which this
 * resolver already follows through the parent chain.
 *
 * The fallback rule is deliberate, because it is easy to get subtly wrong and expensive
 * when it is:
 *
 * **An empty value on a variation must never hide the parent's value.** Version 1 and the
 * Shopware reference integration both shipped a bug where a variation with an empty
 * dropshipping field produced orders without dropshipping, because the empty variation
 * value was treated as an answer rather than as an absence.
 */
final class Product_Settings {

	/**
	 * Stored where the merchant chose the default over a version 1 value (W128).
	 *
	 * Deleting the version 2 value would let version 1's show through again, so this is stored
	 * instead. It reads as an empty answer: it ends the version 1 fallback and the parent walk,
	 * and `get()` returns '' for it. Edit screens see '' too. No setting stored as text can be
	 * this by accident: slugs and Printess names never start with `#`.
	 */
	public const NO_VALUE = '#none';

	/**
	 * Per-request memo, keyed by product id and meta key.
	 *
	 * @var array<string, mixed>
	 */
	private array $cache = array();

	/**
	 * Reader for the settings version 1 stored under its own keys.
	 *
	 * @var Legacy_Product_Meta
	 */
	private Legacy_Product_Meta $legacy;

	/**
	 * Builds the resolver.
	 *
	 * @param Legacy_Product_Meta|null $legacy Injected in tests; defaults to the real reader.
	 */
	public function __construct( ?Legacy_Product_Meta $legacy = null ) {
		$this->legacy = $legacy instanceof Legacy_Product_Meta ? $legacy : new Legacy_Product_Meta();
	}

	/**
	 * Reads a setting for a product, falling back to its parent.
	 *
	 * @param int    $product_id Product or variation id.
	 * @param string $key        One of the Meta_Keys product constants.
	 * @param mixed  $default_value Returned when neither level has a value.
	 * @return mixed
	 */
	public function get( int $product_id, string $key, $default_value = '' ) {
		$memo = $product_id . '|' . $key;

		if ( array_key_exists( $memo, $this->cache ) ) {
			return $this->cache[ $memo ];
		}

		$value = null;

		foreach ( $this->id_chain( $product_id ) as $id ) {
			$value = $this->read_level( $id, $key );

			if ( null !== $value ) {
				break;
			}
		}

		$resolved = null === $value ? $default_value : $value;

		/**
		 * Filters a resolved Printess product setting.
		 *
		 * @since 2.0.0
		 *
		 * @param mixed  $resolved   Resolved value.
		 * @param int    $product_id Product or variation id the lookup started from.
		 * @param string $key        Meta key.
		 */
		$resolved = apply_filters( 'printess_v2_product_setting', $resolved, $product_id, $key );

		$this->cache[ $memo ] = $resolved;

		return $resolved;
	}

	/**
	 * Reads the value stored on one product, without the parent fallback.
	 *
	 * This is what an edit screen needs, and it is deliberately not `get()`. A field has to
	 * show what is stored at the level being edited: a variation showing its parent's
	 * template would claim an override that does not exist, and saving the form would then
	 * create one. It still reads the version 1 keys, because those live on the same post —
	 * a product configured under version 1 must show its template, not an empty field.
	 *
	 * The `printess_v2_product_setting` filter is deliberately not applied. It exists so an
	 * integration can decide what the shop *uses*; putting a computed value into an edit
	 * field would invite the merchant to save it as stored data and make the filter
	 * permanent behind their back.
	 *
	 * @param int    $product_id    Product or variation id.
	 * @param string $key           One of the Meta_Keys product constants.
	 * @param mixed  $default_value Returned when this level has no value.
	 * @return mixed
	 */
	public function get_own( int $product_id, string $key, $default_value = '' ) {
		$value = $this->read_level( $product_id, $key );

		return null === $value ? $default_value : $value;
	}

	/**
	 * Reads a setting and decodes it as an array.
	 *
	 * @param int    $product_id Product or variation id.
	 * @param string $key        Meta key.
	 * @return array<mixed>
	 */
	public function get_array( int $product_id, string $key ): array {
		$value = $this->get( $product_id, $key, array() );

		if ( is_array( $value ) ) {
			return $value;
		}

		$decoded = json_decode( (string) $value, true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Reads a setting as a boolean.
	 *
	 * @param int    $product_id Product or variation id.
	 * @param string $key        Meta key.
	 * @return bool
	 */
	public function get_bool( int $product_id, string $key ): bool {
		return in_array( $this->get( $product_id, $key ), array( true, '1', 1, 'yes', 'on' ), true );
	}

	/**
	 * Returns the template a product personalizes with.
	 *
	 * @param int $product_id Product or variation id.
	 * @return string Empty when the product is not personalizable.
	 */
	public function template_name( int $product_id ): string {
		return trim( (string) $this->get( $product_id, Meta_Keys::TEMPLATE_NAME ) );
	}

	/**
	 * Tells whether a product can be personalized.
	 *
	 * A non-empty template name is the whole definition. No other Printess setting is even
	 * read for a product without one.
	 *
	 * @param int $product_id Product or variation id.
	 * @return bool
	 */
	public function is_personalizable( int $product_id ): bool {
		return '' !== $this->template_name( $product_id );
	}

	/**
	 * Returns the id of the product a setting should be written to.
	 *
	 * @param WC_Product $product Product.
	 * @return int
	 */
	public function write_target( WC_Product $product ): int {
		return $product->get_id();
	}

	/**
	 * Clears the memo, for long-running processes that change settings as they go.
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->cache = array();
	}

	/**
	 * Returns the product ids to try, nearest first.
	 *
	 * @param int $product_id Product or variation id.
	 * @return int[]
	 */
	private function id_chain( int $product_id ): array {
		$chain   = array( $product_id );
		$product = wc_get_product( $product_id );

		if ( $product instanceof WC_Product ) {
			$parent_id = $product->get_parent_id();

			if ( $parent_id > 0 && $parent_id !== $product_id ) {
				$chain[] = $parent_id;
			}
		}

		return $chain;
	}

	/**
	 * Reads one level of the chain, including the version 1 keys it falls back to.
	 *
	 * @param int    $product_id Product id.
	 * @param string $key        Meta key.
	 * @return mixed Null when this level has no value at all; '' for {@see self::NO_VALUE}.
	 */
	private function read_level( int $product_id, string $key ) {
		$value = get_post_meta( $product_id, $key, true );

		if ( self::NO_VALUE === $value ) {
			return '';
		}

		if ( $this->has_value( $value ) ) {
			return $value;
		}

		return $this->legacy->read( $product_id, $key );
	}

	/**
	 * Tells whether a stored value counts as present.
	 *
	 * `get_post_meta()` returns an empty string both for "stored as empty" and for "never
	 * stored", and WordPress gives no way to tell them apart without a second query. Both
	 * are treated as absent, which is what makes the parent fallback work; the cost is that
	 * a variation cannot blank out a parent value, and the settings that need that have an
	 * explicit enable switch instead.
	 *
	 * @param mixed $value Stored value.
	 * @return bool
	 */
	private function has_value( $value ): bool {
		if ( null === $value || '' === $value ) {
			return false;
		}

		return ! ( is_array( $value ) && array() === $value );
	}
}
