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
 * Printess → Engine: shows which engine runs and switches between them.
 */

namespace Printess\EditorV2\Engine;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Compat\Preflight;
use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Settings\Settings_Page;
use Printess\EditorV2\Settings\V1_Importer;
use Printess\EditorV2\Support\View;

/**
 * The Engine screen. Loaded in both modes, so a merchant on either engine can switch.
 *
 * It must run on version 1's minimums (WordPress 5.9), because in legacy mode it is the only part
 * of version 2 that loads. It uses plain WordPress admin markup for the same reason: version 2's
 * admin styles are only enqueued on version 2's own screens.
 */
final class Engine_Page {

	/**
	 * Page slug.
	 */
	public const SLUG = 'printess-engine';

	/**
	 * The admin-post action of the switch form.
	 */
	public const ACTION = 'printess_engine_switch';

	/**
	 * Version 1's top-level menu, registered by legacy/includes/printess-admin-settings.php.
	 */
	private const LEGACY_MENU = 'printess-settings';

	/**
	 * Hooks the screen in.
	 *
	 * @return void
	 */
	public function register(): void {
		// After both engines' own menus (priority 10), so the parent exists.
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_switch' ) );
		add_action( 'admin_notices', array( $this, 'render_switched_notice' ) );
	}

	/**
	 * Adds "Engine" under the running engine's Printess menu.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		global $admin_page_hooks;

		$parent = self::parent_menu( Engine::current() );

		// Version 2 registers no menu when it cannot start (WooCommerce too old). The way back to
		// version 1 must stay reachable then, so the screen gets a menu of its own.
		if ( ! isset( $admin_page_hooks[ $parent ] ) ) {
			add_menu_page(
				__( 'Printess: Engine', 'printess-editor' ),
				__( 'Printess', 'printess-editor' ),
				'manage_woocommerce',
				self::SLUG,
				array( $this, 'render' ),
				PRINTESS_V2_URL . 'assets/admin/menu-icon.png',
				58
			);

			return;
		}

		// Version 1 has a top-level page only. The first submenu below it would make WordPress
		// repeat the menu title ("Printess") as the first entry; name that entry instead. Same
		// slug and capability as version 1's page, and no callback, so its page renders as before.
		if ( self::LEGACY_MENU === $parent ) {
			add_submenu_page(
				self::LEGACY_MENU,
				__( 'Printess', 'printess-editor' ),
				__( 'Settings', 'printess-editor' ),
				'manage_options',
				self::LEGACY_MENU
			);
		}

		add_submenu_page(
			$parent,
			__( 'Printess: Engine', 'printess-editor' ),
			__( 'Engine', 'printess-editor' ),
			'manage_woocommerce',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Returns the slug of an engine's Printess menu.
	 *
	 * @param string $engine Engine::LEGACY or Engine::V2.
	 * @return string
	 */
	private static function parent_menu( string $engine ): string {
		return Engine::V2 === $engine ? Settings_Page::SLUG : self::LEGACY_MENU;
	}

	/**
	 * Returns the URL of the Engine screen.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Returns an engine's name as the merchant sees it.
	 *
	 * @param string $engine Engine::LEGACY or Engine::V2.
	 * @return string
	 */
	public static function label( string $engine ): string {
		return Engine::V2 === $engine
			? __( 'Version 2', 'printess-editor' )
			: __( 'Version 1', 'printess-editor' );
	}

