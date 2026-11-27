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
 * Where every version 1 product setting is translated into version 2's.
 */

namespace Printess\EditorV2\Product;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a version 2 product setting out of whatever version 1 stored.
 *
 * Version 2 owns `_printess_v2_*` product meta and falls back to version 1's key when it has
 * no value of its own. That fallback is not an import step a merchant has to run: a product
 * configured years ago under version 1 stays personalizable the moment version 2 is
 * activated, and the product screen shows the template it is actually using rather than an
 * empty field that would overwrite it on the next save.
 *
 * The rule this class exists to enforce:
 *
 * > **Every Printess product setting is declared here, including the ones with no version 1
 * > counterpart.** A setting that is not in {@see self::map()} silently loses its history.
 *
 * `map()` is therefore a complete statement, not a list of the interesting cases: keys with
 * nothing to inherit carry an empty alias list and a comment saying why. Adding a setting to
 * {@see Meta_Keys} without adding it here is the mistake this file is shaped to make obvious.
 *
 * Some settings cannot be a plain key alias because version 1 stored a different shape —
 * three numbered fields where version 2 has one list, a sentinel number where version 2 has
 * a mode. Those declare a `shape` and are converted on read, so the difference stays in this
 * file instead of leaking into every consumer.
 *
 * @package PrintessEditorV2
 */
final class Legacy_Product_Meta {

	/**
	 * Version 1's per-variation "Is merge template" checkbox, stored as `on` when ticked.
	 *
	 * A ticked variation's `printess_template_name` was not its template: version 1 loaded
	 * the parent's template and merged the variation's into it, after the parent's own merge
	 * templates. Read as a plain override, the variation would open the merge template on
	 * its own.
	 */
	public const MERGE_FLAG = 'printess_template_is_merge_template';

	/**
	 * Version 1 key of the variation's template name, which a ticked {@see self::MERGE_FLAG}
	 * turns into a merge template.
	 */
	private const VARIATION_TEMPLATE = 'printess_template_name';

	/**
	 * Version 1 product meta, declared per version 2 key.
	 *
	 * `keys` is tried in order, nearest meaning first. `shape` names the conversion applied
	 * to the raw value or values; `scalar` takes the first key that has a value.
	 *
	 * @return array<string, array{keys: string[], shape: string}>
	 */
	public static function map(): array {
		return array(

			/*
			 * Version 1 kept the template on the parent under one name and on variations
			 * under another, so both are tried at every level.
			 */
			Meta_Keys::TEMPLATE_NAME                  => array(
				'keys'  => array( 'printess_template_name', 'printess_template' ),
				'shape' => 'scalar',
			),
			Meta_Keys::DROPSHIPPING                   => array(
				'keys'  => array( 'printess_dropshipping' ),
				'shape' => 'dropshipping',
			),

			/*
			 * Three numbered fields on the parent. A variation flagged with
			 * {@see self::MERGE_FLAG} adds its own template to them; see {@see self::read()}.
			 */
			Meta_Keys::MERGE_TEMPLATES                => array(
				'keys'  => array( 'printess_merge_template_1', 'printess_merge_template_2', 'printess_merge_template_3' ),
				'shape' => 'list',
			),

			/*
			 * Version 1 had no per-product print setting; it produced everything with the
			 * account default.
			 */
			Meta_Keys::PRINT_SETTING                  => array(
				'keys'  => array(),
				'shape' => 'scalar',
			),

			/*
			 * `printess_custom_formfield_mappings` looks related but is not the same setting.
			 * It is version 1's free-text variant-attribute mapping, which version 2 replaces
			 * with a real picker over `/template/formFields/list`. Carrying the text across
			 * would import its syntax errors as well, so it is migrated deliberately in the
			 * step that builds that screen, not silently on read.
			 */
			Meta_Keys::FORM_FIELDS                    => array(
				'keys'  => array(),
				'shape' => 'list',
			),

			/*
			 * Version 1 had no price rules, only "Item Usage": a JSON list of form fields
			 * priced per item. It becomes the configuration's `pricePerUnit`.
			 */
			Meta_Keys::PRICE_CONFIG                   => array(
				'keys'  => array( 'printess_item_usage' ),
				'shape' => 'item_usage',
			),

			// Version 1's "Editor Theme": a Printess theme name, over the shop's default (W129).
			Meta_Keys::EDITOR_THEME                   => array(
				'keys'  => array( 'printess_editor_theme' ),
				'shape' => 'scalar',
			),

			// Version 1's "Redirect page": a page slug, read the same way (Cart_Redirect, W128).
			Meta_Keys::CART_REDIRECT_PAGE             => array(
				'keys'  => array( 'printess_cart_redirect_page' ),
				'shape' => 'scalar',
			),

			// Version 1's "Record count is quantity": `yes` or empty, a product setting.
			Meta_Keys::RECORD_COUNT_QUANTITY          => array(
				'keys'  => array( 'printess_use_record_count_as_quantity' ),
				'shape' => 'scalar',
			),

			/*
			 * Version 1 never showed the page count on a cart line. Its similarly named
			 * `printess_page_count_option` is something else: the attribute that holds a
			 * book's page count, which belongs to the photobook step.
			 */
			Meta_Keys::SHOW_PAGE_COUNT                => array(
				'keys'  => array(),
				'shape' => 'scalar',
			),

			/*
			 * Photobook settings were global in version 1.
			 */
			Meta_Keys::BOOK_SETTINGS                  => array(
				'keys'  => array(),
				'shape' => 'scalar',
			),
			Meta_Keys::BOOK_SETTINGS_ENABLED          => array(
				'keys'  => array(),
				'shape' => 'scalar',
			),
			Meta_Keys::BOOK_INSIDE_PAGE_COUNT         => array(
				'keys'  => array(),
				'shape' => 'scalar',
			),
			Meta_Keys::BOOK_INSIDE_PAGE_COUNT_ENABLED => array(
				'keys'  => array(),
				'shape' => 'scalar',
			),
			Meta_Keys::PHOTOBOOK_THEME                => array(
				'keys'  => array(),
				'shape' => 'scalar',
			),

			/*
			 * The variation attribute whose value is the book's page count. Version 1 stored
			 * the attribute's name, which is what version 2 stores too.
			 */
			Meta_Keys::PAGE_COUNT_OPTION              => array(
				'keys'  => array( 'printess_page_count_option' ),
				'shape' => 'scalar',
			),

			/*
			 * Version 1's `printess_ui_version` (`classical` or `bcui`) chooses the editor's
			 * own interface, which is not what SlimUi is. There is no version 1 SlimUi
			 * setting to inherit.
			 */
			Meta_Keys::SLIM_UI_ENABLED                => array(
				'keys'  => array(),
				'shape' => 'scalar',
			),
			Meta_Keys::SLIM_UI_MERGE_TEMPLATE         => array(
				'keys'  => array(),
				'shape' => 'scalar',
			),
			Meta_Keys::SLIM_UI_FEATURES               => array(
				'keys'  => array(),
				'shape' => 'list',
			),
		);
	}

