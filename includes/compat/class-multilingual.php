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
 * Default-language lookups for WPML and Polylang.
 */

namespace Printess\EditorV2\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the default-language twin of a product or term, whichever multilingual plugin is active.
 *
 * Templates are built against the shop's **untranslated** option names. A German visitor
 * picking "Rot" must still send the editor "Red", or a template built for "Red" never sees the
 * selection and the variant sync silently does nothing in every language but one (pitfall P10).
 *
 * WPML and Polylang both translate a shop by duplicating products and terms, so the answer is
 * always "read the same data from the default-language copy". Each branch is feature-detected
 * and falls back to its input: on a single-language shop every method here is the identity.
 *
 * Anything else — another multilingual plugin, a headless setup — can answer through the two
 * filters instead of this class growing a branch per plugin.
 */
final class Multilingual {

	/**
	 * Returns the id of the default-language copy of a product.
	 *
	 * @param int $product_id Product id, in any language.
	 * @return int The default-language product id, or the input when there is none.
	 */
	public static function default_product_id( int $product_id ): int {
		$resolved = $product_id;

		if ( self::has_wpml() ) {
			$resolved = (int) wpml_object_id_filter( $product_id, 'product', true, self::wpml()->get_default_language() );
		} elseif ( self::has_polylang() ) {
			$resolved = (int) pll_get_post( $product_id, pll_default_language() );
		}

		/**
		 * Filters the default-language copy of a product.
		 *
		 * @since 2.0.0
		 *
		 * @param int $resolved   Default-language product id.
		 * @param int $product_id Product id the lookup started from.
		 */
		$resolved = (int) apply_filters( 'printess_v2_default_language_product_id', $resolved, $product_id );

		return $resolved > 0 ? $resolved : $product_id;
	}

	/**
	 * Returns the id of the default-language copy of a term.
	 *
	 * @param int    $term_id  Term id, in any language.
	 * @param string $taxonomy Taxonomy, e.g. `pa_size`.
	 * @return int The default-language term id, or the input when there is none.
	 */
	public static function default_term_id( int $term_id, string $taxonomy ): int {
		$resolved = $term_id;

		if ( self::has_wpml() ) {
			$resolved = (int) wpml_object_id_filter( $term_id, $taxonomy, true, self::wpml()->get_default_language() );
		} elseif ( self::has_polylang() && function_exists( 'pll_get_term' ) ) {
			$resolved = (int) pll_get_term( $term_id, pll_default_language() );
		}

		/**
		 * Filters the default-language copy of a term.
		 *
		 * @since 2.0.0
		 *
		 * @param int    $resolved Default-language term id.
		 * @param int    $term_id  Term id the lookup started from.
		 * @param string $taxonomy Taxonomy.
		 */
		$resolved = (int) apply_filters( 'printess_v2_default_language_term_id', $resolved, $term_id, $taxonomy );

		return $resolved > 0 ? $resolved : $term_id;
	}

	/**
	 * Runs a callback with the default language active, and restores the current one after.
	 *
	 * Needed for WPML only. With "adjust IDs" switched on, WPML maps a term id read through
	 * `get_term()` back to the *current* language, which would undo the lookup above. Polylang
	 * reads the term it is given.
	 *
	 * @param callable $callback Work to do in the default language.
	 * @return mixed Whatever the callback returns.
	 */
	public static function in_default_language( callable $callback ) {
		if ( ! self::has_wpml() ) {
			return $callback();
		}

		$wpml    = self::wpml();
		$current = $wpml->get_current_language();
		$default = $wpml->get_default_language();

		if ( ! is_string( $default ) || '' === $default || $current === $default ) {
			return $callback();
		}

		$wpml->switch_lang( $default );

		try {
			return $callback();
		} finally {
			$wpml->switch_lang( $current );
		}
	}

