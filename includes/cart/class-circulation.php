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
 * Circulation: a data table whose rows say how often each is printed (W139).
 */

namespace Printess\EditorV2\Cart;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Api\Client;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Settings;
use Printess\EditorV2\Support\Logger;

/**
 * Counts a design's prints from a table form field's `circulation` column.
 *
 * A table form field used as the template's data source can have a column named `circulation`.
 * Printess's renderer then repeats each row that many times in the output PDF, so one PDF holds
 * every print. The merchant names the table form field on the product (free text, with the
 * template's table form fields offered as choices); the column is always `circulation`, the only
 * one the renderer repeats rows for. The line then carries the number of prints
 * (`printess-circulation`):
 * - its price is the product's price, surcharges included, times the prints (Cart_Pricing);
 * - its quantity stays the shopper's: two of them are two sets, and production gets `copies` = 2
 *   of the one PDF that already holds every print;
 * - the cart, checkout, order and emails show "Prints: 16 per item".
 *
 * The count is read on the server, from the save token's form fields
 * (`/template/formFields` with the service token), so what is charged is what the design holds.
 * The browser's own count is used only when Printess cannot be asked, and that is logged.
 *
 * A row is counted as the renderer prints it: a number is printed that many times (0 or less:
 * not at all), anything else (empty, text, no such column) once.
 */
final class Circulation {

	/** The column the editor and the renderer know: the only one that repeats a row. */
	public const COLUMN = 'circulation';

	/** Upper bound for a line's prints. */
	public const MAX = 99999;

	/** How long a save token's count is kept: a save token never changes. */
	private const CACHE_SECONDS = DAY_IN_SECONDS;

	/**
	 * Product settings.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Printess API client.
	 *
	 * @var Client|null
	 */
	private ?Client $client;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Constructor.
	 *
	 * @param Product_Settings $products Product settings.
	 * @param Client|null      $client   Printess API client; null counts with the browser's number only.
	 * @param Logger           $logger   Logger.
	 */
	public function __construct( Product_Settings $products, ?Client $client, Logger $logger ) {
		$this->products = $products;
		$this->client   = $client;
		$this->logger   = $logger;
	}

	/**
	 * The product's table form field, or null when it has no circulation.
	 *
	 * @param int $product_id Product (parent) id.
	 * @return array{field: string}|null
	 */
	public function setting( int $product_id ): ?array {
		$field = trim( (string) $this->products->get_own( $product_id, Meta_Keys::CIRCULATION_FIELD ) );

		if ( '' === $field ) {
			return null;
		}

		return array( 'field' => $field );
	}

	/**
	 * A design's prints, for a product with circulation; 0 for any other.
	 *
	 * @param int    $product_id    Product (parent) id.
	 * @param string $save_token    The design.
	 * @param mixed  $browser_count What the editor page counted, used only when Printess cannot be asked.
	 * @return int
	 */
	public function count_for( int $product_id, string $save_token, $browser_count ): int {
		$setting = $this->setting( $product_id );

		if ( null === $setting ) {
			return 0;
		}

		$count = $this->server_count( $save_token, $setting['field'] );

		if ( null !== $count ) {
			return $count;
		}

		$fallback = min( self::MAX, absint( is_numeric( $browser_count ) ? $browser_count : 0 ) );

		$this->logger->error(
			'The prints of a design could not be read from Printess; the editor page\'s count is used.',
			array(
				'product' => $product_id,
				'count'   => $fallback,
			)
		);

		return $fallback;
	}

	/**
	 * The prints of a saved design, read from its form fields; null when Printess cannot say.
	 *
	 * A design whose table is missing or empty has no prints to count: 0, a normal line.
	 *
	 * @param string $save_token Save token.
	 * @param string $field      Table form field name (or its label).
	 * @return int|null
	 */
	public function server_count( string $save_token, string $field ): ?int {
		if ( null === $this->client || '' === $save_token ) {
			return null;
		}

		$key    = 'printess_v2_circ_' . md5( $save_token . "\n" . $field );
		$cached = get_transient( $key );

		if ( is_numeric( $cached ) ) {
			return (int) $cached;
		}

		$response = $this->client->post( '/template/formFields', array( 'templateName' => $save_token ) );

		if ( ! $response->ok() ) {
			$this->logger->error(
				'The form fields of a design could not be read.',
				array(
					'status' => $response->status(),
					'error'  => $response->error(),
				)
			);

			return null;
		}

		$count = self::count_rows( self::table_value( $response->to_array(), $field ) );

		set_transient( $key, $count, self::CACHE_SECONDS );

		return $count;
	}

	/**
	 * Finds a form field's value in a `/template/formFields` answer: by name, then by label,
	 * as the editor finds a field; the template's own fields before its documents'.
	 *
	 * @param array<string, mixed> $payload Answer.
	 * @param string               $field   Name or label.
	 * @return mixed The value, null when there is no such field.
	 */
	public static function table_value( array $payload, string $field ) {
		$fields = array_values( array_filter( (array) ( $payload['formFields'] ?? array() ), 'is_array' ) );

		foreach ( (array) ( $payload['documentFormFields'] ?? array() ) as $document ) {
			if ( is_array( $document ) ) {
				$fields = array_merge( $fields, array_values( array_filter( (array) ( $document['formFields'] ?? array() ), 'is_array' ) ) );
			}
		}

		foreach ( array( 'name', 'display' ) as $by ) {
			foreach ( $fields as $candidate ) {
				$found = (string) ( $candidate[ $by ] ?? '' );

				if ( '' !== $found && $found === $field ) {
					return $candidate['value'] ?? null;
				}
			}
		}

		return null;
	}

	/**
	 * Counts the prints of a table: its rows, each as often as its column says.
	 *
	 * @param mixed  $rows   The table's rows, as an array or as the JSON the editor stores.
	 * @param string $column The column with the counts; `circulation` but in tests.
	 * @return int 0 for no table or no rows.
	 */
	public static function count_rows( $rows, string $column = self::COLUMN ): int {
		if ( is_string( $rows ) ) {
			$rows = '' === trim( $rows ) ? array() : json_decode( $rows, true );
		}

		if ( ! is_array( $rows ) ) {
			return 0;
		}

		$total = 0;

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$total += self::row_prints( $row[ $column ] ?? null );

			if ( $total >= self::MAX ) {
				return self::MAX;
			}
		}

		return $total;
	}

	/**
	 * How often one row is printed.
	 *
	 * @param mixed $value The row's circulation value.
	 * @return int
	 */
	private static function row_prints( $value ): int {
		if ( is_bool( $value ) || null === $value || ! is_numeric( is_string( $value ) ? trim( $value ) : $value ) ) {
			return 1;
		}

		return max( 0, (int) floor( (float) $value ) );
	}

	/**
	 * A cart line's prints, or 0 when the line has no circulation.
	 *
	 * @param mixed $item Cart line.
	 * @return int
	 */
	public static function of_line( $item ): int {
		return is_array( $item ) ? max( 0, (int) ( $item[ Meta_Keys::CART_CIRCULATION ] ?? 0 ) ) : 0;
	}
}
