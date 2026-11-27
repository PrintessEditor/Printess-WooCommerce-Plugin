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
 * Photobook settings of a product: Magic Photobook, inside page count, theme, page count option.
 */

namespace Printess\EditorV2\Product;

defined( 'ABSPATH' ) || exit;

use WC_Product;

/**
 * Reads, sanitizes and resolves the book settings of a product (step 07).
 *
 * Four settings, each read with variation to parent fallback:
 *
 * - **Magic Photobook** ({@see Meta_Keys::BOOK_SETTINGS}, applied only while
 *   {@see Meta_Keys::BOOK_SETTINGS_ENABLED}): a sparse `iExternalBookSettings` object. Only the
 *   keys the merchant set are stored, with their editor types.
 * - **Inside page count** ({@see Meta_Keys::BOOK_INSIDE_PAGE_COUNT}, applied only while
 *   {@see Meta_Keys::BOOK_INSIDE_PAGE_COUNT_ENABLED}): a fixed number of inside pages, at least 4.
 *   It excludes both the Magic Photobook settings and a page count option; the edit screen
 *   refuses either pair, and {@see inside_pages()} steps aside whenever the book settings set
 *   `initialFreestylePhotobookPages` or a page count option is set.
 * - **Photobook theme** ({@see Meta_Keys::PHOTOBOOK_THEME}), passed as the form field
 *   `PHOTOBOOK_THEME`.
 * - **Page count option** ({@see Meta_Keys::PAGE_COUNT_OPTION}), carried over from version 1: the
 *   name of a variation attribute whose values are page counts ("24", "36 pages"). The chosen
 *   value opens the book with that many inside pages, and a page count changed in the editor
 *   switches the attribute. It works when the shopper designs the book themselves; when the Magic
 *   Photobook assistant distributes the photos it decides the page count on its own.
 *
 * The switches exist so a merchant can stop applying a value without losing it.
 */
final class Book_Settings {

	/**
	 * The form field a photobook theme is passed as.
	 */
	public const THEME_FIELD = 'PHOTOBOOK_THEME';

	/**
	 * Lengths: a value with a unit ("2cm"), an equation ("=spine.pages * 0.3mm") or pixels.
	 */
	public const TEXT_KEYS = array( 'spine', 'hinge', 'edgeX', 'edgeY', 'bleedX', 'bleedY', 'bookImposition', 'coverImposition' );

	/**
	 * Whole numbers.
	 */
	public const INT_KEYS = array( 'minPages', 'maxPages', 'initialFreestylePhotobookPages', 'debossedCoverImageCount', 'addSpreads' );

	/**
	 * Switches.
	 */
	public const BOOL_KEYS = array( 'layflat', 'lockCoverInside', 'useDebossedCover' );

	/**
	 * The cover types the editor previews.
	 */
	public const COVER_TYPES = array( 'hard', 'soft' );

	/**
	 * Lengths the editor also takes as a plain number of pixels.
	 */
	private const PIXEL_KEYS = array( 'hinge', 'edgeX', 'edgeY', 'bleedX', 'bleedY' );

	/**
	 * Fewest inside pages a book can have.
	 */
	public const MIN_INSIDE_PAGES = 4;

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Builds the reader.
	 *
	 * @param Product_Settings $products Product settings resolver.
	 */
	public function __construct( Product_Settings $products ) {
		$this->products = $products;
	}

	/**
	 * Normalizes Magic Photobook settings, keeping only what is set, each with its editor type.
	 *
	 * @param mixed $raw Posted or stored settings.
	 * @return array<string, string|int|bool>
	 */
	public static function sanitize( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}

		$raw   = is_array( $raw ) ? $raw : array();
		$clean = array();

		foreach ( self::TEXT_KEYS as $key ) {
			$value = is_scalar( $raw[ $key ] ?? null ) ? trim( sanitize_text_field( (string) $raw[ $key ] ) ) : '';

			if ( '' === $value ) {
				continue;
			}

			// A bare number is a length in pixels, which the editor wants as a number.
			$clean[ $key ] = in_array( $key, self::PIXEL_KEYS, true ) && is_numeric( $value ) ? $value + 0 : $value;
		}