	/**
	 * The language the current request is shown in, as a short code (`de`, `en`, `pt-br`).
	 *
	 * WPML's or Polylang's language when either is active, otherwise the first part of the
	 * site's locale. Used to pick a translated text such as a price rule's label.
	 *
	 * @return string
	 */
	public static function current_language(): string {
		$language = '';

		if ( self::has_wpml() ) {
			$language = (string) self::wpml()->get_current_language();
		} elseif ( self::has_polylang() && function_exists( 'pll_current_language' ) ) {
			$language = (string) pll_current_language( 'slug' );
		}

		if ( '' === $language ) {
			$language = self::locale_language( determine_locale() );
		}

		/**
		 * Filters the language Printess texts are chosen in for this request.
		 *
		 * @since 2.0.0
		 *
		 * @param string $language Short language code.
		 */
		return (string) apply_filters( 'printess_v2_current_language', $language );
	}

	/**
	 * The shop's default language, as a short code.
	 *
	 * @return string
	 */
	public static function default_language(): string {
		$language = '';

		if ( self::has_wpml() ) {
			$language = (string) self::wpml()->get_default_language();
		} elseif ( self::has_polylang() ) {
			$language = (string) pll_default_language( 'slug' );
		}

		return '' === $language ? self::locale_language( get_locale() ) : $language;
	}

	/**
	 * The languages the shop is offered in, code => name, default language first.
	 *
	 * One entry on a shop without WPML or Polylang, which is how an edit screen knows to show
	 * one text field instead of one per language.
	 *
	 * @return array<string, string>
	 */
	public static function languages(): array {
		$default   = self::default_language();
		$languages = array();

		if ( self::has_wpml() && method_exists( self::wpml(), 'get_active_languages' ) ) {
			foreach ( (array) self::wpml()->get_active_languages() as $code => $language ) {
				$languages[ (string) $code ] = (string) ( $language['display_name'] ?? $language['native_name'] ?? $code );
			}
		} elseif ( self::has_polylang() && function_exists( 'pll_languages_list' ) ) {
			$codes = (array) pll_languages_list( array( 'fields' => 'slug' ) );
			$names = (array) pll_languages_list( array( 'fields' => 'name' ) );

			foreach ( $codes as $index => $code ) {
				$languages[ (string) $code ] = (string) ( $names[ $index ] ?? $code );
			}
		}

		if ( array() === $languages ) {
			$languages[ $default ] = $default;
		}

		if ( isset( $languages[ $default ] ) ) {
			$languages = array( $default => $languages[ $default ] ) + $languages;
		}

		return $languages;
	}

	/**
	 * The language part of a locale: `de_DE` → `de`.
	 *
	 * @param string $locale WordPress locale.
	 * @return string
	 */
	private static function locale_language( string $locale ): string {
		$parts = explode( '_', $locale );

		return strtolower( $parts[0] );
	}

	/**
	 * Tells whether WPML is active.
	 *
	 * Detected through its long-standing public API — the `$sitepress` object and
	 * `wpml_object_id_filter()` — rather than its hooks: calling another plugin's hooks by
	 * name is exactly what the prefix sniff exists to catch in a plugin's own code.
	 *
	 * @return bool
	 */
	private static function has_wpml(): bool {
		$wpml = self::wpml();

		return function_exists( 'wpml_object_id_filter' )
			&& null !== $wpml
			&& method_exists( $wpml, 'get_default_language' )
			&& method_exists( $wpml, 'get_current_language' )
			&& method_exists( $wpml, 'switch_lang' );
	}

	/**
	 * Tells whether Polylang is active.
	 *
	 * @return bool
	 */
	private static function has_polylang(): bool {
		return function_exists( 'pll_get_post' ) && function_exists( 'pll_default_language' );
	}

	/**
	 * WPML's main object, when WPML is loaded.
	 *
	 * @return object|null
	 */
	private static function wpml(): ?object {
		global $sitepress;

		return is_object( $sitepress ) ? $sitepress : null;
	}
}
