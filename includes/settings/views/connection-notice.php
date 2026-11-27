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
 * Explains which Printess token is missing and what it stops working.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Settings\Settings_Page;

defined( 'ABSPATH' ) || exit;

$printess_v2_missing = (array) $printess_v2_view_vars['missing'];
$printess_v2_inline  = ! empty( $printess_v2_view_vars['inline'] );

if ( array() === $printess_v2_missing ) {
	return;
}
?>
<div class="notice notice-warning<?php echo $printess_v2_inline ? ' inline' : ''; ?>">
	<p>
		<strong>
			<?php
			echo 2 === count( $printess_v2_missing )
				? esc_html__( 'Printess is not connected: both tokens are missing.', 'printess-editor' )
				: esc_html__( 'Printess is only half connected.', 'printess-editor' );
			?>
		</strong>
	</p>
	<ul style="list-style:disc;margin-left:20px">
		<?php if ( in_array( 'service', $printess_v2_missing, true ) ) : ?>
			<li>
				<?php
				esc_html_e(
					'No service token. Nothing can be read from your Printess account, so the template, print setting, theme and dropshipping lists stay empty, and paid orders are never sent to production.',
					'printess-editor'
				);
				?>
			</li>
		<?php endif; ?>
		<?php if ( in_array( 'shop', $printess_v2_missing, true ) ) : ?>
			<li>
				<?php
				esc_html_e(
					'No shop token. The editor cannot load in the browser, so customers cannot personalize anything even on products that have a template.',
					'printess-editor'
				);
				?>
			</li>
		<?php endif; ?>
	</ul>
	<p>
		<a href="<?php echo esc_url( Settings_Page::tab_url( 'connection' ) ); ?>" class="button button-secondary">
			<?php esc_html_e( 'Add your Printess tokens', 'printess-editor' ); ?>
		</a>
	</p>
</div>
