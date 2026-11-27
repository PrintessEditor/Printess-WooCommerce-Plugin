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
 * The storefront scripts, and the configuration they run on.
 */

namespace Printess\EditorV2\Storefront;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Cart\Cart_Item_Data;
use Printess\EditorV2\Designs\Shop_Product;
use Printess\EditorV2\Designs\Shop_User;
use Printess\EditorV2\Pricing\Price_Config;
use Printess\EditorV2\Product\Book_Settings;
use Printess\EditorV2\Product\Merge_Templates;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Option_Map;
use Printess\EditorV2\Product\Preselected_Fields;
use Printess\EditorV2\Product\Product_Settings;
use Printess\EditorV2\Product\Slim_Ui;
use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use WC_Product;
use WC_Product_Variable;

/**
 * Registers the storefront assets and hands the editor its parameters.
 *
 * Two rules govern what goes into the page here, and both are the opposite of what version 1
 * did:
 *
 * - **The service token is never in this file.** Only the shop token reaches the browser; it
 *   is public by design. Version 1 printed the service token into admin product HTML, which
 *   is a credential in a page anyone with author access could read.
 * - **A price the browser may show, never one it may charge.** The page carries the shop's
 *   own way of writing an amount and the product's current display price, so the editor can
 *   show what the chosen variation costs. Nothing that comes back from the browser decides
 *   what a line costs: the cart prices every line from the product and the variation the
 *   server resolves, and everything else the shopper sends back is re-validated there.
 * - **Nothing personal.** The page is the same for every visitor, so a full-page cache may
 *   serve it to anyone. Preset values that come from the shopper's own profile are fetched
 *   by the browser from {@see Customer_Fields}, which is never cached.
 *
 * The editor loader itself is fetched from the Printess CDN as a module, on the first click,
 * and never on page load. It is a large download and most visitors never open it.
 */
final class Assets {

	/**
	 * Script handle for the editor integration.
	 */
	private const HANDLE = 'printess-v2-editor';

	/**
	 * Script handle for what the product page and the cart edit page share.
	 *
	 * The shop-wide configuration is attached to this one, so either page gets it.
	 */
	private const CORE_HANDLE = 'printess-v2-core';

	/**
	 * Script handle for the cart line edit page (step 05).
	 */
	private const CART_EDIT_HANDLE = 'printess-v2-cart-edit';

	/**
	 * Script handle of the merchant's editor for an ordered design (step 12).
	 */
	private const ORDER_DESIGN_HANDLE = 'printess-v2-order-design';

	/**
	 * Script handle of the "Saved designs" account page (step 13).
	 */
	private const SAVED_DESIGNS_HANDLE = 'printess-v2-saved-designs';

	/**
	 * Script handle of a SlimUi product page (step 14).
	 */
	private const SLIM_UI_HANDLE = 'printess-v2-slim-ui';

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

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
	 * Attribute reader.
	 *
	 * @var Option_Map
	 */
	private Option_Map $options;

	/**
	 * Preselected form field resolver.
	 *
	 * @var Preselected_Fields
	 */
	private Preselected_Fields $preselected;

	/**
	 * Merge template rows.
	 *
	 * @var Merge_Templates
	 */
	private Merge_Templates $merge;

	/**
	 * Price configurations (step 08).
	 *
	 * @var Price_Config
	 */
	private Price_Config $prices;

	/**
	 * Photobook settings (step 07).
	 *
	 * @var Book_Settings
	 */
	private Book_Settings $books;

	/**
	 * SlimUi settings (step 14).
	 *
	 * @var Slim_Ui
	 */
	private Slim_Ui $slim;

	/**
	 * Whether the shared configuration has already been attached.
	 *
	 * @var bool
	 */
	private bool $configured = false;

