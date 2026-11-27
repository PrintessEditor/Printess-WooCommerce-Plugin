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
 * One condition of a price rule: form field, compare by, operator, value.
 *
 * Rendered per stored condition, and inside <template> elements with the placeholders
 * `__RULE__` and `__COND__`. Real form fields throughout, so rules save without JavaScript.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Pricing\Price_Config;

defined( 'ABSPATH' ) || exit;

$printess_v2_base      = (string) $printess_v2_view_vars['base'];
$printess_v2_dom_id    = (string) $printess_v2_view_vars['dom'];
$printess_v2_condition = (array) $printess_v2_view_vars['condition'];
$printess_v2_compare   = (string) ( $printess_v2_condition['compareBy'] ?? 'value' );
$printess_v2_operator  = (string) ( $printess_v2_condition['operator'] ?? Price_Config::OPERATORS[0] );

$printess_v2_operators = array(
	'equals'             => __( 'is', 'printess-editor' ),
	'notEquals'          => __( 'is not', 'printess-editor' ),
	'greaterThan'        => __( 'more than', 'printess-editor' ),
	'greaterThanOrEqual' => __( 'at least', 'printess-editor' ),
	'lessThan'           => __( 'fewer than', 'printess-editor' ),
	'lessThanOrEqual'    => __( 'at most', 'printess-editor' ),
);
?>
<div class="printess-pr-condition" data-printess-pr-condition>
	<div class="printess-pr-condition__cell printess-pr-condition__cell--name">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-name' ); ?>"><?php esc_html_e( 'Form field', 'printess-editor' ); ?></label>
		<printess-select name="<?php echo esc_attr( $printess_v2_base . '[name]' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_condition['name'] ?? '' ) ); ?>" data-printess-pr="name" allow-custom placeholder="<?php esc_attr_e( 'Choose a form field…', 'printess-editor' ); ?>" search-placeholder="<?php esc_attr_e( 'Type to search', 'printess-editor' ); ?>">
			<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-name' ); ?>" data-printess-value="1" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[name]' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_condition['name'] ?? '' ) ); ?>" />
		</printess-select>
	</div>

	<div class="printess-pr-condition__cell printess-pr-condition__cell--compare">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-compare' ); ?>"><?php esc_html_e( 'Compare', 'printess-editor' ); ?></label>
		<select id="<?php echo esc_attr( $printess_v2_dom_id . '-compare' ); ?>" name="<?php echo esc_attr( $printess_v2_base . '[compareBy]' ); ?>" data-printess-pr="compare">
			<option value="value"<?php selected( 'length' !== $printess_v2_compare ); ?>><?php esc_html_e( 'Its value', 'printess-editor' ); ?></option>
			<option value="length"<?php selected( 'length' === $printess_v2_compare ); ?>><?php esc_html_e( 'Its length in characters', 'printess-editor' ); ?></option>
		</select>
	</div>

	<div class="printess-pr-condition__cell printess-pr-condition__cell--operator">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-operator' ); ?>"><?php esc_html_e( 'Must be', 'printess-editor' ); ?></label>
		<select id="<?php echo esc_attr( $printess_v2_dom_id . '-operator' ); ?>" name="<?php echo esc_attr( $printess_v2_base . '[operator]' ); ?>" data-printess-pr="operator">
			<?php foreach ( $printess_v2_operators as $printess_v2_value => $printess_v2_label ) : ?>
				<option value="<?php echo esc_attr( $printess_v2_value ); ?>"<?php selected( $printess_v2_operator, $printess_v2_value ); ?> data-numeric="<?php echo esc_attr( in_array( $printess_v2_value, array( 'equals', 'notEquals' ), true ) ? '0' : '1' ); ?>"><?php echo esc_html( $printess_v2_label ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>

	<div class="printess-pr-condition__cell printess-pr-condition__cell--value">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-value' ); ?>" data-printess-pr="value-label"><?php echo 'length' === $printess_v2_compare ? esc_html__( 'Characters', 'printess-editor' ) : esc_html__( 'Value', 'printess-editor' ); ?></label>
		<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-value' ); ?>" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[value]' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_condition['value'] ?? '' ) ); ?>" data-printess-pr="value" />
	</div>

	<div class="printess-pr-condition__cell printess-pr-condition__cell--remove">
		<button type="button" class="button-link printess-pr-remove" data-printess-pr="remove-condition" aria-label="<?php esc_attr_e( 'Remove this condition', 'printess-editor' ); ?>"><?php esc_html_e( 'Remove', 'printess-editor' ); ?></button>
	</div>

	<p class="printess-pr-condition__notes" data-printess-pr="notes" hidden></p>
</div>
