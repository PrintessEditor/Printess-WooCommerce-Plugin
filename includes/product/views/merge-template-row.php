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
 * One merge template row on the product screen or a variation.
 *
 * Rendered once per stored row, and once more inside a <template> with the index `__INDEX__`
 * for the rows the merchant adds. Every control is a real form field, so the rows save even if
 * the script that enhances them never runs; the script adds the pickers and, for layout
 * snippets, the tag and keyword filters, which are never posted.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Product\Merge_Templates;

defined( 'ABSPATH' ) || exit;

$printess_v2_base    = (string) $printess_v2_view_vars['base'];
$printess_v2_dom_id  = (string) $printess_v2_view_vars['dom'];
$printess_v2_row     = (array) $printess_v2_view_vars['row'];
$printess_v2_mode    = (string) ( $printess_v2_row['mergeMode'] ?? Merge_Templates::MODES[0] );
$printess_v2_name    = (string) ( $printess_v2_row['templateName'] ?? '' );
$printess_v2_doc     = (string) ( $printess_v2_row['documentName'] ?? '' );
$printess_v2_spread  = isset( $printess_v2_row['spreadIndex'] ) ? (string) (int) $printess_v2_row['spreadIndex'] : '';
$printess_v2_snippet = Merge_Templates::MODES[0] !== $printess_v2_mode;

$printess_v2_snippet_modes = array(
	'layout-snippet-no-repeat'                      => __( 'Layout snippet, once', 'printess-editor' ),
	'layout-snippet-repeat-all'                     => __( 'Layout snippet, on every spread', 'printess-editor' ),
	'layout-snippet-repeat-inside'                  => __( 'Layout snippet, on every inside spread', 'printess-editor' ),
	'layout-snippet-no-repeat-persist-stickers'     => __( 'Layout snippet, once, keeping stickers', 'printess-editor' ),
	'layout-snippet-repeat-all-persist-stickers'    => __( 'Layout snippet, on every spread, keeping stickers', 'printess-editor' ),
	'layout-snippet-repeat-inside-persist-stickers' => __( 'Layout snippet, on every inside spread, keeping stickers', 'printess-editor' ),
);
?>
<div class="printess-mt-row" data-printess-mt-row data-family="<?php echo esc_attr( $printess_v2_snippet ? 'snippet' : 'merge' ); ?>">
	<div class="printess-mt-row__cell printess-mt-row__cell--mode">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-mode' ); ?>"><?php esc_html_e( 'Merge as', 'printess-editor' ); ?></label>
		<select id="<?php echo esc_attr( $printess_v2_dom_id . '-mode' ); ?>" name="<?php echo esc_attr( $printess_v2_base . '[mergeMode]' ); ?>" data-printess-mt="mode">
			<optgroup label="<?php esc_attr_e( 'Template', 'printess-editor' ); ?>">
				<option value="<?php echo esc_attr( Merge_Templates::MODES[0] ); ?>"<?php selected( ! $printess_v2_snippet ); ?>><?php esc_html_e( 'Template, merged', 'printess-editor' ); ?></option>
			</optgroup>
			<optgroup label="<?php esc_attr_e( 'Layout snippet', 'printess-editor' ); ?>">
				<?php foreach ( $printess_v2_snippet_modes as $printess_v2_value => $printess_v2_label ) : ?>
					<option value="<?php echo esc_attr( $printess_v2_value ); ?>"<?php selected( $printess_v2_mode, $printess_v2_value ); ?>><?php echo esc_html( $printess_v2_label ); ?></option>
				<?php endforeach; ?>
			</optgroup>
		</select>
	</div>

	<div class="printess-mt-row__cell printess-mt-row__cell--filters" data-printess-mt="filters" hidden></div>

	<div class="printess-mt-row__cell printess-mt-row__cell--name">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-name' ); ?>" data-printess-mt="name-label"><?php echo $printess_v2_snippet ? esc_html__( 'Layout snippet', 'printess-editor' ) : esc_html__( 'Template', 'printess-editor' ); ?></label>
		<printess-select name="<?php echo esc_attr( $printess_v2_base . '[templateName]' ); ?>" value="<?php echo esc_attr( $printess_v2_name ); ?>" data-printess-mt="name" layout="grid" allow-custom placeholder="<?php echo esc_attr( $printess_v2_snippet ? __( 'Choose a layout snippet…', 'printess-editor' ) : __( 'Choose a template…', 'printess-editor' ) ); ?>" search-placeholder="<?php esc_attr_e( 'Type to search', 'printess-editor' ); ?>">
			<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-name' ); ?>" data-printess-value="1" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[templateName]' ); ?>" value="<?php echo esc_attr( $printess_v2_name ); ?>" />
		</printess-select>
	</div>

	<div class="printess-mt-row__cell printess-mt-row__cell--document">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-document' ); ?>"><?php esc_html_e( 'Document', 'printess-editor' ); ?></label>
		<printess-select name="<?php echo esc_attr( $printess_v2_base . '[documentName]' ); ?>" value="<?php echo esc_attr( $printess_v2_doc ); ?>" data-printess-mt="document" allow-custom allow-clear empty-label="<?php esc_attr_e( 'Primary document', 'printess-editor' ); ?>" placeholder="<?php esc_attr_e( 'Primary document', 'printess-editor' ); ?>" search-placeholder="<?php esc_attr_e( 'Type to search', 'printess-editor' ); ?>">
			<input type="text" id="<?php echo esc_attr( $printess_v2_dom_id . '-document' ); ?>" data-printess-value="1" class="regular-text" name="<?php echo esc_attr( $printess_v2_base . '[documentName]' ); ?>" value="<?php echo esc_attr( $printess_v2_doc ); ?>" />
		</printess-select>
	</div>

	<div class="printess-mt-row__cell printess-mt-row__cell--spread">
		<label class="printess-field__label" for="<?php echo esc_attr( $printess_v2_dom_id . '-spread' ); ?>"><?php esc_html_e( 'Spread', 'printess-editor' ); ?></label>
		<input type="number" min="0" step="1" id="<?php echo esc_attr( $printess_v2_dom_id . '-spread' ); ?>" class="small-text" name="<?php echo esc_attr( $printess_v2_base . '[spreadIndex]' ); ?>" value="<?php echo esc_attr( $printess_v2_spread ); ?>" placeholder="0" data-printess-mt="spread" />
	</div>

	<div class="printess-mt-row__cell printess-mt-row__cell--remove">
		<button type="button" class="button-link printess-mt-row__remove" data-printess-mt="remove" aria-label="<?php esc_attr_e( 'Remove this merge template', 'printess-editor' ); ?>">
			<?php esc_html_e( 'Remove', 'printess-editor' ); ?>
		</button>
	</div>

	<p class="printess-mt-row__notes" data-printess-mt="notes" hidden></p>
</div>