	/**
	 * Renders the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$current = Engine::current();

		View::render(
			'includes/engine/views/engine-page.php',
			array(
				'current'  => $current,
				'other'    => Engine::V2 === $current ? Engine::LEGACY : Engine::V2,
				'forced'   => null !== Engine::forced(),
				'missing'  => self::requirement_messages(),
				'import'   => Engine::V2 === $current ? array() : self::import_rows(),
				'reverse'  => Engine::V2 === $current ? ( new Reverse_Import() )->plan() : null,
				'checks'   => Engine::V2 === $current ? array() : ( new Preflight() )->run(),
				'refused'  => self::take_refusal(),
				'action'   => self::ACTION,
				'post_url' => admin_url( 'admin-post.php' ),
			)
		);
	}

	/**
	 * Version 1's settings whose value differs from what version 2 holds now, for the screen.
	 *
	 * Taken over when the merchant switches to version 2, not once at install: a shop that tried
	 * version 2, went back to version 1 and changed something there would otherwise switch to its
	 * old version 2 settings.
	 *
	 * @return array<int, array{label: string, v1: string, v2: string}>
	 */
	public static function import_rows(): array {
		$settings = new Settings();
		$rows     = array();

		foreach ( ( new V1_Importer( $settings ) )->rows() as $row ) {
			if ( ! $row['found'] ) {
				continue;
			}

			$current = $settings->get( (string) $row['key'] );
			$theirs  = $settings->normalized( (string) $row['key'], $row['value'] );

			if ( wp_json_encode( $current ) === wp_json_encode( $theirs ) ) {
				continue;
			}

			$rows[] = array(
				'label' => (string) $row['label'],
				'v1'    => self::shown( $theirs, (bool) $row['secret'] ),
				'v2'    => $row['occupied'] ? self::shown( $current, (bool) $row['secret'] ) : __( 'not set', 'printess-editor' ),
			);
		}

		return $rows;
	}

	/**
	 * A setting's value in words. Secrets are never printed.
	 *
	 * @param mixed $value  Value as version 2 stores it.
	 * @param bool  $secret Whether it is a token.
	 * @return string
	 */
	private static function shown( $value, bool $secret ): string {
		if ( $secret ) {
			return '' === (string) $value ? __( 'empty', 'printess-editor' ) : __( 'set (hidden)', 'printess-editor' );
		}

		if ( is_bool( $value ) ) {
			return $value ? __( 'On', 'printess-editor' ) : __( 'Off', 'printess-editor' );
		}

		if ( is_array( $value ) && isset( $value['mode'] ) ) {
			if ( 'dropshipping' === $value['mode'] ) {
				/* translators: %d: Printess product definition id. */
				return sprintf( __( 'Dropshipping, product definition %d', 'printess-editor' ), (int) ( $value['productDefinitionId'] ?? 0 ) );
			}

			return 'template' === $value['mode'] ? __( 'The template\'s dropshipping', 'printess-editor' ) : __( 'No dropshipping', 'printess-editor' );
		}

		// Form field rows (W131): "Firstname ← customer.firstName", "Motto = Hello".
		if ( is_array( $value ) && ( array() === $value || isset( $value[0]['name'] ) ) ) {
			return array() === $value ? __( 'none', 'printess-editor' ) : implode(
				', ',
				array_map(
					static fn( $row ) => (string) $row['name'] . ( isset( $row['variable'] ) ? ' ← ' . (string) $row['variable'] : ' = ' . (string) ( $row['value'] ?? '' ) ),
					$value
				)
			);
		}

		$text = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );

