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
 * Normalization rules shared by the settings, the importer and the REST layer.
 */

namespace Printess\EditorV2\Support;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Settings\Defaults;

/**
 * Value normalizers.
 *
 * These live in one place because the same rules have to hold in three contexts:
 * when a merchant saves a setting, when a version 1 value is imported, and when a
 * value is read back on the storefront. Version 1 normalized in each place separately
 * and the results drifted apart.
 */
final class Sanitizer {

	/**
	 * Normalizes a host name into an origin without a trailing slash.
	 *
	 * Trims, drops a trailing slash, upgrades `http://` to `https://` and adds a
	 * scheme when there is none. An empty value stays empty so the caller can fall
	 * back to its default.
	 *
	 * @param string $value Raw domain or URL.
	 * @return string
	 */
	public static function domain( string $value ): string {
		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		$value = rtrim( $value, '/' );

		if ( 0 === stripos( $value, 'http://' ) ) {
			$value = 'https://' . substr( $value, 7 );
		} elseif ( 0 !== stripos( $value, 'https://' ) ) {
			$value = 'https://' . $value;
		}

		return untrailingslashit( esc_url_raw( $value ) );
	}

	/**
	 * Normalizes an editor language to a translation key the editor accepts.
	 *
	 * Anything the editor does not know counts as `auto`, and `auto` means the language
	 * parameter is **omitted** from the editor call rather than sent empty.
	 *
	 * Validation is against the editor's own identifier list rather than against a
	 * two-letter pattern, because several valid identifiers are not two letters: `pt-BR`,
	 * `pt-PT`, `zh-Hans`, `zh-Hant`, `en-GB` and `en-US`. A two-letter test throws every
	 * regional variant away and leaves the merchant wondering why their setting had no
	 * effect.
	 *
	 * @param string $value Raw language value.
	 * @return string A supported identifier, or `auto`.
	 */
	public static function language( string $value ): string {
		return Languages::canonical( $value ) ?? Languages::AUTO;
	}

	/**
	 * Normalizes a basket thumbnail edge length.
	 *
	 * @param mixed $value Raw pixel value.
	 * @return int Zero when unset or invalid, otherwise 1 to the supported maximum.
	 */
	public static function pixels( $value ): int {
		$pixels = is_numeric( $value ) ? (int) $value : 0;

		if ( $pixels <= 0 ) {
			return 0;
		}

		return min( $pixels, Defaults::THUMBNAIL_MAX_PX );
	}

	/**
	 * Normalizes a checkbox-like value coming from any of three generations of storage.
	 *
	 * Version 1 stored booleans as the string `on`, as an empty string, and in a few
	 * places as `auto`. All of those have to read back correctly during an import.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function boolean( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( 'on', '1', 'yes', 'true' ), true );
		}

		return (bool) $value;
	}

	/**
	 * Tells whether a template name is in fact a save token.
	 *
	 * Merge templates must never be passed alongside a save token: the merge
	 * overwrites exactly the parts the shopper personalized.
	 *
	 * @param string $template_name Template name or save token.
	 * @return bool
	 */
	public static function is_save_token( string $template_name ): bool {
		return 0 === strpos( trim( $template_name ), 'st:' );
	}

	/**
	 * Decodes a value that may already be an array or may be a JSON string.
	 *
	 * Price relevant form fields arrive as a JSON string from a form post and as an
	 * array from the server-side cart edit and reorder paths.
	 *
	 * @param mixed $value Raw value.
	 * @return array<string, mixed>
	 */
	public static function to_array( $value ): array {
		if ( is_array( $value ) ) {
			return $value;
		}

		if ( is_string( $value ) && '' !== trim( $value ) ) {
			$decoded = json_decode( $value, true );

			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		return array();
	}
}
