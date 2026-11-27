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
 * The personalize button and the design reference on a product page.
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Cart_Item_Data;
use Printess\EditorV2\Product\Product_Settings;
use Printess\EditorV2\Support\Logger;
use Printess\EditorV2\Support\View;
use Throwable;
use WC_Product;

/**
 * Puts the editor's entry point on a personalizable product, and nowhere else.
 *
 * The markup is deliberately small: a button, a hidden input for the design reference, and
 * a wrapper the script can find. Two of those three are load-bearing in ways that are not
 * obvious:
 *
 * - **The hidden input is what makes the block's form a real form.** WooCommerce's
 *   `AddToCartWithOptions` block switches from its Interactivity-API add to an ordinary HTML
 *   form post as soon as an extension emits an input or a button inside it. Emitting one is
 *   therefore not just how the reference travels, it is how the preferred transport becomes
 *   available at all.
 * - **The shop's own add-to-cart button is hidden, not removed.** It, the quantity field and
 *   whatever other extensions added stay in the form and keep working; the editor submits
 *   that form once a design exists. Removing it would break every extension that expects to
 *   be posted alongside it.
 *
 * Everything here is wrapped so a failure costs the Printess button and nothing else. A
 * product page that throws is a product nobody can buy, personalized or not.
 */
final class Product_Page {

	/**
	 * Version 1's link parameter carrying a design's save token.
	 */
	public const LINK_TOKEN = 'printess-save-token';

	/**
	 * Version 1's link parameter carrying a design's name.
	 */
	public const LINK_NAME = 'design_name';

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Theme seam.
	 *
	 * @var Theme_Adapter
	 */
	private Theme_Adapter $theme;

	/**
	 * Whether the merchant's button id has been given to a button on this page.
	 *
	 * @var bool
	 */
	private bool $button_id_given = false;

	/**
	 * Storefront assets.
	 *
	 * @var Assets
	 */
	private Assets $assets;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the product page integration.
	 *
	 * @param Product_Settings $products Product settings resolver.
	 * @param Theme_Adapter    $theme    Theme seam.
	 * @param Assets           $assets   Storefront assets.
	 * @param Logger           $logger   Debug logger.
	 */
	public function __construct( Product_Settings $products, Theme_Adapter $theme, Assets $assets, Logger $logger ) {
		$this->products = $products;
		$this->theme    = $theme;
		$this->assets   = $assets;
		$this->logger   = $logger;
	}

	/**
	 * Registers the storefront hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( $this->theme->button_hook(), array( $this, 'render_button' ), $this->theme->button_priority() );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'filter_loop_link' ), 10, 2 );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
	}

	/**
	 * Version 1's link parameters for opening a design on the product page.
	 *
	 * @param string[] $vars Public query vars.
	 * @return string[]
	 */
	public function add_query_vars( $vars ): array {
		return array_merge( (array) $vars, array( self::LINK_TOKEN, self::LINK_NAME ) );
	}

	/**
	 * The design a version 1 link asks to open on this page, if the link carries one.
	 *
	 * Version 1 linked to a product page with `printess-save-token` (and `design_name`) from its
	 * cart, mini-cart, order view and saved designs. Those links outlive the switch in bookmarks,
	 * cached pages and old emails (P80). The token is the design's own capability, as it was in
	 * version 1: whoever holds it can open the design. Only its shape is checked.
	 *
	 * @return array{saveToken: string, displayName: string}|null
	 */
	public static function linked_design(): ?array {
		$token = trim( (string) get_query_var( self::LINK_TOKEN, '' ) );

		if ( 1 !== preg_match( '/^st:[A-Za-z0-9_-]{20,200}$/', $token ) ) {
			return null;
		}

		return array(
			'saveToken'   => $token,
			'displayName' => sanitize_text_field( (string) get_query_var( self::LINK_NAME, '' ) ),
		);
	}

