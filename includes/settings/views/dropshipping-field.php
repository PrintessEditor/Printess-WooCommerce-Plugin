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
 * The dropshipping choice (step 10): a mode, and a product definition when the mode needs one.
 *
 * Shared by the shop default on the Production tab and the product screen's Production card.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render():
 *      `key` (field id base), `name` (posted name base; `[mode]` and `[productDefinitionId]`
 *      are appended), `value` ({mode, productDefinitionId}), `product` (bool: product level),
 *      `definition_label` (the stored definition's name, or ''), `default_summary` (product
 *      level: what the shop default is).
 */

use Printess\EditorV2\Settings\Fields;

defined( 'ABSPATH' ) || exit;

$printess_v2_key     = (string) $printess_v2_view_vars['key'];
$printess_v2_name    = (string) $printess_v2_view_vars['name'];
$printess_v2_value   = (array) $printess_v2_view_vars['value'];
$printess_v2_product = (bool) $printess_v2_view_vars['product'];
$printess_v2_mode    = (string) ( $printess_v2_value['mode'] ?? 'none' );
$printess_v2_def     = (int) ( $printess_v2_value['productDefinitionId'] ?? 0 );
$printess_v2_label   = (string) ( $printess_v2_view_vars['definition_label'] ?? '' );

$printess_v2_choices = $printess_v2_product
	? array(
		'none'         => sprintf(
			/* translators: %s: what the shop default currently is, e.g. "No dropshipping". */
			__( 'Use the shop default (%s)', 'printess-editor' ),
			(string) ( $printess_v2_view_vars['default_summary'] ?? '' )
		),
		'off'          => __( 'No dropshipping', 'printess-editor' ),
		'dropshipping' => __( 'Use Dropshipping', 'printess-editor' ),
		'template'     => __( 'Use the dropshipping settings of the template', 'printess-editor' ),
	)
	: array(
		'none'         => __( 'No dropshipping', 'printess-editor' ),
		'dropshipping' => __( 'Dropshipping with a product definition', 'printess-editor' ),
		'template'     => __( 'Use the dropshipping settings of the template', 'printess-editor' ),
	);
?>
<div class="printess-dropship" data-printess-dropship data-current-definition="<?php echo esc_attr( $printess_v2_def > 0 ? (string) $printess_v2_def : '' ); ?>" data-current-label="<?php echo esc_attr( $printess_v2_label ); ?>">
	<?php
	Fields::select(
		array(
			'key'     => $printess_v2_key . '_mode',
			'name'    => $printess_v2_name . '[mode]',
			'label'   => __( 'Dropshipping', 'printess-editor' ),
			'value'   => $printess_v2_mode,
			'choices' => $printess_v2_choices,
			'help'    => $printess_v2_product
				? __( 'Printed and shipped by a dropshipper connected to your Printess account, to the order’s shipping address. “No dropshipping” keeps this product out of it even when the shop default dropships.', 'printess-editor' )
				: __( 'Printed and shipped by a dropshipper connected to your Printess account, to the order’s shipping address. Applies to every product without a dropshipping setting of its own.', 'printess-editor' ),
		)
	);

	Fields::printess_select(
		array(
			'key'          => $printess_v2_key . '_definition',
			'name'         => $printess_v2_name . '[productDefinitionId]',
			'label'        => __( 'Product definition', 'printess-editor' ),
			'value'        => $printess_v2_def > 0 ? (string) $printess_v2_def : '',
			'source'       => 'dropship-product-definitions',
			'placeholder'  => __( 'Choose a product definition', 'printess-editor' ),
			'visible_when' => array(
				'key'    => $printess_v2_key . '_mode',
				'values' => array( 'dropshipping' ),
			),
			'help'         => __( 'The dropshipper’s product this design is printed and shipped as, grouped by dropshipper.', 'printess-editor' ),
		)
	);
	?>
	<div class="printess-field" data-printess-show-if="<?php echo esc_attr( Fields::input_id( $printess_v2_key . '_mode' ) ); ?>" data-printess-show-if-value="template">
		<p class="printess-dropship__warning">
			<?php esc_html_e( 'The Printess template must have dropshipping configured inside Printess. If it does not, production of this design fails.', 'printess-editor' ); ?>
		</p>
	</div>
</div>
