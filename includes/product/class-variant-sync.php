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
 * Builds a product's options and variations from a template's list form fields.
 */

namespace Printess\EditorV2\Product;

defined( 'ABSPATH' ) || exit;

use RuntimeException;
use WC_Product;
use WC_Product_Attribute;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_Term;

/**
 * Makes a product's options match the template it personalizes with.
 *
 * The merchant picks which of the template's list form fields should be product options. From
 * that, one plan is computed, and it is the same function whether the merchant is previewing
 * or applying — the browser never sends the changes, only the choices, so what is applied is
 * exactly what was shown:
 *
 * - **options:** a chosen field becomes a variation attribute, matched to an existing one by
 *   name or label (a near miss in case is renamed to the template's spelling); variation
 *   attributes no chosen field matches are removed, unless the merchant keeps them;
 * - **values:** the template's entries, in its order; values the template does not have are
 *   removed unless kept;
 * - **variations:** one per combination. Existing variations are kept and updated wherever they
 *   still fit — their prices, stock and SKUs are the merchant's work. A variation left pointing at
 *   a removed value is deleted unless kept (which keeps that value too); variations that collapse
 *   onto the same combination because an option was removed are merged into the oldest. Missing
 *   combinations are created, copying their settings from the variation closest to them.
 *
 * Global attributes (`pa_*`) are shared with other products, so their terms are never renamed:
 * a missing value is added as a term, a value that differs only in case is reported instead.
 *
 * Nothing here deletes a term, a global attribute, or anything outside this product.
 */
final class Variant_Sync {

	/**
	 * Fallback for how many variations one run creates, matching WooCommerce's own
	 * "create variations from all attributes" when it has not defined its constant.
	 */
	private const DEFAULT_LIMIT = 50;

	/**
	 * Computes what a sync would change, without changing anything.
	 *
	 * @param WC_Product                       $product  Product being edited.
	 * @param array<int, array<string, mixed>> $fields   The template's form fields, as
	 *                                                   `Catalog::template_form_fields()` rows.
	 * @param string[]                         $selected Names of the fields to use as options.
	 * @param array<string, mixed>             $keep     `{options: string[], values: {option: string[]}, variations: int[]}`.
	 * @return array<string, mixed>
	 */
	public function plan( WC_Product $product, array $fields, array $selected, array $keep ): array {
		return $this->compute( $product, $fields, $selected, $keep )['public'];
	}

	/**
	 * Applies the plan the same choices produce.
	 *
	 * @param WC_Product                       $product  Product being edited.
	 * @param array<int, array<string, mixed>> $fields   The template's form fields.
	 * @param string[]                         $selected Names of the fields to use as options.
	 * @param array<string, mixed>             $keep     What not to remove.
	 * @return array<string, int> Counts of what changed.
	 * @throws RuntimeException When the product cannot be turned into a variable product.
	 */
	public function apply( WC_Product $product, array $fields, array $selected, array $keep ): array {
		$plan = $this->compute( $product, $fields, $selected, $keep );

		$simple_source = null;

		if ( $plan['public']['convert'] ) {
			// Read before the type changes: these seed the first variations.
			$simple_source = $this->copyable( $product );

			wp_set_object_terms( $product->get_id(), 'variable', 'product_type' );
			wc_delete_product_transients( $product->get_id() );
			$product = new WC_Product_Variable( $product->get_id() );
		}

		if ( ! $product instanceof WC_Product_Variable ) {
			throw new RuntimeException( esc_html__( 'Only a variable product can have variations.', 'printess-editor' ) );
		}

		// Global attributes: create the terms the template needs and learn their slugs.
		$slugs = array();

		foreach ( $plan['groups'] as $index => $group ) {
			if ( ! $group['taxonomy'] ) {
				continue;
			}

			foreach ( $group['values'] as $value ) {
				if ( null !== $value['id'] ) {
					$slugs[ $index ][ $value['name'] ] = $value['id'];
					continue;
				}

				$term = get_term_by( 'name', $value['name'], $group['key'] );

				if ( ! $term instanceof WP_Term ) {
					$created = wp_insert_term( $value['name'], $group['key'] );

					if ( is_wp_error( $created ) ) {
						throw new RuntimeException( esc_html( $created->get_error_message() ) );
					}

					$term = get_term( (int) $created['term_id'], $group['key'] );
				}

				$slugs[ $index ][ $value['name'] ] = $term->slug;
			}
		}

		$product->set_attributes( $this->attributes_after( $product, $plan, $slugs ) );
		$product->set_default_attributes( $this->defaults_after( $product, $plan, $slugs ) );
		$product->save();

		$counts = array(
			'created' => 0,
			'updated' => 0,
			'deleted' => 0,
		);

		foreach ( $plan['delete'] as $variation_id ) {
			$variation = wc_get_product( $variation_id );

			if ( $variation instanceof WC_Product_Variation && $variation->get_parent_id() === $product->get_id() ) {
				$variation->delete( true );
				++$counts['deleted'];
			}
		}

		foreach ( $plan['update'] as $variation_id => $combination ) {
			$variation = wc_get_product( $variation_id );

			if ( $variation instanceof WC_Product_Variation ) {
				$variation->set_attributes( $this->stored_attributes( $plan['targets'], $combination, $slugs ) );
				$variation->save();
				++$counts['updated'];
			}
		}

		foreach ( $plan['create'] as $pending ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $product->get_id() );
			$variation->set_attributes( $this->stored_attributes( $plan['targets'], $pending['combination'], $slugs ) );

			$source = $simple_source;

			if ( null !== $pending['copyFrom'] ) {
				$from   = wc_get_product( $pending['copyFrom'] );
				$source = $from instanceof WC_Product ? $this->copyable( $from ) : $simple_source;
			}

			if ( null !== $source ) {
				$variation->set_props( $source['props'] );
			}

			// No price from the variation it copies: the product's own, as the preview said.
			if ( '' === (string) $variation->get_regular_price( 'edit' ) && '' !== $pending['price'] ) {
				$variation->set_regular_price( $pending['price'] );
			}

			$variation->set_status( 'publish' );
			$variation->save();

			// A variation's own Printess template override travels with the settings it copies.
			if ( null !== $source && '' !== $source['template'] ) {
				update_post_meta( $variation->get_id(), Meta_Keys::TEMPLATE_NAME, $source['template'] );
			}

			++$counts['created'];
		}

