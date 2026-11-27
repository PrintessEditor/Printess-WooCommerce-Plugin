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
 * The finished print files for one order line.
 *
 * Rendered inside `production-panel.php` on page load, and on its own when an action returns
 * a new result. The same partial serves both, so the links a merchant sees after clicking are
 * built and escaped by exactly the code that built them on page load.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

defined( 'ABSPATH' ) || exit;

$printess_v2_result    = (array) ( $printess_v2_view_vars['result'] ?? array() );
$printess_v2_documents = (array) ( $printess_v2_result['documents'] ?? array() );
$printess_v2_pages     = (array) ( $printess_v2_result['pages'] ?? array() );

if ( array() === $printess_v2_documents && array() === $printess_v2_pages ) {
	return;
}
?>
<?php if ( array() !== $printess_v2_documents ) : ?>
	<p class="printess-order-line__files">
		<strong><?php esc_html_e( 'Print files', 'printess-editor' ); ?></strong>
		<?php foreach ( $printess_v2_documents as $printess_v2_name => $printess_v2_url ) : ?>
			<a href="<?php echo esc_url( (string) $printess_v2_url ); ?>" target="_blank" rel="noreferrer noopener">
				<?php echo esc_html( (string) $printess_v2_name ); ?>
			</a>
		<?php endforeach; ?>
	</p>
<?php endif; ?>

<?php if ( array() !== $printess_v2_pages ) : ?>
	<p class="printess-order-line__files">
		<strong><?php esc_html_e( 'Pages', 'printess-editor' ); ?></strong>
		<?php foreach ( $printess_v2_pages as $printess_v2_page ) : ?>
			<?php
			$printess_v2_page = (array) $printess_v2_page;
			$printess_v2_url  = (string) ( $printess_v2_page['u'] ?? '' );

			if ( '' === $printess_v2_url ) {
				continue;
			}
			?>
			<a href="<?php echo esc_url( $printess_v2_url ); ?>" target="_blank" rel="noreferrer noopener">
				<?php echo esc_html( (string) ( $printess_v2_page['d'] ?? $printess_v2_url ) ); ?>
			</a>
		<?php endforeach; ?>
	</p>
<?php endif; ?>
