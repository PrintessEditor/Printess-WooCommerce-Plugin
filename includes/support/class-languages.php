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
 * Language identifiers the Printess editor accepts.
 */

namespace Printess\EditorV2\Support;

defined( 'ABSPATH' ) || exit;

/**
 * The closed set of translation keys the Printess editor understands.
 *
 * This is bundled rather than fetched because it is a property of the editor build, not of
 * a merchant's account: the account endpoint only reports which languages that merchant has
 * *customised*. Both lists are offered in the language picker, grouped.
 *
 * Note that several identifiers are **not** two-letter codes. `pt-BR`, `pt-PT`, `zh-Hans`,
 * `zh-Hant`, `en-GB` and `en-US` are all valid, so validating a translation key with a
 * two-letter pattern silently throws regional variants away.
 *
 * Source: `language-identifiers.ts` in the Printess admin UI.
 */
final class Languages {

	/**
	 * The value used when no language is forced and the editor may choose.
	 */
	public const AUTO = 'auto';

	/**
	 * Identifier to English display name.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		return array(
			'ar'      => 'Arabic',
			'bg'      => 'Bulgarian',
			'cs'      => 'Czech',
			'da'      => 'Danish',
			'de'      => 'German',
			'en'      => 'English',
			'en-GB'   => 'English, Great Britain',
			'en-US'   => 'English, USA',
			'es'      => 'Spanish',
			'et'      => 'Estonian',
			'fi'      => 'Finnish',
			'fr'      => 'French',
			'hu'      => 'Hungarian',
			'id'      => 'Indonesian',
			'it'      => 'Italian',
			'ja'      => 'Japanese',
			'ko'      => 'Korean',
			'lt'      => 'Lithuanian',
			'lv'      => 'Latvian',
			'ms'      => 'Malay',
			'nb'      => 'Norwegian Bokmal',
			'nl'      => 'Dutch',
			'no'      => 'Norwegian',
			'pl'      => 'Polish',
			'pt-BR'   => 'Portuguese, Brazil',
			'pt-PT'   => 'Portuguese, Portugal',
			'ro'      => 'Romanian',
			'ru'      => 'Russian',
			'se'      => 'Swedish',
			'sk'      => 'Slovak',
			'sl'      => 'Slovenian',
			'th'      => 'Thai',
			'tr'      => 'Turkish',
			'uk'      => 'Ukrainian',
			'vi'      => 'Vietnamese',
			'zh'      => 'Chinese',
			'zh-Hans' => 'Chinese (Simplified)',
			'zh-Hant' => 'Chinese (Traditional)',
		);
	}

	/**
	 * Returns the canonical identifier for a value, if the editor accepts it.
	 *
	 * Matching ignores case and accepts an underscore where the identifier uses a hyphen,
	 * because that is how WordPress writes its own locales (`pt_BR`).
	 *
	 * @param string $value Raw language value.
	 * @return string|null Canonical identifier, or null when it is not a supported language.
	 */
	public static function canonical( string $value ): ?string {
		$needle = strtolower( str_replace( '_', '-', trim( $value ) ) );

		if ( '' === $needle ) {
			return null;
		}

		foreach ( array_keys( self::all() ) as $identifier ) {
			if ( strtolower( $identifier ) === $needle ) {
				return $identifier;
			}
		}

		return null;
	}

	/**
	 * Returns the display name of an identifier.
	 *
	 * @param string $identifier Language identifier.
	 * @return string The identifier itself when it is not one of the known languages.
	 */
	public static function label( string $identifier ): string {
		return self::all()[ $identifier ] ?? $identifier;
	}
}
