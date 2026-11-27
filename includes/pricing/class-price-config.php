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
 * The per-product price configuration: what is stored, and how it is read.
 */

namespace Printess\EditorV2\Pricing;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Settings;

/**
 * Reads and sanitizes the price configuration of a product (step 08).
 *
 * Stored under {@see Meta_Keys::PRICE_CONFIG}, always in this canonical shape:
 *
 *     {
 *       includedPageCount: int,       // pages included in the product's own price
 *       pricePerPage: float,          // per page beyond those
 *       formFieldPrices: [
 *         {
 *           formFields: [ { name, value, compareBy?: "length", operator?: "notEquals"|… } ],  // all must match
 *           label?: string | { "<language>": string },
 *           price: float,             // flat surcharge per unit
 *           pricePerPage: float       // extra per billable page
 *         }
 *       ],
 *       pricePerUnit: [
 *         { name, price: float, label?: string | { "<language>": string } }  // per unit of a number field
 *       ]
 *     }
 *
 * `compareBy` is left out for `value`, `operator` for `equals`, like every default this plugin
 * stores. The guide also allows a rule's `formFields` to be a single condition rather than a
 * list; {@see sanitize()} accepts that and always stores a list.
 *
 * `pricePerUnit` is version 1's "Item Usage" (`printess_item_usage`): a form field whose value
 * is a number of items adds that number times its price, so 3 stickers at 0.50 add 1.50 per
 * product (Price_Calculator). Version 1's setting is read as a fallback (Legacy_Product_Meta).
 *
 * A variation has no price configuration of its own on the product screen; it uses the
 * parent's through the usual fallback.
 */
final class Price_Config {

	/**
	 * How a condition compares.
	 */
	public const COMPARE_BY = array( 'value', 'length' );

	/**
	 * Operators, in the order the edit screen offers them. The first is the default.
	 */
	public const OPERATORS = array( 'equals', 'notEquals', 'greaterThan', 'greaterThanOrEqual', 'lessThan', 'lessThanOrEqual' );

	/**
	 * Most rules a product may carry. A bound, not a feature.
	 */
	private const MAX_RULES = 50;

	/**
	 * Most conditions in one rule.
	 */
	private const MAX_CONDITIONS = 10;

	/**
	 * Longest name, value or label kept.
	 */
	private const MAX_LENGTH = 1024;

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
	 * The configuration that applies to a product or variation, with variation to parent fallback.
	 *
	 * @param int $product_id Product or variation id.
	 * @return array<string, mixed>
	 */
	public function for_product( int $product_id ): array {
		return self::sanitize( $this->products->get_array( $product_id, Meta_Keys::PRICE_CONFIG ) );
	}

	/**
	 * The configuration stored on one product, for its edit screen.
	 *
	 * @param int $product_id Product id.
	 * @return array<string, mixed>
	 */
	public function own( int $product_id ): array {
		$raw = $this->products->get_own( $product_id, Meta_Keys::PRICE_CONFIG, array() );

		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}

