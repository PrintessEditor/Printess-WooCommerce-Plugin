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
 * Switching back: version 2's settings, written where version 1 reads them.
 */

namespace Printess\EditorV2\Engine;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Pricing\Price_Config;
use Printess\EditorV2\Product\Preselected_Fields;
use Printess\EditorV2\Product\Legacy_Product_Meta;
use Printess\EditorV2\Product\Merge_Templates;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Settings;
use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Settings\V1_Importer;

/**
 * The mirror of the import into version 2 (V1_Importer), run when the merchant switches back.
 *
 * Version 2 reads version 1's keys and never writes them while it runs. So whatever the merchant
 * set up or changed under version 2 is invisible to version 1 until it is copied back, and a
 * product created under version 2 looks unconfigured (W116).
 *
 * Rules:
 * - Only what version 2 holds **itself** is copied: an option version 2 stored, a product's own
 *   version 2 meta. A version 1 value the merchant never touched under version 2 stays as it is.
 * - Only a value that differs is written, and an empty value never is. Nothing is deleted.
 * - What is overwritten is kept in `printess_engine_reverse_backup`, so a switch back made by
 *   mistake can be undone by hand.
 * - Settings version 1 has no place for (print settings, prices, book and SlimUi settings, merge
 *   templates beyond three) are listed as not available in version 1.
 */
final class Reverse_Import {

	/**
	 * Option holding what the last reverse import overwrote.
	 */
	public const BACKUP_OPTION = 'printess_engine_reverse_backup';

	/**
	 * Version 2 product settings with a version 1 place, and the version 2-only ones by label.
	 */
	private const COPIED = array(
		Meta_Keys::TEMPLATE_NAME,
		Meta_Keys::DROPSHIPPING,
		Meta_Keys::MERGE_TEMPLATES,
		Meta_Keys::PAGE_COUNT_OPTION,
		Meta_Keys::RECORD_COUNT_QUANTITY,
		Meta_Keys::PRICE_CONFIG,
		Meta_Keys::CART_REDIRECT_PAGE,
		Meta_Keys::EDITOR_THEME,
	);

	/**
	 * Version 2 settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings|null $settings Version 2 settings; the real ones by default.
	 */
	public function __construct( ?Settings $settings = null ) {
		$this->settings = $settings ?? new Settings();
	}

	/**
	 * Everything a switch back would write, and what it cannot.
	 *
	 * @return array{options: array<int, array<string, mixed>>, products: array<int, array<string, mixed>>, unavailable: array<string, int>}
	 */
	public function plan(): array {
		return array(
			'options'     => $this->option_writes(),
			'products'    => $this->product_writes(),
			'unavailable' => $this->unavailable(),
		);
	}

	/**
	 * Writes a plan, keeping what it overwrites.
	 *
	 * @param array{options: array<int, array<string, mixed>>, products: array<int, array<string, mixed>>} $plan From plan().
	 * @return int Number of values written.
	 */
	public function apply( array $plan ): int {
		$backup  = array(
			'time'     => gmdate( 'c' ),
			'options'  => array(),
			'products' => array(),
		);
		$written = 0;

		foreach ( $plan['options'] as $write ) {
			$backup['options'][ $write['option'] ] = get_option( $write['option'], null );
			update_option( $write['option'], $write['to'] );
			++$written;
		}

		foreach ( $plan['products'] as $write ) {
			$backup['products'][] = array(
				'id'    => $write['id'],
				'key'   => $write['field'],
				'value' => metadata_exists( 'post', $write['id'], $write['field'] ) ? get_post_meta( $write['id'], $write['field'], true ) : null,
			);
			// Slashed, because WordPress unslashes what it stores: a JSON value keeps its escapes.
			update_post_meta( $write['id'], $write['field'], wp_slash( $write['to'] ) );
			++$written;
		}

		if ( $written > 0 ) {
			update_option( self::BACKUP_OPTION, $backup, false );
		}

		return $written;
	}

