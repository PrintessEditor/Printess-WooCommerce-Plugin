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
 * The engine switch: which of the plugin's two integrations runs.
 */

namespace Printess\EditorV2\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Chooses between the version 1 engine (legacy/) and the version 2 engine (includes/).
 *
 * Exactly one engine boots per request; the bootstrap asks this class while the plugin file is
 * included, because version 1 registers its hooks at that moment. The choice is the option
 * `printess_engine`. When it is unset, it is resolved once and stored at once, so it never flips
 * by itself later: a shop that already used version 1 stays on it until the merchant switches,
 * and a fresh install starts on version 2.
 *
 * The constant `PRINTESS_ENGINE` in wp-config.php overrides the option without storing anything.
 * It is the way back when the admin itself no longer loads, and lets tests pin an engine.
 *
 * Nothing here may translate: it runs before `init`, where WordPress refuses to load a plugin's
 * translations. Labels and messages are built by the Engine screen.
 */
final class Engine {

	/**
	 * The option holding the engine.
	 */
	public const OPTION = 'printess_engine';

	/**
	 * Version 1, frozen in legacy/.
	 */
	public const LEGACY = 'legacy';

	/**
	 * Version 2.
	 */
	public const V2 = 'v2';

	/**
	 * The oldest WordPress version 2 runs on. The plugin header keeps version 1's minimum, so
	 * that every shop still receives the update.
	 */
	public const MIN_WP = '6.5';

	/**
	 * Returns the engine this request runs, resolving and storing it on first use.
	 *
	 * @return string self::LEGACY or self::V2.
	 */
	public static function current(): string {
		$forced = self::forced();

		if ( null !== $forced ) {
			return $forced;
		}

		$stored = get_option( self::OPTION, '' );

		if ( self::is_valid( $stored ) ) {
			return $stored;
		}

		$engine = self::resolve();

		update_option( self::OPTION, $engine, true );

		return $engine;
	}

	/**
	 * Returns the engine pinned by the `PRINTESS_ENGINE` constant, if any.
	 *
	 * @return string|null
	 */
	public static function forced(): ?string {
		if ( defined( 'PRINTESS_ENGINE' ) && self::is_valid( constant( 'PRINTESS_ENGINE' ) ) ) {
			return constant( 'PRINTESS_ENGINE' );
		}

		return null;
	}

	/**
	 * Whether a value names an engine.
	 *
	 * @param mixed $value The value.
	 * @return bool
	 */
	public static function is_valid( $value ): bool {
		return in_array( $value, array( self::LEGACY, self::V2 ), true );
	}

	/**
	 * Picks the engine for a shop that has none stored yet.
	 *
	 * @return string
	 */
	public static function resolve(): string {
		if ( self::has_v1_footprint() || array() !== self::v2_requirements_missing() ) {
			return self::LEGACY;
		}

		return self::V2;
	}

	/**
	 * Whether this shop has used version 1.
	 *
	 * A Printess token, or a product with a version 1 template. Saved designs and ordered lines
	 * from version 1 need not be looked for: neither can come about without a token, and version 1
	 * never deletes its tokens.
	 *
	 * @return bool
	 */
	public static function has_v1_footprint(): bool {
		foreach ( array( 'printess_shop_token', 'printess_service_token' ) as $option ) {
			if ( '' !== trim( (string) get_option( $option, '' ) ) ) {
				return true;
			}
		}

		// Runs before `init`, where post types and statuses are not registered yet, so both are
		// named explicitly. Runs once per shop, when the engine is first resolved.
		$products = get_posts(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Once per shop, at most one row; see PITFALLS W118.
				'meta_query'     => array(
					array(
						'key'     => 'printess_template',
						'value'   => '',
						'compare' => '!=',
					),
				),
			)
		);

		return array() !== $products;
	}

	/**
	 * Lists what keeps this shop from running version 2.
	 *
	 * @return array<string, array{required: string, installed: string}> Keyed `wp` (WordPress) or `wc` (WooCommerce).
	 */
	public static function v2_requirements_missing(): array {
		$missing   = array();
		$wordpress = (string) get_bloginfo( 'version' );

		if ( version_compare( $wordpress, self::MIN_WP, '<' ) ) {
			$missing['wp'] = array(
				'required'  => self::MIN_WP,
				'installed' => $wordpress,
			);
		}

		$woocommerce = self::woocommerce_version();

		if ( null !== $woocommerce && version_compare( $woocommerce, PRINTESS_V2_MIN_WC, '<' ) ) {
			$missing['wc'] = array(
				'required'  => PRINTESS_V2_MIN_WC,
				'installed' => $woocommerce,
			);
		}

		return $missing;
	}

	/**
	 * Returns WooCommerce's version, also before WooCommerce has loaded.
	 *
	 * This plugin's folder sorts before woocommerce/, so while the bootstrap runs, WooCommerce is
	 * not loaded yet; its plugin header is read instead.
	 *
	 * @return string|null Null if WooCommerce is not where it is normally installed.
	 */
	public static function woocommerce_version(): ?string {
		if ( defined( 'WC_VERSION' ) ) {
			return (string) WC_VERSION;
		}

		$file = WP_PLUGIN_DIR . '/woocommerce/woocommerce.php';

		if ( ! is_readable( $file ) ) {
			return null;
		}

		$header = get_file_data( $file, array( 'version' => 'Version' ) );

		return '' !== $header['version'] ? $header['version'] : null;
	}

	/**
	 * Stores a new engine. It takes effect with the next request.
	 *
	 * @param string $engine self::LEGACY or self::V2.
	 * @return bool False for an unknown engine.
	 */
	public static function switch_to( string $engine ): bool {
		if ( ! self::is_valid( $engine ) ) {
			return false;
		}

		$previous = get_option( self::OPTION, '' );

		update_option( self::OPTION, $engine, true );

		/**
		 * Fires after the merchant switched the engine. Runs on the old engine's request.
		 *
		 * @param string $engine   The new engine.
		 * @param string $previous The engine before, or '' if none was stored.
		 */
		do_action( 'printess_engine_switched', $engine, (string) $previous );

		return true;
	}
}
