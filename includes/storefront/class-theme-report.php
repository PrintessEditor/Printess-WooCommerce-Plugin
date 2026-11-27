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
 * What the server can tell a merchant about how this theme will behave.
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Settings;
use WC_Product;

/**
 * Answers "why doesn't the button work on my theme?" with facts instead of guesses.
 *
 * The honest scope of this is worth stating, because a diagnostic that overstates what it
 * knows is worse than none at all — a merchant acts on it.
 *
 * **What the server knows**: which theme is active and whether it is a block theme, whether
 * anything on the site has touched WooCommerce's classic-hook compatibility layer, the hook
 * and priority the button renders on, the selectors the storefront will try, and — per
 * product — whether it is personalizable and whether it can be bought, which together decide
 * whether the button renders at all.
 *
 * **What the server cannot know**: which of the three transports a given page ends up using.
 * That is decided in the browser, from the DOM the theme actually produced, and a server-side
 * guess would be exactly that. The report says so and points at the storefront log, which
 * prints the real decision.
 *
 * Note the distinction that matters: a variable product's button is *not* in that category. Which
 * variations can show it follows from the template resolver and each variation's stock, both of
 * which the server knows, so the report counts them instead of saying "it depends".
 *
 * No product is singled out, and nothing here is a per-product setting: it lists the products
 * that are personalizable, because on a shop with a problem those are the only ones that
 * matter and there are rarely many of them.
 */
final class Theme_Report {

	/**
	 * How many personalizable products to list before summarising the rest.
	 */
	private const MAX_PRODUCTS = 20;

	/**
	 * How many variations the whole report may inspect before it stops counting.
	 *
	 * Each one costs a product load, and a shop with twenty heavily varied products could turn a
	 * diagnostic into a slow page. Past this the report says it did not count, rather than
	 * quietly reporting a number that only covers part of the catalogue.
	 */
	private const MAX_VARIATIONS = 300;

	/**
	 * Variations inspected so far while building this report.
	 *
	 * @var int
	 */
	private int $inspected = 0;

	/**
	 * Theme seam.
	 *
	 * @var Theme_Adapter
	 */
	private Theme_Adapter $theme;

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Builds the report.
	 *
	 * @param Theme_Adapter    $theme    Theme seam.
	 * @param Product_Settings $products Product settings resolver.
	 */
	public function __construct( Theme_Adapter $theme, Product_Settings $products ) {
		$this->theme    = $theme;
		$this->products = $products;
	}

	/**
	 * Everything the report shows.
	 *
	 * @return array<string, mixed>
	 */
	public function build(): array {
		return array(
			'theme'    => $this->theme_facts(),
			'button'   => $this->button_facts(),
			'products' => $this->product_facts(),
		);
	}

	/**
	 * What kind of storefront this is.
	 *
	 * @return array<string, mixed>
	 */
	private function theme_facts(): array {
		$active = wp_get_theme();

		/*
		 * `has_filter` rather than `apply_filters`. Asking WooCommerce's own filter for its
		 * value would run every other listener's callback for the sake of a diagnostic, which
		 * a diagnostic has no business doing. Whether anything has hooked it is the actionable
		 * fact anyway: unhooked means the compatibility layer is on, and hooked means
		 * something on this site is deciding, which is what the merchant needs to be told.
		 */
		$overridden = has_filter( 'woocommerce_disable_compatibility_layer' );

		return array(
			'name'                    => $active->get( 'Name' ),
			'version'                 => $active->get( 'Version' ),
			'isBlockTheme'            => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
			'compatibilityOverridden' => (bool) $overridden,
			'storeApiAvailable'       => function_exists( 'woocommerce_store_api_register_update_callback' ),
		);
	}

	/**
	 * Where the button renders and how the design will travel.
	 *
	 * @return array<string, mixed>
	 */
	private function button_facts(): array {
		return array(
			'hook'      => $this->theme->button_hook(),
			'priority'  => $this->theme->button_priority(),
			'transport' => $this->theme->transport(),
			'selectors' => $this->theme->form_selectors(),
			'hidesCart' => $this->theme->hides_add_to_cart_button(),
		);
	}

