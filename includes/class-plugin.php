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
 * Plugin bootstrap and service wiring.
 */

namespace Printess\EditorV2;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Api\Catalog;
use Printess\EditorV2\Api\Client;
use Printess\EditorV2\Cart\Cart_Bridge;
use Printess\EditorV2\Cart\Cart_Item_Data;
use Printess\EditorV2\Cart\Cart_Line_Editor;
use Printess\EditorV2\Cart\Cart_Sorter;
use Printess\EditorV2\Cart\Circulation;
use Printess\EditorV2\Cart\Record_Quantity;
use Printess\EditorV2\Cart\Design_Session;
use Printess\EditorV2\Cart\Variation_Resolver;
use Printess\EditorV2\Compat\Installer;
use Printess\EditorV2\Designs\Account_Page;
use Printess\EditorV2\Engine\Engine;
use Printess\EditorV2\Engine\Engine_Page;
use Printess\EditorV2\Designs\Resume_Page;
use Printess\EditorV2\Designs\Saved_Designs;
use Printess\EditorV2\Designs\Shop_User;
use Printess\EditorV2\Order\Admin_Order_UI;
use Printess\EditorV2\Order\Design_Editor;
use Printess\EditorV2\Order\Dropshipping;
use Printess\EditorV2\Order\Emails;
use Printess\EditorV2\Order\Order_Item_Display;
use Printess\EditorV2\Order\Order_Line_Data;
use Printess\EditorV2\Order\Production_Service;
use Printess\EditorV2\Order\Reproduction;
use Printess\EditorV2\Pricing\Cart_Pricing;
use Printess\EditorV2\Pricing\Price_Config;
use Printess\EditorV2\Product\Book_Settings;
use Printess\EditorV2\Product\Merge_Templates;
use Printess\EditorV2\Product\Option_Map;
use Printess\EditorV2\Product\Preselected_Fields;
use Printess\EditorV2\Product\Product_Settings;
use Printess\EditorV2\Product\Product_Tab;
use Printess\EditorV2\Product\Slim_Ui;
use Printess\EditorV2\Rest\Admin_Controller;
use Printess\EditorV2\Rest\Legacy_Callbacks;
use Printess\EditorV2\Rest\Price_Controller;
use Printess\EditorV2\Rest\Production_Callback;
use Printess\EditorV2\Rest\Storefront_Controller;
use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Settings\Settings_Page;
use Printess\EditorV2\Settings\V1_Importer;
use Printess\EditorV2\Storefront\Assets;
use Printess\EditorV2\Storefront\Blocks;
use Printess\EditorV2\Storefront\Cart;
use Printess\EditorV2\Storefront\Cart_Edit;
use Printess\EditorV2\Storefront\Cart_Redirect;
use Printess\EditorV2\Storefront\Customer_Fields;
use Printess\EditorV2\Storefront\Design_Page;
use Printess\EditorV2\Storefront\Product_Page;
use Printess\EditorV2\Storefront\Reorder;
use Printess\EditorV2\Storefront\Theme_Adapter;
use Printess\EditorV2\Storefront\Theme_Report;
use Printess\EditorV2\Support\Logger;

