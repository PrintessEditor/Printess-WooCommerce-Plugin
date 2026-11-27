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
 * Global settings accessor.
 */

namespace Printess\EditorV2\Settings;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Order\Dropshipping;
use Printess\EditorV2\Product\Preselected_Fields;
use Printess\EditorV2\Support\Sanitizer;

/**
 * Reads and writes the plugin's global settings.
 *
 * Reads resolve in three steps: this plugin's own option, then the version 1 option
 * the setting replaces, then the declared default. That is what makes an upgrade from
 * version 1 painless without the two plugins writing to the same rows.
 */
final class Settings {

	/**
	 * Per-request memo of resolved values.
	 *
	 * @var array<string, mixed>
	 */
	private array $cache = array();

	/**
	 * Returns a setting value, normalized for its type.
	 *
	 * @param string $key Setting key, one of the Defaults constants.
	 * @return mixed
	 */
	public function get( string $key ) {
		if ( array_key_exists( $key, $this->cache ) ) {
			return $this->cache[ $key ];
		}

		$definition = Defaults::get( $key );

		if ( null === $definition ) {
			return null;
		}

		$raw = get_option( Defaults::option_name( $key ), null );

		if ( null === $raw || '' === $raw ) {
			$raw = $this->legacy_value( $definition );
		}

		// The default goes through the same normalizer as a stored value. Skipping it is how
		// `api.printess.com` reached the HTTP client without its scheme.
		$value = $this->normalize( null === $raw ? $definition['default'] : $raw, $definition );

		$this->cache[ $key ] = $value;

		return $value;
	}

	/**
	 * Returns a value as set() would store it, without storing it. For comparing a candidate
	 * value (version 1's, before a switch) with the stored one.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Raw value.
	 * @return mixed
	 */
	public function normalized( string $key, $value ) {
		$definition = Defaults::get( $key );

		return null === $definition ? $value : $this->normalize( $value, $definition );
	}

	/**
	 * Stores a setting value.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Raw value to normalize and store.
	 * @return void
	 */
	public function set( string $key, $value ): void {
		$definition = Defaults::get( $key );

		if ( null === $definition ) {
			return;
		}

		$normalized = $this->normalize( $value, $definition );

		/*
		 * A boolean is stored as `1` or `0`, never as `false`: WordPress writes `false` as an
		 * empty string, and get() reads an empty string as "not set", so a box that is on by
		 * default could never be switched off (W133).
		 */
		$stored = 'bool' === $definition['type'] ? ( $normalized ? '1' : '0' ) : $normalized;

		update_option( Defaults::option_name( $key ), $stored );

		$this->cache[ $key ] = $normalized;
	}

	/**
	 * Tells whether both tokens are present.
	 *
	 * Every Printess surface in the back office and on the storefront checks this
	 * first, so an unconfigured shop shows one clear message instead of failing calls.
	 *
	 * @return bool
	 */
	public function is_configured(): bool {
		return array() === $this->missing_tokens();
	}

	/**
	 * Returns which of the two tokens are missing.
	 *
	 * The two are worth reporting separately, because they fail in different places and a
	 * merchant who only sees "not configured" has no way to tell which half of their shop is
	 * broken. Without the service token the back office cannot read the Printess account and
	 * paid orders never reach production; without the shop token the editor cannot load in a
	 * customer's browser at all.
	 *
	 * @return string[] Any of `service` and `shop`, in that order.
	 */
	public function missing_tokens(): array {
		$missing = array();

		if ( '' === (string) $this->get( Defaults::SERVICE_TOKEN ) ) {
			$missing[] = 'service';
		}

		if ( '' === (string) $this->get( Defaults::SHOP_TOKEN ) ) {
			$missing[] = 'shop';
		}

		return $missing;
	}

	/**
	 * Returns the Printess backend API base URL, without a trailing slash.
	 *
	 * @return string
	 */
	public function api_base_url(): string {
		return (string) $this->get( Defaults::API_DOMAIN );
	}

	/**
	 * Returns the full editor loader URL.
	 *
	 * @return string
	 */
	public function editor_loader_url(): string {
		return $this->get( Defaults::EDITOR_DOMAIN ) . $this->version_path() . 'printess-editor/loader.js';
	}

