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
 * The personalize button and the design reference, inside the add-to-cart form.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

defined( 'ABSPATH' ) || exit;

$printess_v2_label      = (string) $printess_v2_view_vars['label'];
$printess_v2_ref_field  = (string) $printess_v2_view_vars['ref_field'];
$printess_v2_product_id = (int) $printess_v2_view_vars['product_id'];
$printess_v2_hide_cart  = (bool) $printess_v2_view_vars['hide_cart'];
$printess_v2_active     = (bool) $printess_v2_view_vars['active'];
$printess_v2_variable   = (bool) $printess_v2_view_vars['variable'];
$printess_v2_button_id  = (string) ( $printess_v2_view_vars['button_id'] ?? '' );

/*
 * `is-active` is what replaces the shop's own add-to-cart button: a CSS sibling rule keys off
 * it, so the swap happens with the page rather than after it. On a variable product the state
 * is not known until a variation is chosen, so the class is left off and the script adds it.
 */
$printess_v2_classes = array( 'printess-design' );

if ( $printess_v2_active ) {
	$printess_v2_classes[] = 'printess-design--is-active';
}

if ( $printess_v2_variable ) {
	$printess_v2_classes[] = 'printess-design--awaiting-variation';
}
?>
<div class="<?php echo esc_attr( implode( ' ', $printess_v2_classes ) ); ?>"
	data-printess-product="<?php echo esc_attr( (string) $printess_v2_product_id ); ?>"
	data-printess-hide-cart="<?php echo $printess_v2_hide_cart ? '1' : '0'; ?>">

	<?php
	/*
	 * The reference the finished design travels under. It is empty until the shopper has
	 * designed something, and it is also what tells WooCommerce's add-to-cart block that this
	 * form has form elements in it and must be posted normally.
	 */
	?>
	<input type="hidden" name="<?php echo esc_attr( $printess_v2_ref_field ); ?>" value="" data-printess-ref="1" />

	<?php
	/*
	 * Not a submit button: submitting is what happens *after* the editor returns a design.
	 * It wears the classes WooCommerce puts on the button it is standing in for, so it
	 * inherits the theme's own button styling instead of approximating it.
	 */
	?>
	<button type="button"<?php echo '' !== $printess_v2_button_id ? ' id="' . esc_attr( $printess_v2_button_id ) . '"' : ''; ?> class="<?php echo esc_attr( implode( ' ', (array) $printess_v2_view_vars['classes'] ) ); ?>" data-printess-open="1">
		<?php echo esc_html( $printess_v2_label ); ?>
	</button>

	<noscript>
		<p class="printess-design__noscript">
			<?php esc_html_e( 'Personalizing this product needs JavaScript. Please switch it on and reload the page.', 'printess-editor' ); ?>
		</p>
	</noscript>
</div>