/**
 * Composition root.
 *
 * Services are plain objects constructed here and asked to register their own hooks.
 * There is no container on purpose: the dependency graph is shallow and explicit
 * wiring is easier to follow than a resolver.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Global settings accessor.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Backend client.
	 *
	 * @var Client
	 */
	private Client $client;

	/**
	 * Account catalog.
	 *
	 * @var Catalog
	 */
	private Catalog $catalog;

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Staged designs, between the editor and the cart.
	 *
	 * @var Design_Session
	 */
	private Design_Session $designs;

	/**
	 * Cart line writer.
	 *
	 * @var Cart_Item_Data
	 */
	private Cart_Item_Data $cart_items;

	/**
	 * Builds the object graph.
	 */
	private function __construct() {
		$this->settings = new Settings();
		$this->logger   = new Logger( $this->settings );
		$this->client   = new Client( $this->settings, $this->logger );
		$this->catalog  = new Catalog( $this->client, $this->settings );
		$this->products = new Product_Settings();

		$this->designs    = new Design_Session( $this->products, $this->logger, new Circulation( $this->products, $this->client, $this->logger ) );
		$this->cart_items = new Cart_Item_Data( $this->designs, $this->logger );
	}

	/**
	 * Keeps this plugin's own line data out of the order screen's raw meta list.
	 *
	 * @param array<int, string> $keys Hidden meta keys.
	 * @return array<int, string>
	 */
	public function hide_order_item_meta( $keys ): array {
		return array_merge( (array) $keys, Admin_Order_UI::hidden_order_item_meta() );
	}

	/**
	 * Builds the cart bridge.
	 *
	 * @return Cart_Bridge
	 */
	private function cart_bridge(): Cart_Bridge {
		return new Cart_Bridge( $this->designs, $this->cart_items, $this->logger );
	}

	/**
	 * Returns the booted plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Entry point, hooked to `plugins_loaded`.
	 *
	 * @return void
	 */
	public static function boot(): void {
		if ( ! self::woocommerce_is_supported() ) {
			add_action( 'admin_notices', array( self::class, 'render_requirements_notice' ) );

			return;
		}

		self::instance()->register_hooks();
	}

	/**
	 * Registers every hook this plugin owns.
	 *
	 * @return void
	 */
	private function register_hooks(): void {
		$installer = new Installer( $this->settings );

		/*
		 * Version-gated, so this covers the paths activation misses entirely: an update
		 * through the WordPress updater, a directory copied over FTP, a restored backup.
		 * On an up-to-date site it costs one autoloaded option read.
		 */
		$installer->maybe_run();

		add_action( 'wp_loaded', array( $installer, 'maybe_flush_rewrite_rules' ) );

		$theme = new Theme_Adapter( $this->settings );

		$options     = new Option_Map();
		$preselected = new Preselected_Fields( $this->products, $options, $this->settings );
		$merge       = new Merge_Templates( $this->products );
		$prices      = new Price_Config( $this->products );
		$pricing     = new Cart_Pricing( $prices, $this->logger );
		$books       = new Book_Settings( $this->products );
		$slim        = new Slim_Ui( $this->products );

		( new Admin_Controller( $this->catalog, $this->client, $this->settings, new Theme_Report( $theme, $this->products ), $options ) )->register();
		( new Settings_Page( $this->settings, $this->catalog ) )->register();

		( new Product_Tab( $this->settings, $this->products, $this->logger, $options, $preselected, $merge, $prices, $books, $this->catalog, $slim ) )->register();

		/*
		 * The storefront half. These register unconditionally, including in the admin: an
		 * order can be placed from the back office and a cart can be built during a REST
		 * request, and a design that only survives on the front end is a design that is lost
		 * on one of those paths.
		 */
		$this->cart_items->register();
		( new Cart_Sorter( $this->settings ) )->register();

		// "Record count is quantity": the line's quantity is its design's record count.
		( new Record_Quantity() )->register();
		( new Cart_Redirect( $this->products ) )->register();
		( new Order_Line_Data() )->register();
		( new Order_Item_Display( $this->products ) )->register();

		// Step 08: the surcharge is charged by the cart, and previewed for the editor.
		$pricing->register();
		( new Price_Controller( $pricing, $this->products, $this->logger ) )->register();
		$variations = new Variation_Resolver( $this->logger );
		$lines      = new Cart_Line_Editor( $this->designs, $variations, $this->logger );

		( new Cart( $this->products ) )->register();
		( new Blocks( $this->cart_bridge(), $this->logger ) )->register();
		( new Emails( $this->settings ) )->register();

		/*
		 * Production. Registered on every request, not only in the admin: the event that
		 * starts it is a payment, which usually arrives on a gateway callback with no screen
		 * behind it at all.
		 */
		$production = new Production_Service( $this->client, $this->settings, $this->products, $this->logger, new Dropshipping( $this->client, $this->settings, $this->products, $this->logger ) );

		$production->register();
		( new Production_Callback( $production, $this->logger ) )->register();

		// Version 1's URLs: jobs version 1 started still report back after a switch (P80).
		( new Legacy_Callbacks( $production, $this->logger ) )->register();

		// Version 1 switched WooCommerce's unique SKU check off, so its shops may hold duplicate
		// SKUs that version 2 must not suddenly refuse on the next product save (W123).
		add_filter( 'wc_product_has_unique_sku', array( $this, 'unique_sku' ) );
		( new Admin_Order_UI( $production, $this->logger ) )->register();

		// Producing a dropshipped line again: same order number, or a free copy of the order.
		( new Reproduction( $production, $this->settings, $this->logger ) )->register();

		/*
		 * These are the plugin's own plumbing, and WooCommerce would otherwise print all of
		 * them as raw rows under every personalized order line — an 89-character save token
		 * and a JSON blob where the merchant expects to see the variant they sold.
		 */
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_order_item_meta' ) );

		$assets = new Assets( $this->settings, $this->products, $theme, $options, $preselected, $merge, $prices, $books, $slim );

		$assets->register();

		// Step 12: the merchant edits an ordered design, in the same editor setup as the shop.
		( new Design_Editor( $production, $this->designs, $assets, $this->logger ) )->register();
		( new Customer_Fields() )->register();
		( new Product_Page( $this->products, $theme, $assets, $this->logger ) )->register();
		$design_page = new Design_Page( $assets, $options );
		$reorder     = new Reorder( $this->designs, $this->cart_bridge(), $variations, $design_page, $theme, $this->logger );

		( new Cart_Edit( $lines, $theme, $design_page, $this->logger ) )->register();

		// Step 11: "Add to basket" on ordered designs, and the guard on WooCommerce's "Order again".
		$reorder->register();

		// Step 13: customers save designs to their account, and continue them later.
		$shop_user = new Shop_User( $this->settings );
		$saved     = new Saved_Designs( $this->client );

		$shop_user->register();
		( new Account_Page( $shop_user, $saved, $assets, $this->logger ) )->register();
		( new Resume_Page( $shop_user, $saved, $this->designs, $this->cart_bridge(), $variations, $this->products, $design_page, $this->logger ) )->register();
		( new Storefront_Controller( $this->designs, $this->cart_bridge(), $lines, $reorder, $this->logger ) )->register();

		// Changing a token or a domain points at a different Printess account, so every
		// cached list has to go with it.
		add_action( 'printess_v2_settings_saved', array( $this, 'on_settings_saved' ) );

		if ( is_admin() ) {
			add_action( 'admin_notices', array( $this, 'render_import_notice' ) );
		}
	}

	/**
	 * Keeps version 1's rule for shops that ran it: a SKU need not be unique. Asked only when
	 * WooCommerce checks a SKU, so the footprint lookup costs nothing on ordinary requests.
	 *
	 * @param mixed $required Whether WooCommerce requires a unique SKU.
	 * @return mixed
	 */
	public function unique_sku( $required ) {
		return Engine::has_v1_footprint() ? false : $required;
	}

	/**
	 * Reports once what the automatic import took over.
	 *
	 * @return void
	 */
	public function render_import_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$imported = V1_Importer::take_report();

		if ( array() === $imported ) {
			return;
		}

		printf(
			'<div class="notice notice-info is-dismissible"><p>%1$s</p><p>%2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of settings taken over from version 1. */
					_n(
						'Printess version 2 took over %d setting from version 1.',
						'Printess version 2 took over %d settings from version 1.',
						count( $imported ),
						'printess-editor'
					),
					count( $imported )
				)
			),
			esc_html( implode( ', ', $imported ) . '.' ),
			esc_url( Settings_Page::tab_url( 'connection' ) ),
			esc_html__( 'Review them', 'printess-editor' )
		);
	}

	/**
	 * Clears cached account lists when the connection settings change.
	 *
	 * @param string $tab Slug of the tab that was saved.
	 * @return void
	 */
	public function on_settings_saved( string $tab ): void {
		if ( 'connection' === $tab ) {
			$this->catalog->flush_cache();
		}
	}

	/**
	 * Returns the global settings accessor.
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		return $this->settings;
	}

	/**
	 * Returns the debug logger.
	 *
	 * @return Logger
	 */
	public function logger(): Logger {
		return $this->logger;
	}

	/**
	 * Returns the backend client.
	 *
	 * @return Client
	 */
	public function client(): Client {
		return $this->client;
	}

	/**
	 * Returns the account catalog.
	 *
	 * @return Catalog
	 */
	public function catalog(): Catalog {
		return $this->catalog;
	}

	/**
	 * Returns the product settings resolver.
	 *
	 * @return Product_Settings
	 */
	public function products(): Product_Settings {
		return $this->products;
	}

	/**
	 * Tells whether a supported WooCommerce version is active.
	 *
	 * @return bool
	 */
	private static function woocommerce_is_supported(): bool {
		if ( ! defined( 'WC_VERSION' ) ) {
			return false;
		}

		return version_compare( WC_VERSION, PRINTESS_V2_MIN_WC, '>=' );
	}

	/**
	 * Shows why the plugin did not start.
	 *
	 * @return void
	 */
	public static function render_requirements_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$message = sprintf(
			/* translators: %s: minimum supported WooCommerce version. */
			__( 'Printess version 2 needs WooCommerce %s or newer, so Printess is inactive. Update WooCommerce, or switch to version 1:', 'printess-editor' ),
			PRINTESS_V2_MIN_WC
		);

		printf(
			'<div class="notice notice-error"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( $message ),
			esc_url( Engine_Page::url() ),
			esc_html__( 'Printess engine', 'printess-editor' )
		);
	}

	/**
	 * Runs on plugin activation.
	 *
	 * Flushing rewrite rules here is what version 1 never did, which left the
	 * "Saved designs" account endpoint returning a 404 until a merchant re-saved
	 * their permalinks by hand.
	 *
	 * @return void
	 */
	public static function on_activate(): void {
		// Runs unconditionally here so a fresh activation is configured immediately, rather
		// than on the request after it. The same routine is version-gated during boot for
		// the update paths that never reach an activation hook.
		( new Installer( self::instance()->settings() ) )->run();
	}

	/**
	 * Runs on plugin deactivation.
	 *
	 * @return void
	 */
	public static function on_deactivate(): void {
		flush_rewrite_rules( false );
	}
}
