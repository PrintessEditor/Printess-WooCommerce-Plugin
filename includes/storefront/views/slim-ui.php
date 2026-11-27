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
 * SlimUi on a product page (step 14), inside the add-to-cart form: the mount point the script
 * moves to where the variant selector was, the preview elements SlimUi requires, the add-to-cart
 * button and the status line.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

defined( 'ABSPATH' ) || exit;

$printess_v2_label      = (string) $printess_v2_view_vars['label'];
$printess_v2_ref_field  = (string) $printess_v2_view_vars['ref_field'];
$printess_v2_product_id = (int) $printess_v2_view_vars['product_id'];
$printess_v2_hide_cart  = (bool) $printess_v2_view_vars['hide_cart'];
?>
<div class="printess-design printess-design--slim printess-design--is-active"
	data-printess-product="<?php echo esc_attr( (string) $printess_v2_product_id ); ?>"
	data-printess-slim="1"
	data-printess-hide-cart="<?php echo $printess_v2_hide_cart ? '1' : '0'; ?>">

	<input type="hidden" name="<?php echo esc_attr( $printess_v2_ref_field ); ?>" value="" data-printess-ref="1" />

	<?php
	/*
	 * SlimUi renders its controls into the inner element. The overlay covers it until SlimUi
	 * has drawn something, and is then retired for good: SlimUi's own busy state is shown on
	 * the gallery images, not over the controls the shopper is typing into.
	 */
	?>
	<div class="printess-slim" data-printess-slim-mount aria-busy="true">
		<div class="printess-slim__ui" data-printess-slim-ui></div>
		<div class="printess-slim__overlay" data-printess-slim-overlay><span class="printess-spinner"></span></div>
	</div>

	<?php
	/*
	 * SlimUi requires a preview container, image and loader of its own. The design is shown on
	 * the product's gallery instead, so these are off-screen — with a real size, never
	 * `display: none`, or SlimUi works out a render size of zero (P29).
	 */
	?>
	<div class="printess-slim__offscreen" aria-hidden="true">
		<div class="printess-slim__preview" data-printess-slim-preview>
			<img alt="" data-printess-slim-preview-image />
			<div data-printess-slim-loader></div>
		</div>
	</div>

	<button type="button" class="<?php echo esc_attr( implode( ' ', (array) $printess_v2_view_vars['classes'] ) ); ?>" data-printess-slim-add disabled>
		<?php echo esc_html( $printess_v2_label ); ?>
	</button>

	<p class="printess-slim__status" role="status" data-printess-slim-status></p>

	<noscript>
		<p class="printess-design__noscript">
			<?php esc_html_e( 'Personalizing this product needs JavaScript. Please switch it on and reload the page.', 'printess-editor' ); ?>
		</p>
	</noscript>
</div>
