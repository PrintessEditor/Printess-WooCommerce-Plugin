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
 * Every assumption this plugin makes about a theme, in one place.
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;

/**
 * The seam between this plugin and whatever the active theme does with a product page.
 *
 * WooCommerce has two rendering worlds now, and a decade of themes that bend both. The core
 * of this plugin knows about neither: it asks this class where to put a button, how to find
 * the add-to-cart form, and how the design should reach the cart. Everything here is
 * filterable, so a theme that does something unusual needs a snippet rather than a fork.
 *
 * **No theme-specific code belongs in this plugin.** Version 1 carried Woodmart CSS
 * overrides and a Woodmart login shim in its core; the result was that nobody could tell
 * which behaviour was WooCommerce's and which was one theme's. Anything of that shape goes
 * behind the filters below.
 *
 * On the block product page, the hook this class names is not a given. WooCommerce buffers
 * the classic hooks and splices them inside the block's rendered form, but the whole
 * mechanism sits behind `woocommerce_disable_compatibility_layer`, and the check that
 * switches the block to a real form post is an internal optimisation rather than a promise.
 * That is why the transport is a decision made at runtime and not a mechanism the plugin
 * leans on.
 */
final class Theme_Adapter {

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Builds the adapter.
	 *
	 * @param Settings $settings Global settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * The hook the personalize button renders on.
	 *
	 * `woocommerce_after_add_to_cart_quantity` is the slot the add-to-cart button itself
	 * occupies: in `simple.php` and `variation-add-to-cart-button.php` it fires after the
	 * quantity input and immediately before the submit button. Since this button *replaces*
	 * that one, it has to be where that one is — `woocommerce_before_add_to_cart_button`
	 * sounds closer but fires before the quantity, which puts the button on the wrong side
	 * of it and breaks the row.
	 *
	 * It is inside the form on the classic template, and WooCommerce's add-to-cart block
	 * buffers it too, so it is also inside the block's rendered form and still trips the
	 * check that switches the block to a real form post.
	 *
	 * @return string
	 */
	public function button_hook(): string {
		/**
		 * Filters the hook the personalize button renders on.
		 *
		 * @since 2.0.0
		 *
		 * @param string $hook Action name.
		 */
		return (string) apply_filters( 'printess_v2_button_hook', 'woocommerce_after_add_to_cart_quantity' );
	}

	/**
	 * The priority the personalize button renders at.
	 *
	 * @return int
	 */
	public function button_priority(): int {
		/**
		 * Filters the priority the personalize button renders at.
		 *
		 * @since 2.0.0
		 *
		 * @param int $priority Hook priority.
		 */
		return (int) apply_filters( 'printess_v2_button_priority', 20 );
	}

