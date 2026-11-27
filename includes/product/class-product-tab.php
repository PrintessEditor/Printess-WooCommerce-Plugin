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
 * The Printess tab on the product screen.
 */

namespace Printess\EditorV2\Product;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Api\Catalog;
use Printess\EditorV2\Compat\Multilingual;
use Printess\EditorV2\Order\Dropshipping;
use Printess\EditorV2\Pricing\Price_Config;
use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Settings\Settings_Page;
use Printess\EditorV2\Support\Logger;
use Printess\EditorV2\Support\View;
use Throwable;
use WC_Product;

/**
 * Adds a Printess tab to the product data box, and saves what it collects.
 *
 * The tab is rendered with this plugin's own card layout rather than WooCommerce's
 * `options_group` helpers. Those helpers produce one flat column of label-and-field rows,
 * which is workable for three fields and unreadable by the time a product carries a
 * template, form fields, merge templates, photobook settings, pricing and production
 * overrides.
 *
 * **Nothing here may break the product screen.** Every entry point is wrapped, because a
 * merchant must always be able to edit price, stock and description even when Printess is
 * unreachable, misconfigured or returning something unexpected. A failure degrades this tab
 * to a message and is written to the log; it never takes the page with it. The same applies
 * to saving: a problem in this tab must not lose the rest of a product edit.
 */
final class Product_Tab {

	/**
	 * Posted alongside the preselected rows, so an empty list can be told from an absent one.
	 */
	public const FORM_FIELDS_MARKER = '_printess_v2_form_fields_present';

	/**
	 * Posted alongside the merge template rows, for the same reason. A variation posts it as
	 * an array keyed by its row in the variations list.
	 */
	public const MERGE_MARKER = '_printess_v2_merge_templates_present';

	/**
	 * Posted with the Pricing card, so a card that never rendered cannot wipe a product's
	 * prices or switch its page count off.
	 */
	public const PRICING_MARKER = '_printess_v2_price_config_present';

	/**
	 * Posted with the Photobook card, for the same reason.
	 */
	public const BOOK_MARKER = '_printess_v2_book_present';

	/**
	 * Posted with the SlimUi card (step 14), for the same reason.
	 */
	public const SLIM_MARKER = '_printess_v2_slim_ui_present';

	/**
	 * On the product screen's body while SlimUi is on: the cards SlimUi does not use are hidden.
	 */
	public const SLIM_BODY_CLASS = 'printess-slim-ui-on';

	/**
	 * Global settings accessor.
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
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Attribute reader.
	 *
	 * @var Option_Map
	 */
	private Option_Map $options;

	/**
	 * Preselected form field rules.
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
	 * Price configurations.
	 *
	 * @var Price_Config
	 */
	private Price_Config $prices;

	/**
	 * Photobook settings.
	 *
	 * @var Book_Settings
	 */
	private Book_Settings $books;

	/**
	 * Catalog, for naming the stored dropship product definition.
	 *
	 * @var Catalog|null
	 */
	private ?Catalog $catalog;

	/**
	 * SlimUi settings (step 14).
	 *
	 * @var Slim_Ui
	 */
	private Slim_Ui $slim;

	/**
	 * Constructor.
	 *
	 * @param Settings           $settings    Global settings accessor.
	 * @param Product_Settings   $products    Product settings resolver.
	 * @param Logger             $logger      Debug logger.
	 * @param Option_Map         $options     Attribute reader.
	 * @param Preselected_Fields $preselected Preselected form field rules.
	 * @param Merge_Templates    $merge       Merge template rows.
	 * @param Price_Config       $prices      Price configurations.
	 * @param Book_Settings      $books       Photobook settings.
	 * @param Catalog|null       $catalog     Catalog, for naming stored Printess choices.
	 * @param Slim_Ui|null       $slim        SlimUi settings; built from the resolver when absent.
	 */
	public function __construct( Settings $settings, Product_Settings $products, Logger $logger, Option_Map $options, Preselected_Fields $preselected, Merge_Templates $merge, Price_Config $prices, Book_Settings $books, ?Catalog $catalog = null, ?Slim_Ui $slim = null ) {
		$this->slim        = $slim ?? new Slim_Ui( $products );
		$this->settings    = $settings;
		$this->products    = $products;
		$this->logger      = $logger;
		$this->options     = $options;
		$this->preselected = $preselected;
		$this->merge       = $merge;
		$this->prices      = $prices;
		$this->books       = $books;
		$this->catalog     = $catalog;
	}

