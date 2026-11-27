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
 * Maps a product's attributes to the names a Printess template knows them by.
 */

namespace Printess\EditorV2\Product;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Compat\Multilingual;
use WC_Product;
use WC_Product_Attribute;
use WP_Term;

/**
 * Describes a product's attributes in the two vocabularies that have to meet.
 *
 * The product page speaks in form inputs — `attribute_pa_size` with the value `a4`. A template
 * speaks in form field names and list entries — `Size` with the value `A4`. This class holds
 * the translation between them, so the browser can do both directions of step 04 without
 * asking the server again:
 *
 * - **shop → editor:** read the page's inputs, look them up, send `{name, value}`;
 * - **editor → shop:** look up the editor's `{name, value}`, set the page's inputs.
 *
 * Names and values are always taken from the **default language** (pitfall P10). The input
 * side — group and option ids — is taken from the product actually being rendered, because
 * those are what the page's form contains.
 *
 * Attributes come in two kinds, and they differ exactly where this matters:
 *
 * | | Taxonomy (`pa_size`) | Local ("Size", typed on the product) |
 * |---|---|---|
 * | form input | `attribute_pa_size` | `attribute_size` |
 * | option id  | term slug | the option text itself |
 * | name       | the attribute's stored label | the attribute's name on the product |
 * | value      | term name | the option text |
 *
 * Nothing here is personal, so all of it may be printed into a cached page.
 */
final class Option_Map {

	/**
	 * Builds the option map for every attribute a variation is chosen by.
	 *
	 * All groups and all options, not just the ones currently selected: the editor may switch
	 * to any of them, and the browser must be able to look that up.
	 *
	 * @param WC_Product $product Product being rendered; a variation is resolved to its parent.
	 * @return array<int, array{groupId: string, optionId: string, name: string, value: string}>
	 */
	public function for_product( WC_Product $product ): array {
		$map = array();

		foreach ( $this->groups( $product, true ) as $group ) {
			foreach ( $group['options'] as $option ) {
				$map[] = array(
					'groupId'  => $group['input'],
					'optionId' => $option['id'],
					'name'     => $group['name'],
					'value'    => $option['name'],
				);
			}
		}

		return $map;
	}

	/**
	 * The variation attributes with their values, grouped, in the default language.
	 *
	 * What the product screen checks against a template: one entry per option group, with every
	 * value the product offers, in the order the merchant set them.
	 *
	 * @param WC_Product $product Product.
	 * @return array<int, array{name: string, values: string[]}>
	 */
	public function options( WC_Product $product ): array {
		$options = array();

		foreach ( $this->groups( $product, true ) as $group ) {
			$options[] = array(
				'name'   => $group['name'],
				'values' => array_values(
					array_map(
						static function ( array $option ): string {
							return $option['name'];
						},
						$group['options']
					)
				),
			);
		}

		return $options;
	}

	/**
	 * The default-language names of the attributes a variation is chosen by.
	 *
	 * Used to keep a preselected form field from overriding a variant option: the variant
	 * always wins, because it decides what is actually bought.
	 *
	 * @param WC_Product $product Product.
	 * @return string[]
	 */
	public function group_names( WC_Product $product ): array {
		return array_values(
			array_unique(
				array_map(
					static function ( array $group ): string {
						return $group['name'];
					},
					$this->groups( $product, true )
				)
			)
		);
	}

	/**
	 * The attributes that describe the product without choosing a variation — "Material".
	 *
	 * These are what a `property.<id>` preselected field reads from.
	 *
	 * @param WC_Product $product Product.
	 * @return array<int, array{id: string, label: string}>
	 */
	public function property_groups( WC_Product $product ): array {
		$groups = array();

		foreach ( $this->groups( $product, false ) as $group ) {
			$groups[] = array(
				'id'    => $group['id'],
				'label' => $group['name'],
			);
		}

		return $groups;
	}

	/**
	 * Reads a property's value, in the default language.
	 *
	 * Several options become one comma-separated value, which is how a product page shows
	 * them too. Returns null rather than an empty string when there is nothing, so the caller
	 * can tell "no value" apart and use the row's fallback.
	 *
	 * @param WC_Product $product  Product.
	 * @param string     $group_id Property group id, as returned by property_groups().
	 * @return string|null
	 */
	public function property_value( WC_Product $product, string $group_id ): ?string {
		foreach ( $this->groups( $product, false ) as $group ) {
			if ( $group['id'] !== $group_id ) {
				continue;
			}

			$names = array_filter(
				array_map(
					static function ( array $option ): string {
						return $option['name'];
					},
					$group['options']
				),
				static function ( string $name ): bool {
					return '' !== $name;
				}
			);

			return array() === $names ? null : implode( ', ', $names );
		}

		return null;
	}

