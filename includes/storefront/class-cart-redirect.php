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
 * The page a product sends shoppers to after it was added to the cart.
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Settings;
use WC_Product;

/**
 * Version 1's per-product "Redirect page" (`printess_cart_redirect_page`), the same way (W128).
 *
 * The setting holds a page's slug, as version 1 stored it. It becomes the page's address when a
 * published page has that slug, and `site_url( slug )` otherwise, which is what version 1 did
 * with a slug whose page had gone.
 *
 * Where it applies:
 * - **A form post** (the theme's own add-to-cart form): WooCommerce's
 *   `woocommerce_add_to_cart_redirect`, as in version 1. It overrides "Redirect to the cart page
 *   after successful addition", and applies to every add of the product, as there.
 * - **The Store API and the plugin's own endpoint**, and a theme that sends the form over AJAX:
 *   the storefront script goes there once the add succeeded (`redirectUrl` in the product's
 *   configuration).
 * - **Not for a design a version 1 link opened**, which goes to the cart as it did in version 1.
 *   Version 1's pages marked those posts with `printess_ignore_redirect`; version 2's script
 *   does the same. Editing a cart line and a saved design never come through here: their pages
 *   add through their own routes and go to the cart.
 */
final class Cart_Redirect {

	/**
	 * Posted by version 1's pages, and by this plugin's script for a linked design: go to the cart.
	 */
	public const IGNORE_FIELD = 'printess_ignore_redirect';

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Builds the redirect.
	 *
	 * @param Product_Settings $products Product settings resolver.
	 */
	public function __construct( Product_Settings $products ) {
		$this->products = $products;
	}

	/**
	 * Hooks it in.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'after_add' ), 10, 2 );
	}

	/**
	 * Where a form post goes after the product was added.
	 *
	 * WooCommerce also asks with no product, for its scripts' cart address; that stays as it is.
	 *
	 * @param mixed $url     WooCommerce's address, false when it would stay on the page.
	 * @param mixed $product The product added, if any.
	 * @return mixed
	 */
	public function after_add( $url, $product = null ) {
		if ( ! $product instanceof WC_Product ) {
			return $url;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Add-to-cart has no nonce in WooCommerce by design; only the field's presence is read (W128).
		if ( isset( $_REQUEST[ self::IGNORE_FIELD ] ) ) {
			return wc_get_cart_url();
		}

		$page = $this->url_for( $product->get_id() );

		return '' === $page ? $url : $page;
	}

	/**
	 * The address a product sends shoppers to, or '' for WooCommerce's own behaviour.
	 *
	 * @param int $product_id Product or variation id.
	 * @return string
	 */
	public function url_for( int $product_id ): string {
		$slug = $this->products->get( $product_id, Meta_Keys::CART_REDIRECT_PAGE );

		return is_string( $slug ) ? self::page_url( $slug ) : '';
	}

	/**
	 * A stored slug as an address: the published page's, else `site_url( slug )`; '' for none.
	 *
	 * @param string $slug Stored value.
	 * @return string
	 */
	public static function page_url( string $slug ): string {
		$slug = trim( $slug );

		if ( '' === $slug || Product_Settings::NO_VALUE === $slug ) {
			return '';
		}

		$page = self::pages()[ $slug ] ?? null;
		$url  = null === $page ? false : get_permalink( $page['id'] );

		return false === $url ? site_url( $slug ) : $url;
	}

	/**
	 * Published pages by slug, sorted by title, as version 1 listed them.
	 *
	 * Two pages with the same slug (under different parents) keep the later one, as there.
	 *
	 * @return array<string, array{id: int, title: string}>
	 */
	public static function pages(): array {
		$pages = array();

		foreach ( get_pages(
			array(
				'sort_column' => 'post_title',
				'sort_order'  => 'asc',
				'post_status' => 'publish',
			)
		) as $page ) {
			$pages[ (string) $page->post_name ] = array(
				'id'    => (int) $page->ID,
				'title' => (string) $page->post_title,
			);
		}

		return $pages;
	}
}
