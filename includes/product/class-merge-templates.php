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
 * Merge templates and layout snippets: stored rows, and what the editor receives.
 */

namespace Printess\EditorV2\Product;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Support\Sanitizer;

/**
 * The templates and layout snippets merged into a product's template when the editor starts.
 *
 * Stored under {@see Meta_Keys::MERGE_TEMPLATES} as a list of `iMergeTemplate` rows, holding
 * only the keys that are set:
 *
 *     [ { templateName, mergeMode?, documentName?, spreadIndex? } ]
 *
 * `templateName` is a template name, or a layout snippet as `sid~<id>` (`sid~<id>~gid` for a
 * global one). `documentName` names a document of that **incoming** template, not of the
 * product's; empty means its primary document. `mergeMode` is left out for a plain merge.
 *
 * A variation has its own list; an empty one inherits the parent's. Version 1 stored three
 * free-text fields, sometimes holding JSON typed in by hand, and HTML-encoded on variations;
 * {@see normalize()} accepts all of it, so no stored shape needs a migration step.
 *
 * Merge rows are only ever sent when the editor starts **from the template**. Merged onto a
 * save token they would overwrite exactly what the shopper personalized (pitfall P3), so
 * {@see for_editor()} returns nothing for one.
 */
final class Merge_Templates {

	/**
	 * The editor's merge modes (`MergeMode` in its typings). The first is the default and is
	 * never stored.
	 */
	public const MODES = array(
		'merge',
		'layout-snippet-no-repeat',
		'layout-snippet-repeat-all',
		'layout-snippet-repeat-inside',
		'layout-snippet-no-repeat-persist-stickers',
		'layout-snippet-repeat-all-persist-stickers',
		'layout-snippet-repeat-inside-persist-stickers',
	);

	/**
	 * Prefix of a layout snippet reference.
	 */
	public const SNIPPET_PREFIX = 'sid~';

	/**
	 * Most rows a product may carry. A bound, not a feature.
	 */
	private const MAX_ROWS = 20;

	/**
	 * Longest template name or document name kept.
	 */
	private const MAX_LENGTH = 1024;