	/**
	 * Returns the SlimUi loader URL.
	 *
	 * @return string
	 */
	public function slim_ui_loader_url(): string {
		return $this->get( Defaults::EDITOR_DOMAIN ) . $this->version_path() . 'slim-ui.js';
	}

	/**
	 * Builds the version segment of the loader URLs.
	 *
	 * `live` resolves to no segment at all, `nightly` to the nightly build, and
	 * `custom` to whatever the merchant typed, tolerating a value that already
	 * carries its own `v/` prefix.
	 *
	 * @return string Path segment starting and ending with a slash, or a single slash.
	 */
	private function version_path(): string {
		$version = (string) $this->get( Defaults::EDITOR_VERSION );

		if ( 'nightly' === $version ) {
			return '/v/nightly/';
		}

		if ( 'custom' === $version ) {
			$custom = trim( (string) $this->get( Defaults::EDITOR_CUSTOM_VERSION ), '/ ' );

			if ( '' === $custom ) {
				return '/';
			}

			return 0 === strpos( $custom, 'v/' ) ? '/' . $custom . '/' : '/v/' . $custom . '/';
		}

		return '/';
	}

	/**
	 * Reads the version 1 option a setting falls back to.
	 *
	 * @param array<string, mixed> $definition Setting definition.
	 * @return mixed Null when there is no legacy option or it is unset.
	 */
	private function legacy_value( array $definition ) {
		// One reading of version 1's shapes, shared with the import (W133).
		return V1_Importer::legacy_value( $definition );
	}

	/**
	 * Normalizes a raw value according to its declared type.
	 *
	 * @param mixed                $value      Raw value.
	 * @param array<string, mixed> $definition Setting definition.
	 * @return mixed
	 */
	private function normalize( $value, array $definition ) {
		switch ( $definition['type'] ) {
			case 'domain':
				$domain = Sanitizer::domain( (string) $value );

				return '' === $domain ? Sanitizer::domain( (string) $definition['default'] ) : $domain;

			case 'language':
				return Sanitizer::language( (string) $value );

			case 'pixels':
				return Sanitizer::pixels( $value );

			case 'bool':
				return Sanitizer::boolean( $value );

			case 'choice':
				$choices = $definition['choices'] ?? array();

				return in_array( $value, $choices, true ) ? $value : $definition['default'];

			case 'dropshipping':
				// The shop default: `none`, `dropshipping` or `template`; never a product's `off`.
				return Dropshipping::sanitize( Sanitizer::to_array( $value ), false );

			case 'form_fields':
				/*
				 * Version 1's "Push user fields" is text, with its ACF settings beside it; stored
				 * rows are a list (W131).
				 */
				if ( is_string( $value ) && '' !== trim( $value ) && null === json_decode( $value ) ) {
					return Preselected_Fields::from_v1( $value, get_option( 'printess_acf_field_mapping', '' ), 'on' === get_option( 'printess_use_acf_name_instead_of_label', '' ) );
				}

				return Preselected_Fields::sanitize_rows( Sanitizer::to_array( $value ) );

			case 'json':
				$decoded = Sanitizer::to_array( $value );

				return array() === $decoded ? $definition['default'] : $decoded;

			case 'password':
				return trim( (string) $value );

			case 'class_list':
				// Version 1's "additional button classes": separated by spaces.
				return implode( ' ', self::names( (string) $value ) );

			case 'name_list':
				// Version 1's ids and classes to hide: separated by commas.
				return implode( ', ', self::names( (string) $value ) );

			case 'html_id':
				return sanitize_html_class( trim( (string) $value ) );

			case 'minutes':
				return max( 0, min( Defaults::REMINDER_MAX_MINUTES, (int) ( is_numeric( $value ) ? $value : 0 ) ) );

			case 'textarea':
				return sanitize_textarea_field( (string) $value );

			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Splits a list of HTML ids or class names and drops anything that is not one.
	 *
	 * Spaces and commas both separate, so either way of writing the list works.
	 *
	 * @param string $value Raw list.
	 * @return string[]
	 */
	private static function names( string $value ): array {
		$names = array();

		foreach ( (array) preg_split( '/[\s,]+/', $value ) as $name ) {
			$name = sanitize_html_class( (string) $name );

			if ( '' !== $name && ! in_array( $name, $names, true ) ) {
				$names[] = $name;
			}
		}

		return $names;
	}
}
