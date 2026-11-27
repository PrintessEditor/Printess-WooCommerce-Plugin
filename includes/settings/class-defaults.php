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
 * Definition of every global setting.
 */

namespace Printess\EditorV2\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for the plugin's global settings.
 *
 * Every consumer reads from here: the settings screens render from it, the version 1
 * importer maps into it, and `docs/SETTINGS-KEYS.md` is written against it. Adding a
 * setting means adding one row, not touching five files.
 *
 * Each definition understands:
 *  - `type`    how the value is sanitized and rendered.
 *  - `default` the value used when neither version 2 nor version 1 has one.
 *  - `legacy`  the version 1 option name this falls back to, or null when the setting is new.
 *  - `group`   which settings tab the field belongs to.
 *  - `secret`  never rendered back to the browser in full.
 *  - `legacy_shape` how version 1 stored the value, where reading it as written would be wrong
 *    (V1_Importer::legacy_value()): `checkbox_default_on` (a box version 1 treated as on while
 *    unsaved; `''` is its "off"), `checkbox_default_off` (only `on` is on; unsaved means off on
 *    a shop with version 1 data), `checkbox_inverted` (version 1's box said the opposite: `on`
 *    is off; unsaved says nothing).
 *  - `legacy_default` version 1's own default for a text option: holding exactly that counts
 *    as not set, so version 2's default applies.
 */
final class Defaults {

	public const SERVICE_TOKEN             = 'service_token';
	public const SHOP_TOKEN                = 'shop_token';
	public const API_DOMAIN                = 'api_domain';
	public const EDITOR_DOMAIN             = 'editor_domain';
	public const EDITOR_VERSION            = 'editor_version';
	public const EDITOR_CUSTOM_VERSION     = 'editor_custom_version';
	public const DEFAULT_THEME             = 'default_theme';
	public const EDITOR_LANGUAGE           = 'editor_language';
	public const THUMBNAIL_WIDTH           = 'thumbnail_width';
	public const THUMBNAIL_HEIGHT          = 'thumbnail_height';
	public const DEBUG                     = 'debug';
	public const DEFAULT_PRINT_SETTING     = 'default_print_setting';
	public const APPROVE_BEFORE_PRODUCTION = 'approve_before_production';
	public const DEFAULT_DROPSHIPPING      = 'default_dropshipping';
	public const ENABLE_DESIGN_SAVE        = 'enable_design_save';
	public const EMAIL_THUMBNAIL           = 'email_thumbnail';
	public const ADD_TO_CART_TRANSPORT     = 'add_to_cart_transport';
	public const NEWEST_CART_ITEMS_FIRST   = 'newest_cart_items_first';
	public const REPRODUCTION_NOTICE       = 'reproduction_notice';
	public const WRITE_TRACKING_EVENTS     = 'write_tracking_events';
	public const GLOBAL_FORM_FIELDS        = 'global_form_fields';
	public const LOOP_BUTTON               = 'loop_button';
	public const ADD_TO_CART_AFTER_DESIGN  = 'add_to_cart_after_design';
	public const BUTTON_CLASSES            = 'button_classes';
	public const BUTTON_ID                 = 'button_id';
	public const BUTTON_PLAIN              = 'button_plain';
	public const HIDE_IDS                  = 'hide_ids';
	public const HIDE_CLASSES              = 'hide_classes';
	public const SHOW_PRICE                = 'show_price_in_editor';
	public const SHOW_PRODUCT_NAME         = 'show_product_name_in_editor';
	public const LEGAL_NOTICE              = 'legal_notice';
	public const WARN_ON_LEAVE             = 'warn_on_leave';
	public const SAVE_REMINDER_MINUTES     = 'save_reminder_minutes';
	public const IMPORT_IMAGE_URLS         = 'import_image_urls';

	/**
	 * Option name prefix owned by this plugin.
	 */
	public const OPTION_PREFIX = 'printess_v2_';

	/**
	 * Maximum accepted basket thumbnail edge, in pixels.
	 */
	public const THUMBNAIL_MAX_PX = 1000;

	/**
	 * Longest accepted save reminder interval, in minutes (a day).
	 */
	public const REMINDER_MAX_MINUTES = 1440;