	/**
	 * The selectors the storefront tries, in order, to find the add-to-cart form.
	 *
	 * The list is ordered from the most specific to the most desperate. `[data-printess-form]`
	 * comes first so a theme can settle the question outright by marking its own form.
	 *
	 * @return string[]
	 */
	public function form_selectors(): array {
		$selectors = array(
			'[data-printess-form]',
			'form.cart',
			'.wp-block-add-to-cart-with-options form',
			'form.wp-block-add-to-cart-with-options',
			'form[action*="add-to-cart"]',
		);

		/**
		 * Filters the selectors used to find a product's add-to-cart form.
		 *
		 * @since 2.0.0
		 *
		 * @param string[] $selectors CSS selectors, most specific first.
		 */
		return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'printess_v2_add_to_cart_form_selectors', $selectors ) ) ) );
	}

	/**
	 * How the design should reach the cart.
	 *
	 * `auto` lets the storefront decide per page: use the theme's form when one is found,
	 * and fall back otherwise. The explicit values exist so a merchant whose theme confuses
	 * the detection can settle it from the settings screen instead of filing a support
	 * ticket, and so the three paths can each be tested deliberately.
	 *
	 * @return string One of `auto`, `form`, `store-api`, `direct`.
	 */
	public function transport(): string {
		$transport = (string) $this->settings->get( Defaults::ADD_TO_CART_TRANSPORT );

		/**
		 * Filters the add-to-cart transport.
		 *
		 * @since 2.0.0
		 *
		 * @param string $transport One of `auto`, `form`, `store-api`, `direct`.
		 */
		$transport = (string) apply_filters( 'printess_v2_add_to_cart_transport', $transport );

		return in_array( $transport, array( 'auto', 'form', 'store-api', 'direct' ), true ) ? $transport : 'auto';
	}

	/**
	 * The label on the button that opens the editor.
	 *
	 * @return string
	 */
	public function button_label(): string {
		/**
		 * Filters the label of the button that opens the editor.
		 *
		 * @since 2.0.0
		 *
		 * @param string $label Button label.
		 */
		return (string) apply_filters( 'printess_v2_button_label', __( 'Design now', 'printess-editor' ) );
	}

	/**
	 * The label on the archive link that leads to a personalizable product.
	 *
	 * @return string
	 */
	public function loop_label(): string {
		/**
		 * Filters the label shown instead of "Add to cart" on archive pages.
		 *
		 * @since 2.0.0
		 *
		 * @param string $label Link label.
		 */
		return (string) apply_filters( 'printess_v2_loop_label', __( 'Personalize', 'printess-editor' ) );
	}

	/**
	 * The classes the personalize button wears.
	 *
	 * It stands in for the shop's own add-to-cart button, so it has to look like one. These
	 * are the classes WooCommerce itself puts on that button, minus `single_add_to_cart_button`
	 * — that one identifies the real submit button to WooCommerce's own scripts and to the
	 * rule that hides it, and claiming it would make this button hide itself.
	 *
	 * `wc_wp_theme_get_element_class_name( 'button' )` is WooCommerce's own answer to "what
	 * makes a button look like this theme's buttons"; on a block theme it returns
	 * `wp-element-button`, which is what carries the theme's button styling. Hard-coding a
	 * class list instead would mean a button that matches one theme and no other.
	 *
	 * @return string[]
	 */
	public function button_classes(): array {
		// "Without WooCommerce's button classes" (version 1's "hide internal classes", W135).
		$plain   = (bool) $this->settings->get( Defaults::BUTTON_PLAIN );
		$classes = $plain ? array( 'printess-design__button' ) : array( 'printess-design__button', 'button', 'alt' );

		if ( ! $plain && function_exists( 'wc_wp_theme_get_element_class_name' ) ) {
			$element = wc_wp_theme_get_element_class_name( 'button' );

			if ( is_string( $element ) && '' !== $element ) {
				$classes[] = $element;
			}
		}

		// The merchant's own, from the Storefront tab (W135).
		$classes = array_merge( $classes, $this->merchant_classes() );

		/**
		 * Filters the classes on the button that opens the editor.
		 *
		 * @since 2.0.0
		 *
		 * @param string[] $classes Class names.
		 */
		$classes = (array) apply_filters( 'printess_v2_button_classes', $classes );

		return array_values( array_unique( array_filter( array_map( 'sanitize_html_class', $classes ) ) ) );
	}

	/**
	 * The classes the merchant added to the design button on the Storefront tab.
	 *
	 * Version 1 put them on the archive button as well, so both use this.
	 *
	 * @return string[]
	 */
	public function merchant_classes(): array {
		$list = trim( (string) $this->settings->get( Defaults::BUTTON_CLASSES ) );

		return '' === $list ? array() : (array) preg_split( '/\s+/', $list );
	}

	/**
	 * The id of the button that opens the editor, or an empty string for none (W135).
	 *
	 * Version 1 always gave it one (`printess-customize-button`); a merchant's own id usually
	 * exists for their CSS or their analytics.
	 *
	 * @return string
	 */
	public function button_id(): string {
		/**
		 * Filters the id of the button that opens the editor. Empty for none.
		 *
		 * Only one button on a page can have it: a page with several personalizable products
		 * (a page builder, a quick view) gives it to the first only.
		 *
		 * @since 2.0.0
		 *
		 * @param string $id Id from the Storefront tab.
		 */
		return sanitize_html_class( (string) apply_filters( 'printess_v2_button_id', (string) $this->settings->get( Defaults::BUTTON_ID ) ) );
	}

	/**
	 * Whether shop and category pages show a button for a personalizable product (W134).
	 *
	 * Off, they show none at all, as version 1 did: a personalizable product cannot be added
	 * from a listing, so WooCommerce's own button would add it without a design.
	 *
	 * @return bool
	 */
	public function shows_loop_button(): bool {
		/**
		 * Filters whether shop and category pages show a button for a personalizable product.
		 *
		 * @since 2.0.0
		 *
		 * @param bool $show The Storefront tab's setting.
		 */
		return (bool) apply_filters( 'printess_v2_show_loop_button', (bool) $this->settings->get( Defaults::LOOP_BUTTON ) );
	}

	/**
	 * Whether a finished design goes straight into the cart when the editor closes (W134).
	 *
	 * Off, the design waits in the form and the shop's own add-to-cart button appears, so the
	 * shopper adds it themselves — version 1's "Add to cart after customization" switched off.
	 * That needs the theme's form; where there is none the design is added straight away.
	 *
	 * @return bool
	 */
	public function adds_to_cart_after_design(): bool {
		/**
		 * Filters whether a finished design is added to the cart when the editor closes.
		 *
		 * @since 2.0.0
		 *
		 * @param bool $add The Storefront tab's setting.
		 */
		return (bool) apply_filters( 'printess_v2_add_to_cart_after_design', (bool) $this->settings->get( Defaults::ADD_TO_CART_AFTER_DESIGN ) );
	}

	/**
	 * Page elements hidden while the editor is open, by id and by class (W136).
	 *
	 * Empty by default: the editor covers the page itself. Version 1 opened in a frame that a
	 * sticky header or an admin bar could sit on top of, which is what its list was for.
	 *
	 * @return array{ids: string[], classes: string[]}
	 */
	public function hidden_while_editing(): array {
		$split = static function ( string $names ): array {
			$names = trim( $names );

			return '' === $names ? array() : (array) preg_split( '/[\s,]+/', $names );
		};

		/**
		 * Filters the page elements hidden while the editor is open.
		 *
		 * @since 2.0.0
		 *
		 * @param array{ids: string[], classes: string[]} $hidden Ids and class names, from the Storefront tab.
		 */
		$hidden = (array) apply_filters(
			'printess_v2_hide_while_editing',
			array(
				'ids'     => $split( (string) $this->settings->get( Defaults::HIDE_IDS ) ),
				'classes' => $split( (string) $this->settings->get( Defaults::HIDE_CLASSES ) ),
			)
		);

		return array(
			'ids'     => array_values( array_filter( array_map( 'sanitize_html_class', (array) ( $hidden['ids'] ?? array() ) ) ) ),
			'classes' => array_values( array_filter( array_map( 'sanitize_html_class', (array) ( $hidden['classes'] ?? array() ) ) ) ),
		);
	}

	/**
	 * Tells whether the shop's own add-to-cart button should be hidden.
	 *
	 * It is hidden rather than removed, on purpose. The shop's own button, its quantity
	 * field and any fields other extensions added all stay in the form and keep working —
	 * the editor submits that form when the design is finished. Removing the button would
	 * break every extension that expects to be posted along with it.
	 *
	 * @return bool
	 */
	public function hides_add_to_cart_button(): bool {
		/**
		 * Filters whether the shop's own add-to-cart button is hidden on personalizable products.
		 *
		 * @since 2.0.0
		 *
		 * @param bool $hide Whether to hide it.
		 */
		return (bool) apply_filters( 'printess_v2_hide_add_to_cart_button', true );
	}

	/**
	 * Where SlimUi finds the parts of a product page it works with (step 14).
	 *
	 * - `variations`: the variant selector, hidden and replaced by SlimUi's controls. It stays
	 *   in the form, so the chosen options are still posted.
	 * - `gallery`: the product gallery whose images show the design. `root` is the gallery,
	 *   `slide` one main image's wrapper (the media index counts these, clones excluded),
	 *   `clone` marks a slider's copies, `active` the slide being viewed, and `controls` the
	 *   arrows, dots and thumbnails hidden while SlimUi's page buttons are on.
	 * - `price`: the product's price, which SlimUi's price is written into.
	 *
	 * Comma-separated CSS selectors. The defaults cover WooCommerce's own gallery (also inside
	 * the block theme's Product Image Gallery block) and both the classic and the block price.
	 *
	 * @return array<string, mixed>
	 */
	public function slim_ui_selectors(): array {
		$selectors = array(
			'variations' => 'table.variations',
			'gallery'    => array(
				'root'     => '.woocommerce-product-gallery',
				'slide'    => '.woocommerce-product-gallery__image',
				'clone'    => '.clone',
				'active'   => '.flex-active-slide',
				'controls' => '.flex-control-nav, .flex-direction-nav',
			),
			'price'      => '.wp-block-woocommerce-product-price[data-is-descendent-of-single-product-template], .summary > .price, .entry-summary > .price, .summary .price',
		);

		/**
		 * Filters where SlimUi finds the variant selector, the gallery and the price.
		 *
		 * @since 2.0.0
		 *
		 * @param array<string, mixed> $selectors See Theme_Adapter::slim_ui_selectors().
		 */
		return (array) apply_filters( 'printess_v2_slim_ui_selectors', $selectors );
	}

	/**
	 * The label of the add-to-cart button on a SlimUi product page.
	 *
	 * The product's own add-to-cart text by default: SlimUi needs no "Design now" step, so the
	 * button reads like the shop's own.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public function slim_ui_button_label( $product ): string {
		$label = $product instanceof \WC_Product ? $product->single_add_to_cart_text() : __( 'Add to basket', 'printess-editor' );

		/**
		 * Filters the label of the add-to-cart button on a SlimUi product page.
		 *
		 * @since 2.0.0
		 *
		 * @param string      $label   Button label.
		 * @param \WC_Product $product Product.
		 */
		return (string) apply_filters( 'printess_v2_slim_ui_button_label', $label, $product );
	}

	/**
	 * Tells whether a personalized cart line offers "Edit design" (step 05).
	 *
	 * The link travels as one of the line's item data rows, which is what makes it
	 * theme-independent: the classic cart, checkout review and mini-cart widget print those
	 * rows through `wc_get_formatted_cart_item_data()`, every theme and page builder that keeps
	 * WooCommerce's templates does the same, and the Cart, Checkout and Mini-Cart blocks read
	 * them from the Store API. A theme with a cart of its own can switch the row off here and
	 * print the link itself from {@see self::edit_design_url()}.
	 *
	 * @param array<string, mixed> $item Cart item.
	 * @return bool
	 */
	public function shows_edit_link( array $item ): bool {
		/**
		 * Filters whether a personalized cart line shows the "Edit design" row.
		 *
		 * @since 2.0.0
		 *
		 * @param bool                 $show Whether to show it.
		 * @param array<string, mixed> $item Cart item.
		 */
		return (bool) apply_filters( 'printess_v2_show_edit_design_link', true, $item );
	}

	/**
	 * The label of the "Edit design" link.
	 *
	 * @return string
	 */
	public function edit_link_label(): string {
		/**
		 * Filters the label of the link that reopens a cart line's design.
		 *
		 * @since 2.0.0
		 *
		 * @param string $label Link label.
		 */
		return (string) apply_filters( 'printess_v2_edit_design_label', __( 'Edit design', 'printess-editor' ) );
	}

	/**
	 * The classes on the "Edit design" link.
	 *
	 * By default a compact button at the foot of the line's details, in the theme's own button
	 * style: the theme's `button` classes give it the theme's colours, and the plugin
	 * stylesheet sizes it, puts it last and hides the row's "Design:" label. Drop
	 * `printess-edit-design--button` (and the theme classes) for a plain text link instead.
	 *
	 * @return string[]
	 */
	public function edit_link_classes(): array {
		$classes = array( 'printess-edit-design', 'printess-edit-design--button', 'button' );

		if ( function_exists( 'wc_wp_theme_get_element_class_name' ) ) {
			$element = wc_wp_theme_get_element_class_name( 'button' );

			if ( is_string( $element ) && '' !== $element ) {
				$classes[] = $element;
			}
		}

		/**
		 * Filters the classes on a cart line's "Edit design" link.
		 *
		 * Keep `printess-edit-design`: the edit page's tests and themes find the link by it.
		 *
		 * @since 2.0.0
		 *
		 * @param string[] $classes Class names.
		 */
		$classes = (array) apply_filters( 'printess_v2_edit_design_classes', $classes );

		return array_values( array_unique( array_filter( array_map( 'sanitize_html_class', $classes ) ) ) );
	}

	/**
	 * Where "Edit design" leads for one cart line.
	 *
	 * A query argument on the cart page rather than a rewrite endpoint: it works with plain
	 * permalinks, on a cart page any page builder made, and behind page caches, which exclude
	 * the cart page as a matter of course. Themes with a cart of their own can ask for it with
	 * `apply_filters( 'printess_v2_edit_design_url', '', $cart_item_key )`.
	 *
	 * @param string $key Cart item key.
	 * @return string
	 */
	public function edit_design_url( string $key ): string {
		$url = add_query_arg( Cart_Edit::QUERY_ARG, rawurlencode( $key ), wc_get_cart_url() );

		/**
		 * Filters the address of the page that edits one cart line's design.
		 *
		 * @since 2.0.0
		 *
		 * @param string $url Edit page address.
		 * @param string $key Cart item key.
		 */
		return (string) apply_filters( 'printess_v2_edit_design_page_url', $url, $key );
	}

	/**
	 * Whether a personalized order line shows "Add to basket" (step 11).
	 *
	 * The button is printed on `woocommerce_order_item_meta_end`, which the classic order
	 * details and the Order Confirmation block both print. A theme with an order view of its
	 * own can switch it off here and print a link to {@see Reorder::reorder_url()} itself.
	 *
	 * @param \WC_Order_Item_Product $item  Order line.
	 * @param \WC_Order              $order Order.
	 * @return bool
	 */
	public function shows_reorder_button( $item, $order ): bool {
		/**
		 * Filters whether a personalized order line shows the "Add to basket" button.
		 *
		 * @since 2.0.0
		 *
		 * @param bool                   $show  Whether to show it.
		 * @param \WC_Order_Item_Product $item  Order line.
		 * @param \WC_Order              $order Order.
		 */
		return (bool) apply_filters( 'printess_v2_show_reorder_button', true, $item, $order );
	}

	/**
	 * The label of the "Add to basket" button.
	 *
	 * @return string
	 */
	public function reorder_button_label(): string {
		/**
		 * Filters the label of the button that reopens an ordered design to buy it again.
		 *
		 * @since 2.0.0
		 *
		 * @param string $label Button label.
		 */
		return (string) apply_filters( 'printess_v2_reorder_label', __( 'Add to basket', 'printess-editor' ) );
	}
}
