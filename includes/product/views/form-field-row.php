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
 * One preselected form field row on the product screen.
 *
 * Rendered once per stored row, and once more inside a <template> with the index `__INDEX__`
 * for the rows the merchant adds. Every control is a real form field, so the rows save even if
 * the script that enhances them never runs.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Product\Meta_Keys;

defined( 'ABSPATH' ) || exit;

// `base`: the settings' shop-wide rows post under their own name (W131).
$printess_v2_index    = (string) $printess_v2_view_vars['index'];
$printess_v2_row      = (array) $printess_v2_view_vars['row'];
$printess_v2_base     = (string) ( $printess_v2_view_vars['base'] ?? Meta_Keys::FORM_FIELDS ) . '[' . $printess_v2_index . ']';
$printess_v2_variable = 'variable' === ( $printess_v2_row['source'] ?? '' );
$printess_v2_dom_id   = 'printess-v2-ff-' . $printess_v2_index;
?>
<div class="printess-ff-row<?php echo empty( $printess_v2_view_vars['refused'] ) ? '' : ' is-refused'; ?>" data-printess-ff-row>
	<div class="printess-ff-row__cell printess-ff-row__cell--name">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-name' ); ?>"><?php esc_html_e( 'Form field', 'printess-editor' ); ?></label>
		<printess-select name="<?php echo esc_attr( $printess_v2_base . '[name]' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_row['name'] ?? '' ) ); ?>" data-printess-ff="name" allow-custom placeholder="<?php esc_attr_e( 'Choose a form field…', 'printess-editor' ); ?>" search-placeholder="<?php esc_attr_e( 'Type to search', 'printess-editor' ); ?>">
			<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-name' ); ?>" data-printess-value="1" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[name]' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_row['name'] ?? '' ) ); ?>" />
		</printess-select>
	</div>

	<div class="printess-ff-row__cell printess-ff-row__cell--source">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-source' ); ?>"><?php esc_html_e( 'Source', 'printess-editor' ); ?></label>
		<select id="<?php echo esc_attr( $printess_v2_dom_id . '-source' ); ?>" name="<?php echo esc_attr( $printess_v2_base . '[source]' ); ?>" data-printess-ff="source">
			<option value="fixed"<?php selected( ! $printess_v2_variable ); ?>><?php esc_html_e( 'Fixed value', 'printess-editor' ); ?></option>
			<option value="variable"<?php selected( $printess_v2_variable ); ?>><?php esc_html_e( 'Variable', 'printess-editor' ); ?></option>
		</select>
	</div>

	<div class="printess-ff-row__cell printess-ff-row__cell--variable" data-printess-ff-when="variable">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-variable' ); ?>"><?php esc_html_e( 'Variable', 'printess-editor' ); ?></label>
		<printess-select name="<?php echo esc_attr( $printess_v2_base . '[variable]' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_row['variable'] ?? '' ) ); ?>" data-printess-ff="variable" placeholder="<?php esc_attr_e( 'Choose a variable…', 'printess-editor' ); ?>" search-placeholder="<?php esc_attr_e( 'Type to search', 'printess-editor' ); ?>">
			<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-variable' ); ?>" data-printess-value="1" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[variable]' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_row['variable'] ?? '' ) ); ?>" />
		</printess-select>
	</div>

	<div class="printess-ff-row__cell printess-ff-row__cell--value">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-value' ); ?>" data-printess-ff="value-label"><?php echo $printess_v2_variable ? esc_html__( 'Fallback', 'printess-editor' ) : esc_html__( 'Value', 'printess-editor' ); ?></label>
		<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-value' ); ?>" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[value]' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_row['value'] ?? '' ) ); ?>" data-printess-ff="value" />
	</div>

	<div class="printess-ff-row__cell printess-ff-row__cell--remove">
		<button type="button" class="button-link printess-ff-row__remove" data-printess-ff="remove" aria-label="<?php esc_attr_e( 'Remove this form field', 'printess-editor' ); ?>">
			<?php esc_html_e( 'Remove', 'printess-editor' ); ?>
		</button>
	</div>

	<p class="printess-ff-row__notes" data-printess-ff="notes"></p>
</div>