		foreach ( self::INT_KEYS as $key ) {
			$value = $raw[ $key ] ?? null;

			if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( trim( $value ) ) ) ) {
				continue;
			}

			$value = (int) $value;

			if ( 'debossedCoverImageCount' === $key ) {
				$value = min( 4, $value );
			} elseif ( 'addSpreads' === $key && ! in_array( $value, array( 1, 2 ), true ) ) {
				continue;
			} elseif ( 'debossedCoverImageCount' !== $key && $value <= 0 ) {
				continue;
			}

			$clean[ $key ] = $value;
		}

		foreach ( self::BOOL_KEYS as $key ) {
			if ( array_key_exists( $key, $raw ) && '' !== $raw[ $key ] && null !== $raw[ $key ] ) {
				$clean[ $key ] = in_array( $raw[ $key ], array( true, 1, '1', 'yes', 'on', 'true' ), true );
			}
		}

		$cover = is_scalar( $raw['previewCoverType'] ?? null ) ? (string) $raw['previewCoverType'] : '';

		if ( in_array( $cover, self::COVER_TYPES, true ) ) {
			$clean['previewCoverType'] = $cover;
		}

		return $clean;
	}

	/**
	 * Normalizes an inside page count; anything below the minimum is no value.
	 *
	 * @param mixed $raw Posted or stored count.
	 * @return int 0 for none.
	 */
	public static function sanitize_pages( $raw ): int {
		$pages = is_numeric( $raw ) ? (int) $raw : 0;

		return $pages >= self::MIN_INSIDE_PAGES ? $pages : 0;
	}

	/**
	 * The Magic Photobook settings to apply, or none when switched off or empty.
	 *
	 * @param int $product_id Product or variation id.
	 * @return array<string, string|int|bool>
	 */
	public function book_settings( int $product_id ): array {
		if ( ! $this->products->get_bool( $product_id, Meta_Keys::BOOK_SETTINGS_ENABLED ) ) {
			return array();
		}

		return self::sanitize( $this->products->get( $product_id, Meta_Keys::BOOK_SETTINGS, array() ) );
	}

	/**
	 * The fixed inside page count to apply, or 0.
	 *
	 * Steps aside for book settings that decide the starting pages themselves, as a second line
	 * of defence behind the edit screen's refusal to switch both on.
	 *
	 * @param int $product_id Product or variation id.
	 * @return int
	 */
	public function inside_pages( int $product_id ): int {
		if ( ! $this->products->get_bool( $product_id, Meta_Keys::BOOK_INSIDE_PAGE_COUNT_ENABLED ) ) {
			return 0;
		}

		// A product option for the page count excludes a fixed count (also refused on save).
		if ( '' !== $this->page_count_option( $product_id ) ) {
			return 0;
		}

		if ( array_key_exists( 'initialFreestylePhotobookPages', $this->book_settings( $product_id ) ) ) {
			return 0;
		}

		return self::sanitize_pages( $this->products->get( $product_id, Meta_Keys::BOOK_INSIDE_PAGE_COUNT ) );
	}

	/**
	 * The photobook theme, or an empty string.
	 *
	 * @param int $product_id Product or variation id.
	 * @return string
	 */
	public function theme( int $product_id ): string {
		return trim( (string) $this->products->get( $product_id, Meta_Keys::PHOTOBOOK_THEME ) );
	}

	/**
	 * The name of the attribute holding the page count, or an empty string.
	 *
	 * @param int $product_id Product or variation id.
	 * @return string
	 */
	public function page_count_option( int $product_id ): string {
		return trim( (string) $this->products->get( $product_id, Meta_Keys::PAGE_COUNT_OPTION ) );
	}

	/**
	 * Everything the product page needs, with nothing set left out.
	 *
	 * `pageCountGroup` is the attribute's input name (`attribute_pages`), resolved here through
	 * the option map so the browser does not have to match names.
	 *
	 * @param WC_Product                        $product    Product.
	 * @param array<int, array<string, string>> $option_map The product's option map.
	 * @return array<string, mixed>
	 */
	public function storefront( WC_Product $product, array $option_map ): array {
		$id     = $product->get_id();
		$config = array();

		$settings = $this->book_settings( $id );

		if ( array() !== $settings ) {
			$config['settings'] = $settings;
		}

		/*
		 * The switch itself says "this is a Magic Photobook", even with no field filled in. Only
		 * then is a page count also sent as the freestyle starting pages, which a Magic
		 * Photobook needs and a plain book template does not survive (W75).
		 */
		if ( $this->products->get_bool( $id, Meta_Keys::BOOK_SETTINGS_ENABLED ) ) {
			$config['magic'] = true;
		}

		$pages = $this->inside_pages( $id );

		if ( $pages > 0 ) {
			$config['insidePages'] = $pages;
		}

		$theme = $this->theme( $id );

		if ( '' !== $theme ) {
			$config['theme'] = $theme;
		}

		$group = $this->page_count_group( $id, $option_map );

		if ( '' !== $group ) {
			$config['pageCountGroup'] = $group;
		}

		return $config;
	}

	/**
	 * The option map group the page count option names, or an empty string.
	 *
	 * @param int                               $product_id Product id.
	 * @param array<int, array<string, string>> $option_map The product's option map.
	 * @return string
	 */
	public function page_count_group( int $product_id, array $option_map ): string {
		$name = $this->page_count_option( $product_id );

		if ( '' === $name ) {
			return '';
		}

		foreach ( $option_map as $entry ) {
			if ( ( $entry['name'] ?? '' ) === $name || ( $entry['groupId'] ?? '' ) === $name || ( $entry['groupId'] ?? '' ) === 'attribute_' . $name ) {
				return (string) $entry['groupId'];
			}
		}

		return '';
	}
}
