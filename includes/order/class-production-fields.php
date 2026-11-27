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
 * The production request fields version 1 sent, for templates and setups that rely on them.
 */

namespace Printess\EditorV2\Order;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Engine\Engine;
use WC_Order;
use WC_Order_Item;
use WC_Product;
use WP_Term;

/**
 * Builds what version 1 put into every produce request beyond the design itself.
 *
 * Templates bind late form fields by name, so a template made for version 1 may print
 * `ShippingName` on a packing slip or name its files after `itemSku`. A shop that switches must
 * get the same values under the same names (P81). Recorded on 1.6.98 by the legacy harness
 * (`production-*` goldens), and compared field by field in `tools/harness/payload-parity-test.php`.
 *
 * - form(): `vdp.form`, also sent as `orderMetaData`. Order reference, quantity and SKU, the
 *   order date, the product name, shipping, billing and the customer's saved shipping address,
 *   the parent product's categories and tags, the line's own visible meta (attributes as label and
 *   value name), YITH add-on values, and every attribute of the parent product. A name is used once:
 *   the first value wins. Names keep letters and digits only.
 * - output(): `outputType` and `outputSettings` from version 1's product and shop settings.
 * - output_files(): `outputFiles` from the product's `printess_output_files`, with `[[name]]`
 *   placeholders filled from the form.
 */
final class Production_Fields {

	/**
	 * The late-binding form fields of one order line.
	 *
	 * @param WC_Order        $order   Order.
	 * @param WC_Order_Item   $item    Order line.
	 * @param WC_Product|null $product The line's product or variation; null when deleted.
	 * @return array<string, string>
	 */
	public static function form( WC_Order $order, WC_Order_Item $item, ?WC_Product $product ): array {
		$sku  = $product ? (string) $product->get_sku() : '';
		$form = array(
			'orderId'      => (string) $order->get_id(),
			'lineItemId'   => (string) $item->get_id(),
			'sku'          => $sku,
			'itemQuantity' => (string) $item->get_quantity(),
			'itemSku'      => $sku,
		);

		$created = $order->get_date_created();

		if ( $created ) {
			$form['orderDate'] = $created->format( 'c' );
		}

		if ( $product ) {
			$form['productName'] = $product->get_name();
		}

		$addresses = array(
			'Shipping' => 'shipping',
			'Billing'  => 'billing',
		);

		foreach ( $addresses as $prefix => $type ) {
			$first = (string) $order->{"get_{$type}_first_name"}();
			$last  = (string) $order->{"get_{$type}_last_name"}();

			$form[ $prefix . 'FirstName' ] = $first;
			$form[ $prefix . 'LastName' ]  = $last;
			$form[ $prefix . 'Name' ]      = $first . ' ' . $last;
			$form[ $prefix . 'Address1' ]  = (string) $order->{"get_{$type}_address_1"}();
			$form[ $prefix . 'Address2' ]  = (string) $order->{"get_{$type}_address_2"}();
			$form[ $prefix . 'City' ]      = (string) $order->{"get_{$type}_city"}();
			$form[ $prefix . 'Company' ]   = (string) $order->{"get_{$type}_company"}();
			$form[ $prefix . 'Country' ]   = (string) $order->{"get_{$type}_country"}();
			$form[ $prefix . 'Province' ]  = (string) $order->{"get_{$type}_state"}();
			$form[ $prefix . 'Zip' ]       = (string) $order->{"get_{$type}_postcode"}();
			$form[ $prefix . 'Phone' ]     = (string) $order->{"get_{$type}_phone"}();
		}

		// The customer's saved shipping address, as their account holds it now.
		$customer = (int) $order->get_customer_id();

		if ( $customer > 0 ) {
			$saved = static fn( string $field ): string => (string) get_user_meta( $customer, 'shipping_' . $field, true );

			$form['CustomerFirstName'] = $saved( 'first_name' );
			$form['CustomerLastName']  = $saved( 'last_name' );
			$form['CustomerName']      = $saved( 'first_name' ) . ' ' . $saved( 'last_name' );
			$form['CustomerAddress1']  = $saved( 'address_1' );
			$form['CustomerAddress2']  = $saved( 'address_2' );
			$form['CustomerCity']      = $saved( 'city' );
			$form['CustomerCompany']   = $saved( 'company' );
			$form['CustomerCountry']   = $saved( 'country' );
			$form['CustomerPhone']     = $saved( 'phone' );
			$form['CustomerProvince']  = $saved( 'state' );
			$form['CustomerZip']       = $saved( 'postcode' );
		}

		$parent = $product ? self::parent_of( $product ) : null;

		$categories = $parent ? get_the_terms( $parent->get_id(), 'product_cat' ) : false;
		$categories = is_array( $categories ) ? $categories : array();
		$tags       = $parent ? get_the_terms( $parent->get_id(), 'product_tag' ) : false;
		$tags       = is_array( $tags ) ? $tags : array();

		$form['productCategories']    = implode( ',', wp_list_pluck( $categories, 'name' ) );
		$form['productCategorySlugs'] = implode( '_', wp_list_pluck( $categories, 'slug' ) );
		$form['productTags']          = implode( ',', wp_list_pluck( $tags, 'name' ) );
		$form['productTagSlugs']      = implode( '_', wp_list_pluck( $tags, 'slug' ) );

		$attributes = $parent ? self::attributes( $parent ) : array();

		foreach ( $item->get_meta_data() as $meta ) {
			$data = $meta->get_data();
			$key  = (string) $data['key'];

			if ( '_ywapo_meta_data' === $key ) {
				foreach ( self::yith_values( $data['value'] ) as $label => $value ) {
					self::add( $form, $label, $value );
				}

				continue;
			}

			if ( str_starts_with( $key, '_' ) || str_starts_with( $key, 'ywapo-' ) || 'printess-additional-settings' === $key || ! is_scalar( $data['value'] ) ) {
				continue;
			}

			$attribute = self::attribute( $attributes, $key );

			if ( null === $attribute ) {
				self::add( $form, $key, (string) $data['value'] );

				continue;
			}

			$index = is_array( $attribute['slugs'] ) ? array_search( (string) $data['value'], $attribute['slugs'], true ) : false;

			self::add( $form, $attribute['name'], false !== $index ? $attribute['values'][ $index ] : (string) $data['value'] );
		}

		// Every attribute of the product, its values joined; the line's own choice came first.
		foreach ( $attributes as $attribute ) {
			self::add( $form, $attribute['name'], implode( '_', $attribute['values'] ) );
		}

		return $form;
	}