	/**
	 * Returns every setting definition, keyed by setting name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		return array(
			self::SERVICE_TOKEN             => array(
				'type'    => 'password',
				'default' => '',
				'legacy'  => 'printess_service_token',
				'group'   => 'connection',
				'secret'  => true,
			),
			self::SHOP_TOKEN                => array(
				'type'    => 'password',
				'default' => '',
				'legacy'  => 'printess_shop_token',
				'group'   => 'connection',
				'secret'  => true,
			),
			self::API_DOMAIN                => array(
				'type'    => 'domain',
				'default' => 'api.printess.com',
				'legacy'  => 'printess_api_domain',
				'group'   => 'connection',
			),
			self::EDITOR_DOMAIN             => array(
				'type'    => 'domain',
				'default' => 'editor.printess.com',
				'legacy'  => null,
				'group'   => 'connection',
			),
			self::EDITOR_VERSION            => array(
				'type'    => 'choice',
				'default' => 'live',
				'choices' => array( 'live', 'nightly', 'custom' ),
				'legacy'  => null,
				'group'   => 'connection',
			),
			self::EDITOR_CUSTOM_VERSION     => array(
				'type'    => 'text',
				'default' => '',
				'legacy'  => null,
				'group'   => 'connection',
			),
			self::DEFAULT_THEME             => array(
				'type'    => 'text',
				'default' => '',
				'legacy'  => 'printess_default_theme',
				'group'   => 'editor',
			),
			self::EDITOR_LANGUAGE           => array(
				'type'    => 'language',
				'default' => 'auto',
				'legacy'  => null,
				'group'   => 'editor',
			),
			self::THUMBNAIL_WIDTH           => array(
				'type'    => 'pixels',
				'default' => 0,
				'legacy'  => 'printess_thumbnail_width',
				'group'   => 'editor',
			),
			self::THUMBNAIL_HEIGHT          => array(
				'type'    => 'pixels',
				'default' => 0,
				'legacy'  => 'printess_thumbnail_height',
				'group'   => 'editor',
			),
			self::DEBUG                     => array(
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'printess_debug',
				'group'   => 'editor',
			),
			self::DEFAULT_PRINT_SETTING     => array(
				'type'    => 'text',
				'default' => '',
				'legacy'  => null,
				'group'   => 'production',
			),
			self::APPROVE_BEFORE_PRODUCTION => array(
				'type'    => 'bool',
				'default' => false,
				'legacy'  => null,
				'group'   => 'production',
			),
			// Empty means the built-in text, which follows the site language.
			self::REPRODUCTION_NOTICE       => array(
				'type'    => 'textarea',
				'default' => '',
				'legacy'  => null,
				'group'   => 'production',
			),
			self::DEFAULT_DROPSHIPPING      => array(
				'type'    => 'dropshipping',
				'default' => array(
					'mode'                => 'none',
					'productDefinitionId' => null,
				),
				'legacy'  => null,
				'group'   => 'production',
			),
			self::ENABLE_DESIGN_SAVE        => array(
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'printess_enable_design_save',
				'group'   => 'display',
			),
			self::EMAIL_THUMBNAIL           => array(
				'type'    => 'bool',
				'default' => true,
				'legacy'  => null,
				'group'   => 'display',
			),
			self::ADD_TO_CART_TRANSPORT     => array(
				'type'    => 'choice',
				'default' => 'auto',
				'choices' => array( 'auto', 'form', 'store-api', 'direct' ),
				'legacy'  => null,
				'group'   => 'display',
			),

			/*
			 * Preselected form field values for every product, the rows of the product screen
			 * (W131). Read from version 1's "Push user fields" (with its ACF settings) until stored.
			 */
			self::GLOBAL_FORM_FIELDS        => array(
				'type'    => 'form_fields',
				'default' => array(),
				'legacy'  => 'printess_user_fields',
				'group'   => 'editor',
			),
			// Version 1's "Write tracking events to DOM" (W130).
			self::WRITE_TRACKING_EVENTS     => array(
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'printess_write_tracking_events',
				'group'   => 'display',
			),
			// Version 1 always sorted newest first and had no option for it.
			self::NEWEST_CART_ITEMS_FIRST   => array(
				'type'    => 'bool',
				'default' => false,
				'legacy'  => null,
				'group'   => 'display',
			),