	/**
	 * Renders the personalize button inside the add-to-cart form.
	 *
	 * @return void
	 */
	public function render_button(): void {
		try {
			$product = $this->current_product();

			if ( null === $product ) {
				return;
			}

			$product_id = $product->get_id();

			if ( ! $this->is_personalizable( $product ) ) {
				return;
			}

			/*
			 * A product nobody can buy must not offer to be personalized. Designing something
			 * and only then being told it is sold out is worse than never being offered it.
			 *
			 * For a variable product this can only be decided once a variation is chosen, so
			 * the button starts inactive and the script settles it from WooCommerce's own
			 * variation events. For everything else the answer is known here, which means no
			 * flash of the wrong button.
			 */
			$variable = $product->is_type( 'variable' );
			$active   = ! $variable && $product->is_purchasable() && $product->is_in_stock();

			if ( ! $variable && ! $active ) {
				return;
			}

			// Step 14: SlimUi in place of the variant selector, and the shop's own kind of button.
			if ( $this->assets->uses_slim_ui( $product_id ) ) {
				$this->render_slim_ui( $product );

				return;
			}

			$this->assets->enqueue_editor( $product );

			View::render(
				'includes/storefront/views/design-button.php',
				array(
					'label'      => $this->theme->button_label(),
					'classes'    => $this->theme->button_classes(),
					'button_id'  => $this->take_button_id(),
					'ref_field'  => Cart_Item_Data::REF_FIELD,
					'product_id' => $product_id,
					'hide_cart'  => $this->theme->hides_add_to_cart_button(),
					'active'     => $active,
					'variable'   => $variable,
				)
			);
		} catch ( Throwable $error ) {
			// A product page has to render. The button is the only thing that may be lost.
			$this->logger->error( 'The Printess button could not be rendered.', array( 'error' => $error->getMessage() ) );
		}
	}

	/**
	 * Renders SlimUi's mount point, its add-to-cart button and its status line (step 14).
	 *
	 * The button starts disabled and the script enables it once SlimUi has loaded: an add
	 * before then would have no design. The shop's own button is hidden like on any
	 * personalizable product, and for the same reason.
	 *
	 * @param WC_Product $product Product.
	 * @return void
	 */
	private function render_slim_ui( WC_Product $product ): void {
		$this->assets->enqueue_slim_ui( $product );

		View::render(
			'includes/storefront/views/slim-ui.php',
			array(
				'label'      => $this->theme->slim_ui_button_label( $product ),
				'classes'    => array_merge( $this->theme->button_classes(), array( 'printess-slim__add' ) ),
				'ref_field'  => Cart_Item_Data::REF_FIELD,
				'product_id' => $product->get_id(),
				'hide_cart'  => $this->theme->hides_add_to_cart_button(),
			)
		);
	}

	/**
	 * Tells whether this product, or any of its variations, can be personalized.
	 *
	 * A variable product whose parent has no template may still have variations that do, and
	 * the shopper has not chosen one yet when this runs. Asking only about the parent would
	 * mean the button never appears for those products.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	private function is_personalizable( WC_Product $product ): bool {
		if ( $this->products->is_personalizable( $product->get_id() ) ) {
			return true;
		}

		if ( ! $product->is_type( 'variable' ) ) {
			return false;
		}

		foreach ( $product->get_children() as $variation_id ) {
			if ( $this->products->is_personalizable( (int) $variation_id ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Points an archive's add-to-cart button at the product page instead.
	 *
	 * A personalizable product cannot be added from a listing: there is no design yet. The
	 * link keeps the theme's own markup and only changes where it goes and what it says, so
	 * archive layouts are not disturbed.
	 *
	 * @param string     $html    Link markup.
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public function filter_loop_link( $html, $product ) {
		try {
			if ( ! $product instanceof WC_Product || ! $this->products->is_personalizable( $product->get_id() ) ) {
				return $html;
			}

			// Off: no button at all, as in version 1 (W134).
			if ( ! $this->theme->shows_loop_button() ) {
				return '';
			}

			$classes = array_merge( array( 'button', 'printess-loop-button' ), $this->theme->merchant_classes() );

			return sprintf(
				'<a href="%1$s" class="%2$s" data-printess-product="%3$d">%4$s</a>',
				esc_url( $product->get_permalink() ),
				esc_attr( implode( ' ', array_unique( array_filter( array_map( 'sanitize_html_class', $classes ) ) ) ) ),
				(int) $product->get_id(),
				esc_html( $this->theme->loop_label() )
			);
		} catch ( Throwable $error ) {
			$this->logger->error( 'A Printess archive link could not be rendered.', array( 'error' => $error->getMessage() ) );

			return $html;
		}
	}

	/**
	 * The design button's id for the next button rendered: the first one only (W135).
	 *
	 * An id has to be unique on the page, and a page builder or a quick view can render
	 * several personalizable products.
	 *
	 * @return string
	 */
	private function take_button_id(): string {
		if ( $this->button_id_given ) {
			return '';
		}

		$id = $this->theme->button_id();

		$this->button_id_given = '' !== $id;

		return $id;
	}

	/**
	 * Returns the product currently being rendered.
	 *
	 * @return WC_Product|null
	 */
	private function current_product(): ?WC_Product {
		global $product;

		if ( $product instanceof WC_Product ) {
			return $product;
		}

		$resolved = function_exists( 'wc_get_product' ) ? wc_get_product() : null;

		return $resolved instanceof WC_Product ? $resolved : null;
	}
}