	/**
	 * Reads a product's attribute groups, paired with their default-language names.
	 *
	 * @param WC_Product $product   Product.
	 * @param bool       $variation True for the attributes a variation is chosen by, false for
	 *                              the others.
	 * @return array<int, array{id: string, input: string, name: string, options: array<int, array{id: string, name: string}>}>
	 */
	private function groups( WC_Product $product, bool $variation ): array {
		$product = $this->parent_of( $product );
		$twin    = $this->default_language_twin( $product );

		$own      = array_values( $product->get_attributes() );
		$original = $twin instanceof WC_Product ? array_values( $twin->get_attributes() ) : $own;

		return Multilingual::in_default_language(
			function () use ( $own, $original, $variation ): array {
				$groups = array();

				foreach ( $own as $index => $attribute ) {
					if ( ! $attribute instanceof WC_Product_Attribute || $attribute->get_variation() !== $variation ) {
						continue;
					}

					/*
					 * A translated product keeps its attributes in the same order as the
					 * original, which is the only link between a local "Größe" and a local
					 * "Size". If the two disagree on what sits at this position, the product's
					 * own names are the honest answer.
					 */
					$source = $original[ $index ] ?? null;

					if ( ! $source instanceof WC_Product_Attribute || $source->is_taxonomy() !== $attribute->is_taxonomy() ) {
						$source = $attribute;
					}

					$group = $attribute->is_taxonomy()
						? $this->taxonomy_group( $attribute )
						: $this->local_group( $attribute, $source );

					if ( null !== $group ) {
						$groups[] = $group;
					}
				}

				return $groups;
			}
		);
	}

	/**
	 * Describes a global attribute, `pa_*`.
	 *
	 * The label is read from the attribute's own record rather than through
	 * `wc_attribute_label()`, because that function is where multilingual plugins hook in to
	 * translate it. The stored label is the one the merchant typed, in the default language.
	 *
	 * @param WC_Product_Attribute $attribute Attribute on the rendered product.
	 * @return array{id: string, input: string, name: string, options: array<int, array{id: string, name: string}>}|null
	 */
	private function taxonomy_group( WC_Product_Attribute $attribute ): ?array {
		$taxonomy = $attribute->get_name();
		$record   = $attribute->get_taxonomy_object();
		$label    = is_object( $record ) && isset( $record->attribute_label ) ? (string) $record->attribute_label : '';
		$options  = array();

		foreach ( $attribute->get_options() as $term_id ) {
			$term = get_term( (int) $term_id, $taxonomy );

			if ( ! $term instanceof WP_Term ) {
				continue;
			}

			$original = get_term( Multilingual::default_term_id( $term->term_id, $taxonomy ), $taxonomy );

			$options[] = array(
				// The slug of the term on *this* page is what its form posts.
				'id'   => $term->slug,
				'name' => $original instanceof WP_Term ? $original->name : $term->name,
			);
		}

		return array(
			'id'      => self::property_id( $taxonomy ),
			'input'   => 'attribute_' . sanitize_title( $taxonomy ),
			'name'    => '' !== $label ? $label : wc_attribute_label( $taxonomy ),
			'options' => $options,
		);
	}

	/**
	 * Describes a local attribute, typed on the product itself.
	 *
	 * @param WC_Product_Attribute $attribute Attribute on the rendered product.
	 * @param WC_Product_Attribute $source    The same attribute on the default-language copy.
	 * @return array{id: string, input: string, name: string, options: array<int, array{id: string, name: string}>}
	 */
	private function local_group( WC_Product_Attribute $attribute, WC_Product_Attribute $source ): array {
		$own      = array_values( array_map( 'strval', $attribute->get_options() ) );
		$original = array_values( array_map( 'strval', $source->get_options() ) );

		// Options pair up by position, like the attributes themselves; a mismatch means none do.
		if ( count( $own ) !== count( $original ) ) {
			$original = $own;
			$source   = $attribute;
		}

		$options = array();

		foreach ( $own as $index => $value ) {
			$options[] = array(
				'id'   => $value,
				'name' => $original[ $index ],
			);
		}

		return array(
			'id'      => self::property_id( $attribute->get_name() ),
			'input'   => 'attribute_' . sanitize_title( $attribute->get_name() ),
			'name'    => $source->get_name(),
			'options' => $options,
		);
	}

	/**
	 * The id a `property.<id>` variable names an attribute by.
	 *
	 * WooCommerce's own key for the attribute, but decoded: `sanitize_title()` percent-encodes
	 * anything outside ASCII, so a Cyrillic attribute name would come out as `%d1%80…` — and
	 * every text sanitizer in WordPress strips percent-encoded octets, which would erase the id
	 * the first time it was saved.
	 *
	 * @param string $name Attribute name or taxonomy.
	 * @return string
	 */
	public static function property_id( string $name ): string {
		return rawurldecode( sanitize_title( $name ) );
	}

	/**
	 * Resolves a variation to the product its attributes are defined on.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return WC_Product
	 */
	private function parent_of( WC_Product $product ): WC_Product {
		$parent_id = $product->get_parent_id();

		if ( $parent_id > 0 && $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $parent_id );

			if ( $parent instanceof WC_Product ) {
				return $parent;
			}
		}

		return $product;
	}

	/**
	 * Loads the default-language copy of a product, when it is a different product.
	 *
	 * @param WC_Product $product Product.
	 * @return WC_Product|null
	 */
	private function default_language_twin( WC_Product $product ): ?WC_Product {
		$twin_id = Multilingual::default_product_id( $product->get_id() );

		if ( $twin_id === $product->get_id() ) {
			return null;
		}

		$twin = wc_get_product( $twin_id );

		return $twin instanceof WC_Product ? $twin : null;
	}
}