	/**
	 * `outputType` and `outputSettings`, as version 1 sent them.
	 *
	 * Only for a shop that ran version 1 and has no print setting for the line: a print setting is
	 * version 2's way to say the same, and a shop that never had version 1 should get the
	 * template's own output, not version 1's defaults (PDF, 300 dpi, JPEG quality 90).
	 *
	 * The variation's parent decides, also when its value is empty; then the shop setting, then
	 * the built-in default. That is version 1's order.
	 *
	 * @param WC_Product|null $product       The line's product or variation.
	 * @param string          $print_setting The print setting this request carries, if any.
	 * @return array<string, mixed> Empty when nothing is to be sent.
	 */
	public static function output( ?WC_Product $product, string $print_setting ): array {
		if ( null === $product || '' !== $print_setting || ! Engine::has_v1_footprint() ) {
			return array();
		}

		$source = self::parent_of( $product );
		$dpi    = (int) $source->get_meta( 'printess_dpi', true );
		$type   = (string) $source->get_meta( 'printess_output_type', true );
		$jpeg   = (int) $source->get_meta( 'printess_jpg_compression', true );

		if ( '' === $type ) {
			$type = (string) get_option( 'printess_output_format', 'pdf' );
			$type = '' !== $type ? $type : 'pdf';
		}

		if ( $jpeg <= 0 ) {
			$jpeg = (int) get_option( 'printess_jpg_compression', '90' );
			$jpeg = $jpeg > 0 ? $jpeg : 90;
		}

		return array(
			'outputType'     => $type,
			'outputSettings' => array(
				'dpi'             => $dpi > 0 ? $dpi : 300,
				'jpegCompression' => $jpeg,
			),
		);
	}

	/**
	 * `outputFiles` from the product's own `printess_output_files` (a variation's own, not its
	 * parent's, as in version 1): a JSON object of document name → settings.
	 *
	 * @param WC_Product|null       $product The line's product or variation.
	 * @param array<string, string> $form    The form fields, for `[[name]]` placeholders.
	 * @return array<int, array<string, mixed>> Empty when the product has none.
	 */
	public static function output_files( ?WC_Product $product, array $form ): array {
		$config = $product ? json_decode( trim( (string) $product->get_meta( 'printess_output_files', true ) ), true ) : null;
		$files  = array();

		foreach ( is_array( $config ) ? $config : array() as $document => $settings ) {
			if ( ! is_array( $settings ) ) {
				continue;
			}

			$settings['documentName'] = $document;

			if ( isset( $settings['outputFileName'] ) && is_string( $settings['outputFileName'] ) ) {
				$settings['outputFileName'] = self::fill( $settings['outputFileName'], $form );
			}

			$files[] = $settings;
		}

		return $files;
	}

