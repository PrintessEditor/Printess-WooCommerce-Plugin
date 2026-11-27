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
 * Runs when the plugin is deleted from the Plugins screen.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/support/class-autoloader.php';

if ( ! defined( 'PRINTESS_V2_PATH' ) ) {
	define( 'PRINTESS_V2_PATH', plugin_dir_path( __FILE__ ) );
}

\Printess\EditorV2\Support\Autoloader::register();

/*
 * Only this plugin's own options are removed, and they are removed one by one from the
 * declared list rather than by a wildcard delete, so nothing outside the list can be caught.
 *
 * Product configuration, order data and the version 1 engine's options are deliberately left in
 * place. A merchant who deletes the plugin to reinstall it would otherwise lose every template
 * assignment and every personalized order line, which is not a reasonable reading of "uninstall";
 * version 1 never removed its data either.
 *
 * The engine choice goes, so a reinstall decides again: version 1 where its data is still there.
 */
foreach ( array_keys( \Printess\EditorV2\Settings\Defaults::all() ) as $printess_v2_setting_key ) {
	delete_option( \Printess\EditorV2\Settings\Defaults::option_name( $printess_v2_setting_key ) );
}

delete_option( 'printess_v2_db_version' );
delete_option( 'printess_v2_saved_design_migration_state' );
delete_option( \Printess\EditorV2\Engine\Engine::OPTION );
delete_option( \Printess\EditorV2\Engine\Reverse_Import::BACKUP_OPTION );