		WC_Product_Variable::sync( $product->get_id() );
		wc_delete_product_transients( $product->get_id() );

		return $counts;
	}

	/**
	 * The plan, in the shape the dialog shows and the shape apply() executes.
	 *
	 * @param WC_Product                       $product  Product.
	 * @param array<int, array<string, mixed>> $fields   Template form fields.
	 * @param string[]                         $selected Chosen field names.
	 * @param array<string, mixed>             $keep     What not to remove.
	 * @return array<string, mixed>
	 */
	private function compute( WC_Product $product, array $fields, array $selected, array $keep ): array {
		$choices    = $this->choices( $fields );
		$attributes = $this->read_attributes( $product );
		$variations = $this->read_variations( $product, $attributes );
		$keep       = $this->expand_keep( $this->normalize_keep( $keep ), $variations, $attributes );
		$selected   = array_values( array_intersect( array_column( $choices, 'name' ), array_map( 'strval', $selected ) ) );

		$used   = array();
		$groups = array();
		$notes  = array();

		// 1. Every chosen field becomes a variation option.
		foreach ( $choices as $choice ) {
			if ( ! in_array( $choice['name'], $selected, true ) ) {
				continue;
			}

			list( $index ) = $this->match_attribute( $attributes, $used, $choice );
			$existing      = null !== $index ? $attributes[ $index ] : null;

			// Without template values and without an option of its own, there is nothing to build.
			if ( $choice['open'] && null === $existing ) {
				$notes[] = array(
					'type'  => 'openNew',
					'group' => $choice['label'],
				);
				continue;
			}

			if ( null !== $index ) {
				$used[] = $index;
			}

			/*
			 * The label, whatever the option matched by. It is what the shopper reads in the
			 * editor, and for a reserved name such as `DOCUMENT_SIZE` it is the only wording a
			 * template can change. A global attribute is shared with other products and keeps
			 * its own name.
			 */
			$name = null !== $existing && $existing['taxonomy'] ? $existing['name'] : $choice['label'];

			$group = array(
				'index'    => $index,
				// Written under the new name's key; variations are read under the old one.
				'key'      => null !== $existing && $existing['taxonomy'] ? $existing['key'] : sanitize_title( $name ),
				'readKey'  => null !== $existing ? $existing['key'] : null,
				// An attribute that only described the product has no value on any variation yet.
				'fresh'    => null === $existing || ! $existing['variation'],
				'name'     => $name,
				'was'      => null !== $existing ? $existing['name'] : null,
				'taxonomy' => null !== $existing && $existing['taxonomy'],
				'field'    => $choice['name'],
				'values'   => array(),
				'removed'  => array(),
				'kept'     => array(),
			);

			$taken = array();

			// Values Printess does not report are the product's own, kept exactly as they are.
			if ( $choice['open'] ) {
				foreach ( $existing['values'] as $position => $value ) {
					$taken[]           = $position;
					$group['values'][] = array(
						'id'     => $value['id'],
						'was'    => $value['id'],
						'name'   => $value['name'],
						'status' => 'keep',
					);
				}
			}

			foreach ( $choice['entries'] as $entry ) {
				$found = $this->match_value( null !== $existing ? $existing['values'] : array(), $taken, $entry );

				if ( null === $found ) {
					$group['values'][] = array(
						'id'     => null,
						'was'    => null,
						'name'   => $entry['label'],
						'status' => 'add',
					);
					continue;
				}

				$taken[] = $found['position'];
				$value   = $existing['values'][ $found['position'] ];

				if ( $group['taxonomy'] ) {
					// A shared term is not renamed for one product; a case difference is reported.
					$group['values'][] = array(
						'id'     => $value['id'],
						'was'    => $value['id'],
						'name'   => $value['name'],
						'status' => 'keep',
					);

					if ( null !== $found['spelled'] ) {
						$notes[] = array(
							'type'  => 'globalCase',
							'group' => $name,
							'from'  => $value['name'],
							'to'    => $found['spelled'],
						);
					}
				} elseif ( $value['name'] === $entry['label'] ) {
					$group['values'][] = array(
						'id'     => $value['id'],
						'was'    => $value['id'],
						'name'   => $value['name'],
						'status' => 'keep',
					);
				} else {
					// Matched by its key or only ignoring case: the value takes the entry's label.
					$group['values'][] = array(
						'id'     => $entry['label'],
						'was'    => $value['id'],
						'name'   => $entry['label'],
						'from'   => $value['name'],
						'status' => 'rename',
					);
				}
			}

			// Values the template does not have: removed, unless the merchant keeps them.
			foreach ( null !== $existing ? $existing['values'] : array() as $position => $value ) {
				if ( in_array( $position, $taken, true ) ) {
					continue;
				}

				if ( $this->kept_value( $keep, $name, $group['was'], $value['name'] ) ) {
					$group['kept'][]   = $value['name'];
					$group['values'][] = array(
						'id'     => $value['id'],
						'was'    => $value['id'],
						'name'   => $value['name'],
						'status' => 'kept',
					);
				} else {
					$group['removed'][] = array(
						'id'   => $value['id'],
						'name' => $value['name'],
					);
				}
			}

			$groups[] = $group;
		}

		// 2. Variation options no chosen field matches: removed, unless kept.
		$removed_options = array();
		$kept_options    = array();

		foreach ( $attributes as $index => $attribute ) {
			if ( in_array( $index, $used, true ) || ! $attribute['variation'] ) {
				continue;
			}

			if ( in_array( $attribute['name'], $keep['options'], true ) ) {
				$kept_options[] = $index;
				$groups[]       = array(
					'index'    => $index,
					'key'      => $attribute['key'],
					'readKey'  => $attribute['key'],
					'fresh'    => false,
					'name'     => $attribute['name'],
					'was'      => $attribute['name'],
					'taxonomy' => $attribute['taxonomy'],
					'field'    => null,
					'values'   => array_map(
						static function ( array $value ): array {
							return array(
								'id'     => $value['id'],
								'was'    => $value['id'],
								'name'   => $value['name'],
								'status' => 'keep',
							);
						},
						$attribute['values']
					),
					'removed'  => array(),
					'kept'     => array(),
				);
			} else {
				$removed_options[] = $index;
			}
		}

		// 3. Variations: map each onto the new combinations.
		$targets = array_values( $groups );
		$mapped  = array();
		$orphans = array();

		foreach ( $variations as $variation ) {
			$combination = array();
			$orphan      = false;

			foreach ( $targets as $position => $group ) {
				if ( $group['fresh'] ) {
					// A new variation option: existing variations take its first value.
					$combination[ $position ] = $group['values'][0]['name'] ?? '';
					continue;
				}

				$current = $variation['attributes'][ $group['readKey'] ] ?? '';

				if ( '' === $current ) {
					$combination[ $position ] = '*';
					continue;
				}

				$value = $this->find_by_was( $group['values'], $current );

				if ( null === $value ) {
					$orphan = true;
					break;
				}

				$combination[ $position ] = $value['name'];
			}

			if ( $orphan ) {
				$orphans[] = $variation;
				continue;
			}

			$mapped[] = array(
				'variation'   => $variation,
				'combination' => $combination,
			);
		}

		// The oldest variation keeps each combination; later ones are merged into it.
		usort(
			$mapped,
			static function ( array $a, array $b ): int {
				return $a['variation']['id'] <=> $b['variation']['id'];
			}
		);

		$survivors = array();
		$merged    = array();

		foreach ( $mapped as $entry ) {
			$signature = wp_json_encode( $entry['combination'] );

			if ( isset( $survivors[ $signature ] ) ) {
				$merged[] = array(
					'id'         => $entry['variation']['id'],
					'label'      => $entry['variation']['label'],
					'mergedInto' => $survivors[ $signature ]['variation']['id'],
				);
				continue;
			}

			$survivors[ $signature ] = $entry;
		}

		$update = array();

		foreach ( $survivors as $entry ) {
			if ( $this->stored_changes( $targets, $entry['combination'], $entry['variation']['attributes'], $attributes, $removed_options ) ) {
				$update[ $entry['variation']['id'] ] = $entry['combination'];
			}
		}

		// Missing combinations, each copying from the variation closest to it.
		$create  = array();
		$missing = 0;
		$limit   = $this->limit();

		foreach ( $this->combinations( $targets ) as $combination ) {
			if ( $this->covered( $combination, $survivors ) ) {
				continue;
			}

			++$missing;

			if ( count( $create ) >= $limit ) {
				continue;
			}

			$create[] = array(
				'combination' => $combination,
				'copyFrom'    => $this->closest( $combination, $survivors ),
			);
		}

		$convert = ! $product->is_type( 'variable' );
		$base    = $this->base_price( $product );

		// What each new variation will cost: its closest variation's price, else the product's.
		foreach ( $create as $position => $pending ) {
			$copied = null !== $pending['copyFrom'] ? $this->regular_price( $pending['copyFrom'] ) : '';

			$create[ $position ]['price'] = '' !== $copied ? $copied : $base;
		}

		$public = array(
			'convert'        => $convert,
			'choices'        => array_map(
				function ( array $choice ) use ( $selected, $attributes ): array {
					list( $index ) = $this->match_attribute( $attributes, array(), $choice );

					return array(
						'name'            => $choice['name'],
						'label'           => $choice['label'],
						'values'          => array_column( $choice['entries'], 'label' ),
						'isPriceRelevant' => $choice['isPriceRelevant'],
						'userInterface'   => $choice['userInterface'],
						'open'            => $choice['open'],
						'selected'        => in_array( $choice['name'], $selected, true ),
						'matches'         => null !== $index ? $attributes[ $index ]['name'] : null,
					);
				},
				$choices
			),
			'options'        => array_map(
				static function ( array $group ): array {
					return array(
						'name'         => $group['name'],
						'renamedFrom'  => null !== $group['was'] && $group['was'] !== $group['name'] ? $group['was'] : null,
						'isNew'        => null === $group['index'],
						'fromTemplate' => null !== $group['field'],
						'added'        => array_values( array_column( array_filter( $group['values'], static fn( $v ) => 'add' === $v['status'] ), 'name' ) ),
						'renamed'      => array_values(
							array_map(
								static fn( $v ) => array( $v['from'], $v['name'] ),
								array_filter( $group['values'], static fn( $v ) => 'rename' === $v['status'] )
							)
						),
						'removed'      => array_column( $group['removed'], 'name' ),
						'kept'         => $group['kept'],
					);
				},
				$groups
			),
			'removedOptions' => array_map(
				static function ( int $index ) use ( $attributes ): array {
					return array(
						'name'   => $attributes[ $index ]['name'],
						'values' => array_column( $attributes[ $index ]['values'], 'name' ),
					);
				},
				$removed_options
			),
			'keptOptions'    => array_map(
				static function ( int $index ) use ( $attributes ): string {
					return $attributes[ $index ]['name'];
				},
				$kept_options
			),
			'variations'     => array(
				'existing' => count( $variations ),
				'create'   => array_map(
					function ( array $pending ) use ( $targets, $variations ): array {
						return array(
							'label'    => $this->label( $targets, $pending['combination'] ),
							'copyFrom' => null !== $pending['copyFrom'] ? $this->variation_label( $variations, $pending['copyFrom'] ) : null,
							'price'    => '' !== $pending['price'] ? html_entity_decode( wp_strip_all_tags( wc_price( (float) $pending['price'] ) ), ENT_QUOTES, 'UTF-8' ) : '',
						);
					},
					$create
				),
				'noPrice'  => count(
					array_filter(
						$create,
						static function ( array $pending ): bool {
							return '' === $pending['price'];
						}
					)
				),
				'missing'  => $missing,
				'limit'    => $limit,
				'update'   => count( $update ),
				'delete'   => array_map(
					static function ( array $variation ): array {
						return array(
							'id'    => $variation['id'],
							'label' => $variation['label'],
						);
					},
					$orphans
				),
				'kept'     => array_values(
					array_map(
						static function ( array $variation ): array {
							return array(
								'id'    => $variation['id'],
								'label' => $variation['label'],
							);
						},
						array_filter(
							$variations,
							static function ( array $variation ) use ( $keep ): bool {
								return in_array( $variation['id'], $keep['variations'], true );
							}
						)
					)
				),
				'merged'   => $merged,
			),
			'notes'          => $notes,
		);

		return array(
			'public'  => $public,
			'groups'  => $groups,
			'targets' => $targets,
			'update'  => $update,
			'create'  => $create,
			'delete'  => array_merge( array_column( $orphans, 'id' ), array_column( $merged, 'id' ) ),
			'removed' => $removed_options,
		);
	}

	/**
	 * The template fields that can become options: list fields with entries.
	 *
	 * @param array<int, array<string, mixed>> $fields Template form fields.
	 * @return array<int, array{name: string, label: string, entries: array<int, array{key: string, label: string}>, isPriceRelevant: bool}>
	 */
	private function choices( array $fields ): array {
		$choices = array();

		foreach ( $fields as $field ) {
			$entries = array();

			foreach ( (array) ( $field['entries'] ?? array() ) as $entry ) {
				$key   = trim( (string) ( $entry['value'] ?? '' ) );
				$label = trim( (string) ( $entry['label'] ?? '' ) );

				if ( '' === $key && '' === $label ) {
					continue;
				}

				$entries[] = array(
					'key'   => '' !== $key ? $key : $label,
					'label' => '' !== $label ? $label : $key,
				);
			}

			$name = trim( (string) ( $field['value'] ?? '' ) );

			/*
			 * A list whose values Printess does not report — a colour field offers the template's
			 * colours, and `/template/formFields/list` returns none of them — is still a list the
			 * shop can write to. It can be an option; its values are then the product's own.
			 */
			$open = array() === $entries && ! empty( $field['isList'] );

			if ( '' === $name || ( array() === $entries && ! $open ) || ( isset( $field['isList'] ) && ! $field['isList'] ) ) {
				continue;
			}

			$label     = trim( (string) ( $field['label'] ?? '' ) );
			$choices[] = array(
				'name'            => $name,
				'label'           => '' !== $label ? $label : $name,
				'entries'         => $entries,
				'open'            => $open,
				'isPriceRelevant' => ! empty( $field['isPriceRelevant'] ),
				'userInterface'   => (string) ( $field['userInterface'] ?? '' ),
			);
		}

		return $choices;
	}

	/**
	 * Reads every attribute of the product, in its stored order.
	 *
	 * @param WC_Product $product Product.
	 * @return array<int, array{key: string, name: string, taxonomy: bool, variation: bool, object: WC_Product_Attribute, values: array<int, array{id: string, name: string}>}>
	 */
	private function read_attributes( WC_Product $product ): array {
		$attributes = array();

		foreach ( $product->get_attributes() as $key => $attribute ) {
			if ( ! $attribute instanceof WC_Product_Attribute ) {
				continue;
			}

			$values = array();

			if ( $attribute->is_taxonomy() ) {
				foreach ( $attribute->get_options() as $term_id ) {
					$term = get_term( (int) $term_id, $attribute->get_name() );

					if ( $term instanceof WP_Term ) {
						$values[] = array(
							'id'   => $term->slug,
							'name' => $term->name,
						);
					}
				}

				$record = $attribute->get_taxonomy_object();
				$name   = is_object( $record ) && ! empty( $record->attribute_label ) ? (string) $record->attribute_label : wc_attribute_label( $attribute->get_name() );
			} else {
				foreach ( $attribute->get_options() as $option ) {
					$values[] = array(
						'id'   => (string) $option,
						'name' => (string) $option,
					);
				}

				$name = $attribute->get_name();
			}

			$attributes[] = array(
				'key'       => (string) $key,
				'name'      => $name,
				'taxonomy'  => $attribute->is_taxonomy(),
				'variation' => $attribute->get_variation(),
				'object'    => $attribute,
				'values'    => $values,
			);
		}

		return $attributes;
	}

	/**
	 * Reads the product's variations with their stored attribute values.
	 *
	 * @param WC_Product                       $product    Product.
	 * @param array<int, array<string, mixed>> $attributes Product attributes.
	 * @return array<int, array{id: int, label: string, attributes: array<string, string>}>
	 */
	private function read_variations( WC_Product $product, array $attributes ): array {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}

		$variations = array();

		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );

			if ( ! $variation instanceof WC_Product_Variation ) {
				continue;
			}

			$stored = array();

			foreach ( $variation->get_attributes() as $key => $value ) {
				$stored[ (string) $key ] = (string) $value;
			}

			$variations[] = array(
				'id'         => $variation->get_id(),
				'label'      => $this->stored_label( $attributes, $stored ),
				'attributes' => $stored,
			);
		}

		return $variations;
	}

	/**
	 * Finds the product attribute a template field corresponds to.
	 *
	 * @param array<int, array<string, mixed>> $attributes Product attributes.
	 * @param int[]                            $used       Attributes already matched.
	 * @param array<string, mixed>             $choice     Template field.
	 * @return array{0: int|null, 1: string|null} Index, and the template spelling when only case matched.
	 */
	private function match_attribute( array $attributes, array $used, array $choice ): array {
		foreach ( $attributes as $index => $attribute ) {
			if ( ! in_array( $index, $used, true ) && ( $attribute['name'] === $choice['label'] || $attribute['name'] === $choice['name'] ) ) {
				return array( $index, null );
			}
		}

		foreach ( $attributes as $index => $attribute ) {
			if ( in_array( $index, $used, true ) ) {
				continue;
			}

			$lower = mb_strtolower( $attribute['name'] );

			if ( mb_strtolower( $choice['label'] ) === $lower ) {
				return array( $index, $choice['label'] );
			}

			if ( mb_strtolower( $choice['name'] ) === $lower ) {
				return array( $index, $choice['name'] );
			}
		}

		return array( null, null );
	}

	/**
	 * Finds the product value a template entry corresponds to, by key or label.
	 *
	 * @param array<int, array{id: string, name: string}> $values Product values.
	 * @param int[]                                       $taken  Values already matched.
	 * @param array{key: string, label: string}           $entry  Template entry.
	 * @return array{position: int, spelled: string|null}|null
	 */
	private function match_value( array $values, array $taken, array $entry ): ?array {
		foreach ( $values as $position => $value ) {
			if ( ! in_array( $position, $taken, true ) && ( $value['name'] === $entry['label'] || $value['name'] === $entry['key'] ) ) {
				return array(
					'position' => $position,
					'spelled'  => null,
				);
			}
		}

		foreach ( $values as $position => $value ) {
			if ( in_array( $position, $taken, true ) ) {
				continue;
			}

			$lower = mb_strtolower( $value['name'] );

			if ( mb_strtolower( $entry['label'] ) === $lower ) {
				return array(
					'position' => $position,
					'spelled'  => $entry['label'],
				);
			}

			if ( mb_strtolower( $entry['key'] ) === $lower ) {
				return array(
					'position' => $position,
					'spelled'  => $entry['key'],
				);
			}
		}

		return null;
	}

	/**
	 * Cleans the merchant's keep choices.
	 *
	 * @param array<string, mixed> $keep Raw choices.
	 * @return array{options: string[], values: array<string, string[]>, variations: int[]}
	 */
	private function normalize_keep( array $keep ): array {
		$values = array();

		foreach ( (array) ( $keep['values'] ?? array() ) as $option => $list ) {
			$values[ (string) $option ] = array_values( array_map( 'strval', (array) $list ) );
		}

		return array(
			'options'    => array_values( array_map( 'strval', (array) ( $keep['options'] ?? array() ) ) ),
			'values'     => $values,
			'variations' => array_values( array_filter( array_map( 'intval', (array) ( $keep['variations'] ?? array() ) ) ) ),
		);
	}

	/**
	 * Keeping a variation keeps what it is made of: its options and its values.
	 *
	 * Otherwise a kept variation would point at a value the product no longer has, and
	 * WooCommerce would never offer it.
	 *
	 * @param array<string, mixed>             $keep       Keep choices.
	 * @param array<int, array<string, mixed>> $variations Variations.
	 * @param array<int, array<string, mixed>> $attributes Attributes.
	 * @return array<string, mixed>
	 */
	private function expand_keep( array $keep, array $variations, array $attributes ): array {
		foreach ( $variations as $variation ) {
			if ( ! in_array( $variation['id'], $keep['variations'], true ) ) {
				continue;
			}

			foreach ( $attributes as $attribute ) {
				$stored = $variation['attributes'][ $attribute['key'] ] ?? '';

				if ( '' === $stored ) {
					continue;
				}

				$keep['options'][] = $attribute['name'];

				foreach ( $attribute['values'] as $value ) {
					if ( $value['id'] === $stored ) {
						$keep['values'][ $attribute['name'] ][] = $value['name'];
					}
				}
			}
		}

		$keep['options'] = array_values( array_unique( $keep['options'] ) );

		return $keep;
	}

	/**
	 * Tells whether a value the template lacks is to be kept.
	 *
	 * Looked up under the option's new name and its old one, so a keep choice survives the
	 * option being renamed to the template's spelling.
	 *
	 * @param array<string, mixed> $keep  Keep choices.
	 * @param string               $name  Option name after the sync.
	 * @param string|null          $was   Option name before it.
	 * @param string               $value Value.
	 * @return bool
	 */
	private function kept_value( array $keep, string $name, ?string $was, string $value ): bool {
		foreach ( array_filter( array( $name, $was ) ) as $option ) {
			if ( in_array( $value, $keep['values'][ $option ] ?? array(), true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Finds a target value by what a variation stores today.
	 *
	 * @param array<int, array<string, mixed>> $values Target values.
	 * @param string                           $stored Stored slug or text.
	 * @return array<string, mixed>|null
	 */
	private function find_by_was( array $values, string $stored ): ?array {
		foreach ( $values as $value ) {
			if ( null !== $value['was'] && $value['was'] === $stored ) {
				return $value;
			}
		}

		// WooCommerce compares local values case-insensitively when it saves them.
		foreach ( $values as $value ) {
			if ( null !== $value['was'] && 0 === strcasecmp( (string) $value['was'], $stored ) ) {
				return $value;
			}
		}

		return null;
	}

	/**
	 * Every combination of the target options' values.
	 *
	 * @param array<int, array<string, mixed>> $targets Target options.
	 * @return array<int, array<int, string>>
	 */
	private function combinations( array $targets ): array {
		$combinations = array( array() );

		foreach ( $targets as $position => $group ) {
			$next = array();

			foreach ( $combinations as $combination ) {
				foreach ( $group['values'] as $value ) {
					$combination[ $position ] = $value['name'];
					$next[]                   = $combination;
				}
			}

			$combinations = $next;
		}

		return array() === $targets ? array() : $combinations;
	}

	/**
	 * Tells whether an existing variation already sells a combination.
	 *
	 * A variation stored with "any" for an option covers every value of it.
	 *
	 * @param array<int, string>                  $combination Combination.
	 * @param array<string, array<string, mixed>> $survivors Variations that remain.
	 * @return bool
	 */
	private function covered( array $combination, array $survivors ): bool {
		foreach ( $survivors as $entry ) {
			$match = true;

			foreach ( $combination as $position => $value ) {
				$have = $entry['combination'][ $position ] ?? '*';

				if ( '*' !== $have && $have !== $value ) {
					$match = false;
					break;
				}
			}

			if ( $match ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The remaining variation sharing the most values with a new combination.
	 *
	 * @param array<int, string>                  $combination Combination.
	 * @param array<string, array<string, mixed>> $survivors   Variations that remain.
	 * @return int|null
	 */
	private function closest( array $combination, array $survivors ): ?int {
		$best  = null;
		$score = -1;

		foreach ( $survivors as $entry ) {
			$shared = 0;

			foreach ( $combination as $position => $value ) {
				if ( ( $entry['combination'][ $position ] ?? null ) === $value ) {
					++$shared;
				}
			}

			// Survivors are ordered oldest first, so a tie goes to the oldest.
			if ( $shared > $score ) {
				$score = $shared;
				$best  = (int) $entry['variation']['id'];
			}
		}

		return $best;
	}

	/**
	 * Tells whether a surviving variation's stored attributes change.
	 *
	 * @param array<int, array<string, mixed>> $targets     Target options.
	 * @param array<int, string>               $combination Its combination after the sync.
	 * @param array<string, string>            $stored      Its attributes today.
	 * @param array<int, array<string, mixed>> $attributes  Product attributes today.
	 * @param int[]                            $removed     Indices of removed options.
	 * @return bool
	 */
	private function stored_changes( array $targets, array $combination, array $stored, array $attributes, array $removed ): bool {
		foreach ( $removed as $index ) {
			if ( '' !== ( $stored[ $attributes[ $index ]['key'] ] ?? '' ) ) {
				return true;
			}
		}

		foreach ( $targets as $position => $group ) {
			$value = $combination[ $position ];

			if ( '*' === $value ) {
				continue;
			}

			if ( $group['fresh'] || $group['key'] !== $group['readKey'] ) {
				return true;
			}

			foreach ( $group['values'] as $candidate ) {
				if ( $candidate['name'] === $value && 'keep' !== $candidate['status'] && 'kept' !== $candidate['status'] ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The attributes a variation stores for a combination: slug for a global option, text for
	 * a local one, empty for "any".
	 *
	 * @param array<int, array<string, mixed>>  $targets     Target options.
	 * @param array<int, string>                $combination Combination.
	 * @param array<int, array<string, string>> $slugs       Term slugs per global option.
	 * @return array<string, string>
	 */
	private function stored_attributes( array $targets, array $combination, array $slugs ): array {
		$stored = array();

		foreach ( $targets as $position => $group ) {
			$value = $combination[ $position ] ?? '';

			if ( '*' === $value || '' === $value ) {
				$stored[ $group['key'] ] = '';
				continue;
			}

			$stored[ $group['key'] ] = $group['taxonomy'] ? (string) ( $slugs[ $position ][ $value ] ?? sanitize_title( $value ) ) : $value;
		}

		return $stored;
	}

	/**
	 * Builds the product's attribute list after the sync, keeping its order.
	 *
	 * @param WC_Product                        $product Product.
	 * @param array<string, mixed>              $plan    Internal plan.
	 * @param array<int, array<string, string>> $slugs Term slugs per global option.
	 * @return array<string, WC_Product_Attribute>
	 */
	private function attributes_after( WC_Product $product, array $plan, array $slugs ): array {
		$by_index = array();

		foreach ( $plan['targets'] as $position => $group ) {
			if ( null !== $group['index'] ) {
				$by_index[ $group['index'] ] = $position;
			}
		}

		$result   = array();
		$position = 0;

		foreach ( array_values( $product->get_attributes() ) as $index => $attribute ) {
			if ( in_array( $index, $plan['removed'], true ) ) {
				continue;
			}

			if ( isset( $by_index[ $index ] ) ) {
				$attribute = $this->attribute_for( $plan['targets'][ $by_index[ $index ] ], $by_index[ $index ], $slugs, $attribute );
			}

			$attribute->set_position( $position++ );
			$result[ $attribute->is_taxonomy() ? $attribute->get_name() : sanitize_title( $attribute->get_name() ) ] = $attribute;
		}

		foreach ( $plan['targets'] as $target_position => $group ) {
			if ( null !== $group['index'] ) {
				continue;
			}

			$attribute = $this->attribute_for( $group, $target_position, $slugs, null );
			$attribute->set_position( $position++ );
			$result[ sanitize_title( $attribute->get_name() ) ] = $attribute;
		}

		return $result;
	}

	/**
	 * Builds one synced attribute.
	 *
	 * @param array<string, mixed>              $group    Target option.
	 * @param int                               $position Its position among the targets.
	 * @param array<int, array<string, string>> $slugs    Term slugs per global option.
	 * @param WC_Product_Attribute|null         $existing The attribute it replaces.
	 * @return WC_Product_Attribute
	 */
	private function attribute_for( array $group, int $position, array $slugs, ?WC_Product_Attribute $existing ): WC_Product_Attribute {
		$attribute = null !== $existing ? clone $existing : new WC_Product_Attribute();

		if ( null === $existing ) {
			$attribute->set_id( 0 );
			$attribute->set_visible( true );
		}

		$attribute->set_variation( true );

		if ( $group['taxonomy'] ) {
			$ids = array();

			foreach ( $group['values'] as $value ) {
				$term = get_term_by( 'slug', $slugs[ $position ][ $value['name'] ] ?? '', $group['key'] );

				if ( $term instanceof WP_Term ) {
					$ids[] = $term->term_id;
				}
			}

			$attribute->set_options( $ids );

			return $attribute;
		}

		$attribute->set_name( $group['name'] );
		$attribute->set_options( array_column( $group['values'], 'name' ) );

		return $attribute;
	}

	/**
	 * Drops default selections that point at an option or value that is gone.
	 *
	 * @param WC_Product                        $product Product.
	 * @param array<string, mixed>              $plan    Internal plan.
	 * @param array<int, array<string, string>> $slugs   Term slugs per global option.
	 * @return array<string, string>
	 */
	private function defaults_after( WC_Product $product, array $plan, array $slugs ): array {
		$defaults = array();

		foreach ( $product->get_default_attributes() as $key => $value ) {
			foreach ( $plan['targets'] as $position => $group ) {
				if ( $group['readKey'] !== $key ) {
					continue;
				}

				$value = $this->find_by_was( $group['values'], (string) $value );

				if ( null !== $value ) {
					$defaults[ $group['key'] ] = $group['taxonomy'] ? (string) ( $slugs[ $position ][ $value['name'] ] ?? '' ) : $value['name'];
				}
			}
		}

		return array_filter( $defaults );
	}

	/**
	 * The product's own price, for new variations that have none to copy; '' when it has none.
	 *
	 * A simple product's regular price. A variable product has no price of its own in
	 * WooCommerce (its data store blanks it on reading), but one switched from simple in the
	 * product type list usually still has the price it had then stored, and that is the base
	 * price the merchant entered.
	 *
	 * @param WC_Product $product Product being edited.
	 * @return string Decimal, or ''.
	 */
	private function base_price( WC_Product $product ): string {
		$price = $product->is_type( 'variable' )
			? get_post_meta( $product->get_id(), '_regular_price', true )
			: $product->get_regular_price( 'edit' );

		return is_numeric( $price ) && (float) $price >= 0 ? wc_format_decimal( $price ) : '';
	}

	/**
	 * A variation's regular price, '' when it has none.
	 *
	 * @param int $variation_id Variation id.
	 * @return string
	 */
	private function regular_price( int $variation_id ): string {
		$variation = wc_get_product( $variation_id );
		$price     = $variation instanceof WC_Product ? $variation->get_regular_price( 'edit' ) : '';

		return is_numeric( $price ) ? wc_format_decimal( $price ) : '';
	}

	/**
	 * What a new variation copies from another product or variation.
	 *
	 * Price, stock status, tax, shipping and size — the merchant's decisions. Never the SKU,
	 * which must be unique, and never a stock quantity, which would count the same stock twice.
	 *
	 * @param WC_Product $source Variation or simple product.
	 * @return array{props: array<string, mixed>, template: string}
	 */
	private function copyable( WC_Product $source ): array {
		return array(
			'props'    => array(
				'regular_price'     => $source->get_regular_price( 'edit' ),
				'sale_price'        => $source->get_sale_price( 'edit' ),
				'date_on_sale_from' => $source->get_date_on_sale_from( 'edit' ),
				'date_on_sale_to'   => $source->get_date_on_sale_to( 'edit' ),
				'tax_status'        => $source->get_tax_status( 'edit' ),
				'tax_class'         => $source->is_type( 'variation' ) ? $source->get_tax_class( 'edit' ) : 'parent',
				'stock_status'      => $source->get_stock_status( 'edit' ),
				'weight'            => $source->is_type( 'variation' ) ? $source->get_weight( 'edit' ) : '',
				'length'            => $source->is_type( 'variation' ) ? $source->get_length( 'edit' ) : '',
				'width'             => $source->is_type( 'variation' ) ? $source->get_width( 'edit' ) : '',
				'height'            => $source->is_type( 'variation' ) ? $source->get_height( 'edit' ) : '',
				'shipping_class_id' => $source->is_type( 'variation' ) ? $source->get_shipping_class_id( 'edit' ) : 0,
				'virtual'           => $source->get_virtual( 'edit' ),
				'downloadable'      => $source->get_downloadable( 'edit' ),
			),
			'template' => $source->is_type( 'variation' ) ? trim( (string) get_post_meta( $source->get_id(), Meta_Keys::TEMPLATE_NAME, true ) ) : '',
		);
	}

	/**
	 * How many variations one run may create.
	 *
	 * @return int
	 */
	private function limit(): int {
		$limit = defined( 'WC_MAX_LINKED_VARIATIONS' ) ? (int) constant( 'WC_MAX_LINKED_VARIATIONS' ) : self::DEFAULT_LIMIT;

		/**
		 * Filters how many variations one template sync may create.
		 *
		 * @since 2.0.0
		 *
		 * @param int $limit Maximum; the rest are created by running the sync again.
		 */
		return max( 1, (int) apply_filters( 'printess_v2_sync_max_new_variations', $limit ) );
	}

	/**
	 * A combination as the merchant reads it: "Size: A4, Colour: Red".
	 *
	 * @param array<int, array<string, mixed>> $targets     Target options.
	 * @param array<int, string>               $combination Combination.
	 * @return string
	 */
	private function label( array $targets, array $combination ): string {
		$parts = array();

		foreach ( $targets as $position => $group ) {
			$value   = $combination[ $position ] ?? '';
			$parts[] = $group['name'] . ': ' . ( '*' === $value || '' === $value ? __( 'any', 'printess-editor' ) : $value );
		}

		return implode( ', ', $parts );
	}

	/**
	 * A stored variation as the merchant reads it.
	 *
	 * @param array<int, array<string, mixed>> $attributes Product attributes.
	 * @param array<string, string>            $stored     Stored attributes.
	 * @return string
	 */
	private function stored_label( array $attributes, array $stored ): string {
		$parts = array();

		foreach ( $attributes as $attribute ) {
			if ( ! $attribute['variation'] ) {
				continue;
			}

			$value = $stored[ $attribute['key'] ] ?? '';
			$name  = '' === $value ? __( 'any', 'printess-editor' ) : $value;

			foreach ( $attribute['values'] as $candidate ) {
				if ( $candidate['id'] === $value ) {
					$name = $candidate['name'];
				}
			}

			$parts[] = $attribute['name'] . ': ' . $name;
		}

		return implode( ', ', $parts );
	}

	/**
	 * Names a variation by id, for the preview.
	 *
	 * @param array<int, array<string, mixed>> $variations Variations.
	 * @param int                              $id         Variation id.
	 * @return string
	 */
	private function variation_label( array $variations, int $id ): string {
		foreach ( $variations as $variation ) {
			if ( $variation['id'] === $id ) {
				return '#' . $id . ' (' . $variation['label'] . ')';
			}
		}

		return '#' . $id;
	}
}
