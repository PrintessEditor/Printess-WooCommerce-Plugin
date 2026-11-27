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
 * One-off import of Printess Editor version 1 settings.
 */

namespace Printess\EditorV2\Settings;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Legacy_Product_Meta;
use Printess\EditorV2\Support\Sanitizer;

/**
 * Reads version 1's options and proposes version 2 values for them.
 *
 * This runs **automatically, once**, the first time version 2 loads on a site that has
 * version 1 settings. There is nothing to click: a merchant upgrading a plugin expects
 * their configuration to still be there, not a migration wizard.
 *
 * It only ever fills in settings version 2 has no value of its own for, and it never
 * modifies version 1's options, so both plugins keep working and going back is always
 * possible. What it imported is reported once as an admin notice rather than silently.
 */
final class V1_Importer {

	/**
	 * Version 1 option holding the editor embed URL.
	 *
	 * Version 1 had no editor domain setting; it stored the full URL of the embed page and
	 * derived everything else from it.
	 */
	private const LEGACY_EMBED_URL = 'printess_embed_html_url';

	/**
	 * Version 1 option holding the approval mode as a string.
	 */
	private const LEGACY_APPROVAL = 'printess_approval';

	/**
	 * Version 1 option holding the dropshipping default as a bare id.
	 */
	private const LEGACY_DROPSHIPPING = 'printess_system_default_dropshipping';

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
	 * Tells whether any version 1 setting is present at all.
	 *
	 * @return bool
	 */
	public function has_legacy_data(): bool {
		foreach ( $this->rows() as $row ) {
			if ( $row['found'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Builds one row per importable setting.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function rows(): array {
		$rows = array();

		foreach ( Defaults::all() as $key => $definition ) {
			$source = $this->source_option( $key, $definition );

			if ( null === $source ) {
				continue;
			}

			$raw = get_option( $source, null );

			// Read the way version 1 read it: `''` can be a box switched off (W133).
			$shaped = ( $definition['legacy'] ?? null ) === $source
				? self::legacy_value( $definition )
				: ( ( null === $raw || '' === $raw ) ? null : $raw );
			$found  = null !== $shaped;

			$rows[] = array(
				'key'      => $key,
				'label'    => $this->label( $key ),
				'source'   => $source,
				'found'    => $found,
				'raw'      => $found ? $raw : null,
				'value'    => $found ? $this->translate( $key, $shaped ) : null,
				'secret'   => ! empty( $definition['secret'] ),
				'occupied' => null !== get_option( Defaults::option_name( $key ), null ),
			);
		}

		return $rows;
	}

	/**
	 * What a setting's version 1 option says, read the way version 1 read it, or null when it
	 * says nothing (W133).
	 *
	 * A plain option counts when it holds something. Version 1's checkboxes do not fit that:
	 * WordPress stores an unchecked box as `''`, and version 1 read some boxes as on while
	 * unsaved. `legacy_shape` and `legacy_default` in Defaults say which.
	 *
	 * @param array<string, mixed> $definition Setting definition.
	 * @return mixed
	 */
	public static function legacy_value( array $definition ) {
		$option = $definition['legacy'] ?? null;

		if ( ! is_string( $option ) || '' === $option ) {
			return null;
		}

		$raw = get_option( $option, null );

		switch ( $definition['legacy_shape'] ?? '' ) {
			case 'checkbox_default_on':
				// Version 1 read it with a default of true and took any non-empty value as on.
				return null === $raw ? null : (bool) $raw;

			case 'checkbox_default_off':
				// Version 1 read it with a default of off and took only `on` as on; never saved means off.
				if ( null === $raw ) {
					return self::has_v1_connection() ? false : null;
				}

				return 'on' === $raw;

			case 'checkbox_inverted':
				// Version 1's box switched the feature off: `on` is off, anything else on (W138).
				return null === $raw ? null : 'on' !== $raw;
		}

		if ( null === $raw || '' === $raw ) {
			return null;
		}

		if ( isset( $definition['legacy_default'] ) && self::squeezed( $raw ) === self::squeezed( $definition['legacy_default'] ) ) {
			return null;
		}

		return $raw;
	}

	/**
	 * Whether version 1 was ever set up here: a version 1 token is stored.
	 *
	 * @return bool
	 */
	private static function has_v1_connection(): bool {
		return '' !== trim( (string) get_option( 'printess_shop_token', '' ) ) || '' !== trim( (string) get_option( 'printess_service_token', '' ) );
	}

	/**
	 * A text option without its spaces and case, for comparing it with version 1's default.
	 *
	 * @param mixed $value Option value.
	 * @return string
	 */
	private static function squeezed( $value ): string {
		return strtolower( (string) preg_replace( '/\s+/', '', is_scalar( $value ) ? (string) $value : '' ) );
	}

	/**
	 * Option recording that the automatic import has already run.
	 */
	private const DONE_OPTION = 'printess_v2_v1_import_done';

	/**
	 * Option holding what the last automatic import wrote, for the admin notice.
	 */
	private const REPORT_OPTION = 'printess_v2_v1_import_report';

	/**
	 * Runs the import once per site, filling only the gaps.
	 *
	 * Safe to call on every admin request: it returns immediately once the marker is set.
	 *
	 * @return void
	 */
	public function auto_import(): void {
		if ( '' !== (string) get_option( self::DONE_OPTION, '' ) ) {
			return;
		}

		$imported = array();

		foreach ( $this->rows() as $row ) {
			if ( ! $row['found'] || $row['occupied'] ) {
				continue;
			}

			$this->settings->set( (string) $row['key'], $row['value'] );
			$imported[] = (string) $row['label'];
		}

		// The marker is written even when nothing was found, so a shop with no version 1
		// data does not re-scan its options on every admin page load forever.
		update_option( self::DONE_OPTION, gmdate( 'c' ), false );

		if ( array() !== $imported ) {
			update_option( self::REPORT_OPTION, $imported, false );
		}
	}

	/**
	 * Reads and clears the report of what the automatic import wrote.
	 *
	 * @return string[] Labels of the imported settings.
	 */
	public static function take_report(): array {
		$report = get_option( self::REPORT_OPTION, array() );

		if ( ! is_array( $report ) || array() === $report ) {
			return array();
		}

		delete_option( self::REPORT_OPTION );

		return array_map( 'strval', $report );
	}

	/**
	 * Writes the proposed values into version 2's own options.
	 *
	 * @param bool $overwrite Whether to replace values version 2 already has.
	 * @return int Number of settings written.
	 */
	public function apply( bool $overwrite ): int {
		$written = 0;

		foreach ( $this->rows() as $row ) {
			if ( ! $row['found'] ) {
				continue;
			}

			if ( $row['occupied'] && ! $overwrite ) {
				continue;
			}

			$this->settings->set( (string) $row['key'], $row['value'] );
			++$written;
		}

		if ( $written > 0 ) {
			update_option( self::DONE_OPTION, gmdate( 'c' ), false );
		}

		return $written;
	}

	/**
	 * Returns the version 1 option a setting is imported from.
	 *
	 * Most settings name their own legacy option. Three do not, because version 1 stored
	 * the same information in a different shape.
	 *
	 * @param string               $key        Setting key.
	 * @param array<string, mixed> $definition Setting definition.
	 * @return string|null Null when there is nothing to import from.
	 */
	private function source_option( string $key, array $definition ): ?string {
		switch ( $key ) {
			case Defaults::EDITOR_DOMAIN:
				return self::LEGACY_EMBED_URL;

			case Defaults::APPROVE_BEFORE_PRODUCTION:
				return self::LEGACY_APPROVAL;

			case Defaults::DEFAULT_DROPSHIPPING:
				return self::LEGACY_DROPSHIPPING;

			default:
				$legacy = $definition['legacy'] ?? null;

				return is_string( $legacy ) && '' !== $legacy ? $legacy : null;
		}
	}

	/**
	 * Converts a version 1 value into the shape version 2 stores.
	 *
	 * @param string $key Setting key.
	 * @param mixed  $raw Raw version 1 value.
	 * @return mixed
	 */
	private function translate( string $key, $raw ) {
		switch ( $key ) {
			case Defaults::EDITOR_DOMAIN:
				return $this->domain_from_url( (string) $raw );

			case Defaults::APPROVE_BEFORE_PRODUCTION:
				// Version 1 stored the strings `auto` and `manual`.
				return 'manual' === strtolower( trim( (string) $raw ) );

			case Defaults::DEFAULT_DROPSHIPPING:
				return $this->dropshipping_from_id( $raw );

			default:
				return $raw;
		}
	}

	/**
	 * Extracts the origin from version 1's embed URL.
	 *
	 * A merchant who pointed version 1 at a custom build through this URL loses that detail,
	 * because version 2 expresses it as a domain plus a build instead. The Connection tab
	 * says so.
	 *
	 * @param string $url Version 1 embed URL.
	 * @return string Origin, or an empty string when the URL is unusable.
	 */
	private function domain_from_url( string $url ): string {
		$host = wp_parse_url( trim( $url ), PHP_URL_HOST );

		return is_string( $host ) && '' !== $host ? Sanitizer::domain( $host ) : '';
	}

	/**
	 * Converts version 1's bare dropshipping id into version 2's configuration object.
	 *
	 * The translation itself lives with the other version 1 shapes, because the same
	 * sentinels appear on individual products and the two readings must not drift apart.
	 *
	 * @param mixed $raw Raw version 1 value.
	 * @return array<string, mixed>
	 */
	private function dropshipping_from_id( $raw ): array {
		return Legacy_Product_Meta::dropshipping_from_id( $raw );
	}

	/**
	 * Returns a readable name for a setting key.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private function label( string $key ): string {
		$labels = array(
			Defaults::SERVICE_TOKEN             => __( 'Service token', 'printess-editor' ),
			Defaults::SHOP_TOKEN                => __( 'Shop token', 'printess-editor' ),
			Defaults::API_DOMAIN                => __( 'API domain', 'printess-editor' ),
			Defaults::EDITOR_DOMAIN             => __( 'Editor domain', 'printess-editor' ),
			Defaults::DEFAULT_THEME             => __( 'Default editor theme', 'printess-editor' ),
			Defaults::THUMBNAIL_WIDTH           => __( 'Cart thumbnail maximum width', 'printess-editor' ),
			Defaults::THUMBNAIL_HEIGHT          => __( 'Cart thumbnail maximum height', 'printess-editor' ),
			Defaults::DEBUG                     => __( 'Log Printess activity', 'printess-editor' ),
			Defaults::APPROVE_BEFORE_PRODUCTION => __( 'Review designs before production', 'printess-editor' ),
			Defaults::DEFAULT_DROPSHIPPING      => __( 'Default dropshipping', 'printess-editor' ),
			Defaults::ENABLE_DESIGN_SAVE        => __( 'Allow customers to save designs', 'printess-editor' ),
			Defaults::WRITE_TRACKING_EVENTS     => __( 'Tracking events', 'printess-editor' ),
			Defaults::GLOBAL_FORM_FIELDS        => __( 'Form fields for every product (Push user fields)', 'printess-editor' ),
			Defaults::LOOP_BUTTON               => __( 'Button on shop and category pages', 'printess-editor' ),
			Defaults::ADD_TO_CART_AFTER_DESIGN  => __( 'Add to cart when the editor closes', 'printess-editor' ),
			Defaults::BUTTON_CLASSES            => __( 'Extra classes on the design button', 'printess-editor' ),
			Defaults::BUTTON_ID                 => __( 'Id of the design button', 'printess-editor' ),
			Defaults::BUTTON_PLAIN              => __( 'Design button without WooCommerce\'s button classes', 'printess-editor' ),
			Defaults::HIDE_IDS                  => __( 'Ids hidden while the editor is open', 'printess-editor' ),
			Defaults::HIDE_CLASSES              => __( 'Classes hidden while the editor is open', 'printess-editor' ),
			Defaults::SAVE_REMINDER_MINUTES     => __( 'Save reminder (minutes)', 'printess-editor' ),
			Defaults::SHOW_PRICE                => __( 'Price in the editor', 'printess-editor' ),
			Defaults::SHOW_PRODUCT_NAME         => __( 'Product name in the editor', 'printess-editor' ),
			Defaults::LEGAL_NOTICE              => __( 'Legal notice in the editor', 'printess-editor' ),
			Defaults::WARN_ON_LEAVE             => __( 'Warning before leaving the page', 'printess-editor' ),
			Defaults::IMPORT_IMAGE_URLS         => __( 'Import image URLs from preset form fields', 'printess-editor' ),
		);

		return $labels[ $key ] ?? $key;
	}
}
