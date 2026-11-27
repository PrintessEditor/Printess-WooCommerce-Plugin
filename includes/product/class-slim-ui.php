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
 * SlimUi on a product: whether it is used, its merge template and its features (step 14).
 */

namespace Printess\EditorV2\Product;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a product's SlimUi settings, and owns the one list of SlimUi features.
 *
 * SlimUi is a product-level choice: it decides what the product page is, and a variation
 * cannot have a different product page. Variations resolve to their parent through
 * {@see Product_Settings} like every other setting.
 *
 * The feature list lives here and nowhere else, so the product screen and the storefront
 * cannot disagree about which features exist. Adding one costs a key and two labels.
 */
final class Slim_Ui {

	/**
	 * SlimUi draws its own page buttons above the gallery; the gallery's controls are hidden.
	 */
	public const PAGE_NAVIGATION = 'pageNavigation';

	/**
	 * Choosing a gallery image switches SlimUi to the design page shown on it.
	 */
	public const THUMBNAIL_NAVIGATION = 'thumbnailNavigation';

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Builds the reader.
	 *
	 * @param Product_Settings $products Product settings resolver.
	 */
	public function __construct( Product_Settings $products ) {
		$this->products = $products;
	}

	/**
	 * Every feature, in the order it is stored and shown, with its label and help text.
	 *
	 * @return array<string, array{label: string, help: string}>
	 */
	public static function features(): array {
		return array(
			self::PAGE_NAVIGATION      => array(
				'label' => __( 'Page buttons above the gallery', 'printess-editor' ),
				'help'  => __( 'For designs with more than one page: SlimUi shows its own buttons above the product images to switch between the pages, and the gallery’s arrows and thumbnails are hidden.', 'printess-editor' ),
			),
			self::THUMBNAIL_NAVIGATION => array(
				'label' => __( 'Gallery images switch the page', 'printess-editor' ),
				'help'  => __( 'For designs with more than one page: choosing a product image switches SlimUi to the design page shown on it. Not used while page buttons are on.', 'printess-editor' ),
			),
		);
	}

	/**
	 * Turns any stored or posted shape into the list of known feature keys, in a fixed order.
	 *
	 * Accepts a list, a bare string (one feature), JSON, and `none`, which means the empty list.
	 * Unknown keys are dropped, so a feature removed in a later version cannot linger.
	 *
	 * @param mixed $value Stored or posted value.
	 * @return string[]
	 */
	public static function sanitize_features( $value ): array {
		if ( is_string( $value ) ) {
			$trimmed = trim( $value );
			$decoded = json_decode( $trimmed, true );
			$value   = is_array( $decoded ) ? $decoded : array( $trimmed );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$wanted = array_map( 'strval', array_filter( $value, 'is_scalar' ) );

		return array_values( array_intersect( array_keys( self::features() ), $wanted ) );
	}

	/**
	 * Whether a product uses SlimUi instead of the full editor.
	 *
	 * @param int $product_id Product or variation id.
	 * @return bool
	 */
	public function is_enabled( int $product_id ): bool {
		return $this->products->get_bool( $product_id, Meta_Keys::SLIM_UI_ENABLED );
	}

	/**
	 * The template merged into a new SlimUi design, or an empty string.
	 *
	 * @param int $product_id Product or variation id.
	 * @return string
	 */
	public function merge_template( int $product_id ): string {
		return trim( (string) $this->products->get( $product_id, Meta_Keys::SLIM_UI_MERGE_TEMPLATE ) );
	}

	/**
	 * The features switched on for a product.
	 *
	 * Page buttons replace the gallery's own navigation, so gallery navigation is dropped
	 * while they are on, whatever is stored.
	 *
	 * @param int $product_id Product or variation id.
	 * @return string[]
	 */
	public function enabled_features( int $product_id ): array {
		$features = self::sanitize_features( $this->products->get( $product_id, Meta_Keys::SLIM_UI_FEATURES, array() ) );

		if ( in_array( self::PAGE_NAVIGATION, $features, true ) ) {
			$features = array_values( array_diff( $features, array( self::THUMBNAIL_NAVIGATION ) ) );
		}

		return $features;
	}

	/**
	 * What the product page's script needs, or an empty array when SlimUi is off.
	 *
	 * The merge template is left out for a save token (P3): passing `merge1` at all changes
	 * how SlimUi loads, and a saved design already holds the merged content.
	 *
	 * @param int    $product_id Product id.
	 * @param string $template   The template the page opens.
	 * @return array<string, mixed>
	 */
	public function storefront( int $product_id, string $template ): array {
		if ( ! $this->is_enabled( $product_id ) ) {
			return array();
		}

		$config = array( 'features' => $this->enabled_features( $product_id ) );
		$merge  = $this->merge_template( $product_id );

		if ( '' !== $merge && 0 !== strpos( trim( $template ), 'st:' ) ) {
			$config['mergeTemplate'] = $merge;
		}

		return $config;
	}
}
