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
 * The rows a personalized line shows under its name: page count and surcharges.
 */

namespace Printess\EditorV2\Pricing;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the detail rows of a personalized cart or order line, in one place for both.
 *
 * - **Pages**, only where the merchant switched it on for the product ("Show the page count in
 *   the cart"). For most products a page count means nothing to the shopper.
 * - **Additional pages** and **one row per price rule**, whenever the line carries a surcharge
 *   breakdown (step 08). Amounts are per unit, as the line's unit price is, and in the shop's
 *   display prices as stored in the breakdown.
 *
 * Values are plain text: the Store API's item data, the classic templates and the order
 * screens each escape and lay them out themselves.
 */
final class Line_Details {

	/**
	 * The rows, as `{key, value}`.
	 *
	 * @param int                       $page_count  The design's page count.
	 * @param bool                      $show_pages  Whether the product shows its page count.
	 * @param array<string, mixed>|null $breakdown   Surcharge breakdown, if any.
	 * @param array<string, mixed>      $price_args  Arguments for `wc_price()`, e.g. an order's currency.
	 * @param int                       $prints      Circulation: the design's prints per item (W139), 0 for none.
	 * @return array<int, array{key: string, value: string}>
	 */
	public static function rows( int $page_count, bool $show_pages, ?array $breakdown, array $price_args = array(), int $prints = 0 ): array {
		$rows = array();

		if ( $prints > 0 ) {
			$rows[] = array(
				'key'   => __( 'Prints', 'printess-editor' ),
				/* translators: %d: how many prints one item of the line holds. */
				'value' => sprintf( __( '%d per item', 'printess-editor' ), $prints ),
			);
		}

		if ( $show_pages && $page_count > 0 ) {
			$rows[] = array(
				'key'   => __( 'Pages', 'printess-editor' ),
				'value' => (string) $page_count,
			);
		}

		if ( null === $breakdown ) {
			return $rows;
		}

		$billable = (int) ( $breakdown['billablePageCount'] ?? 0 );
		$pages    = self::amount( $breakdown, 'displayPageSurcharge', 'pageSurcharge' );

		if ( $billable > 0 && 0.0 !== $pages ) {
			$rows[] = array(
				/* translators: %d: number of pages charged beyond those included. */
				'key'   => sprintf( _n( '%d additional page', '%d additional pages', $billable, 'printess-editor' ), $billable ),
				'value' => self::money( $pages, $price_args ),
			);
		}

		foreach ( (array) ( $breakdown['ruleSurcharges'] ?? array() ) as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}

			$amount = self::amount( $rule, 'displayPrice', 'price' );

			if ( 0.0 === $amount ) {
				continue;
			}

			$rows[] = array(
				'key'   => (string) ( $rule['label'] ?? '' ),
				'value' => self::money( $amount, $price_args ),
			);
		}

		return $rows;
	}

	/**
	 * Reads the display amount, falling back to the configured one for older breakdowns.
	 *
	 * @param array<string, mixed> $data     Breakdown or rule.
	 * @param string               $display  Key of the display amount.
	 * @param string               $fallback Key of the configured amount.
	 * @return float
	 */
	private static function amount( array $data, string $display, string $fallback ): float {
		$value = $data[ $display ] ?? $data[ $fallback ] ?? 0;

		return is_numeric( $value ) ? (float) $value : 0.0;
	}

	/**
	 * A signed amount in the shop's format, as plain text: "+¥200", "−¥50".
	 *
	 * @param float                $amount     Amount.
	 * @param array<string, mixed> $price_args Arguments for `wc_price()`.
	 * @return string
	 */
	private static function money( float $amount, array $price_args ): string {
		$text = html_entity_decode( wp_strip_all_tags( wc_price( abs( $amount ), $price_args ) ), ENT_QUOTES, 'UTF-8' );

		return ( $amount < 0 ? '−' : '+' ) . $text;
	}
}