	/**
	 * Builds the asset manager.
	 *
	 * @param Settings           $settings    Global settings.
	 * @param Product_Settings   $products    Product settings resolver.
	 * @param Theme_Adapter      $theme       Theme seam.
	 * @param Option_Map         $options     Attribute reader.
	 * @param Preselected_Fields $preselected Preselected form field resolver.
	 * @param Merge_Templates    $merge       Merge template rows.
	 * @param Price_Config       $prices      Price configurations.
	 * @param Book_Settings      $books       Photobook settings.
	 * @param Slim_Ui|null       $slim        SlimUi settings; built from the resolver when absent.
	 */
	public function __construct( Settings $settings, Product_Settings $products, Theme_Adapter $theme, Option_Map $options, Preselected_Fields $preselected, Merge_Templates $merge, Price_Config $prices, Book_Settings $books, ?Slim_Ui $slim = null ) {
		$this->slim        = $slim ?? new Slim_Ui( $products );
		$this->settings    = $settings;
		$this->products    = $products;
		$this->theme       = $theme;
		$this->options     = $options;
		$this->preselected = $preselected;
		$this->merge       = $merge;
		$this->prices      = $prices;
		$this->books       = $books;
	}

	/**
	 * The book settings a page needs for a product (step 07), with nothing set left out.
	 *
	 * @param WC_Product $product Product (the parent of a variation).
	 * @return array<string, mixed>
	 */
	public function book_config( WC_Product $product ): array {
		return $this->books->storefront( $product, $this->options->for_product( $product ) );
	}

	/**
	 * Whether a product's price depends on the design (step 08).
	 *
	 * The page then asks the price preview for every price the editor shows; without it the
	 * product's own price is enough and is resolved in the browser, with no request.
	 *
	 * @param int $product_id Product or variation id.
	 * @return bool
	 */
	public function has_custom_pricing( int $product_id ): bool {
		return Price_Config::is_active( $this->prices->for_product( $product_id ) );
	}

	/**
	 * Whether a product's page shows SlimUi instead of the "Design now" button (step 14).
	 *
	 * @param int $product_id Product id.
	 * @return bool
	 */
	public function uses_slim_ui( int $product_id ): bool {
		return $this->slim->is_enabled( $product_id );
	}

	/**
	 * A variable product's variations, reduced to what resolving one and pricing it needs.
	 *
	 * For pages that resolve a variation in the browser without WooCommerce's variation form:
	 * a design page has no form at all, and SlimUi must not set it off (P27). Printed whole
	 * even above WooCommerce's AJAX threshold, because there is no form to ask the server
	 * through; the reduced rows are small.
	 *
	 * @param mixed $product Parent product.
	 * @return array<int, array<string, mixed>>
	 */
	public function variation_rows( $product ): array {
		if ( ! $product instanceof WC_Product_Variable ) {
			return array();
		}

		$rows = array();

		foreach ( $product->get_available_variations() as $variation ) {
			if ( ! is_array( $variation ) ) {
				continue;
			}

			$rows[] = array(
				'variation_id'          => (int) $variation['variation_id'],
				'attributes'            => (object) ( $variation['attributes'] ?? array() ),
				'display_price'         => (float) ( $variation['display_price'] ?? 0 ),
				'display_regular_price' => (float) ( $variation['display_regular_price'] ?? 0 ),
				'is_purchasable'        => ! empty( $variation['is_purchasable'] ),
				'is_in_stock'           => ! empty( $variation['is_in_stock'] ),
			);
		}

		return $rows;
	}

