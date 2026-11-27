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
 * Printess fields for a single variation.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Tab;
use Printess\EditorV2\Settings\Fields;
use Printess\EditorV2\Support\View;

defined( 'ABSPATH' ) || exit;

$printess_v2_loop     = (int) $printess_v2_view_vars['loop'];
$printess_v2_template = (string) $printess_v2_view_vars['template'];
$printess_v2_parent   = (string) $printess_v2_view_vars['parent'];
?>
<div class="printess-variation-field form-row form-row-full">
	<?php
	/*
	 * The same searchable picker the product screen uses. The variations metabox renders
	 * its rows on the server and injects them, which upgrades a custom element normally —
	 * it never clones a live row, so there is nothing here that half-initialises. What it
	 * does do is replace every row on load, save and page change, so the loader has to be
	 * re-attached afterwards; `product-variations.js` does that.
	 *
	 * The key is unique per row so ids and labels do not collide, while the submitted name
	 * stays the array WooCommerce posts one entry per row under.
	 */
	Fields::printess_select(
		array(
			'key'          => Meta_Keys::TEMPLATE_NAME . '_variation_' . $printess_v2_loop,
			'name'         => Meta_Keys::TEMPLATE_NAME . '_variation[' . $printess_v2_loop . ']',
			'label'        => __( 'Printess template', 'printess-editor' ),
			'value'        => $printess_v2_template,
			'source'       => 'templates',
			'layout'       => 'grid',
			'allow_clear'  => true,
			'allow_custom' => true,
			'empty_label'  => '' !== $printess_v2_parent
				/* translators: %s: Printess template name inherited from the parent product. */
				? sprintf( __( 'Use the product template, %s', 'printess-editor' ), $printess_v2_parent )
				: __( 'Not personalizable', 'printess-editor' ),
			'placeholder'  => '' !== $printess_v2_parent
				/* translators: %s: Printess template name inherited from the parent product. */
				? sprintf( __( 'Inherited: %s', 'printess-editor' ), $printess_v2_parent )
				: __( 'Not personalizable', 'printess-editor' ),
			'help'         => '' !== $printess_v2_parent
				? __( 'Leave this empty to use the product template. Choosing one here overrides it for this variation only.', 'printess-editor' )
				: __( 'The product has no template, so this variation is only personalizable if you choose one here.', 'printess-editor' ),
		)
	);
	?>
</div>
<div class="printess-variation-field printess-variation-merge form-row form-row-full" data-printess-slim-hide>
	<p class="printess-field__label"><?php esc_html_e( 'Printess merge templates and layout snippets', 'printess-editor' ); ?></p>
	<?php
	View::render(
		'includes/product/views/merge-templates-editor.php',
		array(
			'base'   => Meta_Keys::MERGE_TEMPLATES . '_variation[' . $printess_v2_loop . ']',
			'dom'    => 'printess-v2-mt-v' . $printess_v2_loop,
			'rows'   => (array) $printess_v2_view_vars['merge_templates'],
			'marker' => Product_Tab::MERGE_MARKER . '_variation[' . $printess_v2_loop . ']',
		)
	);
	?>
	<p class="printess-field__help">
		<?php
		$printess_v2_inherited = (int) $printess_v2_view_vars['inherited_merge'];

		echo esc_html(
			0 < $printess_v2_inherited
				? sprintf(
					/* translators: %d: number of merge entries on the parent product. */
					_n( 'Leave this empty to use the product’s list (%d entry). A list here replaces it for this variation.', 'Leave this empty to use the product’s list (%d entries). A list here replaces it for this variation.', $printess_v2_inherited, 'printess-editor' ),
					$printess_v2_inherited
				)
				: __( 'The product has no merge templates. A list here applies to this variation only.', 'printess-editor' )
		);
		?>
	</p>
</div>
