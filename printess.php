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
 * @package PrintessEditor
 */

/**
 * Plugin Name: Printess Editor
 * Description: Personalize anything! Friendship mugs, t-shirts, greeting cards. Limitless possibilities.
 * Plugin URI: https://printess.com/kb/integrations/woo-commerce/index.html
 * Developer: Bastian Kröger (support@printess.com); Alexander Oser (support@printess.com)
 * Version: 2.0.0-beta.1
 * Author: Printess
 * Author URI: https://printess.com
 * Text Domain: printess-editor
 * Domain Path: /languages
 * Requires at least: 5.9
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Tested up to: 7.1
 * License: MIT
 * License URI: https://opensource.org/licenses/MIT
 *
 * WC requires at least: 5.8
 * WC tested up to: 11.2.2
 */


/*
 * This file must stay the plugin's main file: WordPress identifies an active plugin by
 * "printess-editor/printess.php", and an update that renamed it would deactivate the plugin on
 * every shop.
 *
 * The plugin carries two engines, and exactly one of them runs per request: version 1, frozen in
 * legacy/, and version 2 in includes/. Which one is the option printess_engine, chosen on the
 * Printess > Engine screen (includes/engine/). Version 1 registers its hooks while its file is
 * included, so the choice is made here, before WooCommerce has loaded.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Loaded twice, or next to the standalone Printess Editor V2 plugin of the beta: one copy runs.
if ( defined( 'PRINTESS_EDITOR_FILE' ) || defined( 'PRINTESS_V2_VERSION' ) ) {
	return;
}

/** The plugin's main file, for APIs that identify a plugin by it (WooCommerce feature declarations). */
define( 'PRINTESS_EDITOR_FILE', __FILE__ );

/** The plugin version. */
define( 'PRINTESS_EDITOR_VERSION', '2.0.0-beta.1' );

/** The plugin's base URL, with a trailing slash. Version 1's public assets are served from here. */
define( 'PRINTESS_LEGACY_URL', plugin_dir_url( __FILE__ ) );

/** Version 2's version. Also its asset cache-busting version and its installer's schema version. */
define( 'PRINTESS_V2_VERSION', '2.0.0-beta.1' );

/** The plugin directory, with a trailing slash. Version 2's autoloader and views resolve from here. */
define( 'PRINTESS_V2_PATH', plugin_dir_path( __FILE__ ) );

/** The plugin's base URL, with a trailing slash. Version 2's assets are served from here. */
define( 'PRINTESS_V2_URL', plugin_dir_url( __FILE__ ) );

/** The plugin's main file, as version 2 refers to it. */
define( 'PRINTESS_V2_FILE', __FILE__ );

/** The oldest WooCommerce version 2 runs on. */
define( 'PRINTESS_V2_MIN_WC', '9.0' );

require_once __DIR__ . '/includes/support/class-autoloader.php';

\Printess\EditorV2\Support\Autoloader::register();

if ( \Printess\EditorV2\Engine\Engine::V2 === \Printess\EditorV2\Engine\Engine::current() ) {
	register_activation_hook( __FILE__, array( \Printess\EditorV2\Plugin::class, 'on_activate' ) );
	register_deactivation_hook( __FILE__, array( \Printess\EditorV2\Plugin::class, 'on_deactivate' ) );

	add_action( 'before_woocommerce_init', array( \Printess\EditorV2\Compat\Features::class, 'declare_compatibility' ) );
	add_action( 'plugins_loaded', array( \Printess\EditorV2\Plugin::class, 'boot' ) );
} else {
	require __DIR__ . '/legacy/printess-legacy.php';

	// Jobs version 2 started still report back after a switch to version 1 (P80).
	( new \Printess\EditorV2\Engine\V2_Callback_Bridge() )->register();
}

if ( is_admin() ) {
	( new \Printess\EditorV2\Engine\Engine_Page() )->register();
}