	/**
	 * Registers the assets so they can be enqueued when a page turns out to need them.
	 *
	 * Registration happens on `init`, not on `wp_enqueue_scripts`, and that is not a style
	 * choice — it is the difference between the editor working and not working on a block
	 * theme. A block theme renders the product template **before** `wp_enqueue_scripts` runs,
	 * so by the time the add-to-cart hooks fire there is nothing registered yet.
	 * `wp_enqueue_script()` on an unknown handle still queues it and resolves later, so the
	 * file loads and everything looks fine — but `wp_add_inline_script()` needs a registered
	 * item and silently does nothing. The result is a page with the script and no
	 * configuration, and a button that cannot open anything.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_assets' ) );
	}

	/**
	 * Declares the storefront assets without loading them.
	 *
	 * Safe to call more than once, so nothing has to reason about whether `init` has run.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		if ( wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}

		wp_register_style(
			self::HANDLE,
			PRINTESS_V2_URL . 'assets/storefront/storefront.css',
			array(),
			PRINTESS_V2_VERSION
		);

		wp_register_script(
			self::CORE_HANDLE,
			PRINTESS_V2_URL . 'assets/storefront/core.js',
			array(),
			PRINTESS_V2_VERSION,
			true
		);

		wp_register_script(
			self::HANDLE,
			PRINTESS_V2_URL . 'assets/storefront/editor.js',
			array( self::CORE_HANDLE ),
			PRINTESS_V2_VERSION,
			true
		);

		wp_register_script(
			self::CART_EDIT_HANDLE,
			PRINTESS_V2_URL . 'assets/storefront/cart-edit.js',
			array( self::CORE_HANDLE ),
			PRINTESS_V2_VERSION,
			true
		);

		wp_register_script(
			self::SLIM_UI_HANDLE,
			PRINTESS_V2_URL . 'assets/storefront/slim-ui.js',
			array( self::CORE_HANDLE ),
			PRINTESS_V2_VERSION,
			true
		);

		wp_register_script(
			self::SAVED_DESIGNS_HANDLE,
			PRINTESS_V2_URL . 'assets/storefront/saved-designs.js',
			array(),
			PRINTESS_V2_VERSION,
			true
		);

		wp_register_script(
			self::ORDER_DESIGN_HANDLE,
			PRINTESS_V2_URL . 'assets/admin/order-design.js',
			array( self::CORE_HANDLE ),
			PRINTESS_V2_VERSION,
			true
		);
	}

	/**
	 * Loads only the storefront stylesheet, for pages that show the plugin's buttons but no editor.
	 *
	 * The order view's "Add to basket" (step 11) is a theme button inside a table cell; without
	 * this sheet it stays an inline element, and the theme's padding spills over the row border.
	 * Safe to call late: a style queued after the head is printed in the footer.
	 *
	 * @return void
	 */
	public function enqueue_style(): void {
		$this->register_assets();

		wp_enqueue_style( self::HANDLE );
	}

	/**
	 * Loads the cart line edit page's script with the line it edits (step 05).
	 *
	 * @param array<string, mixed> $line What the page needs about the line; see Cart_Edit.
	 * @return array<string, string> The handles the page has to print, scripts and styles.
	 */
	public function enqueue_cart_edit( array $line ): array {
		$this->register_assets();

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::CART_EDIT_HANDLE );

		$this->attach_shared_config();

		wp_add_inline_script(
			self::CART_EDIT_HANDLE,
			'window.printessCartLine = ' . wp_json_encode( $line ) . ';',
			'before'
		);