	/**
	 * The products that are personalizable, and whether each will show the button.
	 *
	 * @return array<string, mixed>
	 */
	private function product_facts(): array {
		$products = $this->personalizable_products();

		/*
		 * One more than is shown, so "there are more" can be said without counting a whole
		 * catalogue for a diagnostic nobody asked to be exhaustive.
		 */
		$has_more = count( $products ) > self::MAX_PRODUCTS;
		$rows     = array();

		foreach ( array_slice( $products, 0, self::MAX_PRODUCTS ) as $product ) {
			$rows[] = array(
				'id'         => $product->get_id(),
				'name'       => $product->get_name(),
				'editUrl'    => (string) get_edit_post_link( $product->get_id(), 'raw' ),
				'template'   => $this->products->template_name( $product->get_id() ),
				'type'       => $product->get_type(),
				'available'  => $product->is_purchasable() && $product->is_in_stock(),
				'variations' => $this->variation_facts( $product ),
			);
		}

		return array(
			'shown'   => $rows,
			'hasMore' => $has_more,
		);
	}

	/**
	 * Counts how many of a variable product's variations can show the button.
	 *
	 * The first version of this said "depends on the variation" for anything variable, which
	 * reads as a shrug and was usually wrong: a parent template applies to every variation
	 * unless one overrides it, so the common case has a definite answer. It is also an answer
	 * the server can work out — the template resolves through the same parent fallback the
	 * storefront uses, and stock is a product property — so guessing was never necessary.
	 *
	 * What is reported separately is how many variations carry a template **of their own**,
	 * because that is the thing a merchant has to know before editing the parent's.
	 *
	 * @param WC_Product $product Product.
	 * @return array<string, mixed>|null Null for a product that has no variations.
	 */
	private function variation_facts( WC_Product $product ): ?array {
		if ( ! $product->is_type( 'variable' ) ) {
			return null;
		}

		$children = $product->get_children();
		$total    = count( $children );

		if ( $this->inspected + $total > self::MAX_VARIATIONS ) {
			return array(
				'total'     => $total,
				'counted'   => false,
				'ready'     => 0,
				'overrides' => 0,
			);
		}

		$ready     = 0;
		$overrides = 0;

		foreach ( $children as $child_id ) {
			++$this->inspected;

			$variation = wc_get_product( (int) $child_id );

			if ( ! $variation instanceof WC_Product ) {
				continue;
			}

			if ( '' !== trim( (string) $this->products->get_own( (int) $child_id, Meta_Keys::TEMPLATE_NAME ) ) ) {
				++$overrides;
			}

			$personalizable = $this->products->is_personalizable( (int) $child_id );

			if ( $personalizable && $variation->is_purchasable() && $variation->is_in_stock() ) {
				++$ready;
			}
		}

		return array(
			'total'     => $total,
			'counted'   => true,
			'ready'     => $ready,
			'overrides' => $overrides,
		);
	}

	/**
	 * Finds the published products that carry a Printess template.
	 *
	 * Both key generations are searched, so a shop that has not been saved under version 2
	 * yet does not report that it has no personalizable products at all.
	 *
	 * @return WC_Product[]
	 */
	private function personalizable_products(): array {
		$ids = get_posts(
			array(
				'post_type'        => 'product',
				'post_status'      => 'publish',
				'numberposts'      => self::MAX_PRODUCTS + 1,
				'fields'           => 'ids',
				'suppress_filters' => false,

				/*
				 * The sniff below guards against meta queries on storefront paths, where they
				 * are a real performance problem. This is an admin diagnostic a merchant runs
				 * by hand, bounded to 21 rows, and "which products have a Printess template" is
				 * a question meta is the only place to ask. See PITFALLS W43.
				 */
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded admin diagnostic, not a storefront query.
				'meta_query'       => array(
					'relation' => 'OR',
					array(
						'key'     => '_printess_v2_template_name',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => 'printess_template',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		$products = array();

		foreach ( $ids as $id ) {
			$product = wc_get_product( (int) $id );

			if ( $product instanceof WC_Product && $this->products->is_personalizable( (int) $id ) ) {
				$products[] = $product;
			}
		}

		return $products;
	}
}