	/**
	 * Replaces `[[name]]` with the form field `name`, or with `name` itself when there is none.
	 *
	 * A single `]` inside a placeholder belongs to the name; an unterminated placeholder is
	 * dropped, as version 1 did.
	 *
	 * @param string                $text Text with placeholders.
	 * @param array<string, string> $form Form fields.
	 * @return string
	 */
	public static function fill( string $text, array $form ): string {
		$out    = '';
		$length = strlen( $text );
		$open   = false;
		$name   = '';

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $text[ $i ];

			if ( ! $open && '[' === $char && $i + 1 < $length && '[' === $text[ $i + 1 ] ) {
				$open = true;
				$name = '';
				++$i;
			} elseif ( $open && ']' === $char && $i + 1 < $length && ']' === $text[ $i + 1 ] ) {
				$open = false;
				$out .= array_key_exists( $name, $form ) ? (string) $form[ $name ] : $name;
				++$i;
			} elseif ( $open ) {
				$name .= $char;
			} else {
				$out .= $char;
			}
		}

		return $out;
	}

	/**
	 * A variation's parent, or the product itself.
	 *
	 * @param WC_Product $product Product.
	 * @return WC_Product
	 */
	private static function parent_of( WC_Product $product ): WC_Product {
		$parent = $product->get_parent_id() > 0 ? wc_get_product( $product->get_parent_id() ) : null;

		return $parent instanceof WC_Product ? $parent : $product;
	}

	/**
	 * A product's attributes: display name, value names and, for taxonomy attributes, the slugs.
	 *
	 * @param WC_Product $product A parent or simple product.
	 * @return array<string, array{name: string, values: string[], slugs: string[]|null}> By attribute key.
	 */
	private static function attributes( WC_Product $product ): array {
		$out = array();

		foreach ( $product->get_attributes() as $key => $attribute ) {
			if ( ! is_object( $attribute ) || ! method_exists( $attribute, 'get_terms' ) ) {
				continue;
			}

			$terms = $attribute->get_terms();

			if ( is_array( $terms ) ) {
				$terms = array_values( array_filter( $terms, static fn( $t ) => $t instanceof WP_Term ) );

				$out[ (string) $key ] = array(
					'name'   => wc_attribute_label( $attribute->get_name() ),
					'values' => wp_list_pluck( $terms, 'name' ),
					'slugs'  => wp_list_pluck( $terms, 'slug' ),
				);
			} else {
				$out[ (string) $key ] = array(
					'name'   => $attribute->get_name(),
					'values' => array_map( 'strval', (array) $attribute->get_options() ),
					'slugs'  => null,
				);
			}
		}

		return $out;
	}

	/**
	 * Finds the attribute an order line meta key belongs to.
	 *
	 * @param array<string, array{name: string, values: string[], slugs: string[]|null}> $attributes By key.
	 * @param string                                                                     $key        Meta key, `pa_size` or `attribute_pa_size`.
	 * @return array{name: string, values: string[], slugs: string[]|null}|null
	 */
	private static function attribute( array $attributes, string $key ): ?array {
		$candidates = array( $key );

		if ( str_starts_with( $key, 'attribute_' ) ) {
			$candidates[] = substr( $key, strlen( 'attribute_' ) );
		}

		foreach ( $candidates as $candidate ) {
			if ( isset( $attributes[ $candidate ] ) ) {
				return $attributes[ $candidate ];
			}
		}

		foreach ( $attributes as $attribute ) {
			if ( in_array( $attribute['name'], $candidates, true ) ) {
				return $attribute;
			}
		}

		return null;
	}

	/**
	 * Reads label → value pairs out of YITH WooCommerce Product Add-Ons' line meta.
	 *
	 * Each add-on is a list whose first entry, if an array, holds `display_label` and
	 * `display_value`; a value of the form "Label: value" keeps only the part after ": ".
	 *
	 * @param mixed $value The meta value of `_ywapo_meta_data`.
	 * @return array<string, string>
	 */
	private static function yith_values( $value ): array {
		$out = array();

		foreach ( is_array( $value ) ? $value : array() as $addon ) {
			$first = is_array( $addon ) ? reset( $addon ) : null;

			if ( ! is_array( $first ) || ! isset( $first['display_label'], $first['display_value'] ) ) {
				continue;
			}

			$shown = (string) $first['display_value'];
			$split = strpos( $shown, ': ' );

			$out[ (string) $first['display_label'] ] = false !== $split ? substr( $shown, $split + 2 ) : $shown;
		}

		return $out;
	}

	/**
	 * Adds a field under its name with everything but letters and digits removed, unless taken.
	 *
	 * @param array<string, string> $form  Form fields.
	 * @param string                $label Name before cleaning.
	 * @param string                $value Value.
	 * @return void
	 */
	private static function add( array &$form, string $label, string $value ): void {
		$name = (string) preg_replace( '/[^A-Za-z0-9]/', '', $label );

		if ( '' !== $name && ! array_key_exists( $name, $form ) ) {
			$form[ $name ] = $value;
		}
	}
}