		return array(
			'script' => self::CART_EDIT_HANDLE,
			'style'  => self::HANDLE,
		);
	}

	/**
	 * Loads the "Saved designs" account page's script (step 13).
	 *
	 * @param array<string, mixed> $page Its routes, nonce and strings.
	 * @return void
	 */
	public function enqueue_saved_designs( array $page ): void {
		$this->register_assets();

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::SAVED_DESIGNS_HANDLE );

		wp_add_inline_script(
			self::SAVED_DESIGNS_HANDLE,
			'window.printessSavedDesigns = ' . wp_json_encode( $page ) . ';',
			'before'
		);
	}

	/**
	 * Loads the merchant's editor for an ordered design, with the line it edits (step 12).
	 *
	 * The same shared configuration as the storefront: the shop token, the editor theme and
	 * language and the thumbnail size are the shop's, whoever opens the editor.
	 *
	 * @param array<string, mixed> $line What the page needs about the line; see Order\Design_Editor.
	 * @return array<string, string> The handles the page has to print, scripts and styles.
	 */
	public function enqueue_order_design( array $line ): array {
		$this->register_assets();

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::ORDER_DESIGN_HANDLE );

		$this->attach_shared_config();

		wp_add_inline_script(
			self::ORDER_DESIGN_HANDLE,
			'window.printessOrderLine = ' . wp_json_encode( $line ) . ';',
			'before'
		);

		return array(
			'script' => self::ORDER_DESIGN_HANDLE,
			'style'  => self::HANDLE,
		);
	}

	/**
	 * Loads the editor integration for one product.
	 *
	 * @param WC_Product $product Product being rendered.
	 * @return void
	 */
	public function enqueue_editor( WC_Product $product ): void {
		// Belt and braces: a theme that renders a product before `init` would still work.
		$this->register_assets();

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );

		$this->attach_shared_config();

		/*
		 * Per product rather than per page: an archive, a cross-sell row or a page builder
		 * can put several personalizable products on one page, and each needs its own
		 * template. The script keys them by product id.
		 */
		wp_add_inline_script(
			self::HANDLE,
			sprintf(
				'window.printessProducts = window.printessProducts || {}; window.printessProducts[%1$s] = %2$s;',
				wp_json_encode( (string) $product->get_id() ),
				wp_json_encode( $this->product_config( $product ) + $this->linked_design( $product ) )
			),
			'before'
		);
	}

	/**
	 * Whether a product's cart quantity is its design's record count.
	 *
	 * @param int $product_id Product id.
	 * @return bool
	 */
	public function record_quantity( int $product_id ): bool {
		return null === $this->circulation( $product_id ) && $this->products->get_bool( $product_id, Meta_Keys::RECORD_COUNT_QUANTITY );
	}

	/**
	 * A product's circulation table and column (W139), null when it has none.
	 *
	 * The page counts the prints only to show the price in the editor; the cart counts them
	 * again from the design (Circulation).
	 *
	 * @param int $product_id Product (parent) id.
	 * @return array{field: string}|null
	 */
	public function circulation( int $product_id ): ?array {
		$field = trim( (string) $this->products->get_own( $product_id, Meta_Keys::CIRCULATION_FIELD ) );

		if ( '' === $field ) {
			return null;
		}

		return array( 'field' => $field );
	}

	/**
	 * The editor theme a product opens in, '' for the shop's default (W129).
	 *
	 * @param int $product_id Product or variation id.
	 * @return string
	 */
	public function editor_theme( int $product_id ): string {
		$theme = $this->products->get( $product_id, Meta_Keys::EDITOR_THEME );

		return is_string( $theme ) ? trim( $theme ) : '';
	}

	/**
	 * `openDesign` for the product the page is about, when a version 1 link named a design.
	 *
	 * Only on the product's own page, and only for the main product: a cross-sell row on the same
	 * page must not open it too.
	 *
	 * @param WC_Product $product Product being rendered.
	 * @return array<string, mixed>
	 */
	private function linked_design( WC_Product $product ): array {
		$design = Product_Page::linked_design();

		if ( null === $design || ! is_product() || (int) get_queried_object_id() !== $product->get_id() ) {
			return array();
		}

		// A design a version 1 link opened goes to the cart after the add, as there (W128).
		return array( 'openDesign' => $design + array( 'afterAddUrl' => esc_url_raw( wc_get_cart_url() ) ) );
	}

	/**
	 * Loads SlimUi for one product (step 14), with the same per-product configuration.
	 *
	 * @param WC_Product $product Product being rendered.
	 * @return void
	 */
	public function enqueue_slim_ui( WC_Product $product ): void {
		$this->register_assets();

		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::SLIM_UI_HANDLE );

		$this->attach_shared_config();

		wp_add_inline_script(
			self::SLIM_UI_HANDLE,
			sprintf(
				'window.printessProducts = window.printessProducts || {}; window.printessProducts[%1$s] = %2$s;',
				wp_json_encode( (string) $product->get_id() ),
				wp_json_encode( $this->product_config( $product ) )
			),
			'before'
		);
	}

	/**
	 * Attaches the configuration every editor instance on the page shares.
	 *
	 * @return void
	 */
	private function attach_shared_config(): void {
		if ( $this->configured ) {
			return;
		}

		$this->configured = true;

		wp_add_inline_script(
			self::CORE_HANDLE,
			'window.printessConfig = ' . wp_json_encode( $this->shared_config() ) . ';',
			'before'
		);
	}

	/**
	 * What version 1's tracking events say about a product (W130), or null while they are off.
	 *
	 * The product's name, and a label per attribute field of the product form
	 * (`attribute_<key>` => the attribute's label, as version 1 named them in `variant`).
	 *
	 * @param WC_Product|null $product Product, the parent of a variation.
	 * @return array{name: string, labels: array<string, string>}|null
	 */
	public function tracking_item( $product ): ?array {
		if ( ! $product instanceof WC_Product || ! (bool) $this->settings->get( Defaults::WRITE_TRACKING_EVENTS ) ) {
			return null;
		}

		$labels = array();

		foreach ( $product->get_attributes() as $key => $attribute ) {
			if ( $attribute instanceof \WC_Product_Attribute ) {
				$labels[ 'attribute_' . sanitize_title( (string) $key ) ] = $attribute->is_taxonomy() ? wc_attribute_label( $attribute->get_name() ) : $attribute->get_name();
			}
		}

		return array(
			'name'   => $product->get_name(),
			'labels' => $labels,
		);
	}

	/**
	 * The shop-wide editor configuration.
	 *
	 * @return array<string, mixed>
	 */
	private function shared_config(): array {
		$language = (string) $this->settings->get( Defaults::EDITOR_LANGUAGE );

		return array(
			'loaderUrl'            => $this->settings->editor_loader_url(),

			// Step 14: SlimUi is a module of its own, loaded only on a SlimUi page.
			'slimUi'               => array(
				'loaderUrl' => $this->settings->slim_ui_loader_url(),
				'selectors' => $this->theme->slim_ui_selectors(),
			),
			'shopToken'            => (string) $this->settings->get( Defaults::SHOP_TOKEN ),
			'theme'                => (string) $this->settings->get( Defaults::DEFAULT_THEME ),

			/*
			 * `auto` means "let the editor decide", which the editor expresses by not being
			 * given a translation key at all. Sending the string "auto" would make it look
			 * for a language called auto.
			 */
			'language'             => 'auto' === $language ? '' : $language,

			'thumbnail'            => array(
				'width'  => (int) $this->settings->get( Defaults::THUMBNAIL_WIDTH ),
				'height' => (int) $this->settings->get( Defaults::THUMBNAIL_HEIGHT ),
			),
			'transport'            => $this->theme->transport(),
			'selectors'            => $this->theme->form_selectors(),
			'currency'             => $this->currency_config(),
			'refField'             => Cart_Item_Data::REF_FIELD,
			'restBase'             => esc_url_raw( rest_url( 'printess/v2' ) ),
			'nonce'                => wp_create_nonce( 'wp_rest' ),
			'customer'             => esc_url_raw( Customer_Fields::url() ),
			'debug'                => (bool) $this->settings->get( Defaults::DEBUG ),

			// Version 1's tracking events (W130).
			'tracking'             => (bool) $this->settings->get( Defaults::WRITE_TRACKING_EVENTS ),

			// Version 1's storefront options (W134–W137).
			'addToCartAfterDesign' => $this->theme->adds_to_cart_after_design(),
			'hideWhileEditing'     => $this->theme->hidden_while_editing(),
			'warnOnLeave'          => (bool) $this->settings->get( Defaults::WARN_ON_LEAVE ),
			'importImageUrls'      => (bool) $this->settings->get( Defaults::IMPORT_IMAGE_URLS ),
			'saveReminder'         => (bool) $this->settings->get( Defaults::ENABLE_DESIGN_SAVE ) ? (int) $this->settings->get( Defaults::SAVE_REMINDER_MINUTES ) : 0,
			'editorPrice'          => array(
				'show'        => (bool) $this->settings->get( Defaults::SHOW_PRICE ),
				'legalNotice' => (string) $this->settings->get( Defaults::LEGAL_NOTICE ),
			),

			/*
			 * Step 13. Only where to ask: who the shopper is comes from an uncached endpoint,
			 * never from this page, which may be served from a full-page cache (P30).
			 */
			'saving'               => (bool) $this->settings->get( Defaults::ENABLE_DESIGN_SAVE )
				? array(
					'shopId'     => Shop_User::shop_id(),
					'userUrl'    => esc_url_raw( Shop_User::url() ),
					'pendingUrl' => esc_url_raw( rest_url( 'printess/v2/saved-designs/pending' ) ),
				)
				: null,
			'strings'              => array(
				'loadFailed'    => __( 'The design editor could not be opened. Please try again.', 'printess-editor' ),
				'addFailed'     => __( 'Your design could not be added to the cart. Please try again.', 'printess-editor' ),
				'notReady'      => __( 'The Printess editor is not configured yet.', 'printess-editor' ),
				'saveFailed'    => __( 'Your changes could not be saved. Your cart still holds the design as it was.', 'printess-editor' ),

				// Step 14, shown in SlimUi's status line rather than an alert.
				'slimFailed'    => __( 'The personalization could not be loaded. Please reload the page.', 'printess-editor' ),
				'chooseFirst'   => __( 'Please choose the product options first.', 'printess-editor' ),
				'unavailable'   => __( 'This combination is not available. Please choose another.', 'printess-editor' ),

				// W134: the design button once a design waits for the shop's add to cart.
				'editDesign'    => __( 'Edit design', 'printess-editor' ),

				// W137: the save reminder, in the editor's own dialog.
				'reminderTitle' => __( 'Save your design?', 'printess-editor' ),
				'reminderText'  => __( 'You have been designing for a while. Press Save in the editor to keep your design in your account, so nothing is lost.', 'printess-editor' ),
				'reminderOk'    => __( 'OK', 'printess-editor' ),
			),
		);
	}

	/**
	 * The configuration for one product.
	 *
	 * @param WC_Product $product Product.
	 * @return array<string, mixed>
	 */
	private function product_config( WC_Product $product ): array {
		$product_id = $product->get_id();
		$preset     = $this->preselected->public_rows( $product );
		$merge      = $this->merge->for_editor( $product_id, $this->products->template_name( $product_id ) );

		$config = array(
			'productId'         => $product_id,
			'templateName'      => $this->products->template_name( $product_id ),

			// The product's own editor theme, '' for the shop's (W129).
			'editorTheme'       => $this->editor_theme( $product_id ),

			// Version 1's tracking events (W130): null while the shop has them off.
			'tracking'          => $this->tracking_item( $product ),

			// Where the shopper goes after the add, '' for WooCommerce's own behaviour (W128).
			'redirectUrl'       => ( new Cart_Redirect( $this->products ) )->url_for( $product_id ),

			// "Record count is quantity": quantity and editor price follow the data table's records.
			'recordQuantity'    => $this->record_quantity( $product_id ),

			// Circulation (W139): the editor price is for every print.
			'circulation'       => $this->circulation( $product_id ),
			'isVariable'        => $product->is_type( 'variable' ),

			/*
			 * A variable product's variations may each carry their own template. The script
			 * asks for the variation's template when the shopper picks one; this map means it
			 * does not need a round trip to find out.
			 */
			'variations'        => $this->variation_templates( $product ),

			/*
			 * Step 04. The option map translates between the page's attribute inputs and the
			 * template's form fields in both directions; the group names keep a preset value
			 * from overriding a variant option; the preset rows are the ones every visitor
			 * shares. Whether the shopper's own data is needed is a flag, never the data.
			 */
			'optionMap'         => $this->options->for_product( $product ),
			'groupNames'        => $this->options->group_names( $product ),
			'preselected'       => $preset,
			'hasCustomerFields' => Preselected_Fields::needs_customer( $preset ),

			/*
			 * The price the editor shows before, and for a simple product instead of, anything
			 * WooCommerce's variation script announces. Display only; see the class comment.
			 */
			'price'             => $this->price_for( $product ),

			// Step 08: the editor's price comes from the preview endpoint when this is set.
			'customPricing'     => $this->has_custom_pricing( $product_id ),
		);

		// Step 13: how the product is listed among the shopper's saved designs.
		if ( (bool) $this->settings->get( Defaults::ENABLE_DESIGN_SAVE ) ) {
			$config['shopProduct'] = Shop_Product::describe( $product );
		}

		/*
		 * Step 14. A SlimUi product ignores its merge templates, book settings and page-based
		 * pricing; they stay stored for when SlimUi is switched off. The variations travel
		 * reduced, because SlimUi switches the variation without WooCommerce's variation
		 * script, which would otherwise answer from the form (P27).
		 */
		$slim = $this->slim->storefront( $product_id, $this->products->template_name( $product_id ) );

		if ( array() !== $slim ) {
			$slim['variations'] = $this->variation_rows( $product );
			$config['slimUi']   = $slim;

			return $config;
		}

		/*
		 * Step 06. Sent only when there is something to merge, and only ever used when the
		 * editor starts from the template. A variation's list is sent only where it differs
		 * from the product's, which on most shops means not at all.
		 */
		if ( array() !== $merge ) {
			$config['mergeTemplates'] = $merge;
		}

		/*
		 * Step 07. Book settings and the inside page count apply when the editor starts from
		 * the template; the theme and the page count option also on the cart edit page.
		 */
		$book = $this->book_config( $product );

		if ( array() !== $book ) {
			$config['book'] = $book;
		}

		$variation_merge = $this->variation_merge( $product, $merge );

		if ( array() !== $variation_merge ) {
			$config['variationMerge'] = $variation_merge;
		}

		return $config;
	}

	/**
	 * How this shop writes an amount, so the browser can write one the same way.
	 *
	 * The editor is handed a finished string, not a number, and this is what makes that string
	 * the shop's own rather than a plausible-looking approximation: the same symbol, position,
	 * separators and number of decimals the product page uses. A variation's price arrives in
	 * the browser as a bare number from WooCommerce's own variation data, which is why the
	 * formatting has to travel with it.
	 *
	 * `get_woocommerce_price_format()` returns a `sprintf` pattern carrying `&nbsp;`, and the
	 * symbol is an HTML entity for most currencies. Both are decoded here, because they go into
	 * the editor's price display as text and never through a renderer that would decode them.
	 *
	 * @return array<string, mixed>
	 */
	private function currency_config(): array {
		$symbol   = html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' );
		$decimals = wc_get_price_decimals();
		$decimal  = wc_get_price_decimal_separator();

		return array(
			'code'      => get_woocommerce_currency(),
			'symbol'    => $symbol,
			'format'    => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ),
			'decimals'  => $decimals,
			'decimal'   => $decimal,
			'thousand'  => wc_get_price_thousand_separator(),
			'trimZeros' => $this->trims_zeros( $decimals, $decimal, $symbol ),
		);
	}

	/**
	 * Whether WooCommerce drops a price's zero decimals — "39" rather than "39.00".
	 *
	 * That is decided by a filter only `wc_price()` applies. Formatting one round amount and
	 * looking at the result asks WooCommerce what it actually does, with every filter already
	 * applied, rather than this plugin invoking another plugin's hook on its behalf. The symbol
	 * is removed before looking, in case it contains the decimal separator itself.
	 *
	 * @param int    $decimals Decimals the shop shows.
	 * @param string $decimal  The shop's decimal separator.
	 * @param string $symbol   The shop's currency symbol, decoded.
	 * @return bool
	 */
	private function trims_zeros( int $decimals, string $decimal, string $symbol ): bool {
		if ( $decimals < 1 || '' === $decimal ) {
			return false;
		}

		$probe = html_entity_decode( wp_strip_all_tags( wc_price( 1 ) ), ENT_QUOTES, 'UTF-8' );

		return false === strpos( str_replace( $symbol, '', $probe ), $decimal );
	}

	/**
	 * The product's own display price, for the editor to show.
	 *
	 * `wc_get_price_to_display()` answers for the current customer, currency and tax display,
	 * which is the same answer the product page shows. On a variable product it is the lowest
	 * variation's price; the browser replaces it as soon as WooCommerce settles on a variation,
	 * and the editor is not offered at all until one is chosen.
	 *
	 * @param WC_Product $product Product.
	 * @return array<string, mixed>
	 */
	public function price_for( WC_Product $product ): array {
		$display = (float) wc_get_price_to_display( $product );
		$regular = $product->get_regular_price();

		$price = array(
			'display' => $display,
			'regular' => '' === $regular ? $display : (float) wc_get_price_to_display( $product, array( 'price' => $regular ) ),
			'suffix'  => $this->price_suffix( $product ),
		);

		// "Product name in the editor" (W137): the product's, also for a variation, as in version 1.
		if ( (bool) $this->settings->get( Defaults::SHOW_PRODUCT_NAME ) ) {
			$named         = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : $product;
			$price['name'] = wp_strip_all_tags( $named instanceof WC_Product ? $named->get_name() : $product->get_name() );
		}

		return $price;
	}

	/**
	 * The shop's tax note, when it is one the browser may keep showing.
	 *
	 * WooCommerce's suffix may contain `{price_including_tax}` or `{price_excluding_tax}`, which
	 * resolve against **one** price. The editor switches variations without asking the server,
	 * so a resolved amount inside the note would go stale the moment the shopper changes one,
	 * and a wrong tax figure is worse than none. A plain note — "incl. VAT" — has no such
	 * problem and is passed through.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private function price_suffix( WC_Product $product ): string {
		$configured = (string) get_option( 'woocommerce_price_display_suffix', '' );

		if ( '' === $configured || false !== strpos( $configured, '{price_' ) ) {
			return '';
		}

		return trim( wp_strip_all_tags( $product->get_price_suffix() ) );
	}

	/**
	 * Maps each variation whose merge list differs from the product's to that list.
	 *
	 * An empty list is a real entry here: a variation can have one that stops the product's
	 * list from applying (see {@see Merge_Templates}).
	 *
	 * @param WC_Product                       $product Product.
	 * @param array<int, array<string, mixed>> $shared  The product's own list.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function variation_merge( WC_Product $product, array $shared ): array {
		if ( ! $product->is_type( 'variable' ) || ! method_exists( $product, 'get_children' ) ) {
			return array();
		}

		$lists = array();

		foreach ( $product->get_children() as $variation_id ) {
			$variation_id = (int) $variation_id;
			$rows         = $this->merge->for_editor( $variation_id, $this->products->template_name( $variation_id ) );

			if ( $rows !== $shared ) {
				$lists[ (string) $variation_id ] = $rows;
			}
		}

		return $lists;
	}

	/**
	 * Maps each variation to the template it personalizes with.
	 *
	 * @param WC_Product $product Product.
	 * @return array<string, string>
	 */
	private function variation_templates( WC_Product $product ): array {
		if ( ! $product->is_type( 'variable' ) || ! method_exists( $product, 'get_children' ) ) {
			return array();
		}

		$templates = array();

		foreach ( $product->get_children() as $variation_id ) {
			$template = $this->products->template_name( (int) $variation_id );

			if ( '' !== $template ) {
				$templates[ (string) $variation_id ] = $template;
			}
		}

		return $templates;
	}
}
