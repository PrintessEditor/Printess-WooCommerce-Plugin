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
 * The Printess settings screens.
 */

namespace Printess\EditorV2\Settings;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Api\Catalog;
use Printess\EditorV2\Order\Dropshipping;
use Printess\EditorV2\Support\Sanitizer;
use Printess\EditorV2\Support\View;

/**
 * Registers the Printess admin menu and renders its tabs.
 *
 * These screens are rendered by this class rather than by the Settings API. The Settings
 * API produces one long two-column table, which is what made version 1's settings screen
 * hard to read once it had forty fields on it. Grouping the fields into cards under tabs
 * needs control over the markup, and the trade is that this class has to do its own nonce,
 * capability and redirect handling — which it does, in one place, for every tab.
 */
final class Settings_Page {

	/**
	 * Menu and page slug.
	 */
	public const SLUG = 'printess-v2';

	/**
	 * Nonce action for saving.
	 */
	private const NONCE_ACTION = 'printess_v2_save_settings';

	/**
	 * `admin_post` action name.
	 */
	private const SAVE_ACTION = 'printess_v2_save_settings';

	/**
	 * Global settings accessor.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Catalog, for naming stored Printess choices (a dropship product definition).
	 *
	 * @var Catalog|null
	 */
	private ?Catalog $catalog;

	/**
	 * Constructor.
	 *
	 * @param Settings     $settings Global settings accessor.
	 * @param Catalog|null $catalog  Catalog, for naming stored Printess choices.
	 */
	public function __construct( Settings $settings, ?Catalog $catalog = null ) {
		$this->settings = $settings;
		$this->catalog  = $catalog;
	}

	/**
	 * Registers the menu, the save handler and the assets.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Adds the Printess menu and one submenu page per tab.
	 *
	 * Each tab is a real page with its own slug rather than a `?tab=` parameter on one page.
	 * That makes every tab bookmarkable and linkable, puts them in the admin menu where they
	 * can be found, and means no screen has to read an unauthenticated query parameter to
	 * decide what to render.
	 *
	 * @return void
	 */
	public function register_menu(): void {
		add_menu_page(
			__( 'Printess', 'printess-editor' ),
			__( 'Printess', 'printess-editor' ),
			'manage_woocommerce',
			self::SLUG,
			'__return_null',
			PRINTESS_V2_URL . 'assets/admin/menu-icon.png',
			58
		);

		foreach ( $this->tabs() as $tab => $label ) {
			add_submenu_page(
				self::SLUG,
				sprintf(
					/* translators: %s: settings tab name. */
					__( 'Printess: %s', 'printess-editor' ),
					$label
				),
				$label,
				'manage_woocommerce',
				self::page_slug( $tab ),
				function () use ( $tab ): void {
					$this->render( $tab );
				}
			);
		}

		// The auto-generated first submenu repeats the menu title; the loop above replaced it.
		remove_submenu_page( self::SLUG, self::SLUG );
	}

	/**
	 * Returns the admin page slug for a tab.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	public static function page_slug( string $tab ): string {
		return 'connection' === $tab ? self::SLUG : self::SLUG . '-' . $tab;
	}

	/**
	 * Returns the admin URL of a tab.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	public static function tab_url( string $tab ): string {
		return add_query_arg( 'page', self::page_slug( $tab ), admin_url( 'admin.php' ) );
	}

	/**
	 * Returns the tabs, in order.
	 *
	 * @return array<string, string> Tab slug to label.
	 */
	public function tabs(): array {
		return array(
			'connection' => __( 'Connection', 'printess-editor' ),
			'editor'     => __( 'Editor', 'printess-editor' ),
			'production' => __( 'Production', 'printess-editor' ),
			'display'    => __( 'Storefront', 'printess-editor' ),
		);
	}

	/**
	 * Renders one tab.
	 *
	 * @param string $tab Tab slug.
	 * @return void
	 */
	public function render( string $tab ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Printess settings.', 'printess-editor' ) );
		}