	/**
	 * Shop settings version 2 stored that version 1 holds differently.
	 *
	 * @return array<int, array{label: string, option: string, from: mixed, to: string, secret: bool}>
	 */
	private function option_writes(): array {
		$writes = array();

		foreach ( ( new V1_Importer( $this->settings ) )->rows() as $row ) {
			if ( ! $row['occupied'] ) {
				continue;
			}

			$key     = (string) $row['key'];
			$current = $this->settings->get( $key );

			// Already what version 1 holds, read the way version 2 reads it.
			if ( $row['found'] && wp_json_encode( $this->settings->normalized( $key, $row['value'] ) ) === wp_json_encode( $current ) ) {
				continue;
			}

			$to = $this->to_v1_option( $key, $current, $row['raw'] );

			// For version 1's checkboxes `''` is "off" (W133), elsewhere nothing to write.
			$shaped = isset( Defaults::get( $key )['legacy_shape'] );

			if ( null === $to || ( '' === $to && ! $shaped ) ) {
				continue;
			}

			$writes[] = array(
				'label'  => (string) $row['label'],
				'option' => (string) $row['source'],
				'from'   => $row['raw'],
				'to'     => $to,
				'secret' => (bool) $row['secret'],
			);
		}

		return $writes;
	}

	/**
	 * A version 2 setting value in version 1's shape.
	 *
	 * @param string $key     Version 2 setting key.
	 * @param mixed  $value   Version 2 value.
	 * @param mixed  $v1_raw  What version 1 holds now.
	 * @return string|null Null when version 1 has no equivalent to write.
	 */
	private function to_v1_option( string $key, $value, $v1_raw ): ?string {
		switch ( $key ) {
			case Defaults::EDITOR_DOMAIN:
				// Version 1 keeps a whole embed URL; only its host is this setting.
				$url = trim( (string) $v1_raw );
				$old = (string) wp_parse_url( $url, PHP_URL_HOST );

				return '' !== $old ? (string) preg_replace( '#^(https?://)' . preg_quote( $old, '#' ) . '#i', '${1}' . (string) $value, $url ) : null;

			case Defaults::APPROVE_BEFORE_PRODUCTION:
				return $value ? 'manual' : 'auto';

			case Defaults::DEFAULT_DROPSHIPPING:
				return (string) self::dropshipping_id( is_array( $value ) ? $value : array(), -1 );

			case Defaults::GLOBAL_FORM_FIELDS:
				return self::v1_user_fields( is_array( $value ) ? $value : array(), $v1_raw );

			case Defaults::IMPORT_IMAGE_URLS:
				// Version 1's box disabled the import (W138).
				return $value ? '' : 'on';

			default:
				if ( is_bool( $value ) ) {
					return $value ? 'on' : '';
				}

				return is_scalar( $value ) ? (string) $value : null;
		}
	}

	/**
	 * The shop-wide form fields as version 1's "Push user fields" list, or null (W131).
	 *
	 * Only what version 1 can say: a row that fills the form field version 1 would have filled
	 * for a user key, and an ACF row whose form field is the field's label (or name, with "Use
	 * names instead of labels"). Fixed values and renamed fields have no place there. A list
	 * that says `all` already pushes everything and is left alone.
	 *
	 * @param array<int, array<string, string>> $rows   Version 2 rows.
	 * @param mixed                             $v1_raw Version 1's list now.
	 * @return string|null
	 */
	private static function v1_user_fields( array $rows, $v1_raw ): ?string {
		if ( preg_match( '/(^|[,\s])all([,\s]|$)/i', (string) $v1_raw ) ) {
			return null;
		}

		$names   = 'on' === get_option( 'printess_use_acf_name_instead_of_label', '' );
		$labels  = Preselected_Fields::acf_user_fields();
		$entries = array();

		foreach ( Preselected_Fields::sanitize_rows( $rows ) as $row ) {
			$variable = (string) ( $row['variable'] ?? '' );

			foreach ( Preselected_Fields::V1_USER_FIELDS as $key => list( $form_field, $reads ) ) {
				if ( $form_field === $row['name'] && $reads === $variable ) {
					$entries[] = $key;
				}
			}

			if ( 0 === strpos( $variable, Preselected_Fields::ACF_PREFIX ) ) {
				$field = substr( $variable, strlen( Preselected_Fields::ACF_PREFIX ) );
				$key   = $names ? $field : ( $labels[ $field ] ?? '' );

				if ( '' !== $key && $key === $row['name'] ) {
					$entries[] = $key;
				}
			}
		}

		return array() === $entries ? null : implode( ', ', array_unique( $entries ) );
	}