			/*
			 * Version 1's storefront options (W134–W137). Each is an admin field that feeds the
			 * default of a `printess_v2_*` filter, so a developer still has the last word.
			 */
			self::LOOP_BUTTON               => array(
				'type'         => 'bool',
				'default'      => true,
				'legacy'       => 'printess_show_customize_on_archive_page',
				'legacy_shape' => 'checkbox_default_on',
				'group'        => 'display',
			),
			self::ADD_TO_CART_AFTER_DESIGN  => array(
				'type'         => 'bool',
				'default'      => true,
				'legacy'       => 'printess_add_to_cart_after_customization',
				'legacy_shape' => 'checkbox_default_on',
				'group'        => 'display',
			),
			self::BUTTON_CLASSES            => array(
				'type'    => 'class_list',
				'default' => '',
				'legacy'  => 'printess_customize_button_class',
				'group'   => 'display',
			),
			self::BUTTON_ID                 => array(
				'type'           => 'html_id',
				'default'        => '',
				'legacy'         => 'printess_customize_button_id',
				'legacy_default' => 'printess-customize-button',
				'group'          => 'display',
			),
			self::BUTTON_PLAIN              => array(
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'printess_hide_internal_customize_button_classes',
				'group'   => 'display',
			),
			self::HIDE_IDS                  => array(
				'type'           => 'name_list',
				'default'        => '',
				'legacy'         => 'printess_ids_to_hide',
				'legacy_default' => 'wpadminbar, page',
				'group'          => 'display',
			),
			self::HIDE_CLASSES              => array(
				'type'    => 'name_list',
				'default' => '',
				'legacy'  => 'printess_class_names_to_hide',
				'group'   => 'display',
			),
			self::SAVE_REMINDER_MINUTES     => array(
				'type'    => 'minutes',
				'default' => 0,
				'legacy'  => 'printess_display_save_warning',
				'group'   => 'display',
			),
			self::SHOW_PRICE                => array(
				'type'         => 'bool',
				'default'      => true,
				'legacy'       => 'printess_show_prices_in_editor',
				'legacy_shape' => 'checkbox_default_off',
				'group'        => 'editor',
			),
			self::SHOW_PRODUCT_NAME         => array(
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'printess_show_product_name_in_editor',
				'group'   => 'editor',
			),
			self::LEGAL_NOTICE              => array(
				'type'    => 'text',
				'default' => '',
				'legacy'  => 'printess_legal_notice',
				'group'   => 'editor',
			),
			self::WARN_ON_LEAVE             => array(
				'type'    => 'bool',
				'default' => false,
				'legacy'  => 'printess_warn_on_tab_change',
				'group'   => 'editor',
			),

			// Version 1's image URL import for preset form field values (W138); v1's box disabled it.
			self::IMPORT_IMAGE_URLS         => array(
				'type'         => 'bool',
				'default'      => true,
				'legacy'       => 'printess_image_autoupload_disabled',
				'legacy_shape' => 'checkbox_inverted',
				'group'        => 'editor',
			),
		);
	}

	/**
	 * Returns the keys belonging to one settings tab.
	 *
	 * Saving works per tab, so a form has to know exactly which keys it owns: a checkbox
	 * that is off is simply absent from the post, and without this list an unchecked box on
	 * one tab would be indistinguishable from a setting that lives on another tab.
	 *
	 * @param string $group Group name.
	 * @return string[]
	 */
	public static function keys_for_group( string $group ): array {
		$keys = array();

		foreach ( self::all() as $key => $definition ) {
			if ( ( $definition['group'] ?? '' ) === $group ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/**
	 * Returns one setting definition.
	 *
	 * @param string $key Setting key.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $key ): ?array {
		$all = self::all();

		return $all[ $key ] ?? null;
	}

	/**
	 * Returns the WordPress option name for a setting key.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function option_name( string $key ): string {
		return self::OPTION_PREFIX . $key;
	}
}