		return self::sanitize( $raw );
	}

	/**
	 * Whether a configuration can change a price at all.
	 *
	 * @param array<string, mixed> $config Sanitized configuration.
	 * @return bool
	 */
	public static function is_active( array $config ): bool {
		return 0.0 !== (float) ( $config['pricePerPage'] ?? 0 )
			|| array() !== ( $config['formFieldPrices'] ?? array() )
			|| array() !== ( $config['pricePerUnit'] ?? array() );
	}

	/**
	 * Normalizes a configuration from any source: the product screen, stored meta, an import.
	 *
	 * Numbers arrive as strings from a form post and are read with the shop's decimal
	 * separator in mind; a rule without a usable condition is dropped, because it would either
	 * never match or, worse, match everything.
	 *
	 * @param mixed $raw Decoded configuration.
	 * @return array{includedPageCount: int, pricePerPage: float, formFieldPrices: array<int, array<string, mixed>>, pricePerUnit: array<int, array<string, mixed>>}
	 */
	public static function sanitize( $raw ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$config = array(
			'includedPageCount' => max( 0, (int) self::number( $raw['includedPageCount'] ?? 0 ) ),
			'pricePerPage'      => max( 0.0, self::number( $raw['pricePerPage'] ?? 0 ) ),
			'formFieldPrices'   => array(),
			'pricePerUnit'      => array(),
		);

		$rules = is_array( $raw['formFieldPrices'] ?? null ) ? array_values( $raw['formFieldPrices'] ) : array();

		foreach ( $rules as $rule ) {
			if ( count( $config['formFieldPrices'] ) >= self::MAX_RULES ) {
				break;
			}

			$clean = is_array( $rule ) ? self::sanitize_rule( $rule ) : null;

			if ( null !== $clean ) {
				$config['formFieldPrices'][] = $clean;
			}
		}

		$units = is_array( $raw['pricePerUnit'] ?? null ) ? array_values( $raw['pricePerUnit'] ) : array();

		foreach ( $units as $unit ) {
			if ( count( $config['pricePerUnit'] ) >= self::MAX_RULES ) {
				break;
			}

			$clean = is_array( $unit ) ? self::sanitize_unit( $unit ) : null;

			if ( null !== $clean ) {
				$config['pricePerUnit'][] = $clean;
			}
		}

		return $config;
	}

	/**
	 * Sanitizes one price per unit.
	 *
	 * @param array<string, mixed> $unit Raw entry.
	 * @return array<string, mixed>|null Null without a field name.
	 */
	private static function sanitize_unit( array $unit ): ?array {
		$name = self::clip( sanitize_text_field( self::text( $unit['name'] ?? '' ) ) );

		if ( '' === $name ) {
			return null;
		}

		$clean = array( 'name' => $name );
		$label = self::sanitize_label( $unit['label'] ?? '' );

		if ( null !== $label ) {
			$clean['label'] = $label;
		}

		// Negative as in version 1, where nothing stopped a discount per item.
		$clean['price'] = self::number( $unit['price'] ?? 0 );

		return $clean;
	}

	/**
	 * Sanitizes one rule.
	 *
	 * @param array<string, mixed> $rule Raw rule.
	 * @return array<string, mixed>|null Null when no condition is usable.
	 */
	private static function sanitize_rule( array $rule ): ?array {
		$raw_conditions = $rule['formFields'] ?? array();

		// One condition rather than a list.
		if ( is_array( $raw_conditions ) && array_key_exists( 'name', $raw_conditions ) ) {
			$raw_conditions = array( $raw_conditions );
		}

		$conditions = array();

		foreach ( is_array( $raw_conditions ) ? array_values( $raw_conditions ) : array() as $condition ) {
			if ( count( $conditions ) >= self::MAX_CONDITIONS ) {
				break;
			}

			$clean = is_array( $condition ) ? self::sanitize_condition( $condition ) : null;

			if ( null !== $clean ) {
				$conditions[] = $clean;
			}
		}

		if ( array() === $conditions ) {
			return null;
		}

		$clean = array( 'formFields' => $conditions );
		$label = self::sanitize_label( $rule['label'] ?? '' );

		if ( null !== $label ) {
			$clean['label'] = $label;
		}

		$clean['price']        = self::number( $rule['price'] ?? 0 );
		$clean['pricePerPage'] = self::number( $rule['pricePerPage'] ?? 0 );

		return $clean;
	}

	/**
	 * Sanitizes one condition, keeping only non-default keys.
	 *
	 * @param array<string, mixed> $condition Raw condition.
	 * @return array<string, string>|null Null without a field name.
	 */
	private static function sanitize_condition( array $condition ): ?array {
		$name = self::clip( sanitize_text_field( self::text( $condition['name'] ?? '' ) ) );

		if ( '' === $name ) {
			return null;
		}

		$clean = array(
			'name'  => $name,
			'value' => self::clip( sanitize_text_field( self::text( $condition['value'] ?? '' ) ) ),
		);

		$compare = self::text( $condition['compareBy'] ?? '' );

		if ( 'length' === $compare ) {
			$clean['compareBy'] = 'length';
		}

		$operator = self::text( $condition['operator'] ?? '' );

		if ( in_array( $operator, self::OPERATORS, true ) && self::OPERATORS[0] !== $operator ) {
			$clean['operator'] = $operator;
		}

		return $clean;
	}

	/**
	 * A label: one text, or one per language. Empty texts are dropped; nothing left is null.
	 *
	 * @param mixed $raw Raw label.
	 * @return string|array<string, string>|null
	 */
	private static function sanitize_label( $raw ) {
		if ( is_array( $raw ) ) {
			$labels = array();

			foreach ( $raw as $language => $text ) {
				$language = sanitize_key( (string) $language );
				$text     = self::clip( sanitize_text_field( self::text( $text ) ) );

				if ( '' !== $language && '' !== $text ) {
					$labels[ $language ] = $text;
				}
			}

			return array() === $labels ? null : $labels;
		}

		$text = self::clip( sanitize_text_field( self::text( $raw ) ) );

		return '' === $text ? null : $text;
	}

	/**
	 * Reads a number from a stored or posted value; anything else is 0.
	 *
	 * A posted string may use the shop's decimal separator ("2,50"), which
	 * `wc_format_decimal()` understands.
	 *
	 * @param mixed $value Value.
	 * @return float
	 */
	private static function number( $value ): float {
		if ( is_int( $value ) || is_float( $value ) ) {
			return is_finite( (float) $value ) ? (float) $value : 0.0;
		}

		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return 0.0;
		}

		$decimal = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( trim( $value ) ) : trim( $value );

		return is_numeric( $decimal ) ? (float) $decimal : 0.0;
	}

	/**
	 * Reads a scalar as text; anything else is empty.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Bounds a string.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function clip( string $value ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::MAX_LENGTH ) : substr( $value, 0, self::MAX_LENGTH );
	}
}
