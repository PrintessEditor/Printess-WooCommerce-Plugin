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
 * The question asked before a dropshipped line is produced again.
 *
 * Printed once per order screen; `order.js` fills in the line count and opens it. No `<form>`:
 * it is printed inside the order screen's own form, which cannot contain another.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

defined( 'ABSPATH' ) || exit;

$printess_v2_number = (string) $printess_v2_view_vars['order_number'];
$printess_v2_notice = (string) $printess_v2_view_vars['notice'];
?>
<dialog class="printess-reproduce" data-printess-reproduce-dialog="1" aria-labelledby="printess-reproduce-title">
	<h2 id="printess-reproduce-title"><?php esc_html_e( 'Produce again', 'printess-editor' ); ?></h2>
	<p><?php esc_html_e( 'This line item is dropshipped. Choose which line items to produce again, and under which order number the dropshipper receives them.', 'printess-editor' ); ?></p>

	<?php
	/*
	 * `order.js` writes the clicked line item's name and the counts into the labels, and shows
	 * "all personalized" only when a personalized line item is not dropshipped (otherwise it is
	 * the same as "all dropship"). The question itself is always asked.
	 */
	?>
	<fieldset data-printess-reproduce-scope="1">
		<legend><?php esc_html_e( 'Line items to produce', 'printess-editor' ); ?></legend>
		<label><input type="radio" name="printess_v2_reproduce_scope" value="line" checked /> <span data-printess-reproduce-label="line"><?php esc_html_e( 'Only this line item', 'printess-editor' ); ?></span></label>
		<label><input type="radio" name="printess_v2_reproduce_scope" value="dropship" /> <span data-printess-reproduce-label="dropship"><?php esc_html_e( 'All dropship line items of this order, as one shipment', 'printess-editor' ); ?></span></label>
		<label data-printess-reproduce-option="all"><input type="radio" name="printess_v2_reproduce_scope" value="all" /> <span data-printess-reproduce-label="all"><?php esc_html_e( 'All personalized line items of this order', 'printess-editor' ); ?></span></label>
	</fieldset>

	<fieldset>
		<legend><?php esc_html_e( 'Order number', 'printess-editor' ); ?></legend>
		<label>
			<input type="radio" name="printess_v2_reproduce_target" value="same" checked />
			<?php
			/* translators: %s: order number. */
			echo esc_html( sprintf( __( 'Send under this order number (#%s)', 'printess-editor' ), $printess_v2_number ) );
			?>
		</label>
		<label><input type="radio" name="printess_v2_reproduce_target" value="copy" /> <?php esc_html_e( 'Send as a free copy of this order, with a new order number', 'printess-editor' ); ?></label>
		<p class="description"><?php esc_html_e( 'Some dropshippers, SiteFlow for one, refuse an order number they have already received.', 'printess-editor' ); ?></p>
	</fieldset>

	<div data-printess-reproduce-copy="1" hidden>
		<fieldset>
			<legend><?php esc_html_e( 'Line items in the copy', 'printess-editor' ); ?></legend>
			<label><input type="radio" name="printess_v2_reproduce_copy_lines" value="selected" checked /> <?php esc_html_e( 'Only the line items to be produced', 'printess-editor' ); ?></label>
			<label><input type="radio" name="printess_v2_reproduce_copy_lines" value="all" /> <?php esc_html_e( 'All line items of this order, including items without a design (for example stock items the dropshipper also ships)', 'printess-editor' ); ?></label>
		</fieldset>

		<label class="printess-reproduce__label" for="printess-reproduce-notice"><?php esc_html_e( 'Notice for the customer', 'printess-editor' ); ?></label>
		<textarea id="printess-reproduce-notice" name="printess_v2_reproduce_notice" rows="4" class="large-text" data-printess-reproduce-notice="1"><?php echo esc_textarea( $printess_v2_notice ); ?></textarea>
		<p class="description"><?php esc_html_e( 'Shown on the copy in the customer’s account. The copy keeps its prices, and a discount line brings its total to zero. No email is sent. Personalized line items that are copied but not produced wait for your approval in the copy.', 'printess-editor' ); ?></p>
	</div>

	<p class="printess-reproduce__error" data-printess-reproduce-error="1" hidden></p>

	<p class="printess-reproduce__buttons">
		<button type="button" class="button" data-printess-reproduce-cancel="1"><?php esc_html_e( 'Cancel', 'printess-editor' ); ?></button>
		<button type="button" class="button button-primary" data-printess-reproduce-submit="1"><?php esc_html_e( 'Start production', 'printess-editor' ); ?></button>
	</p>
</dialog>