	/**
	 * How deep a stored value may nest JSON inside JSON before it is given up on.
	 */
	private const MAX_DEPTH = 4;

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
	 * Normalizes merge rows from any source: the product screen, stored meta, version 1.
	 *
	 * Accepted shapes: a list of rows; a single row; a list of strings; a JSON string of any
	 * of these, also HTML-encoded; and a plain string, which is one template name.
	 *
	 * @param mixed $raw Stored or posted value.
	 * @return array<int, array{templateName: string, mergeMode?: string, documentName?: string, spreadIndex?: int}>
	 */
	public function normalize( $raw ): array {
		$rows = array();

		foreach ( $this->entries( $raw, 0 ) as $entry ) {
			if ( count( $rows ) >= self::MAX_ROWS ) {
				break;
			}

			$row = $this->sanitize_row( $entry );

			if ( null !== $row ) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/**
	 * The rows that apply to a product, with variation to parent fallback.
	 *
	 * @param int $product_id Product or variation id.
	 * @return array<int, array<string, string|int>>
	 */
	public function rows( int $product_id ): array {
		return $this->normalize( $this->products->get( $product_id, Meta_Keys::MERGE_TEMPLATES, array() ) );
	}

	/**
	 * The rows stored on one product or variation, without the parent, for its edit screen.
	 *
	 * @param int $product_id Product or variation id.
	 * @return array<int, array<string, string|int>>
	 */
	public function own_rows( int $product_id ): array {
		return $this->normalize( $this->products->get_own( $product_id, Meta_Keys::MERGE_TEMPLATES, array() ) );
	}

	/**
	 * The rows to pass to the editor, or none when it loads a save token (pitfall P3).
	 *
	 * @param int    $product_id    Product or variation id.
	 * @param string $template_name What the editor will load.
	 * @return array<int, array<string, string|int>>
	 */
	public function for_editor( int $product_id, string $template_name ): array {
		if ( Sanitizer::is_save_token( $template_name ) ) {
			return array();
		}

		return $this->rows( $product_id );
	}

	/**
	 * Whether a row's template name is a layout snippet reference.
	 *
	 * @param string $template_name Template name or snippet reference.
	 * @return bool
	 */
	public static function is_snippet( string $template_name ): bool {
		return 0 === strpos( $template_name, self::SNIPPET_PREFIX );
	}

	/**
	 * Flattens a stored value into candidate rows: arrays with a `templateName`.
	 *
	 * @param mixed $raw   Value at this level.
	 * @param int   $depth Nesting so far.
	 * @return array<int, array<string, mixed>>
	 */
	private function entries( $raw, int $depth ): array {
		if ( $depth > self::MAX_DEPTH ) {
			return array();
		}

		if ( is_string( $raw ) ) {
			return $this->entries_from_string( $raw, $depth );
		}

		if ( ! is_array( $raw ) ) {
			return array();
		}

		if ( array_key_exists( 'templateName', $raw ) ) {
			return array( $raw );
		}

		// Any other object is not a row, and its values are not template names.
		if ( array_values( $raw ) !== $raw ) {
			return array();
		}

		$entries = array();

		foreach ( $raw as $item ) {
			$entries = array_merge( $entries, $this->entries( $item, $depth + 1 ) );
		}

		return $entries;
	}

	/**
	 * Reads a string as JSON, then as HTML-encoded JSON, and otherwise as one template name.
	 *
	 * @param string $raw   Stored string.
	 * @param int    $depth Nesting so far.
	 * @return array<int, array<string, mixed>>
	 */
	private function entries_from_string( string $raw, int $depth ): array {
		$raw = trim( $raw );

		if ( '' === $raw ) {
			return array();
		}

		if ( in_array( $raw[0], array( '[', '{', '&' ), true ) ) {
			foreach ( array( $raw, html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) as $candidate ) {
				$decoded = json_decode( $candidate, true );

				if ( is_array( $decoded ) ) {
					return $this->entries( $decoded, $depth + 1 );
				}
			}
		}

		return array( array( 'templateName' => html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}

	/**
	 * Sanitizes one row, keeping only the keys that are set.
	 *
	 * An unknown mode is dropped rather than kept: the editor would ignore it and merge
	 * plainly, which is what dropping it says openly.
	 *
	 * @param array<string, mixed> $entry Candidate row.
	 * @return array{templateName: string, mergeMode?: string, documentName?: string, spreadIndex?: int}|null
	 */
	private function sanitize_row( array $entry ): ?array {
		$name = $this->clip( sanitize_text_field( $this->text( $entry['templateName'] ?? '' ) ) );

		if ( '' === $name ) {
			return null;
		}

		$row  = array( 'templateName' => $name );
		$mode = sanitize_key( $this->text( $entry['mergeMode'] ?? '' ) );

		if ( '' !== $mode && self::MODES[0] !== $mode && in_array( $mode, self::MODES, true ) ) {
			$row['mergeMode'] = $mode;
		}

		$document = $this->clip( sanitize_text_field( $this->text( $entry['documentName'] ?? '' ) ) );

		if ( '' !== $document ) {
			$row['documentName'] = $document;
		}

		$spread = $entry['spreadIndex'] ?? null;

		if ( is_int( $spread ) || ( is_string( $spread ) && ctype_digit( trim( $spread ) ) ) ) {
			$spread = (int) $spread;

			if ( $spread >= 0 ) {
				$row['spreadIndex'] = $spread;
			}
		}

		return $row;
	}

	/**
	 * Reads a scalar as text; anything else is empty.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private function text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Bounds a string to the longest value kept.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function clip( string $value ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::MAX_LENGTH ) : substr( $value, 0, self::MAX_LENGTH );
	}
}
