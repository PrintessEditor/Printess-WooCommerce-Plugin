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
 * Install and upgrade routines.
 */

namespace Printess\EditorV2\Compat;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Settings\V1_Importer;

/**
 * Brings a site up to date with the version of the plugin that is running.
 *
 * Everything an install or an upgrade has to do lives here, and it is **version-gated
 * rather than activation-gated**, for a reason that is easy to get wrong:
 *
 * `register_activation_hook()` does not fire when a plugin is updated. The WordPress plugin
 * updater deactivates the old copy with `deactivate_plugins( $plugin, true )` — silently,
 * so no deactivation hook runs either — replaces the files, and brings the plugin back up
 * without a fresh activation. A site updated that way would never run an activation-only
 * routine. The same is true of a plugin dropped in over FTP, restored from a backup, or
 * deployed by copying a directory.
 *
 * So the routine runs from two places: immediately on activation, and from the normal boot
 * path on any request where the stored version does not match the running one. The guard is
 * a single read of an autoloaded option, so the cost on every other request is nothing.
 *
 * Every step must be safe to run more than once.
 */
final class Installer {

	/**
	 * Option holding the plugin version a site was last brought up to date with.
	 */
	public const VERSION_OPTION = 'printess_v2_db_version';

	/**
	 * Option set when rewrite rules need flushing on the next full page load.
	 */
	public const FLUSH_FLAG = 'printess_v2_flush_rewrite';

	/**
	 * Global settings accessor.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Global settings accessor.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Runs the routine when the stored version differs from the running one.
	 *
	 * @return void
	 */
	public function maybe_run(): void {
		if ( PRINTESS_V2_VERSION === (string) get_option( self::VERSION_OPTION, '' ) ) {
			return;
		}

		$this->run();
	}

	/**
	 * Runs the routine unconditionally.
	 *
	 * @return void
	 */
	public function run(): void {
		/*
		 * Take over the version 1 configuration before the merchant opens any screen. A
		 * merchant upgrading a plugin expects their settings to still be there, and many
		 * never visit a settings page at all after an update.
		 */
		( new V1_Importer( $this->settings ) )->auto_import();

		/*
		 * Rewrite rules cannot be flushed here: on activation the plugin's own endpoints
		 * have not been registered yet, so flushing now would write rules that do not
		 * include them. The flag makes the next full request do it, once.
		 */
		update_option( self::FLUSH_FLAG, 1, false );

		update_option( self::VERSION_OPTION, PRINTESS_V2_VERSION, true );

		/**
		 * Fires after the install or upgrade routine has run.
		 *
		 * @since 2.0.0
		 */
		do_action( 'printess_v2_installed' );
	}

	/**
	 * Flushes rewrite rules once, after the plugin's endpoints have been registered.
	 *
	 * Hooked late enough that every rewrite rule exists. Version 1 registered an account
	 * endpoint and never flushed at all, so its "Saved designs" tab returned a 404 until a
	 * merchant happened to re-save their permalinks.
	 *
	 * @return void
	 */
	public function maybe_flush_rewrite_rules(): void {
		if ( ! get_option( self::FLUSH_FLAG, false ) ) {
			return;
		}

		delete_option( self::FLUSH_FLAG );
		flush_rewrite_rules( false );
	}
}
