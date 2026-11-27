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
 * "Edit design" on personalized cart lines, and the page that edits one (step 05).
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Cart_Item_Data;
use Printess\EditorV2\Cart\Cart_Line_Editor;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Rest\Storefront_Controller;
use Printess\EditorV2\Support\Logger;
use Throwable;

/**
 * Offers "Edit design" on every personalized cart line, and serves the page that edits it.
 *
 * The plugin is installed on shops with every kind of theme, so both halves are built to
 * depend on none of them:
 *
 * - **The link is a line item data row** ({@see Theme_Adapter::shows_edit_link()}). One
 *   server-side filter reaches the classic cart, checkout review and mini-cart widget, every
 *   theme or page builder that keeps WooCommerce's templates, and the Cart, Checkout and
 *   Mini-Cart blocks through the Store API — whose client allows `<a href class>` in these
 *   rows. Nothing reads or patches a theme's markup.
 * - **The edit page is a document of its own**, answered at `template_redirect` from a query
 *   argument on the cart page. The editor covers the whole screen, so the theme's templates
 *   have nothing to add, and not rendering them means no block template, page builder layout
 *   or theme script can get in its way. It prints only this plugin's assets, unless a shop
 *   asks for the theme's head and footer (for a consent tool, say) through
 *   `printess_v2_cart_edit_theme_head`.
 *
 * The page carries the line's save token. That is the shopper's own design, shown only to the
 * session whose cart holds it, and the page is sent with no-cache headers so no cache can
 * hand it to anyone else.
 */
final class Cart_Edit {

	/**
	 * The query argument that names the line to edit.
	 */
	public const QUERY_ARG = 'printess-edit-design';

	/**
	 * Cart line editor.
	 *
	 * @var Cart_Line_Editor
	 */
	private Cart_Line_Editor $lines;

	/**
	 * Theme seam.
	 *
	 * @var Theme_Adapter
	 */
	private Theme_Adapter $theme;

	/**
	 * The page that reopens a design.
	 *
	 * @var Design_Page
	 */
	private Design_Page $page;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Builds the cart edit integration.
	 *
	 * @param Cart_Line_Editor $lines  Cart line editor.
	 * @param Theme_Adapter    $theme  Theme seam.
	 * @param Design_Page      $page   The page that reopens a design.
	 * @param Logger           $logger Debug logger.
	 */
	public function __construct( Cart_Line_Editor $lines, Theme_Adapter $theme, Design_Page $page, Logger $logger ) {
		$this->lines  = $lines;
		$this->theme  = $theme;
		$this->page   = $page;
		$this->logger = $logger;
	}

	/**
	 * Registers the link and the page.
	 *
	 * @return void
	 */
	public function register(): void {
		// After the plugin's own page count row, so the link comes last.
		add_filter( 'woocommerce_get_item_data', array( $this, 'add_edit_link' ), 20, 2 );
		add_filter( 'printess_v2_edit_design_url', array( $this, 'edit_url_for' ), 10, 2 );
		add_filter( 'query_vars', array( $this, 'add_query_var' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render_edit_page' ), 5 );

		// The link is styled as a button, so every place a cart is shown needs the stylesheet.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_style' ) );
		add_filter( 'render_block_woocommerce/mini-cart', array( $this, 'enqueue_style_with_block' ) );
		add_action( 'woocommerce_before_mini_cart', array( $this->page, 'enqueue_style' ) );
	}

	/**
	 * Loads the stylesheet on the cart and checkout pages.
	 *
	 * @return void
	 */
	public function enqueue_style(): void {
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) ) {
			$this->page->enqueue_style();
		}
	}

	/**
	 * Loads the stylesheet wherever the Mini-Cart block is rendered, usually every page header.
	 *
	 * A block theme renders its template before the head is printed, so this lands in the head.
	 *
	 * @param mixed $content Rendered block.
	 * @return mixed
	 */
	public function enqueue_style_with_block( $content ) {
		$this->page->enqueue_style();

		return $content;
	}

	/**
	 * Declares the edit page's query argument, so WordPress parses it like any other.
	 *
	 * @param mixed $vars Public query variables.
	 * @return mixed
	 */
	public function add_query_var( $vars ) {
		if ( is_array( $vars ) ) {
			$vars[] = self::QUERY_ARG;
		}

		return $vars;
	}

