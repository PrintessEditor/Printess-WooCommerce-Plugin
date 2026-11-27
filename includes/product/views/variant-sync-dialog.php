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
 * The "build product options from the template" dialog on the product screen.
 *
 * The shell is rendered here so its wording and escaping sit in one visible place; the lists
 * inside it are drawn by `variant-sync.js` from the server's preview, as text only. It sits
 * inside the product form, so none of its controls has a `name`: nothing in it is ever posted
 * with the product.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

defined( 'ABSPATH' ) || exit;
?>
<dialog class="printess-sync" data-printess-sync aria-labelledby="printess-sync-title">
	<div class="printess-sync__inner">
		<h2 class="printess-sync__title" id="printess-sync-title"><?php esc_html_e( 'Build product options from the template', 'printess-editor' ); ?></h2>
		<p class="printess-sync__intro">
			<?php esc_html_e( 'Choose the template’s list fields that should be options of this product. The product then gets exactly their values, and one variation per combination. Existing variations are kept wherever they still fit, with their prices, stock and SKUs.', 'printess-editor' ); ?>
		</p>

		<section class="printess-sync__section">
			<h3><?php esc_html_e( 'Template fields to use as options', 'printess-editor' ); ?></h3>
			<div data-printess-sync-choices></div>
		</section>

		<section class="printess-sync__section">
			<h3><?php esc_html_e( 'What changes', 'printess-editor' ); ?></h3>
			<div class="printess-sync__preview" data-printess-sync-preview aria-live="polite"></div>
		</section>

		<p class="printess-sync__warning">
			<?php esc_html_e( 'Applying saves the options and variations straight away and reloads this page. Save any other changes to the product first. Deleted variations cannot be restored.', 'printess-editor' ); ?>
		</p>

		<div class="printess-sync__actions">
			<span class="printess-sync__status" data-printess-sync-status aria-live="polite"></span>
			<button type="button" class="button" data-printess-sync-cancel><?php esc_html_e( 'Cancel', 'printess-editor' ); ?></button>
			<button type="button" class="button button-primary" data-printess-sync-apply><?php esc_html_e( 'Apply changes', 'printess-editor' ); ?></button>
		</div>
	</div>
</dialog>
