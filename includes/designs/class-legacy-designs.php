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
 * Version 1's saved designs, shown in version 2's list until they expire.
 */

namespace Printess\EditorV2\Designs;

defined( 'ABSPATH' ) || exit;

/**
 * Reads version 1's own table, `{prefix}printess_saved_designs`, for the "Saved designs" page.
 *
 * Version 2 keeps saved designs at Printess, where an entry lives 30 days and its lifetime cannot
 * be chosen (P88). Version 1 kept them here until each row's `valid_until`, often a year. Moving
 * them to Printess would cut that short, so they stay where they are and are listed next to
 * version 2's until they expire. Opening one starts the editor with it; saving it there creates a
 * version 2 design, and the row stays until its own expiry.
 *
 * Their sort key is `v1-<row id>`, so the page, its script and its routes treat them like any
 * other entry; only the storage behind them differs. Rename and delete change the row, as they did
 * in version 1. Every access is the current customer's own rows only.
 */
final class Legacy_Designs {

	/**
	 * Prefix of a version 1 design's sort key.
	 */
	public const PREFIX = 'v1-';

	/**
	 * Whether a sort key names a version 1 design.
	 *
	 * @param string $sort_key Sort key.
	 * @return bool
	 */
	public static function is_key( string $sort_key ): bool {
		return 1 === preg_match( '/^' . self::PREFIX . '[1-9][0-9]*$/', $sort_key );
	}

	/**
	 * The sort key of a row.
	 *
	 * @param int $id Row id.
	 * @return string
	 */
	public static function key( int $id ): string {
		return self::PREFIX . $id;
	}

	/**
	 * A customer's version 1 designs that have not expired, newest first.
	 *
	 * @param int $customer_id WordPress user id.
	 * @return array<int, array<string, mixed>> Rows, `id` and `product_id` as ints.
	 */
	public function for_customer( int $customer_id ): array {
		global $wpdb;

		$table = self::table();

		if ( $customer_id < 1 || null === $table ) {
			return array();
		}

		$safe = esc_sql( $table );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Version 1's custom table, its name from $wpdb->prefix; see PITFALLS W125.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$safe} WHERE customer_id = %d AND valid_until > %s ORDER BY last_updated_at DESC, id DESC", $customer_id, current_time( 'mysql', true ) ), ARRAY_A );

		return array_map( array( self::class, 'typed' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * One of the customer's own version 1 designs, if it has not expired.
	 *
	 * @param int    $customer_id WordPress user id.
	 * @param string $sort_key    `v1-<row id>`.
	 * @return array<string, mixed>|null
	 */
	public function owned( int $customer_id, string $sort_key ): ?array {
		global $wpdb;

		$table = self::table();

		if ( $customer_id < 1 || null === $table || ! self::is_key( $sort_key ) ) {
			return null;
		}

		$safe = esc_sql( $table );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Version 1's custom table; see PITFALLS W125.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$safe} WHERE id = %d AND customer_id = %d AND valid_until > %s", (int) substr( $sort_key, strlen( self::PREFIX ) ), $customer_id, current_time( 'mysql', true ) ), ARRAY_A );

		return is_array( $row ) ? self::typed( $row ) : null;
	}

	/**
	 * Renames a row, as version 1 did.
	 *
	 * @param int    $id   Row id, already checked to be the customer's.
	 * @param string $name New name.
	 * @return void
	 */
	public function rename( int $id, string $name ): void {
		global $wpdb;

		$table = self::table();

		if ( null !== $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Version 1's custom table; see PITFALLS W125.
			$wpdb->update(
				$table,
				array(
					'display_name'    => $name,
					'last_updated_at' => current_time( 'mysql', true ),
				),
				array( 'id' => $id )
			);
		}
	}

	/**
	 * Deletes a row, as version 1 did.
	 *
	 * @param int $id Row id, already checked to be the customer's.
	 * @return void
	 */
	public function delete( int $id ): void {
		global $wpdb;

		$table = self::table();

		if ( null !== $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Version 1's custom table; see PITFALLS W125.
			$wpdb->delete( $table, array( 'id' => $id ) );
		}
	}

	/**
	 * The `attribute_*` choices a row was saved with, which pick the variation.
	 *
	 * Version 1 stored every form value it knew in `product_options`; only the product form's own
	 * fields are taken.
	 *
	 * @param array<string, mixed> $row A row from this class.
	 * @return array<string, string>
	 */
	public static function options( array $row ): array {
		$all = json_decode( (string) ( $row['product_options'] ?? '' ), true );
		$out = array();

		foreach ( is_array( $all ) ? $all : array() as $name => $value ) {
			if ( is_string( $name ) && 0 === strpos( $name, 'attribute_' ) && is_scalar( $value ) ) {
				$out[ $name ] = (string) $value;
			}
		}

		return $out;
	}

	/**
	 * The table's name, or null when version 1 never created it.
	 *
	 * @return string|null
	 */
	private static function table(): ?string {
		static $table = false;

		if ( false === $table ) {
			global $wpdb;

			$name = esc_sql( $wpdb->prefix . 'printess_saved_designs' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks that version 1's custom table exists; see PITFALLS W125.
			$table = $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) ? $name : null;
		}

		return $table;
	}

	/**
	 * Casts a row's ids.
	 *
	 * @param array<string, mixed> $row Raw row.
	 * @return array<string, mixed>
	 */
	private static function typed( array $row ): array {
		$row['id']         = (int) $row['id'];
		$row['product_id'] = (int) $row['product_id'];

		return $row;
	}
}
