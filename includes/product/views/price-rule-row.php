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
 * One price rule: its conditions, its surcharge and its label.
 *
 * Rendered per stored rule, and inside the card's rule <template> with `__RULE__` as the index.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Support\View;

defined( 'ABSPATH' ) || exit;

$printess_v2_base       = (string) $printess_v2_view_vars['base'];
$printess_v2_dom_id     = (string) $printess_v2_view_vars['dom'];
$printess_v2_rule       = (array) $printess_v2_view_vars['rule'];
$printess_v2_languages  = (array) $printess_v2_view_vars['languages'];
$printess_v2_conditions = array_values( (array) ( $printess_v2_rule['formFields'] ?? array() ) );
$printess_v2_label      = $printess_v2_rule['label'] ?? '';

// A new rule starts with one empty condition, so it is never saved without one by accident.
if ( array() === $printess_v2_conditions ) {
	$printess_v2_conditions = array( array() );
}
?>
<div class="printess-pr-rule" data-printess-pr-rule>
	<div class="printess-pr-rule__head">
		<span class="printess-pr-rule__title"><?php esc_html_e( 'When all of these match', 'printess-editor' ); ?></span>
		<button type="button" class="button-link printess-pr-remove" data-printess-pr="remove-rule"><?php esc_html_e( 'Remove rule', 'printess-editor' ); ?></button>
	</div>

	<div class="printess-pr-conditions" data-printess-pr-conditions>
		<?php
		foreach ( $printess_v2_conditions as $printess_v2_index => $printess_v2_condition ) {
			View::render(
				'includes/product/views/price-condition-row.php',
				array(
					'base'      => $printess_v2_base . '[formFields][' . $printess_v2_index . ']',
					'dom'       => $printess_v2_dom_id . '-c' . $printess_v2_index,
					'condition' => (array) $printess_v2_condition,
				)
			);
		}
		?>
	</div>

	<p class="printess-pr-rule__add">
		<button type="button" class="button button-small" data-printess-pr="add-condition"><?php esc_html_e( 'Add condition', 'printess-editor' ); ?></button>
	</p>

	<div class="printess-pr-rule__charge">
		<div class="printess-pr-rule__cell">
			<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-price' ); ?>"><?php esc_html_e( 'Surcharge', 'printess-editor' ); ?></label>
			<input type="text" inputmode="decimal" id="<?php echo esc_attr( $printess_v2_dom_id . '-price' ); ?>" class="short wc_input_price" name="<?php echo esc_attr( $printess_v2_base . '[price]' ); ?>" value="<?php echo esc_attr( isset( $printess_v2_rule['price'] ) ? wc_format_localized_price( (string) $printess_v2_rule['price'] ) : '' ); ?>" placeholder="0" />
		</div>
		<div class="printess-pr-rule__cell" data-printess-pr-pages>
			<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-per-page' ); ?>"><?php esc_html_e( 'Plus per additional page', 'printess-editor' ); ?></label>
			<input type="text" inputmode="decimal" id="<?php echo esc_attr( $printess_v2_dom_id . '-per-page' ); ?>" class="short wc_input_price" name="<?php echo esc_attr( $printess_v2_base . '[pricePerPage]' ); ?>" value="<?php echo esc_attr( isset( $printess_v2_rule['pricePerPage'] ) ? wc_format_localized_price( (string) $printess_v2_rule['pricePerPage'] ) : '' ); ?>" placeholder="0" />
		</div>

		<?php if ( count( $printess_v2_languages ) <= 1 ) : ?>
			<div class="printess-pr-rule__cell printess-pr-rule__cell--label">
				<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-label' ); ?>"><?php esc_html_e( 'Shown in the cart as', 'printess-editor' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-label' ); ?>" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[label]' ); ?>" value="<?php echo esc_attr( is_array( $printess_v2_label ) ? (string) reset( $printess_v2_label ) : (string) $printess_v2_label ); ?>" placeholder="<?php esc_attr_e( 'Made from the conditions', 'printess-editor' ); ?>" />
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
					<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-label-' . $printess_v2_code ); ?>" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[label][' . $printess_v2_code . ']' ); ?>" value="<?php echo esc_attr( is_array( $printess_v2_label ) ? (string) ( $printess_v2_label[ $printess_v2_code ] ?? '' ) : ( array_key_first( $printess_v2_languages ) === $printess_v2_code ? (string) $printess_v2_label : '' ) ); ?>" placeholder="<?php esc_attr_e( 'Made from the conditions', 'printess-editor' ); ?>" />
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>
</div>