	/**
	 * Product settings version 2 holds itself that version 1 holds differently.
	 *
	 * @return array<int, array{id: int, product: string, label: string, field: string, from: string, to: string}>
	 */
	private function product_writes(): array {
		$writes   = array();
		$products = new Product_Settings();
		$merge    = new Merge_Templates( $products );
		$default  = (array) $this->settings->get( Defaults::DEFAULT_DROPSHIPPING );

		foreach ( $this->products_with( self::COPIED ) as $id ) {
			$variation = 'product_variation' === get_post_type( $id );
			$own       = static fn( string $key ) => metadata_exists( 'post', $id, $key ) ? get_post_meta( $id, $key, true ) : null;
			$wanted    = array();

			$template = $own( Meta_Keys::TEMPLATE_NAME );

			// A version 1 merge-template variation names a merge template in that field, not its own.
			if ( is_string( $template ) && '' !== trim( $template ) && 'on' !== get_post_meta( $id, Legacy_Product_Meta::MERGE_FLAG, true ) ) {
				$wanted[ $variation ? 'printess_template_name' : 'printess_template' ] = array( __( 'Template', 'printess-editor' ), trim( $template ) );
			}

			$dropshipping = $own( Meta_Keys::DROPSHIPPING );

			if ( is_array( $dropshipping ) && isset( $dropshipping['mode'] ) ) {
				// "Shop default" has no version 1 counterpart on a product; what it meant is written.
				$wanted['printess_dropshipping'] = array(
					__( 'Dropshipping', 'printess-editor' ),
					(string) ( 'none' === $dropshipping['mode'] ? self::dropshipping_id( $default, -1 ) : self::dropshipping_id( $dropshipping, -1 ) ),
				);
			}

			if ( null !== $own( Meta_Keys::MERGE_TEMPLATES ) ) {
				$names = array_values( array_filter( wp_list_pluck( $merge->normalize( $own( Meta_Keys::MERGE_TEMPLATES ) ), 'templateName' ) ) );

				foreach ( array_slice( $names, 0, 3 ) as $index => $name ) {
					/* translators: %d: merge template slot, 1 to 3. */
					$wanted[ 'printess_merge_template_' . ( $index + 1 ) ] = array( sprintf( __( 'Merge template %d', 'printess-editor' ), $index + 1 ), (string) $name );
				}
			}

			$records = $own( Meta_Keys::RECORD_COUNT_QUANTITY );

			if ( null !== $records ) {
				$wanted['printess_use_record_count_as_quantity'] = array( __( 'Record count is quantity', 'printess-editor' ), in_array( $records, array( 'yes', '1', 1, true ), true ) ? 'yes' : '' );
			}

			$usage = $this->item_usage( $id, $own( Meta_Keys::PRICE_CONFIG ) );

			if ( null !== $usage ) {
				$wanted['printess_item_usage'] = array( __( 'Item Usage', 'printess-editor' ), $usage );
			}

			$redirect = $own( Meta_Keys::CART_REDIRECT_PAGE );

			// "WooCommerce's setting" is no value in version 1, and the import never deletes.
			if ( is_string( $redirect ) && '' !== trim( $redirect ) && Product_Settings::NO_VALUE !== $redirect ) {
				$wanted['printess_cart_redirect_page'] = array( __( 'Redirect page', 'printess-editor' ), trim( $redirect ) );
			}

			$theme = $own( Meta_Keys::EDITOR_THEME );

			if ( is_string( $theme ) && '' !== trim( $theme ) && Product_Settings::NO_VALUE !== $theme ) {
				$wanted['printess_editor_theme'] = array( __( 'Editor theme', 'printess-editor' ), trim( $theme ) );
			}

			$count = $own( Meta_Keys::PAGE_COUNT_OPTION );

			if ( is_scalar( $count ) && '' !== trim( (string) $count ) ) {
				$wanted['printess_page_count_option'] = array( __( 'Page count option', 'printess-editor' ), trim( (string) $count ) );
			}

			foreach ( $wanted as $meta_key => list( $label, $to ) ) {
				$from = get_post_meta( $id, $meta_key, true );
				$from = is_scalar( $from ) ? html_entity_decode( (string) $from, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';

				if ( '' === $to || $from === $to ) {
					continue;
				}

				$writes[] = array(
					'id'      => $id,
					'product' => (string) get_the_title( $id ),
					'label'   => $label,
					'field'   => $meta_key,
					'from'    => $from,
					'to'      => $to,
				);
			}
		}

		return $writes;
	}

	/**
	 * A product's prices per item as version 1's "Item Usage", or null when there is nothing to write.
	 *
	 * Version 1 had no labels, so they stay behind. When version 1's own value already prices the
	 * same fields at the same prices, it is kept as it is.
	 *
	 * @param int   $id     Product or variation id.
	 * @param mixed $stored Version 2's own price configuration, null when there is none.
	 * @return string|null
	 */
	private function item_usage( int $id, $stored ): ?string {
		if ( null === $stored ) {
			return null;
		}

		$units = Price_Config::sanitize( is_string( $stored ) ? json_decode( $stored, true ) : $stored )['pricePerUnit'];

		if ( array() === $units ) {
			return null;
		}

		$plain   = static fn( array $entries ): array => array_map( static fn( $unit ) => array( (string) $unit['name'], (float) $unit['price'] ), $entries );
		$current = get_post_meta( $id, 'printess_item_usage', true );
		$v1      = Legacy_Product_Meta::price_config_from_item_usage( $current );

		if ( null !== $v1 && $plain( $v1['pricePerUnit'] ) === $plain( $units ) ) {
			return is_string( $current ) ? $current : null;
		}

		return (string) wp_json_encode(
			array_map(
				static fn( $unit ) => array(
					'formFieldName' => $unit['name'],
					'pricePerUsage' => $unit['price'],
				),
				$units
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * Whether a price configuration charges for more than version 1's "Item Usage" can hold.
	 *
	 * @param mixed $stored Stored configuration.
	 * @return bool
	 */
	private static function beyond_item_usage( $stored ): bool {
		$config = Price_Config::sanitize( is_string( $stored ) ? json_decode( $stored, true ) : $stored );

		return 0.0 !== $config['pricePerPage'] || array() !== $config['formFieldPrices'];
	}

	/**
	 * Version 2-only product settings in use, by label, with the number of products.
	 *
	 * @return array<string, int>
	 */
	private function unavailable(): array {
		$labels = array(
			Meta_Keys::PRINT_SETTING         => __( 'Print setting', 'printess-editor' ),
			Meta_Keys::PRICE_CONFIG          => __( 'Custom pricing', 'printess-editor' ),
			Meta_Keys::FORM_FIELDS           => __( 'Form fields shown in the cart', 'printess-editor' ),
			Meta_Keys::BOOK_SETTINGS_ENABLED => __( 'Photobook settings', 'printess-editor' ),
			Meta_Keys::SLIM_UI_ENABLED       => __( 'SlimUi', 'printess-editor' ),
		);
		$out    = array();

		foreach ( $labels as $key => $label ) {
			$ids = $this->products_with( array( $key ) );

			// Prices per item go to version 1 as "Item Usage"; only the rest has nowhere to go.
			if ( Meta_Keys::PRICE_CONFIG === $key ) {
				$ids = array_filter( $ids, static fn( $id ) => self::beyond_item_usage( get_post_meta( $id, $key, true ) ) );
			}

			$count = count( $ids );

			if ( $count > 0 ) {
				$out[ $label ] = $count;
			}
		}

		return $out;
	}

	/**
	 * Products and variations that have any of these meta keys themselves.
	 *
	 * @param string[] $keys Meta keys.
	 * @return int[]
	 */
	private function products_with( array $keys ): array {
		$ids = array();

		/*
		 * One query per key, merged here. A single meta query with OR across the keys makes
		 * WordPress join postmeta to itself once per key, and with five keys that join explodes
		 * (minutes on a shop with real product data, W126).
		 */
		foreach ( $keys as $key ) {
			$ids = array_merge(
				$ids,
				get_posts(
					array(
						'post_type'      => array( 'product', 'product_variation' ),
						'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
						'fields'         => 'ids',
						'posts_per_page' => -1,
						'no_found_rows'  => true,
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin only, on the Engine screen and once per switch; see PITFALLS W122.
						'meta_key'       => $key,
					)
				)
			);
		}

		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * A version 2 dropshipping value as version 1's bare id: a definition, 0 for the template's,
	 * or the given id for none.
	 *
	 * @param array<string, mixed> $value Version 2 value.
	 * @param int                  $none  What "none" and "off" become.
	 * @return int
	 */
	private static function dropshipping_id( array $value, int $none ): int {
		$mode = (string) ( $value['mode'] ?? 'none' );

		if ( 'dropshipping' === $mode && (int) ( $value['productDefinitionId'] ?? 0 ) > 0 ) {
			return (int) $value['productDefinitionId'];
		}

		return 'template' === $mode ? 0 : $none;
	}
}