	/**
	 * Reads one version 2 setting from version 1's storage, for a single product.
	 *
	 * @param int    $product_id Product or variation id. No parent fallback happens here;
	 *                           that belongs to {@see Product_Settings}.
	 * @param string $key        One of the Meta_Keys product constants.
	 * @return mixed Null when version 1 stored nothing for this product.
	 */
	public function read( int $product_id, string $key ) {
		$declaration = self::map()[ $key ] ?? null;

		if ( null === $declaration || array() === $declaration['keys'] ) {
			return null;
		}

		if ( $this->is_merge_variation( $product_id ) ) {
			if ( Meta_Keys::TEMPLATE_NAME === $key ) {
				return null;
			}

			if ( Meta_Keys::MERGE_TEMPLATES === $key ) {
				return $this->merge_variation_list( $product_id );
			}
		}

		$values = array();

		foreach ( $declaration['keys'] as $legacy_key ) {
			$value = $this->unwrap( get_post_meta( $product_id, $legacy_key, true ), $legacy_key );

			if ( null !== $value && '' !== $value && array() !== $value ) {
				$values[] = $value;
			}
		}

		if ( array() === $values ) {
			return null;
		}

		if ( 'list' === $declaration['shape'] ) {
			return $values;
		}

		if ( 'dropshipping' === $declaration['shape'] ) {
			return self::product_dropshipping_from_id( $values[0] );
		}

		if ( 'item_usage' === $declaration['shape'] ) {
			return self::price_config_from_item_usage( $values[0] );
		}

		/*
		 * Version 1 saved variation template names through `esc_attr()`, so "Size & Color"
		 * is stored as "Size &amp; Color" and would name a template that does not exist.
		 */
		if ( Meta_Keys::TEMPLATE_NAME === $key && is_string( $values[0] ) ) {
			return html_entity_decode( $values[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}

		return $values[0];
	}

	/**
	 * Version 1's "Item Usage" as a version 2 price configuration, or null when it prices nothing.
	 *
	 * Version 1 accepted two forms and read both in one loop on the server: a list of
	 * `{formFieldName, pricePerUsage}` and an object of `{"<field>": price}`. A price that is not
	 * a number was skipped, as there.
	 *
	 * @param mixed $raw Stored value, the JSON text as version 1 saved it.
	 * @return array<string, mixed>|null
	 */
	public static function price_config_from_item_usage( $raw ): ?array {
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$units   = array();

		foreach ( is_array( $decoded ) ? $decoded : array() as $key => $value ) {
			if ( is_array( $value ) && isset( $value['formFieldName'], $value['pricePerUsage'] ) && is_scalar( $value['formFieldName'] ) && is_numeric( $value['pricePerUsage'] ) ) {
				$units[] = array(
					'name'  => (string) $value['formFieldName'],
					'price' => (float) $value['pricePerUsage'],
				);
			} elseif ( is_string( $key ) && is_numeric( $value ) ) {
				$units[] = array(
					'name'  => $key,
					'price' => (float) $value,
				);
			}
		}

		return array() === $units ? null : array( 'pricePerUnit' => $units );
	}

	/**
	 * Whether version 1 marked this variation's template as a merge template.
	 *
	 * @param int $product_id Product or variation id.
	 * @return bool
	 */
	private function is_merge_variation( int $product_id ): bool {
		return 'on' === get_post_meta( $product_id, self::MERGE_FLAG, true )
			&& 'product_variation' === get_post_type( $product_id );
	}

	/**
	 * Version 1's merge list for a flagged variation: the parent's, then the variation's own.
	 *
	 * Version 2 stores the variation's list in full rather than as an addition, so the
	 * parent's entries are copied in here; an empty variation list inherits the parent's.
	 *
	 * @param int $variation_id Variation id.
	 * @return string[]|null Raw version 1 values, null when there is nothing to merge.
	 */
	private function merge_variation_list( int $variation_id ): ?array {
		$parent = $this->read( (int) wp_get_post_parent_id( $variation_id ), Meta_Keys::MERGE_TEMPLATES );
		$values = is_array( $parent ) ? $parent : array();
		$own    = $this->unwrap( get_post_meta( $variation_id, self::VARIATION_TEMPLATE, true ), self::VARIATION_TEMPLATE );

		if ( is_string( $own ) && '' !== trim( $own ) ) {
			$values[] = html_entity_decode( $own, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}

		return array() === $values ? null : $values;
	}

	/**
	 * Converts version 1's **shop-level** dropshipping id into version 2's shop default.
	 *
	 * Version 1's shop setting was "Overwrite product drop shipper in case of template mode":
	 * -2 "do not use dropshipping override", -1 "no dropshipping", 0 "use template settings",
	 * anything positive a product definition. Version 2's shop default is what a product
	 * without a setting of its own uses; the products that relied on version 1's override are
	 * mapped to "shop default" by {@see self::product_dropshipping_from_id()}, so the two
	 * together ship exactly what version 1 shipped.
	 *
	 * @param mixed $raw Raw version 1 value.
	 * @return array<string, mixed>
	 */
	public static function dropshipping_from_id( $raw ): array {
		$id = is_numeric( $raw ) ? (int) $raw : -2;

		if ( 0 === $id ) {
			return array(
				'mode'                => 'template',
				'productDefinitionId' => null,
			);
		}

		if ( $id > 0 ) {
			return array(
				'mode'                => 'dropshipping',
				'productDefinitionId' => $id,
			);
		}

		return array(
			'mode'                => 'none',
			'productDefinitionId' => null,
		);
	}

	/**
	 * Converts version 1's **product** dropshipping id into version 2's product setting.
	 *
	 * Version 1 resolved a line like this (`printess_order_item_get_dropship_product_definition_id`):
	 * the product's -1 meant no dropshipping, whatever the shop setting said; its 0 meant "use
	 * template settings" — unless the shop setting was anything but -2, which then replaced it;
	 * a positive id was a product definition. So:
	 *
	 * - -1 (and -2) → `off`: never dropshipped, also when the shop default is set;
	 * - 0 → `none` (the shop default) when version 1's shop setting was set, which reproduces
	 *   version 1's override; otherwise `template`;
	 * - a positive id → `dropshipping` with it;
	 * - nothing stored → `none`.
	 *
	 * Reading -1 as "no setting" instead would ship every product a merchant had excluded the
	 * day a shop default exists (merchant's decision, 2026-10-06).
	 *
	 * @param mixed $raw Raw version 1 product value.
	 * @return array<string, mixed>
	 */
	public static function product_dropshipping_from_id( $raw ): array {
		if ( ! is_numeric( $raw ) ) {
			return array(
				'mode'                => 'none',
				'productDefinitionId' => null,
			);
		}

		$id = (int) $raw;

		if ( $id < 0 ) {
			return array(
				'mode'                => 'off',
				'productDefinitionId' => null,
			);
		}

		if ( 0 === $id ) {
			$shop = get_option( 'printess_system_default_dropshipping', '' );

			return array(
				'mode'                => is_numeric( $shop ) && -2 !== (int) $shop ? 'none' : 'template',
				'productDefinitionId' => null,
			);
		}

		return array(
			'mode'                => 'dropshipping',
			'productDefinitionId' => $id,
		);
	}

	/**
	 * Unwraps a version 1 value that was stored as an array instead of a bare value.
	 *
	 * Version 1 sometimes wrote `array( 'printess_template' => 'Name' )` rather than the
	 * name itself — its own reader guards against this and logs an error when it happens, so
	 * it is a shape that exists in live databases rather than a theoretical one. Without
	 * this the value would reach a string cast as "Array", and the product would try to
	 * personalize with a template of that name.
	 *
	 * @param mixed  $value      Stored value.
	 * @param string $legacy_key Key it was read from, which is also the key used inside the array.
	 * @return mixed
	 */
	private function unwrap( $value, string $legacy_key ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		return $value[ $legacy_key ] ?? null;
	}
}