		View::render(
			'includes/settings/views/page.php',
			array(
				'tabs'       => $this->tabs(),
				'active'     => $tab,
				'notice'     => self::take_notice(),
				'settings'   => $this->settings,
				'save_url'   => admin_url( 'admin-post.php' ),
				'action'     => self::SAVE_ACTION,
				'nonce'      => self::NONCE_ACTION,
				'configured' => $this->settings->is_configured(),
				'dropship'   => 'production' === $tab ? $this->dropship_label() : '',
			)
		);
	}

	/**
	 * The name of the shop default's product definition, for the Production tab.
	 *
	 * @return string
	 */
	private function dropship_label(): string {
		$config = Dropshipping::sanitize( $this->settings->get( Defaults::DEFAULT_DROPSHIPPING ), false );

		return null !== $this->catalog && 'dropshipping' === $config['mode']
			? $this->catalog->product_definition_label( (int) $config['productDefinitionId'] )
			: '';
	}

	/**
	 * Saves the submitted tab.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Printess settings.', 'printess-editor' ) );
		}

		check_admin_referer( self::NONCE_ACTION );

		$tab  = isset( $_POST['printess_v2_tab'] ) ? sanitize_key( wp_unslash( $_POST['printess_v2_tab'] ) ) : '';
		$keys = Defaults::keys_for_group( $tab );

		if ( array() === $keys ) {
			$this->redirect( $tab, 'nothing' );
		}

		/*
		 * Sanitized here at the point of access, then normalized a second time per setting
		 * type in read_value(). `sanitize_text_field` is safe for the JSON-valued settings
		 * too: it strips tags and control characters but leaves braces and quotes intact.
		 */
		$submitted = isset( $_POST[ Fields::INPUT_NAME ] ) && is_array( $_POST[ Fields::INPUT_NAME ] )
			? map_deep( wp_unslash( $_POST[ Fields::INPUT_NAME ] ), 'sanitize_text_field' )
			: array();

		$cleared = isset( $_POST[ Fields::CLEAR_NAME ] ) && is_array( $_POST[ Fields::CLEAR_NAME ] )
			? array_keys( map_deep( wp_unslash( $_POST[ Fields::CLEAR_NAME ] ), 'sanitize_text_field' ) )
			: array();

		foreach ( $keys as $key ) {
			$this->settings->set( $key, $this->read_value( $key, $submitted, $cleared ) );
		}

		/**
		 * Fires after a settings tab has been saved.
		 *
		 * @since 2.0.0
		 *
		 * @param string   $tab  Slug of the tab that was saved.
		 * @param string[] $keys Setting keys the tab owns.
		 */
		do_action( 'printess_v2_settings_saved', $tab, $keys );

		$this->redirect( $tab, 'saved' );
	}

	/**
	 * Reads and sanitizes one submitted value according to its declared type.
	 *
	 * @param string       $key       Setting key.
	 * @param array<mixed> $submitted Unslashed post data.
	 * @param string[]     $cleared   Keys whose "remove" checkbox was ticked.
	 * @return mixed
	 */
	private function read_value( string $key, array $submitted, array $cleared = array() ) {
		$definition = Defaults::get( $key );
		$type       = $definition['type'] ?? 'text';
		$raw        = $submitted[ $key ] ?? null;

		// An unchecked box is absent from the post rather than present and false.
		if ( 'bool' === $type ) {
			return null !== $raw;
		}

		/*
		 * A credential field is deliberately submitted empty when it was not edited, because
		 * the stored value is never rendered into the page. Empty therefore means "keep",
		 * and clearing one takes its own checkbox.
		 */
		if ( 'password' === $type ) {
			if ( in_array( $key, $cleared, true ) ) {
				return '';
			}

			$typed = trim( is_scalar( $raw ) ? (string) $raw : '' );

			return '' !== $typed ? $typed : $this->settings->get( $key );
		}

		if ( null === $raw ) {
			return '';
		}

		if ( 'json' === $type || 'dropshipping' === $type || 'form_fields' === $type ) {
			return Sanitizer::to_array( $raw );
		}

		if ( 'pixels' === $type ) {
			return Sanitizer::pixels( $raw );
		}

		if ( 'textarea' === $type ) {
			return sanitize_textarea_field( is_scalar( $raw ) ? (string) $raw : '' );
		}

		return sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' );
	}

	/**
	 * Sends the merchant back to the tab they saved.
	 *
	 * @param string $tab    Tab slug.
	 * @param string $notice Notice keyword.
	 * @return void
	 */
	private function redirect( string $tab, string $notice ): void {
		/*
		 * The notice travels in a short-lived per-user transient rather than in the URL.
		 * A query parameter would have to be read back out of $_GET on a screen that has no
		 * nonce to verify it against, and it would stay in the address bar afterwards.
		 */
		set_transient( self::notice_transient(), $notice, MINUTE_IN_SECONDS );

		wp_safe_redirect( self::tab_url( '' !== $tab ? $tab : 'connection' ) );

		exit;
	}

	/**
	 * Returns the transient key carrying this user's pending notice.
	 *
	 * @return string
	 */
	private static function notice_transient(): string {
		return 'printess_v2_notice_' . get_current_user_id();
	}

	/**
	 * Reads and clears this user's pending notice.
	 *
	 * @return string Notice keyword, or an empty string.
	 */
	public static function take_notice(): string {
		$key    = self::notice_transient();
		$notice = get_transient( $key );

		if ( false === $notice ) {
			return '';
		}

		delete_transient( $key );

		return (string) $notice;
	}

	/**
	 * Loads the admin assets on the Printess screens only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! str_contains( $hook_suffix, '_page_' . self::SLUG ) ) {
			return;
		}

		self::enqueue_shared_assets();

		// The Editor tab's "Form fields for every product" uses the product screen's rows (W131).
		wp_enqueue_script(
			'printess-v2-form-fields-editor',
			PRINTESS_V2_URL . 'assets/admin/form-fields-editor.js',
			array( 'printess-v2-admin' ),
			PRINTESS_V2_VERSION,
			true
		);

		wp_localize_script(
			'printess-v2-form-fields-editor',
			'printessFormFieldStrings',
			array(
				'value'         => __( 'Value', 'printess-editor' ),
				'fallback'      => __( 'Fallback', 'printess-editor' ),
				'fallbackHelp'  => __( 'Used when the variable has no value: a guest, or an empty account field.', 'printess-editor' ),
				'needsVariable' => __( 'Choose a variable.', 'printess-editor' ),
			)
		);
	}

	/**
	 * Registers and enqueues the assets shared by the settings screens and the product tab.
	 *
	 * @return void
	 */
	public static function enqueue_shared_assets(): void {
		wp_enqueue_style(
			'printess-v2-admin',
			PRINTESS_V2_URL . 'assets/admin/admin.css',
			array(),
			PRINTESS_V2_VERSION
		);

		wp_enqueue_script(
			'printess-v2-select',
			PRINTESS_V2_URL . 'assets/admin/printess-select.js',
			array(),
			PRINTESS_V2_VERSION,
			true
		);

		wp_enqueue_script(
			'printess-v2-admin',
			PRINTESS_V2_URL . 'assets/admin/admin.js',
			array( 'printess-v2-select', 'wp-api-fetch' ),
			PRINTESS_V2_VERSION,
			true
		);

		wp_localize_script(
			'printess-v2-select',
			'printessSelectStrings',
			array(
				'loading'   => __( 'Loading…', 'printess-editor' ),
				'noResults' => __( 'Nothing matches your search.', 'printess-editor' ),
				/* translators: %s: the text the merchant typed into the search box. */
				'useTyped'  => __( 'Use “%s”', 'printess-editor' ),
				/* translators: 1: number of entries shown, 2: total number of entries. */
				'truncated' => __( 'Showing %1$d of %2$d. Keep typing to narrow it down.', 'printess-editor' ),
			)
		);

		wp_localize_script(
			'printess-v2-admin',
			'printessAdmin',
			array(
				'restBase' => esc_url_raw( rest_url( 'printess/v2' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'strings'  => array(
					'testing'       => __( 'Testing…', 'printess-editor' ),
					'testFailed'    => __( 'The connection test could not be run.', 'printess-editor' ),
					'refreshed'     => __( 'Lists refreshed.', 'printess-editor' ),
					'loadFailed'    => __( 'Could not load this list from Printess.', 'printess-editor' ),
					'notConfigured' => __( 'Add your Printess tokens on the Connection tab first.', 'printess-editor' ),
					'loading'       => __( 'Loading…', 'printess-editor' ),
					'report'        => array(
						'theme'             => __( 'Theme', 'printess-editor' ),
						'kind'              => __( 'Rendering', 'printess-editor' ),
						'blockTheme'        => __( 'Block theme', 'printess-editor' ),
						'classicTheme'      => __( 'Classic theme', 'printess-editor' ),
						'compat'            => __( 'Classic hooks', 'printess-editor' ),
						'compatOverridden'  => __( 'Something on this site changes WooCommerce’s compatibility layer, which is where the Printess button is rendered.', 'printess-editor' ),
						'hook'              => __( 'Button position', 'printess-editor' ),
						'method'            => __( 'Add to cart method', 'printess-editor' ),
						'noStoreApi'        => __( 'This WooCommerce has no Store API cart update, so this method cannot work here.', 'printess-editor' ),
						/* translators: %s: the name of the logging setting, rendered as a link to the Editor tab. */
						'browserNote'       => __( 'Which method a page actually uses is decided in the browser, from the markup your theme produces. To see it: switch on %s, open one of your personalizable products in the shop, and press F12 to open your browser’s developer tools (Option-Command-I on a Mac). On the Console tab there, the line beginning with [Printess] names the method that page used.', 'printess-editor' ),
						'browserNoteLink'   => __( 'Log Printess activity, on the Editor tab', 'printess-editor' ),
						'browserNoteUrl'    => self::tab_url( 'editor' ),
						'products'          => __( 'Personalizable products', 'printess-editor' ),
						'noProducts'        => __( 'No product has a Printess template yet, so no button can appear anywhere.', 'printess-editor' ),
						'willShow'          => __( 'button shows', 'printess-editor' ),
						'notBuyable'        => __( 'not buyable, so no button', 'printess-editor' ),
						/* translators: %d: number of variations. */
						'allVariations'     => __( 'button shows for all %d variations', 'printess-editor' ),
						/* translators: 1: number of variations that show the button, 2: total number of variations. */
						'someVariations'    => __( 'button shows for %1$d of %2$d variations', 'printess-editor' ),
						'noVariation'       => __( 'no variation can show it', 'printess-editor' ),
						'tooManyVariations' => __( 'too many variations to check from here', 'printess-editor' ),
						/* translators: 1: number of variations with their own template, 2: total number of variations. */
						'overrides'         => __( '%1$d of %2$d use their own template', 'printess-editor' ),
						'more'              => __( 'Only the first 20 are listed.', 'printess-editor' ),
					),
				),
			)
		);
	}
}
