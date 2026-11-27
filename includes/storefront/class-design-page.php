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
 * The standalone page that reopens a saved design in the editor.
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Option_Map;
use Printess\EditorV2\Support\View;
use WC_Product;

/**
 * Renders the page that reopens a design: a cart line's (step 05) or an ordered line's (step 11).
 *
 * Both open a save token rather than a template, on a page of their own with no product form,
 * so both need the same things about the product printed into the page, and the same document
 * around the editor:
 *
 * - **The product half of the config**: the option map, the variations reduced to what
 *   resolving and pricing one needs, the price formatting, whether custom pricing applies, and
 *   from the book settings only the theme and the page count option.
 * - **A document of its own**, outside the theme's templates, sent uncacheable and `noindex`
 *   because it carries the shopper's own save token.
 *
 * A line designed in SlimUi (step 14) gets SlimUi's variant of the page: SlimUi's controls
 * beside a preview that starts as the line's thumbnail, instead of the full-screen editor.
 */
final class Design_Page {

	/**
	 * Storefront assets.
	 *
	 * @var Assets
	 */
	private Assets $assets;

	/**
	 * Attribute reader.
	 *
	 * @var Option_Map
	 */
	private Option_Map $options;

	/**
	 * Builds the page.
	 *
	 * @param Assets     $assets  Storefront assets.
	 * @param Option_Map $options Attribute reader.
	 */
	public function __construct( Assets $assets, Option_Map $options ) {
		$this->assets  = $assets;
		$this->options = $options;
	}

	/**
	 * What the page's script needs about the product the design belongs to.
	 *
	 * @param int   $product_id Parent product.
	 * @param mixed $priced     The product or variation whose price the page starts with.
	 * @return array<string, mixed>
	 */
	public function product_config( int $product_id, $priced ): array {
		$parent = wc_get_product( $product_id );

		return array(
			'productId'      => $product_id,
			'optionMap'      => $parent instanceof WC_Product ? $this->options->for_product( $parent ) : array(),
			'variations'     => $this->assets->variation_rows( $parent ),
			'price'          => $priced instanceof WC_Product ? $this->assets->price_for( $priced ) : array(),

			// Step 08: as on the product page, the price then comes from the preview endpoint.
			'customPricing'  => $this->assets->has_custom_pricing( $product_id ),

			// "Record count is quantity", as on the product page.
			'recordQuantity' => $this->assets->record_quantity( $product_id ),

			// Circulation, as on the product page (W139).
			'circulation'    => $this->assets->circulation( $product_id ),

			// The product's own editor theme, as on the product page (W129).
			'editorTheme'    => $this->assets->editor_theme( $product_id ),

			// Version 1's tracking events, as on the product page (W130).
			'tracking'       => $this->assets->tracking_item( $parent instanceof WC_Product ? $parent : null ),

			// Step 07: only the theme and the page count option; the design holds its own pages.
			'book'           => $this->book( $parent ),
		);
	}

	/**
	 * Loads the storefront stylesheet on a page that only shows a button leading here.
	 *
	 * @return void
	 */
	public function enqueue_style(): void {
		$this->assets->enqueue_style();
	}

	/**
	 * Sends the page and ends the request.
	 *
	 * @param array<string, mixed> $config     What the page's script needs; see Cart_Edit and Reorder.
	 * @param string               $title      Document title.
	 * @param string               $back_label Label of the way back shown while the editor loads.
	 * @return void
	 */
	public function render( array $config, string $title, string $back_label ): void {
		$handles = $this->assets->enqueue_cart_edit( $config );

		nocache_headers();
		status_header( 200 );

		View::render(
			! empty( $config['slimUi'] ) ? 'includes/storefront/views/slim-ui-edit-page.php' : 'includes/storefront/views/cart-edit-page.php',
			array(
				'script'     => $handles['script'],
				'style'      => $handles['style'],
				'back_url'   => (string) ( $config['backUrl'] ?? '' ),
				'title'      => $title,
				'back_label' => $back_label,
				'theme_head' => $this->uses_theme_head(),

				// Step 14: what the SlimUi variant shows before SlimUi has loaded.
				'thumbnail'  => (string) ( $config['thumbnailUrl'] ?? '' ),
				'save_label' => 'edit' === ( $config['mode'] ?? 'edit' ) ? __( 'Update basket', 'printess-editor' ) : __( 'Add to basket', 'printess-editor' ),
			)
		);

		exit;
	}

	/**
	 * What the page takes from the book settings: the theme and the page count option.
	 *
	 * Book settings and the fixed page count are not applied to a design being reopened; it
	 * already has its pages.
	 *
	 * @param mixed $product Parent product.
	 * @return object
	 */
	private function book( $product ): object {
		$book = $product instanceof WC_Product ? $this->assets->book_config( $product ) : array();

		return (object) array_intersect_key( $book, array_flip( array( 'theme', 'pageCountGroup' ) ) );
	}

	/**
	 * Whether the page prints the theme's head and footer around the editor.
	 *
	 * @return bool
	 */
	private function uses_theme_head(): bool {
		/**
		 * Filters whether the design edit pages run the theme's `wp_head` and `wp_footer`.
		 *
		 * Off by default, so no theme or plugin script can interfere with the editor. Switch it
		 * on when the shop needs something those hooks print on every page, such as a cookie
		 * consent tool. Applies to the cart edit page and the reorder page alike.
		 *
		 * @since 2.0.0
		 *
		 * @param bool $use Whether to print them.
		 */
		return (bool) apply_filters( 'printess_v2_cart_edit_theme_head', false );
	}
}