		return '' === $text ? __( 'empty', 'printess-editor' ) : $text;
	}

	/**
	 * Explains each requirement version 2 is missing, one sentence each.
	 *
	 * @return string[]
	 */
	public static function requirement_messages(): array {
		$messages = array();

		foreach ( Engine::v2_requirements_missing() as $software => $versions ) {
			$messages[] = sprintf(
				/* translators: 1: WordPress or WooCommerce, 2: required version, 3: installed version. */
				__( 'Version 2 needs %1$s %2$s or newer; this shop runs %3$s.', 'printess-editor' ),
				'wp' === $software ? 'WordPress' : 'WooCommerce',
				$versions['required'],
				$versions['installed']
			);
		}

		return $messages;
	}

	/**
	 * Switches the engine. Hooked to `admin_post_printess_engine_switch`.
	 *
	 * @return void
	 */
	public function handle_switch(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to switch the Printess engine.', 'printess-editor' ), 403 );
		}

		check_admin_referer( self::ACTION );

		$target = isset( $_POST['engine'] ) ? sanitize_key( wp_unslash( $_POST['engine'] ) ) : '';

		if ( ! Engine::is_valid( $target ) || null !== Engine::forced() || ( Engine::V2 === $target && array() !== Engine::v2_requirements_missing() ) ) {
			wp_safe_redirect( self::url() );
			exit;
		}

		// A blocker found by the pre-flight check needs the merchant's explicit "switch anyway".
		if ( Engine::V2 === $target && empty( $_POST['accept_blockers'] ) && Preflight::has_blockers( ( new Preflight() )->run() ) ) {
			set_transient( self::refusal_key(), 1, MINUTE_IN_SECONDS );
			wp_safe_redirect( self::url() );
			exit;
		}

		$imported = 0;
		$copied   = 0;

		// Switching back: version 2's settings are written where version 1 reads them, as listed.
		if ( Engine::LEGACY === $target && ! ( isset( $_POST['reverse'] ) && 'leave' === sanitize_key( wp_unslash( $_POST['reverse'] ) ) ) ) {
			$reverse = new Reverse_Import();
			$copied  = $reverse->apply( $reverse->plan() );
		}

		// Version 1's settings are taken over now, as shown on the screen. "Keep" leaves the
		// values version 2 already has and fills only what it never had.
		if ( Engine::V2 === $target ) {
			$keep     = isset( $_POST['import'] ) && 'keep' === sanitize_key( wp_unslash( $_POST['import'] ) );
			$imported = ( new V1_Importer( new Settings() ) )->apply( ! $keep );
		}

		Engine::switch_to( $target );

		// For the notice on the next screen. Kept per user, so nothing is read from the URL.
		set_transient(
			self::notice_key(),
			array(
				'engine'   => $target,
				'imported' => $imported,
				'copied'   => $copied,
			),
			MINUTE_IN_SECONDS
		);

		// The redirect is the first request on the new engine, so its menu exists there.
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::parent_menu( $target ) ) );
		exit;
	}

	/**
	 * Confirms a switch once, on the first screen after it.
	 *
	 * @return void
	 */
	public function render_switched_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$switched = get_transient( self::notice_key() );
		$engine   = is_array( $switched ) ? ( $switched['engine'] ?? '' ) : '';

		if ( ! Engine::is_valid( $engine ) ) {
			return;
		}

		delete_transient( self::notice_key() );

		$message = sprintf(
			/* translators: %s: Version 1 or Version 2. */
			__( 'Printess now runs on %s.', 'printess-editor' ),
			self::label( $engine )
		);

		if ( ! empty( $switched['imported'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of settings. */
				_n( '%d setting was taken over from version 1.', '%d settings were taken over from version 1.', (int) $switched['imported'], 'printess-editor' ),
				(int) $switched['imported']
			);
		}

		if ( ! empty( $switched['copied'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of settings. */
				_n( '%d setting was copied from version 2.', '%d settings were copied from version 2.', (int) $switched['copied'], 'printess-editor' ),
				(int) $switched['copied']
			);
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( $message ),
			esc_url( self::url() ),
			esc_html__( 'Engine settings', 'printess-editor' )
		);
	}

	/**
	 * Whether the last switch was refused for unaccepted blockers; read once.
	 *
	 * @return bool
	 */
	private static function take_refusal(): bool {
		$refused = (bool) get_transient( self::refusal_key() );

		delete_transient( self::refusal_key() );

		return $refused;
	}

	/**
	 * The transient that says a switch was refused.
	 *
	 * @return string
	 */
	private static function refusal_key(): string {
		return 'printess_engine_refused_' . get_current_user_id();
	}

	/**
	 * The transient that carries the notice to the next screen.
	 *
	 * @return string
	 */
	private static function notice_key(): string {
		return 'printess_engine_switched_' . get_current_user_id();
	}
}
