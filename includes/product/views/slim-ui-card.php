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
 * The SlimUi card on the product screen (step 14): the switch, the merge template and the
 * features. The merge template and the features stay editable while SlimUi is off, so they
 * can be prepared before it is switched on; they only apply while it is on.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Tab;
use Printess\EditorV2\Product\Slim_Ui;
use Printess\EditorV2\Settings\Fields;

defined( 'ABSPATH' ) || exit;

$printess_v2_enabled  = (bool) $printess_v2_view_vars['enabled'];
$printess_v2_features = (array) $printess_v2_view_vars['features'];
?>
<section class="printess-card printess-card--wide" data-printess-slim-card>
	<h2 class="printess-card__title"><?php esc_html_e( 'SlimUi', 'printess-editor' ); ?></h2>
	<p class="printess-card__intro">
		<?php esc_html_e( 'Personalize this product right on the product page, where its options are, instead of in the full-screen editor. The product images show the design as the shopper changes it. Needs the SlimUi plan in your Printess account.', 'printess-editor' ); ?>
	</p>

	<input type="hidden" name="<?php echo esc_attr( Product_Tab::SLIM_MARKER ); ?>" value="1" />

	<label class="printess-pr-check printess-book-switch">
		<input type="checkbox" name="<?php echo esc_attr( Meta_Keys::SLIM_UI_ENABLED ); ?>" value="yes"<?php checked( $printess_v2_enabled ); ?> data-printess-slim-switch />
		<strong><?php esc_html_e( 'Use SlimUi for this product', 'printess-editor' ); ?></strong>
	</label>
	<p class="printess-field__help" data-printess-slim-note<?php echo $printess_v2_enabled ? '' : ' hidden'; ?>>
		<?php esc_html_e( 'While SlimUi is on, the merge templates, the Photobook card and the page-based pricing are hidden and not used on the product page. Their values are kept for when you switch it off. SlimUi opens one template per product page, the product’s own; a template set on a variation is not used.', 'printess-editor' ); ?>
	</p>

	<div class="printess-box-pair">
		<div class="printess-box">
			<?php
			Fields::printess_select(
				array(
					'key'          => Meta_Keys::SLIM_UI_MERGE_TEMPLATE,
					'name'         => Meta_Keys::SLIM_UI_MERGE_TEMPLATE,
					'label'        => __( 'SlimUi merge template', 'printess-editor' ),
					'value'        => (string) $printess_v2_view_vars['merge'],
					'source'       => 'templates',
					'layout'       => 'grid',
					'allow_clear'  => true,
					'allow_custom' => true,
					'empty_label'  => __( 'None', 'printess-editor' ),
					'placeholder'  => __( 'None', 'printess-editor' ),
					'help'         => __( 'Merged into the template when the product page opens. A design reopened from the cart or an order is never merged again.', 'printess-editor' ),
				)
			);
			?>
		</div>

		<div class="printess-box" data-printess-slim-features>
			<p class="printess-box__title"><?php esc_html_e( 'Features', 'printess-editor' ); ?></p>
			<?php foreach ( Slim_Ui::features() as $printess_v2_key => $printess_v2_feature ) : ?>
				<label class="printess-pr-check">
					<input type="checkbox" name="<?php echo esc_attr( Meta_Keys::SLIM_UI_FEATURES . '[]' ); ?>" value="<?php echo esc_attr( $printess_v2_key ); ?>"<?php checked( in_array( $printess_v2_key, $printess_v2_features, true ) ); ?> data-printess-slim-feature="<?php echo esc_attr( $printess_v2_key ); ?>" />
					<strong><?php echo esc_html( $printess_v2_feature['label'] ); ?></strong>
				</label>
				<p class="printess-field__help"><?php echo esc_html( $printess_v2_feature['help'] ); ?></p>
			<?php endforeach; ?>
		</div>
	</div>
</section>