	/**
	 * Adds the "Edit design" row to a personalized line.
	 *
	 * @param array<int, array<string, mixed>> $data Existing item data rows.
	 * @param array<string, mixed>             $item Cart item.
	 * @return array<int, array<string, mixed>>
	 */
	public function add_edit_link( $data, $item ) {
		try {
			if ( ! is_array( $data ) || ! is_array( $item ) || ! Cart_Item_Data::is_personalized( $item ) || empty( $item['key'] ) ) {
				return $data;
			}

			if ( ! $this->theme->shows_edit_link( $item ) ) {
				return $data;
			}

			$label = $this->theme->edit_link_label();

			$data[] = array(
				'key'     => __( 'Design', 'printess-editor' ),
				'value'   => $label,
				'display' => sprintf(
					'<a class="%1$s" href="%2$s">%3$s</a>',
					esc_attr( implode( ' ', $this->theme->edit_link_classes() ) ),
					esc_url( $this->theme->edit_design_url( (string) $item['key'] ) ),
					esc_html( $label )
				),
			);
		} catch ( Throwable $error ) {
			// A cart must render even when this row cannot.
			$this->logger->error( 'The "Edit design" link could not be added to a cart line.', array( 'error' => $error->getMessage() ) );
		}

		return $data;
	}

	/**
	 * Answers `printess_v2_edit_design_url` for themes that print the link themselves.
	 *
	 * @param mixed $url Incoming value, normally empty.
	 * @param mixed $key Cart item key.
	 * @return string Empty when the key names no personalized line of this cart.
	 */
	public function edit_url_for( $url, $key ) {
		$key = is_string( $key ) ? $key : '';

		if ( '' === $key || null === $this->lines->find( $key ) ) {
			return is_string( $url ) ? $url : '';
		}

		return $this->theme->edit_design_url( $key );
	}

	/**
	 * Serves the edit page when the request asks for one.
	 *
	 * @return void
	 */
	public function maybe_render_edit_page(): void {
		/*
		 * A read-only page of the caller's own cart: the key names a line in this session and
		 * grants nothing. The change the page leads to is nonce-checked.
		 */
		$requested = get_query_var( self::QUERY_ARG, '' );

		if ( ! is_string( $requested ) || '' === $requested ) {
			return;
		}

		$key = Cart_Line_Editor::normalize_key( sanitize_key( $requested ) );

		try {
			$item = '' === $key ? null : $this->lines->find( $key );

			if ( null === $item ) {
				// Another session's line, a line already gone, or a made-up key: nothing to show.
				wp_safe_redirect( wc_get_cart_url() );
				exit;
			}

			$config = $this->line_config( $item );
		} catch ( Throwable $error ) {
			$this->logger->error( 'The edit page for a cart line could not be prepared.', array( 'error' => $error->getMessage() ) );
			wp_safe_redirect( wc_get_cart_url() );
			exit;
		}

		$this->page->render( $config, __( 'Edit your design', 'printess-editor' ), __( 'Back to cart', 'printess-editor' ) );
	}

	/**
	 * What the edit page's script needs to know about the line.
	 *
	 * @param array<string, mixed> $item Cart item.
	 * @return array<string, mixed>
	 */
	private function line_config( array $item ): array {
		$key   = (string) $item['key'];
		$nonce = wp_create_nonce( Storefront_Controller::edit_nonce_action( $key ) );
		$back  = $this->back_url();

		return array_merge(
			$this->page->product_config( (int) $item['product_id'], $item['data'] ?? null ),
			array(
				'mode'         => 'edit',
				'key'          => $key,
				'nonce'        => $nonce,

				// Sent with the save as they are; a reorder sends its order and line instead.
				'request'      => (object) array(
					'key'   => $key,
					'nonce' => $nonce,
				),
				'saveUrl'      => esc_url_raw( rest_url( Storefront_Controller::NAMESPACE . '/cart/replace' ) ),
				'backUrl'      => $back,
				'afterSaveUrl' => $back,
				'saveToken'    => (string) $item[ Meta_Keys::CART_SAVE_TOKEN ],
				'thumbnailUrl' => Cart_Item_Data::thumbnail_url( $item ),
				'variationId'  => (int) $item['variation_id'],

				// The line's quantity, for the tracking events (W130).
				'quantity'     => (int) ( $item['quantity'] ?? 1 ),

				// Step 14: a line designed in SlimUi is edited in SlimUi.
				'slimUi'       => ! empty( $item[ Meta_Keys::CART_SLIM_UI_ITEM ] ),

				// An object even when empty, so the script can lay the editor's options over it.
				'attributes'   => (object) ( is_array( $item['variation'] ?? null ) ? $item['variation'] : array() ),
			)
		);
	}

	/**
	 * Where the shopper returns to: the page they came from, if it is this shop's, or the cart.
	 *
	 * Opening "Edit design" from the checkout's order summary should lead back to the checkout.
	 *
	 * @return string
	 */
	private function back_url(): string {
		$cart    = wc_get_cart_url();
		$referer = wp_get_referer();

		if ( ! is_string( $referer ) || '' === $referer || false !== strpos( $referer, self::QUERY_ARG ) ) {
			return $cart;
		}

		return wp_validate_redirect( $referer, $cart );
	}
}
