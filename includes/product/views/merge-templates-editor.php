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
 * The merge template rows of a product or a variation, with the add button.
 *
 * Shared by the product panel and every variation row; only the field names differ. The
 * marker tells "no rows" apart from "this editor never rendered", so a failed render can
 * never wipe a product's list.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Support\View;

defined( 'ABSPATH' ) || exit;

$printess_v2_base   = (string) $printess_v2_view_vars['base'];
$printess_v2_dom    = (string) $printess_v2_view_vars['dom'];
$printess_v2_rows   = array_values( (array) $printess_v2_view_vars['rows'] );
$printess_v2_marker = (string) $printess_v2_view_vars['marker'];
?>
<div class="printess-mt" data-printess-merge data-base="<?php echo esc_attr( $printess_v2_base ); ?>">
	<input type="hidden" name="<?php echo esc_attr( $printess_v2_marker ); ?>" value="1" data-printess-mt-marker />

	<div class="printess-mt-rows" data-printess-mt-rows>
		<?php
		foreach ( $printess_v2_rows as $printess_v2_index => $printess_v2_row ) {
			View::render(
				'includes/product/views/merge-template-row.php',
				array(
					'base' => $printess_v2_base . '[' . $printess_v2_index . ']',
					'dom'  => $printess_v2_dom . '-' . $printess_v2_index,
					'row'  => (array) $printess_v2_row,
				)
			);
		}
		?>
	</div>

	<template data-printess-mt-template>
		<?php
		View::render(
			'includes/product/views/merge-template-row.php',
			array(
				'base' => $printess_v2_base . '[__INDEX__]',
				'dom'  => $printess_v2_dom . '-__INDEX__',
				'row'  => array(),
			)
		);
		?>
	</template>

	<p>
		<button type="button" class="button" data-printess-mt-add><?php esc_html_e( 'Add merge template', 'printess-editor' ); ?></button>
	</p>
</div>
