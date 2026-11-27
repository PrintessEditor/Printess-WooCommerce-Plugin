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
 * The one price calculator: page and form field surcharges for a design.
 */

namespace Printess\EditorV2\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * Works out what a design adds to its product's price (step 08).
 *
 * **One calculator** answers both the price preview the editor shows and the price the cart
 * charges (pitfall P14). It is pure: no WordPress state, no tax, no currency, no rounding.
 * Those belong to the shop and are applied around it, so the preview and the cart cannot
 * drift apart.
 *
 * The result is a **per-unit** surcharge on top of the product's own price:
 *
 *     { billablePageCount, pageSurcharge, ruleSurcharges: [ { label, price } ], total }
 *
 * - `billablePages = pageCount <= 0 ? 0 : max( 0, pageCount - includedPageCount )`
 * - `pageSurcharge = billablePages × pricePerPage`
 * - every rule whose conditions **all** match adds `price + billablePages × rule.pricePerPage`;
 *   rules stack, and only non-zero ones are listed;
 * - every price per unit whose field holds a whole number above 0 adds `number × price`
 *   (version 1's "Item Usage"), listed like a rule as "Label × number".
 */
final class Price_Calculator {

	/**
	 * Calculates the surcharge breakdown for one unit of a design.
	 *
	 * @param array<string, mixed>  $config           Sanitized price configuration ({@see Price_Config}).
	 * @param int                   $page_count       The design's page count; 0 when unknown.
	 * @param array<string, string> $fields           Price relevant form fields, name => value.
	 * @param string                $language         Language to pick rule labels in.
	 * @param string                $default_language Fallback language for labels.
	 * @return array{billablePageCount: int, pageSurcharge: float, ruleSurcharges: array<int, array{label: string, price: float}>, total: float}
	 */
	public static function calculate( array $config, int $page_count, array $fields, string $language = '', string $default_language = '' ): array {
		$included = max( 0, (int) ( $config['includedPageCount'] ?? 0 ) );
		$billable = $page_count <= 0 ? 0 : max( 0, $page_count - $included );
		$per_page = self::number( $config['pricePerPage'] ?? 0 );

		$breakdown = array(
			'billablePageCount' => $billable,
			'pageSurcharge'     => $billable * $per_page,
			'ruleSurcharges'    => array(),
			'total'             => 0.0,
		);

		$total = $breakdown['pageSurcharge'];

		foreach ( (array) ( $config['formFieldPrices'] ?? array() ) as $rule ) {
			if ( ! is_array( $rule ) || ! self::matches( (array) ( $rule['formFields'] ?? array() ), $fields ) ) {
				continue;
			}

			$price  = self::number( $rule['price'] ?? 0 ) + $billable * self::number( $rule['pricePerPage'] ?? 0 );
			$total += $price;

			if ( 0.0 !== $price ) {
				$breakdown['ruleSurcharges'][] = array(
					'label' => self::label( $rule, $language, $default_language ),
					'price' => $price,
				);
			}
		}

		foreach ( (array) ( $config['pricePerUnit'] ?? array() ) as $unit ) {
			$count = is_array( $unit ) ? self::units( $fields, (string) ( $unit['name'] ?? '' ) ) : 0;

			if ( $count < 1 ) {
				continue;
			}

			$price  = $count * self::number( $unit['price'] ?? 0 );
			$total += $price;

			if ( 0.0 !== $price ) {
				$breakdown['ruleSurcharges'][] = array(
					/* translators: 1: what is counted, e.g. a form field name, 2: how many. */
					'label' => sprintf( __( '%1$s × %2$d', 'printess-editor' ), self::unit_label( $unit, $language, $default_language ), $count ),
					'price' => $price,
				);
			}
		}

		$breakdown['total'] = $total;

		return $breakdown;
	}

	/**
	 * How many units a form field's value says: its leading whole number, 0 when there is none.
	 *
	 * Version 1 read the value with JavaScript's `parseInt()` and counted it only above 0, so
	 * "3 pieces" is 3, "2.9" is 2 and "1e3" is 1 (PHP's own `intval()` would make that 1000).
	 *
	 * @param array<string, string> $fields Form field values.
	 * @param string                $name   Field name.
	 * @return int
	 */
	public static function units( array $fields, string $name ): int {
		if ( '' === $name || ! isset( $fields[ $name ] ) || ! is_scalar( $fields[ $name ] ) ) {
			return 0;
		}

		if ( 1 !== preg_match( '/^\s*([+-]?[0-9]+)/', (string) $fields[ $name ], $match ) ) {
			return 0;
		}

		return max( 0, (int) $match[1] );
	}

	/**
	 * A price per unit's label, in the language wanted; the field name without one.
	 *
	 * @param array<string, mixed> $unit             Price per unit.
	 * @param string               $language         Wanted language.
	 * @param string               $default_language Fallback language.
	 * @return string
	 */
	private static function unit_label( array $unit, string $language, string $default_language ): string {
		$label = self::label( array( 'label' => $unit['label'] ?? '' ), $language, $default_language );

		return '' === $label ? (string) ( $unit['name'] ?? '' ) : $label;
	}

	/**
	 * Whether every condition of a rule matches. A rule without conditions never matches.
	 *
	 * @param array<int, array<string, string>> $conditions Conditions.
	 * @param array<string, string>             $fields     Form field values.
	 * @return bool
	 */
	public static function matches( array $conditions, array $fields ): bool {
		if ( array() === $conditions ) {
			return false;
		}

		foreach ( $conditions as $condition ) {
			if ( ! is_array( $condition ) || ! self::condition_matches( $condition, $fields ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Tests one condition.
	 *
	 * A field the editor did not report fails, whatever the operator: "not Premium" must not
	 * charge for a design that never had a material field. By value, only `equals` and
	 * `notEquals` mean anything; any other operator is read as `equals`. By length, the
	 * character count (multibyte-safe) is compared numerically.
	 *
	 * @param array<string, string> $condition Condition.
	 * @param array<string, string> $fields    Form field values.
	 * @return bool
	 */
	private static function condition_matches( array $condition, array $fields ): bool {
		$name = (string) ( $condition['name'] ?? '' );

		if ( '' === $name || ! array_key_exists( $name, $fields ) || ! is_scalar( $fields[ $name ] ) ) {
			return false;
		}

		$actual   = (string) $fields[ $name ];
		$expected = (string) ( $condition['value'] ?? '' );
		$operator = (string) ( $condition['operator'] ?? 'equals' );

		if ( 'length' !== ( $condition['compareBy'] ?? 'value' ) ) {
			return 'notEquals' === $operator ? $actual !== $expected : $actual === $expected;
		}

		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $actual, 'UTF-8' ) : strlen( $actual );
		$limit  = is_numeric( $expected ) ? (float) $expected : 0.0;

		switch ( $operator ) {
			case 'notEquals':
				return (float) $length !== $limit;
			case 'greaterThan':
				return $length > $limit;
			case 'greaterThanOrEqual':
				return $length >= $limit;
			case 'lessThan':
				return $length < $limit;
			case 'lessThanOrEqual':
				return $length <= $limit;
			default:
				return (float) $length === $limit;
		}
	}

	/**
	 * A rule's label: the language's own, then the default language's, then any. Without one,
	 * a label is made from the conditions, e.g. "Material: Premium" or "Notes length > 10".
	 *
	 * @param array<string, mixed> $rule             Rule.
	 * @param string               $language         Wanted language.
	 * @param string               $default_language Fallback language.
	 * @return string
	 */
	public static function label( array $rule, string $language, string $default_language ): string {
		$label = $rule['label'] ?? '';

		if ( is_string( $label ) && '' !== trim( $label ) ) {
			return $label;
		}

		if ( is_array( $label ) ) {
			foreach ( array( $language, $default_language ) as $candidate ) {
				if ( '' !== $candidate && isset( $label[ $candidate ] ) && '' !== trim( (string) $label[ $candidate ] ) ) {
					return (string) $label[ $candidate ];
				}
			}

			foreach ( $label as $text ) {
				if ( is_scalar( $text ) && '' !== trim( (string) $text ) ) {
					return (string) $text;
				}
			}
		}

		return self::describe( (array) ( $rule['formFields'] ?? array() ) );
	}

	/**
	 * Describes conditions in words, for a rule the merchant gave no label.
	 *
	 * @param array<int, array<string, string>> $conditions Conditions.
	 * @return string
	 */
	private static function describe( array $conditions ): string {
		$symbols = array(
			'equals'             => '=',
			'notEquals'          => '≠',
			'greaterThan'        => '>',
			'greaterThanOrEqual' => '≥',
			'lessThan'           => '<',
			'lessThanOrEqual'    => '≤',
		);

		$parts = array();

		foreach ( $conditions as $condition ) {
			$name     = (string) ( $condition['name'] ?? '' );
			$value    = (string) ( $condition['value'] ?? '' );
			$operator = (string) ( $condition['operator'] ?? 'equals' );

			if ( 'length' === ( $condition['compareBy'] ?? 'value' ) ) {
				/* translators: 1: form field name, 2: comparison sign, 3: number of characters. */
				$parts[] = sprintf( __( '%1$s length %2$s %3$s', 'printess-editor' ), $name, $symbols[ $operator ] ?? '=', $value );
			} elseif ( 'notEquals' === $operator ) {
				$parts[] = $name . ' ≠ ' . $value;
			} else {
				$parts[] = $name . ': ' . $value;
			}
		}

		return implode( ', ', $parts );
	}

	/**
	 * Reads a stored number. Anything that is not already a number counts as 0.
	 *
	 * @param mixed $value Value.
	 * @return float
	 */
	private static function number( $value ): float {
		return ( is_int( $value ) || is_float( $value ) ) && is_finite( (float) $value ) ? (float) $value : 0.0;
	}
}
