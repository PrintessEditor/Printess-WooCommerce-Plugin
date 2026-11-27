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
 * One price per item: a form field whose value is a number of items, and the price of one.
 *
 * Version 1's "Item Usage". Rendered per stored entry, and inside the card's <template> with
 * `__UNIT__` as the index. Real form fields throughout, so the entries save without JavaScript.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

defined( 'ABSPATH' ) || exit;

$printess_v2_base      = (string) $printess_v2_view_vars['base'];
$printess_v2_dom_id    = (string) $printess_v2_view_vars['dom'];
$printess_v2_unit      = (array) $printess_v2_view_vars['unit'];
$printess_v2_languages = (array) $printess_v2_view_vars['languages'];
$printess_v2_label     = $printess_v2_unit['label'] ?? '';
?>
<div class="printess-pr-rule printess-pr-unit" data-printess-pr-unit>
	<div class="printess-pr-rule__charge printess-pr-unit__row">
		<div class="printess-pr-rule__cell printess-pr-rule__cell--label">
			<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-name' ); ?>"><?php esc_html_e( 'Form field with the number of items', 'printess-editor' ); ?></label>
			<printess-select name="<?php echo esc_attr( $printess_v2_base . '[name]' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_unit['name'] ?? '' ) ); ?>" data-printess-pr="name" allow-custom placeholder="<?php esc_attr_e( 'Choose a form field…', 'printess-editor' ); ?>" search-placeholder="<?php esc_attr_e( 'Type to search', 'printess-editor' ); ?>">
				<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-name' ); ?>" data-printess-value="1" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[name]' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_unit['name'] ?? '' ) ); ?>" />
			</printess-select>
		</div>

		<div class="printess-pr-rule__cell">
			<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-price' ); ?>"><?php esc_html_e( 'Price per item', 'printess-editor' ); ?></label>
			<input type="text" inputmode="decimal" id="<?php echo esc_attr( $printess_v2_dom_id . '-price' ); ?>" class="short wc_input_price" name="<?php echo esc_attr( $printess_v2_base . '[price]' ); ?>" value="<?php echo esc_attr( isset( $printess_v2_unit['price'] ) ? wc_format_localized_price( (string) $printess_v2_unit['price'] ) : '' ); ?>" placeholder="0" />
		</div>

		<?php if ( count( $printess_v2_languages ) <= 1 ) : ?>
			<div class="printess-pr-rule__cell printess-pr-rule__cell--label">
				<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-label' ); ?>"><?php esc_html_e( 'Shown in the cart as', 'printess-editor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-label' ); ?>" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[label]' ); ?>" value="<?php echo esc_attr( is_array( $printess_v2_label ) ? (string) reset( $printess_v2_label ) : (string) $printess_v2_label ); ?>" placeholder="<?php esc_attr_e( 'The form field’s name', 'printess-editor' ); ?>" />
			</div>
		<?php else : ?>
			<?php foreach ( $printess_v2_languages as $printess_v2_code => $printess_v2_name ) : ?>
				<div class="printess-pr-rule__cell printess-pr-rule__cell--label">
					<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-label-' . $printess_v2_code ); ?>">
						<?php
						/* translators: %s: language name. */
						echo esc_html( sprintf( __( 'Shown in the cart as (%s)', 'printess-editor' ), $printess_v2_name ) );
						?>
					</label>
					<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-label-' . $printess_v2_code ); ?>" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[label][' . $printess_v2_code . ']' ); ?>" value="<?php echo esc_attr( is_array( $printess_v2_label ) ? (string) ( $printess_v2_label[ $printess_v2_code ] ?? '' ) : ( array_key_first( $printess_v2_languages ) === $printess_v2_code ? (string) $printess_v2_label : '' ) ); ?>" placeholder="<?php esc_attr_e( 'The form field’s name', 'printess-editor' ); ?>" />
				</div>
			<?php endforeach; ?>
		<?php endif; ?>

		<div class="printess-pr-rule__cell printess-pr-condition__cell--remove printess-pr-unit__remove">
			<button type="button" class="button-link printess-pr-remove" data-printess-pr="remove-unit" aria-label="<?php esc_attr_e( 'Remove this price per item', 'printess-editor' ); ?>"><?php esc_html_e( 'Remove', 'printess-editor' ); ?></button>
		</div>
	</div>

	<p class="printess-pr-condition__notes" data-printess-pr="notes" hidden></p>
</div>