	/**
	 * Registers the tab, its panel, the variation fields and the save handlers.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_panel' ) );

		/*
		 * After WooCommerce's own save at 10, so the attributes the merchant has just edited
		 * are already stored when preset rows are checked against them.
		 */
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_product' ), 20 );

		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'render_variation_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 10, 2 );

		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'admin_body_class', array( $this, 'add_body_class' ) );
	}

	/**
	 * Marks the product screen of a SlimUi product, so the cards it does not use start hidden.
	 *
	 * On the body rather than the panel, because the variations' merge template cards are in
	 * another panel. The SlimUi switch toggles the same class while the merchant edits.
	 *
	 * @param string $classes Space-separated body classes.
	 * @return string
	 */
	public function add_body_class( $classes ) {
		global $post;

		try {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			if ( null === $screen || 'product' !== $screen->post_type || ! $post instanceof \WP_Post ) {
				return $classes;
			}

			if ( in_array( $this->products->get_own( (int) $post->ID, Meta_Keys::SLIM_UI_ENABLED ), array( 'yes', '1', 1, true ), true ) ) {
				$classes .= ' ' . self::SLIM_BODY_CLASS;
			}
		} catch ( Throwable $error ) {
			$this->logger->error( 'The SlimUi state of the product screen could not be read.', array( 'error' => $error->getMessage() ) );
		}

		return $classes;
	}

	/**
	 * Adds the Printess tab.
	 *
	 * @param array<string, array<string, mixed>> $tabs Product data tabs.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_tab( array $tabs ): array {
		$tabs['printess_v2'] = array(
			'label'    => __( 'Printess', 'printess-editor' ),
			'target'   => 'printess_v2_product_data',
			'class'    => array(),
			'priority' => 68,
		);

		return $tabs;
	}

	/**
	 * Renders the tab panel.
	 *
	 * @return void
	 */
	public function render_panel(): void {
		global $post;

		$product_id = $post instanceof \WP_Post ? (int) $post->ID : 0;

		try {
			$product = $product_id > 0 ? wc_get_product( $product_id ) : null;
			$product = $product instanceof WC_Product ? $product : null;

			View::render(
				'includes/product/views/panel.php',
				array(
					'product_id'        => $product_id,
					'template'          => (string) $this->products->get_own( $product_id, Meta_Keys::TEMPLATE_NAME ),
					'print_setting'     => (string) $this->products->get_own( $product_id, Meta_Keys::PRINT_SETTING ),
					'form_fields'       => $this->preselected->sanitize( $this->own_array( $product_id, Meta_Keys::FORM_FIELDS ) ),
					'refused'           => $this->take_refused( $product_id ),
					'variables'         => $this->preselected->variable_choices( $product ),
					'group_names'       => null !== $product ? $this->options->group_names( $product ) : array(),
					'options'           => null !== $product ? $this->options->options( $product ) : array(),
					'merge_templates'   => $this->merge->own_rows( $product_id ),
					'price_config'      => $this->prices->own( $product_id ),
					'show_pages'        => in_array( $this->products->get_own( $product_id, Meta_Keys::SHOW_PAGE_COUNT ), array( 'yes', '1', 1, true ), true ),
					'record_quantity'   => $this->products->get_bool( $product_id, Meta_Keys::RECORD_COUNT_QUANTITY ),
					'circulation_field' => (string) $this->products->get_own( $product_id, Meta_Keys::CIRCULATION_FIELD ),
					'languages'         => Multilingual::languages(),
					'book'              => $this->book_view( $product_id, $product ),
					'slim'              => $this->slim_view( $product_id ),
					'dropshipping'      => $this->dropship_view( $product_id ),
					'redirect_page'     => (string) $this->products->get_own( $product_id, Meta_Keys::CART_REDIRECT_PAGE ),
					'editor_theme'      => (string) $this->products->get_own( $product_id, Meta_Keys::EDITOR_THEME ),
					'configured'        => $this->settings->is_configured(),
					'missing'           => $this->settings->missing_tokens(),
					'settings_url'      => Settings_Page::tab_url( 'connection' ),
				)
			);
		} catch ( Throwable $error ) {
			$this->logger->error( 'The Printess product panel could not be rendered.', array( 'error' => $error->getMessage() ) );
			$this->render_failed_panel();
		}
	}

	/**
	 * Renders the tab as an error message, so the rest of the product screen still works.
	 *
	 * @return void
	 */
	private function render_failed_panel(): void {
		printf(
			'<div id="printess_v2_product_data" class="panel woocommerce_options_panel"><div class="notice notice-error inline"><p>%s</p></div></div>',
			esc_html__( 'The Printess settings for this product could not be loaded. The rest of this product is unaffected and can be saved normally. Switch on Printess logging to see why.', 'printess-editor' )
		);
	}

	/**
	 * Renders the per-variation fields.
	 *
	 * @param int      $loop           Index of the variation in the list.
	 * @param array    $variation_data Variation data, unused.
	 * @param \WP_Post $variation      Variation post.
	 * @return void
	 */
	public function render_variation_fields( $loop, $variation_data, $variation ): void {
		if ( ! $variation instanceof \WP_Post ) {
			return;
		}

		try {
			$variation_id = (int) $variation->ID;
			$parent       = wp_get_post_parent_id( $variation_id );

			View::render(
				'includes/product/views/variation.php',
				array(
					'loop'            => (int) $loop,
					'template'        => (string) $this->products->get_own( $variation_id, Meta_Keys::TEMPLATE_NAME ),
					'parent'          => $parent > 0 ? $this->products->template_name( (int) $parent ) : '',
					'merge_templates' => $this->merge->own_rows( $variation_id ),
					'inherited_merge' => $parent > 0 ? count( $this->merge->rows( (int) $parent ) ) : 0,
					'configured'      => $this->settings->is_configured(),
				)
			);
		} catch ( Throwable $error ) {
			$this->logger->error( 'The Printess variation fields could not be rendered.', array( 'error' => $error->getMessage() ) );
		}
	}

	/**
	 * Saves the product-level fields.
	 *
	 * @param int $product_id Product id.
	 * @return void
	 */
	public function save_product( $product_id ): void {
		$product_id = (int) $product_id;

		// WooCommerce has already checked this nonce; checking it again is what lets the
		// superglobal below be read without a coding-standards exception, and costs nothing.
		if ( ! isset( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_product', $product_id ) ) {
			return;
		}

		$template = isset( $_POST[ Meta_Keys::TEMPLATE_NAME ] )
			? sanitize_text_field( wp_unslash( $_POST[ Meta_Keys::TEMPLATE_NAME ] ) )
			: '';

		$print_setting = isset( $_POST[ Meta_Keys::PRINT_SETTING ] )
			? sanitize_text_field( wp_unslash( $_POST[ Meta_Keys::PRINT_SETTING ] ) )
			: '';

		// Step 10. Absent when the panel was not on the form (quick edit): leave it alone.
		$dropshipping = isset( $_POST[ Meta_Keys::DROPSHIPPING ] ) && is_array( $_POST[ Meta_Keys::DROPSHIPPING ] )
			? Dropshipping::sanitize( map_deep( wp_unslash( $_POST[ Meta_Keys::DROPSHIPPING ] ), 'sanitize_text_field' ), true )
			: null;

		// Absent when the panel was not on the form (quick edit): left alone.
		$redirect_page = isset( $_POST[ Meta_Keys::CART_REDIRECT_PAGE ] )
			? sanitize_title( wp_unslash( $_POST[ Meta_Keys::CART_REDIRECT_PAGE ] ) )
			: null;

		$editor_theme = isset( $_POST[ Meta_Keys::EDITOR_THEME ] )
			? sanitize_text_field( wp_unslash( $_POST[ Meta_Keys::EDITOR_THEME ] ) )
			: null;

		try {
			$this->write_template( $product_id, $template );
			$this->write_setting( $product_id, Meta_Keys::PRINT_SETTING, $print_setting );

			if ( null !== $redirect_page ) {
				$this->write_over_v1( $product_id, Meta_Keys::CART_REDIRECT_PAGE, 'printess_cart_redirect_page', $redirect_page );
			}

			if ( null !== $editor_theme ) {
				$this->write_over_v1( $product_id, Meta_Keys::EDITOR_THEME, 'printess_editor_theme', $editor_theme );
			}

			/*
			 * Stored even as "shop default": deleting it would let a version 1 value on the
			 * same product show through again, which the merchant just chose against.
			 */
			if ( null !== $dropshipping ) {
				update_post_meta( $product_id, Meta_Keys::DROPSHIPPING, $dropshipping );
			}
		} catch ( Throwable $error ) {
			// Never abort the save: the merchant's other product edits matter more than this field.
			$this->logger->error( 'A Printess product setting could not be saved.', array( 'error' => $error->getMessage() ) );
		}

		if ( isset( $_POST[ self::SLIM_MARKER ] ) ) {
			/*
			 * Features are reduced to the known keys in Slim_Ui::sanitize_features(). Not
			 * `sanitize_key()`: it lowercases, and the keys are SlimUi's camelCase names.
			 */
			$slim = array(
				'enabled'  => isset( $_POST[ Meta_Keys::SLIM_UI_ENABLED ] ),
				'merge'    => isset( $_POST[ Meta_Keys::SLIM_UI_MERGE_TEMPLATE ] ) ? sanitize_text_field( wp_unslash( $_POST[ Meta_Keys::SLIM_UI_MERGE_TEMPLATE ] ) ) : '',
				'features' => isset( $_POST[ Meta_Keys::SLIM_UI_FEATURES ] ) && is_array( $_POST[ Meta_Keys::SLIM_UI_FEATURES ] ) ? map_deep( wp_unslash( $_POST[ Meta_Keys::SLIM_UI_FEATURES ] ), 'sanitize_text_field' ) : array(),
			);

			try {
				$this->write_slim( $product_id, $slim );
			} catch ( Throwable $error ) {
				$this->logger->error( 'The Printess SlimUi settings could not be saved.', array( 'error' => $error->getMessage() ) );
			}
		}

		if ( isset( $_POST[ self::BOOK_MARKER ] ) ) {
			// Each value is sanitized by type in Book_Settings.
			$book = array(
				'magic_on'    => isset( $_POST[ Meta_Keys::BOOK_SETTINGS_ENABLED ] ),
				'pages_on'    => isset( $_POST[ Meta_Keys::BOOK_INSIDE_PAGE_COUNT_ENABLED ] ),
				'settings'    => isset( $_POST[ Meta_Keys::BOOK_SETTINGS ] ) && is_array( $_POST[ Meta_Keys::BOOK_SETTINGS ] ) ? map_deep( wp_unslash( $_POST[ Meta_Keys::BOOK_SETTINGS ] ), 'sanitize_text_field' ) : null,
				'pages'       => isset( $_POST[ Meta_Keys::BOOK_INSIDE_PAGE_COUNT ] ) ? sanitize_text_field( wp_unslash( $_POST[ Meta_Keys::BOOK_INSIDE_PAGE_COUNT ] ) ) : null,
				'theme'       => isset( $_POST[ Meta_Keys::PHOTOBOOK_THEME ] ) ? sanitize_text_field( wp_unslash( $_POST[ Meta_Keys::PHOTOBOOK_THEME ] ) ) : '',
				'page_option' => isset( $_POST[ Meta_Keys::PAGE_COUNT_OPTION ] ) ? sanitize_text_field( wp_unslash( $_POST[ Meta_Keys::PAGE_COUNT_OPTION ] ) ) : '',
			);

			try {
				$this->write_book( $product_id, $book );
			} catch ( Throwable $error ) {
				$this->logger->error( 'The Printess photobook settings could not be saved.', array( 'error' => $error->getMessage() ) );
			}
		}

		if ( isset( $_POST[ self::PRICING_MARKER ] ) ) {
			// Sanitized key by key in Price_Config::sanitize(), which also reads localized decimals.
			$price_config = isset( $_POST[ Meta_Keys::PRICE_CONFIG ] ) && is_array( $_POST[ Meta_Keys::PRICE_CONFIG ] )
				? map_deep( wp_unslash( $_POST[ Meta_Keys::PRICE_CONFIG ] ), 'sanitize_text_field' )
				: array();

			try {
				$this->write_price_config( $product_id, $price_config );
				$this->write_setting( $product_id, Meta_Keys::SHOW_PAGE_COUNT, isset( $_POST[ Meta_Keys::SHOW_PAGE_COUNT ] ) ? 'yes' : '' );
				// Over version 1's value, or unchecking it reads version 1's "yes" again.
				$this->write_over_v1( $product_id, Meta_Keys::RECORD_COUNT_QUANTITY, 'printess_use_record_count_as_quantity', isset( $_POST[ Meta_Keys::RECORD_COUNT_QUANTITY ] ) ? 'yes' : '' );
				$this->write_setting( $product_id, Meta_Keys::CIRCULATION_FIELD, isset( $_POST[ Meta_Keys::CIRCULATION_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ Meta_Keys::CIRCULATION_FIELD ] ) ) : '' );
			} catch ( Throwable $error ) {
				$this->logger->error( 'The Printess pricing could not be saved.', array( 'error' => $error->getMessage() ) );
			}
		}

		if ( isset( $_POST[ self::MERGE_MARKER ] ) ) {
			// Each row is sanitized key by key in Merge_Templates::normalize().
			$merge_rows = isset( $_POST[ Meta_Keys::MERGE_TEMPLATES ] ) && is_array( $_POST[ Meta_Keys::MERGE_TEMPLATES ] )
				? map_deep( wp_unslash( $_POST[ Meta_Keys::MERGE_TEMPLATES ] ), 'sanitize_text_field' )
				: array();

			try {
				$this->write_merge_templates( $product_id, $merge_rows );
			} catch ( Throwable $error ) {
				$this->logger->error( 'The merge templates could not be saved.', array( 'error' => $error->getMessage() ) );
			}
		}

		/*
		 * Only when the editor was actually on the page. Its rows are posted as real fields,
		 * so "no rows" and "the panel never rendered" look the same; the marker tells them
		 * apart, and a failed panel can never wipe a product's presets.
		 */
		if ( ! isset( $_POST[ self::FORM_FIELDS_MARKER ] ) ) {
			return;
		}

		$rows = isset( $_POST[ Meta_Keys::FORM_FIELDS ] ) && is_array( $_POST[ Meta_Keys::FORM_FIELDS ] )
			? map_deep( wp_unslash( $_POST[ Meta_Keys::FORM_FIELDS ] ), 'sanitize_textarea_field' )
			: array();

		try {
			$this->write_form_fields( $product_id, $rows );
		} catch ( Throwable $error ) {
			$this->logger->error( 'The preselected form fields could not be saved.', array( 'error' => $error->getMessage() ) );
		}
	}

	/**
	 * Stores the preselected form fields, refusing rows named like a variant option.
	 *
	 * @param int   $product_id Product id.
	 * @param mixed $posted     Posted rows, already text-sanitized.
	 * @return void
	 */
	private function write_form_fields( int $product_id, $posted ): void {
		$rows    = $this->preselected->sanitize( is_array( $posted ) ? array_values( $posted ) : array() );
		$product = wc_get_product( $product_id );

		if ( $product instanceof WC_Product ) {
			list( $rows, , $refused ) = $this->preselected->split_collisions( $rows, $this->options->group_names( $product ) );

			/*
			 * Not WooCommerce's meta box error queue: that prints at the top of the screen, far
			 * from the rows, where nobody connects it with them. The refused rows are handed to
			 * the next render of this panel instead, which shows them back in place, marked,
			 * so the merchant can rename or remove them and save again.
			 */
			if ( array() !== $refused ) {
				set_transient( self::refused_key( $product_id ), $refused, 10 * MINUTE_IN_SECONDS );
			}
		}

		if ( array() === $rows ) {
			delete_post_meta( $product_id, Meta_Keys::FORM_FIELDS );

			return;
		}

		// Slashed because update_post_meta() unslashes, and a value may contain a backslash.
		update_post_meta( $product_id, Meta_Keys::FORM_FIELDS, wp_slash( $rows ) );
	}

	/**
	 * Stores the Photobook card.
	 *
	 * The two book modes are mutually exclusive. Asked to switch both on, the one that was on
	 * stays on and the other is refused, with the reason shown in the card on the next render
	 * (the same way refused form field rows come back, W60); with neither on before, the fixed
	 * page count gives way. A switched-off mode keeps its stored values: the fields are
	 * read-only then, and nothing posted for them is taken.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $book       Posted values.
	 * @return void
	 */
	private function write_book( int $product_id, array $book ): void {
		$magic_on = (bool) $book['magic_on'];
		$pages_on = (bool) $book['pages_on'];

		if ( $magic_on && $pages_on ) {
			$was_pages = $this->products->get_bool( $product_id, Meta_Keys::BOOK_INSIDE_PAGE_COUNT_ENABLED )
				&& ! $this->products->get_bool( $product_id, Meta_Keys::BOOK_SETTINGS_ENABLED );

			if ( $was_pages ) {
				$magic_on = false;
				$message  = __( 'Magic Photobook settings were not switched on: the fixed inside page count is on. A book takes its pages from one or the other; switch the page count off first.', 'printess-editor' );
			} else {
				$pages_on = false;
				$message  = __( 'The fixed inside page count was not switched on: the Magic Photobook settings are on. A book takes its pages from one or the other; switch those off first.', 'printess-editor' );
			}

			set_transient( self::book_refused_key( $product_id ), $message, 10 * MINUTE_IN_SECONDS );
		}

		/*
		 * A product option for the page count and a fixed count exclude each other too. The
		 * fixed count gives way, unless it was on and the option is the new one.
		 */
		$page_option = (string) $book['page_option'];

		if ( '' !== $page_option && $pages_on ) {
			$was_fixed = $this->products->get_bool( $product_id, Meta_Keys::BOOK_INSIDE_PAGE_COUNT_ENABLED )
				&& '' === (string) $this->products->get_own( $product_id, Meta_Keys::PAGE_COUNT_OPTION );

			if ( $was_fixed ) {
				$page_option = '';
				$message     = __( 'The product option was not used for the page count: the fixed inside page count is on. The page count comes from one or the other; switch the fixed count off first.', 'printess-editor' );
			} else {
				$pages_on = false;
				$message  = __( 'The fixed inside page count was not switched on: a product option sets the page count. The page count comes from one or the other; set the option to None first.', 'printess-editor' );
			}

			set_transient( self::book_refused_key( $product_id ), $message, 10 * MINUTE_IN_SECONDS );
		}

		if ( $magic_on && null !== $book['settings'] ) {
			$settings = Book_Settings::sanitize( $book['settings'] );

			if ( array() === $settings ) {
				delete_post_meta( $product_id, Meta_Keys::BOOK_SETTINGS );
			} else {
				update_post_meta( $product_id, Meta_Keys::BOOK_SETTINGS, wp_slash( $settings ) );
			}
		}

		if ( $pages_on && null !== $book['pages'] ) {
			$pages = Book_Settings::sanitize_pages( $book['pages'] );
			$this->write_setting( $product_id, Meta_Keys::BOOK_INSIDE_PAGE_COUNT, $pages > 0 ? (string) $pages : '' );
		}

		$this->write_setting( $product_id, Meta_Keys::BOOK_SETTINGS_ENABLED, $magic_on ? 'yes' : '' );
		$this->write_setting( $product_id, Meta_Keys::BOOK_INSIDE_PAGE_COUNT_ENABLED, $pages_on ? 'yes' : '' );
		$this->write_setting( $product_id, Meta_Keys::PHOTOBOOK_THEME, (string) $book['theme'] );
		$this->write_setting( $product_id, Meta_Keys::PAGE_COUNT_OPTION, $page_option );
	}

	/**
	 * Stores the SlimUi card (step 14).
	 *
	 * The merge template and the features are stored whether SlimUi is on or not, so switching
	 * it off and on again does not lose them. While it is on, the cards SlimUi does not use keep
	 * their values too: they are only hidden, and their fields are still posted.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $slim       Posted values.
	 * @return void
	 */
	private function write_slim( int $product_id, array $slim ): void {
		$features = Slim_Ui::sanitize_features( (array) $slim['features'] );

		$this->write_setting( $product_id, Meta_Keys::SLIM_UI_ENABLED, $slim['enabled'] ? 'yes' : '' );
		$this->write_setting( $product_id, Meta_Keys::SLIM_UI_MERGE_TEMPLATE, (string) $slim['merge'] );

		// No features is no row: nothing has a default to fall back to.
		if ( array() === $features ) {
			delete_post_meta( $product_id, Meta_Keys::SLIM_UI_FEATURES );

			return;
		}

		update_post_meta( $product_id, Meta_Keys::SLIM_UI_FEATURES, $features );
	}

	/**
	 * What the SlimUi card shows, stored values only (no parent fallback).
	 *
	 * @param int $product_id Product.
	 * @return array<string, mixed>
	 */
	private function slim_view( int $product_id ): array {
		return array(
			'enabled'  => in_array( $this->products->get_own( $product_id, Meta_Keys::SLIM_UI_ENABLED ), array( 'yes', '1', 1, true ), true ),
			'merge'    => (string) $this->products->get_own( $product_id, Meta_Keys::SLIM_UI_MERGE_TEMPLATE ),
			'features' => Slim_Ui::sanitize_features( $this->products->get_own( $product_id, Meta_Keys::SLIM_UI_FEATURES, array() ) ),
		);
	}

	/**
	 * Where a refused book switch waits for the next render, per product and user.
	 *
	 * @param int $product_id Product id.
	 * @return string
	 */
	private static function book_refused_key( int $product_id ): string {
		return 'printess_v2_book_refused_' . $product_id . '_' . get_current_user_id();
	}

	/**
	 * What the Photobook card shows, stored values only (no parent fallback).
	 *
	 * @param int             $product_id Product id.
	 * @param WC_Product|null $product    Product.
	 * @return array<string, mixed>
	 */
	private function book_view( int $product_id, ?WC_Product $product ): array {
		$refused = $product_id > 0 ? get_transient( self::book_refused_key( $product_id ) ) : false;

		if ( false !== $refused ) {
			delete_transient( self::book_refused_key( $product_id ) );
		}

		$bool = static function ( $value ): bool {
			return in_array( $value, array( 'yes', '1', 1, true ), true );
		};

		return array(
			'settings'    => Book_Settings::sanitize( $this->products->get_own( $product_id, Meta_Keys::BOOK_SETTINGS, array() ) ),
			'magic_on'    => $bool( $this->products->get_own( $product_id, Meta_Keys::BOOK_SETTINGS_ENABLED ) ),
			'pages_on'    => $bool( $this->products->get_own( $product_id, Meta_Keys::BOOK_INSIDE_PAGE_COUNT_ENABLED ) ),
			'pages'       => Book_Settings::sanitize_pages( $this->products->get_own( $product_id, Meta_Keys::BOOK_INSIDE_PAGE_COUNT ) ),
			'theme'       => (string) $this->products->get_own( $product_id, Meta_Keys::PHOTOBOOK_THEME ),
			'page_option' => (string) $this->products->get_own( $product_id, Meta_Keys::PAGE_COUNT_OPTION ),
			'groups'      => null !== $product ? $this->options->group_names( $product ) : array(),
			'refused'     => is_string( $refused ) ? $refused : '',
		);
	}

	/**
	 * Stores the price configuration, or removes it when it charges nothing and includes nothing.
	 *
	 * Posted rules and prices per unit are re-indexed first: the screen numbers new rows `new<n>`.
	 *
	 * @param int   $product_id Product id.
	 * @param mixed $posted     Posted configuration, already text-sanitized.
	 * @return void
	 */
	private function write_price_config( int $product_id, $posted ): void {
		$posted = is_array( $posted ) ? $posted : array();

		if ( is_array( $posted['formFieldPrices'] ?? null ) ) {
			$posted['formFieldPrices'] = array_map(
				static function ( $rule ) {
					if ( is_array( $rule ) && is_array( $rule['formFields'] ?? null ) ) {
						$rule['formFields'] = array_values( $rule['formFields'] );
					}

					return $rule;
				},
				array_values( $posted['formFieldPrices'] )
			);
		}

		if ( is_array( $posted['pricePerUnit'] ?? null ) ) {
			$posted['pricePerUnit'] = array_values( $posted['pricePerUnit'] );
		}

		$config = Price_Config::sanitize( $posted );

		/*
		 * Nothing to charge: the meta goes, unless version 1's "Item Usage" is still stored. It
		 * would then be read again as the fallback, so an empty configuration is kept instead.
		 */
		if ( ! Price_Config::is_active( $config ) && 0 === $config['includedPageCount'] && null === Legacy_Product_Meta::price_config_from_item_usage( get_post_meta( $product_id, 'printess_item_usage', true ) ) ) {
			delete_post_meta( $product_id, Meta_Keys::PRICE_CONFIG );

			return;
		}

		update_post_meta( $product_id, Meta_Keys::PRICE_CONFIG, wp_slash( $config ) );
	}

	/**
	 * Stores the merge template rows of a product or a variation.
	 *
	 * Emptying a list that version 1 still holds stores an explicit empty list, because
	 * deleting the meta would bring version 1's entries straight back through the legacy
	 * fallback. Otherwise an empty list is deleted, which for a variation means "use the
	 * parent's".
	 *
	 * @param int   $post_id Product or variation id.
	 * @param mixed $posted  Posted rows, already text-sanitized.
	 * @return void
	 */
	private function write_merge_templates( int $post_id, $posted ): void {
		$rows = $this->merge->normalize( is_array( $posted ) ? array_values( $posted ) : array() );

		if ( array() !== $rows ) {
			update_post_meta( $post_id, Meta_Keys::MERGE_TEMPLATES, wp_slash( $rows ) );

			return;
		}

		delete_post_meta( $post_id, Meta_Keys::MERGE_TEMPLATES );

		if ( array() !== $this->merge->own_rows( $post_id ) ) {
			update_post_meta( $post_id, Meta_Keys::MERGE_TEMPLATES, '[]' );
		}
	}

	/**
	 * Where the rows refused by the last save wait for the next render of this panel.
	 *
	 * Per product and per user, so two merchants editing at once never see each other's.
	 *
	 * @param int $product_id Product id.
	 * @return string
	 */
	private static function refused_key( int $product_id ): string {
		return 'printess_v2_ff_refused_' . $product_id . '_' . get_current_user_id();
	}

	/**
	 * Takes the rows the last save refused, once.
	 *
	 * @param int $product_id Product id.
	 * @return array<int, array<string, string>>
	 */
	private function take_refused( int $product_id ): array {
		if ( $product_id <= 0 ) {
			return array();
		}

		$refused = get_transient( self::refused_key( $product_id ) );

		delete_transient( self::refused_key( $product_id ) );

		return is_array( $refused ) ? $this->preselected->sanitize( $refused ) : array();
	}

	/**
	 * Reads a list setting stored on this post, for an edit screen.
	 *
	 * @param int    $product_id Product id.
	 * @param string $key        Meta key.
	 * @return array<mixed>
	 */
	private function own_array( int $product_id, string $key ): array {
		$value = $this->products->get_own( $product_id, $key, array() );

		if ( is_string( $value ) ) {
			$value = json_decode( $value, true );
		}

		return is_array( $value ) ? $value : array();
	}

	/**
	 * Stores a product setting, or removes the row when it is empty.
	 *
	 * Empty is deleted rather than stored, because the resolver reads "no value here" as "ask
	 * the parent". An empty string would resolve the same way but leave rows behind that look
	 * like a deliberate override.
	 *
	 * @param int    $post_id Product or variation id.
	 * @param string $key     Meta key.
	 * @param string $value   Value.
	 * @return void
	 */
	private function write_setting( int $post_id, string $key, string $value ): void {
		$value = trim( $value );

		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );

			return;
		}

		update_post_meta( $post_id, $key, $value );
	}

	/**
	 * Stores a text setting that version 1 had too (W128).
	 *
	 * An empty choice ("the shop's default") deletes it, unless version 1's value is still on
	 * the product: that would then be read again as the fallback, so
	 * {@see Product_Settings::NO_VALUE} is stored instead, as dropshipping stores "shop default".
	 *
	 * @param int    $product_id Product id.
	 * @param string $key        Version 2 meta key.
	 * @param string $v1_key     Version 1 meta key it falls back to.
	 * @param string $value      Value, '' for the default.
	 * @return void
	 */
	private function write_over_v1( int $product_id, string $key, string $v1_key, string $value ): void {
		$value = trim( $value );

		if ( '' !== $value ) {
			update_post_meta( $product_id, $key, $value );

			return;
		}

		if ( '' === trim( (string) get_post_meta( $product_id, $v1_key, true ) ) ) {
			delete_post_meta( $product_id, $key );

			return;
		}

		update_post_meta( $product_id, $key, Product_Settings::NO_VALUE );
	}

	/**
	 * What the product screen's dropshipping field needs.
	 *
	 * @param int $product_id Product.
	 * @return array{value: array<string, mixed>, label: string, default_summary: string}
	 */
	private function dropship_view( int $product_id ): array {
		$own     = Dropshipping::sanitize( $this->products->get_own( $product_id, Meta_Keys::DROPSHIPPING ), true );
		$default = Dropshipping::sanitize( $this->settings->get( Defaults::DEFAULT_DROPSHIPPING ), false );

		$name = function ( array $config ): string {
			return null !== $this->catalog && 'dropshipping' === $config['mode']
				? $this->catalog->product_definition_label( (int) $config['productDefinitionId'] )
				: '';
		};

		return array(
			'value'           => $own,
			'label'           => $name( $own ),
			'default_summary' => Dropshipping::summary( $default, $name( $default ) ),
		);
	}

	/**
	 * Saves the variation-level fields.
	 *
	 * @param int $variation_id Variation id.
	 * @param int $loop         Index of the variation in the posted list.
	 * @return void
	 */
	public function save_variation( $variation_id, $loop ): void {
		$variation_id = (int) $variation_id;

		/*
		 * Variations are saved two ways: over AJAX from the variations panel, which carries
		 * WooCommerce's `save-variations` nonce, and inline with a full product save, which
		 * carries `woocommerce_meta_nonce`. Whichever is present is the one to verify.
		 */
		$nonce  = '';
		$action = '';

		if ( isset( $_POST['security'] ) ) {
			$nonce  = sanitize_key( wp_unslash( $_POST['security'] ) );
			$action = 'save-variations';
		} elseif ( isset( $_POST['woocommerce_meta_nonce'] ) ) {
			$nonce  = sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) );
			$action = 'woocommerce_save_data';
		}

		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_product', $variation_id ) ) {
			return;
		}

		$field    = Meta_Keys::TEMPLATE_NAME . '_variation';
		$template = isset( $_POST[ $field ][ $loop ] )
			? sanitize_text_field( wp_unslash( $_POST[ $field ][ $loop ] ) )
			: '';

		try {
			$this->write_template( $variation_id, $template );
		} catch ( Throwable $error ) {
			$this->logger->error( 'A Printess variation setting could not be saved.', array( 'error' => $error->getMessage() ) );
		}

		$marker = self::MERGE_MARKER . '_variation';
		$field  = Meta_Keys::MERGE_TEMPLATES . '_variation';

		if ( ! isset( $_POST[ $marker ][ $loop ] ) ) {
			return;
		}

		// Each row is sanitized key by key in Merge_Templates::normalize().
		$merge_rows = isset( $_POST[ $field ][ $loop ] ) && is_array( $_POST[ $field ][ $loop ] )
			? map_deep( wp_unslash( $_POST[ $field ][ $loop ] ), 'sanitize_text_field' )
			: array();

		try {
			$this->write_merge_templates( $variation_id, $merge_rows );
		} catch ( Throwable $error ) {
			$this->logger->error( 'The variation merge templates could not be saved.', array( 'error' => $error->getMessage() ) );
		}
	}

	/**
	 * Stores a template name, or removes the meta when it is empty.
	 *
	 * An empty value is deleted rather than stored as an empty string, because the settings
	 * resolver treats "no value here" as "ask the parent". Storing an empty string would
	 * make no difference to the resolver but would leave rows behind that look deliberate.
	 *
	 * @param int    $post_id  Product or variation id.
	 * @param string $template Template name.
	 * @return void
	 */
	private function write_template( int $post_id, string $template ): void {
		$template = trim( $template );

		if ( '' === $template ) {
			delete_post_meta( $post_id, Meta_Keys::TEMPLATE_NAME );

			return;
		}

		update_post_meta( $post_id, Meta_Keys::TEMPLATE_NAME, $template );
	}

	/**
	 * Loads the shared admin assets on the product screen.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();

		if ( null === $screen || 'product' !== $screen->post_type ) {
			return;
		}

		Settings_Page::enqueue_shared_assets();

		wp_enqueue_script(
			'printess-v2-form-fields-editor',
			PRINTESS_V2_URL . 'assets/admin/form-fields-editor.js',
			array( 'printess-v2-admin' ),
			PRINTESS_V2_VERSION,
			true
		);

		wp_enqueue_script(
			'printess-v2-variant-sync',
			PRINTESS_V2_URL . 'assets/admin/variant-sync.js',
			array( 'printess-v2-admin' ),
			PRINTESS_V2_VERSION,
			true
		);

		wp_localize_script(
			'printess-v2-variant-sync',
			'printessSyncStrings',
			array(
				'loading'          => __( 'Reading the template…', 'printess-editor' ),
				'updating'         => __( 'Updating the preview…', 'printess-editor' ),
				'applying'         => __( 'Applying…', 'printess-editor' ),
				/* translators: 1: variations created, 2: variations updated, 3: variations deleted. */
				'applied'          => __( 'Done: %1$d created, %2$d updated, %3$d deleted. Reloading…', 'printess-editor' ),
				'failed'           => __( 'The template could not be read. Please try again.', 'printess-editor' ),
				'noChoices'        => __( 'This template has no list fields that could become product options.', 'printess-editor' ),
				'openValues'       => __( 'Colour field: the product’s own colours are used as its values.', 'printess-editor' ),
				'openWhy'          => __( 'Cannot be selected yet: this is a colour field, and its list of colours cannot be retrieved from the template. Without them there are no values to build the option and its variations from, so the product has to supply them.', 'printess-editor' ),
				/* translators: 1: form field label, 2: form field name. */
				'openHowTo'        => __( 'To use it: under Product data → Attributes, add an attribute named “%1$s” (or “%2$s”), enter the template’s colours as its values, spelled as in the template, and tick “Used for variations”. Click “Save attributes”, then open this dialog again.', 'printess-editor' ),
				/* translators: %s: form field label. */
				'openHowToOne'     => __( 'To use it: under Product data → Attributes, add an attribute named “%s”, enter the template’s colours as its values, spelled as in the template, and tick “Used for variations”. Click “Save attributes”, then open this dialog again.', 'printess-editor' ),
				/* translators: %s: form field label. */
				'openNew'          => __( '“%s” was left out: a colour field takes the product’s own colours, and the product has no such option yet.', 'printess-editor' ),
				/* translators: 1: number of values, 2: the values. */
				'values'           => __( '%1$d values: %2$s', 'printess-editor' ),
				/* translators: %s: product option name. */
				'matches'          => __( 'matches the option “%s”', 'printess-editor' ),
				'newOption'        => __( 'becomes a new option', 'printess-editor' ),
				'notPriceRelevant' => __( 'Not Price Relevant in the template: the editor will not switch the variation when this changes.', 'printess-editor' ),
				'convert'          => __( 'This is a simple product. Applying turns it into a variable product; its price, stock status and tax settings are copied to the new variations.', 'printess-editor' ),
				/* translators: %s: option name. */
				'optionNew'        => __( 'New option “%s”', 'printess-editor' ),
				/* translators: 1: old option name, 2: new option name. */
				'optionRenamed'    => __( 'Option “%1$s” is renamed to “%2$s”', 'printess-editor' ),
				/* translators: %s: option name. */
				'optionKept'       => __( 'Option “%s”', 'printess-editor' ),
				/* translators: %s: option name. */
				'optionUnchanged'  => __( 'Option “%s” already matches the template.', 'printess-editor' ),
				/* translators: %s: list of values. */
				'valuesAdded'      => __( 'Adds %s', 'printess-editor' ),
				/* translators: %s: list of values. */
				'valuesNew'        => __( 'With %s', 'printess-editor' ),
				/* translators: 1: value as it is, 2: value as the template spells it. */
				'valueRenamed'     => __( 'Renames “%1$s” to “%2$s”', 'printess-editor' ),
				/* translators: %s: value. */
				'removeValue'      => __( 'Remove “%s” (not in the template)', 'printess-editor' ),
				'otherOptions'     => __( 'Options no chosen template field matches', 'printess-editor' ),
				'hintValues'       => __( 'These values are not in the template. Ticked ones are removed from the product; untick any this product should keep.', 'printess-editor' ),
				'hintOptions'      => __( 'Ticked options are removed from the product; untick any this product should keep.', 'printess-editor' ),
				'hintVariations'   => __( 'Ticked variations are deleted; untick any to keep. A kept variation also keeps its options and values.', 'printess-editor' ),
				/* translators: 1: option name, 2: its values. */
				'removeOption'     => __( 'Remove the option “%1$s” (%2$s)', 'printess-editor' ),
				/* translators: %d: number of variations. */
				'variations'       => __( 'Variations (%d today)', 'printess-editor' ),
				/* translators: %d: number of variations. */
				'create'           => __( 'Creates %d variations', 'printess-editor' ),
				/* translators: 1: the new variation, 2: the variation it copies from. */
				'createFrom'       => __( '%1$s — price and settings from %2$s', 'printess-editor' ),
				/* translators: 1: variation, 2: price. */
				'createPrice'      => __( '%1$s — %2$s, the product’s price', 'printess-editor' ),
				'noPriceConvert'   => __( 'This product has no price, so the new variations get none. WooCommerce does not sell a variation without a price and shows the product as out of stock. Enter a regular price on the General tab and save the product before building the options, or give the variations their prices under Product data → Variations afterwards.', 'printess-editor' ),
				/* translators: %d: number of variations. */
				'noPrice'          => __( '%d of the new variations will have no price: neither the product nor a similar variation has one to give them. WooCommerce does not sell a variation without a price and shows the product as out of stock. After applying, give them prices under Product data → Variations; the bulk action “Set regular prices” sets all of them at once.', 'printess-editor' ),
				/* translators: 1: variations created in this run, 2: variations missing in total. */
				'limit'            => __( 'Creates %1$d of %2$d missing variations in this run. Open this dialog again afterwards for the rest.', 'printess-editor' ),
				/* translators: %d: number of variations. */
				'update'           => __( 'Updates %d existing variations to the new options and values.', 'printess-editor' ),
				/* translators: 1: variation id, 2: its options. */
				'deleteVariation'  => __( 'Delete variation #%1$d (%2$s)', 'printess-editor' ),
				/* translators: %d: number of variations. */
				'merged'           => __( '%d variations become duplicates and are merged', 'printess-editor' ),
				/* translators: 1: variation id, 2: its options, 3: the variation it merges into. */
				'mergedInto'       => __( '#%1$d (%2$s) is deleted in favour of #%3$d', 'printess-editor' ),
				'mergedHelp'       => __( 'They differ only in an option that is being removed. The oldest one stays, with its price and stock. Keep that option to keep them apart.', 'printess-editor' ),
				'nothing'          => __( 'The variations already match.', 'printess-editor' ),
				/* translators: 1: value, 2: option name, 3: value as the template spells it. */
				'globalCase'       => __( '“%1$s” in the global attribute “%2$s” is spelled “%3$s” in the template. Global attribute values are shared with other products and are not renamed here: rename it under Products → Attributes.', 'printess-editor' ),
			)
		);

		wp_localize_script(
			'printess-v2-form-fields-editor',
			'printessFormFieldStrings',
			array(
				'value'          => __( 'Value', 'printess-editor' ),
				'fallback'       => __( 'Fallback', 'printess-editor' ),
				'fallbackHelp'   => __( 'Used when the variable has no value: a guest, an empty profile field, or a product without that attribute.', 'printess-editor' ),
				/* translators: %s: form field name. */
				'collides'       => __( 'The product has an option called “%s”. The option always decides this field, so this row is ignored and will not be saved.', 'printess-editor' ),
				/* translators: %s: product option name. */
				'notInTemplate'  => __( 'The template has no form field called “%s”, so the selected option is not passed to the editor.', 'printess-editor' ),
				/* translators: %s: product option name. */
				'notPriceImpact' => __( 'The form field “%s” is not set to Price Relevant in the template. The editor only reports changes to such fields, so changing it in the editor will not switch the variation.', 'printess-editor' ),
				/* translators: %s: product option name. */
				'synced'         => __( '“%s” is passed to the editor and follows changes made there.', 'printess-editor' ),
				/* translators: 1: product option name, 2: the template field's name, differing only in case. */
				'nameCase'       => __( 'The option “%1$s” is called “%2$s” in the template. Names must match exactly, including upper and lower case, or the option is not passed to the editor.', 'printess-editor' ),
				/* translators: %s: product option name. */
				'valuesDiffer'   => __( '“%s” matches a template field, but not all of its values do.', 'printess-editor' ),
				/* translators: %s: list of value pairs, e.g. “Black” / “black”. */
				'valueCase'      => __( 'Upper and lower case differ: %s. Values must match exactly.', 'printess-editor' ),
				/* translators: 1: number of product values, 2: product option name, 3: number of template values. */
				'countDiffers'   => __( 'The product has %1$d values for “%2$s”, the template field has %3$d.', 'printess-editor' ),
				/* translators: %s: list of values. */
				'onlyInProduct'  => __( 'Not in the template: %s.', 'printess-editor' ),
				/* translators: %s: list of values. */
				'onlyInTemplate' => __( 'Only in the template: %s.', 'printess-editor' ),
				/* translators: %s: product option name. */
				'freeField'      => __( '“%s” is not a list in the template, so its values are not compared.', 'printess-editor' ),
				'recheck'        => __( 'Check again', 'printess-editor' ),
				'rechecking'     => __( 'Checking…', 'printess-editor' ),
				/* translators: %s: time of day. */
				'checkedAt'      => __( 'Checked at %s.', 'printess-editor' ),
				'checkFailed'    => __( 'The template could not be checked. Please try again.', 'printess-editor' ),
				/* translators: %s: base template name. */
				'baseTemplate'   => __( 'This template is built on the base template “%s”. Its form fields are part of this check, because the product page opens the base template with this one merged into it.', 'printess-editor' ),
				/* translators: 1: base template name, 2: error message. */
				'baseFailed'     => __( 'The base template “%1$s” could not be read, so its form fields are not part of this check: %2$s', 'printess-editor' ),
				/* translators: %s: error message. */
				'baseUnknown'    => __( 'Whether this template is built on a base template could not be read, so a base template’s form fields would be missing from this check: %s', 'printess-editor' ),
				'refreshing'     => __( 'Refreshing…', 'printess-editor' ),
				/* translators: %d: number of form fields in the template. */
				'refreshed'      => __( '%d form fields read from the template.', 'printess-editor' ),
				'refreshFailed'  => __( 'The template’s form fields could not be read. Please try again.', 'printess-editor' ),
				'noTemplate'     => __( 'Choose a template to pick its form fields.', 'printess-editor' ),
				'needsVariable'  => __( 'Choose a variable.', 'printess-editor' ),
			)
		);

		wp_enqueue_script(
			'printess-v2-merge-templates',
			PRINTESS_V2_URL . 'assets/admin/merge-templates-editor.js',
			array( 'printess-v2-admin' ),
			PRINTESS_V2_VERSION,
			true
		);

		wp_localize_script(
			'printess-v2-merge-templates',
			'printessMergeStrings',
			array(
				'template'       => __( 'Template', 'printess-editor' ),
				'snippet'        => __( 'Layout snippet', 'printess-editor' ),
				'chooseTemplate' => __( 'Choose a template…', 'printess-editor' ),
				'chooseSnippet'  => __( 'Choose a layout snippet…', 'printess-editor' ),
				'tag'            => __( 'Snippet tag', 'printess-editor' ),
				'chooseTag'      => __( 'Choose a tag…', 'printess-editor' ),
				'keyword'        => __( 'Keyword', 'printess-editor' ),
				'anyKeyword'     => __( 'Any keyword', 'printess-editor' ),
				'global'         => __( 'Printess', 'printess-editor' ),
				'account'        => __( 'Your account', 'printess-editor' ),
				'needsTag'       => __( 'Choose a tag first to list its layout snippets, or paste a snippet id into the search box.', 'printess-editor' ),
				'notSnippet'     => __( 'A layout snippet is referenced as sid~… — this looks like a template name. Choose it from the list, or switch “Merge as” to a template.', 'printess-editor' ),
				'isSnippet'      => __( 'This is a layout snippet. Switch “Merge as” to one of the layout snippet modes.', 'printess-editor' ),
				'spreadZero'     => __( 'On spread 0 a layout snippet sits underneath the card’s own content. Choose the spread it should show on.', 'printess-editor' ),
			)
		);

		wp_enqueue_script(
			'printess-v2-book-editor',
			PRINTESS_V2_URL . 'assets/admin/book-editor.js',
			array(),
			PRINTESS_V2_VERSION,
			true
		);

		wp_enqueue_script(
			'printess-v2-slim-ui-editor',
			PRINTESS_V2_URL . 'assets/admin/slim-ui-editor.js',
			array(),
			PRINTESS_V2_VERSION,
			true
		);

		wp_enqueue_script(
			'printess-v2-pricing-editor',
			PRINTESS_V2_URL . 'assets/admin/pricing-editor.js',
			array( 'printess-v2-admin' ),
			PRINTESS_V2_VERSION,
			true
		);

		wp_localize_script(
			'printess-v2-pricing-editor',
			'printessPricingStrings',
			array(
				'value'                => __( 'Value', 'printess-editor' ),
				'characters'           => __( 'Characters', 'printess-editor' ),
				'chooseValue'          => __( 'Choose a value…', 'printess-editor' ),
				'priceRelevant'        => __( 'Price Relevant', 'printess-editor' ),
				'otherFields'          => __( 'Not Price Relevant', 'printess-editor' ),
				'notReported'          => __( 'The editor does not report this field', 'printess-editor' ),
				'noTemplate'           => __( 'Choose a template to pick its form fields.', 'printess-editor' ),
				/* translators: %s: form field name. */
				'notInTemplate'        => __( 'The template has no form field called “%s”, so this condition never matches.', 'printess-editor' ),
				/* translators: %s: form field name. */
				'notPriceRelevant'     => __( '“%s” is not marked Price Relevant in the template. The editor does not report it, so this condition never matches until it is.', 'printess-editor' ),
				/* translators: %s: form field name. */
				'unitNotInTemplate'    => __( 'The template has no form field called “%s”, so nothing is charged for it.', 'printess-editor' ),
				/* translators: %s: form field name. */
				'unitNotPriceRelevant' => __( '“%s” is not marked Price Relevant in the template. The editor does not report it, so nothing is charged for it until it is.', 'printess-editor' ),
			)
		);

		wp_enqueue_script(
			'printess-v2-circulation-editor',
			PRINTESS_V2_URL . 'assets/admin/circulation-editor.js',
			array( 'printess-v2-admin' ),
			PRINTESS_V2_VERSION,
			true
		);

		wp_localize_script(
			'printess-v2-circulation-editor',
			'printessCirculationStrings',
			array(
				/* translators: %s: form field name. */
				'noTable'  => __( 'The template has no table form field called “%s”. Without it every design counts 0 prints and is charged as a normal item.', 'printess-editor' ),
				'noColumn' => __( 'The table’s default rows have no column “circulation”. Rows without it count as one print each.', 'printess-editor' ),
			)
		);

		/*
		 * The variations metabox swaps its rows in over AJAX, so the controls in them have
		 * to be re-bound after each swap. That is the only thing this script does, and it
		 * is the one admin script that needs jQuery, because WooCommerce announces those
		 * swaps as jQuery custom events.
		 */
		wp_enqueue_script(
			'printess-v2-product-variations',
			PRINTESS_V2_URL . 'assets/admin/product-variations.js',
			array( 'jquery', 'printess-v2-admin', 'printess-v2-merge-templates' ),
			PRINTESS_V2_VERSION,
			true
		);
	}
}
