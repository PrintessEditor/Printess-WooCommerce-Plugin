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
 * The page that reopens a design made in SlimUi (step 14) — a cart line's or an ordered line's:
 * the preview beside SlimUi's controls, the price, a status line and the two buttons. A document
 * of its own, whatever the theme, like the full editor's page.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

defined( 'ABSPATH' ) || exit;

$printess_v2_script     = (string) $printess_v2_view_vars['script'];
$printess_v2_style      = (string) $printess_v2_view_vars['style'];
$printess_v2_back_url   = (string) $printess_v2_view_vars['back_url'];
$printess_v2_theme_head = (bool) $printess_v2_view_vars['theme_head'];
$printess_v2_title      = (string) $printess_v2_view_vars['title'];
$printess_v2_back_label = (string) $printess_v2_view_vars['back_label'];
$printess_v2_thumbnail  = (string) $printess_v2_view_vars['thumbnail'];
$printess_v2_save_label = (string) $printess_v2_view_vars['save_label'];
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex, nofollow" />
	<title><?php echo esc_html( $printess_v2_title . ' – ' . get_bloginfo( 'name' ) ); ?></title>
	<?php
	if ( $printess_v2_theme_head ) {
		wp_head();
	} else {
		wp_print_styles( array( $printess_v2_style ) );
	}
	?>
</head>
<body class="printess-slim-edit">
	<main class="printess-slim-edit__layout">
		<div class="printess-slim-edit__stage">
			<?php // SlimUi draws page buttons here for a design with more than one page, and nothing otherwise. ?>
			<div class="printess-slim-edit__pages" data-printess-slim-pages></div>

			<div class="printess-slim-edit__preview">
				<?php // The line's own thumbnail until SlimUi's first preview, so the page never shows a broken image. ?>
				<img src="<?php echo esc_url( $printess_v2_thumbnail ); ?>" alt="" data-printess-slim-shown />
				<div class="printess-slim__overlay" data-printess-slim-busy><span class="printess-spinner"></span></div>
			</div>
		</div>

		<div class="printess-slim-edit__panel">
			<h1 class="printess-slim-edit__title"><?php echo esc_html( $printess_v2_title ); ?></h1>

			<div class="printess-slim" data-printess-slim-mount aria-busy="true">
				<div class="printess-slim__ui" data-printess-slim-ui></div>
				<div class="printess-slim__overlay" data-printess-slim-overlay><span class="printess-spinner"></span></div>
			</div>

			<p class="printess-slim-edit__price" data-printess-slim-price></p>
			<p class="printess-slim__status" role="status" data-printess-edit-status></p>
			<noscript>
				<p><?php esc_html_e( 'Editing a design needs JavaScript. Please switch it on and reload the page.', 'printess-editor' ); ?></p>
			</noscript>

			<p class="printess-slim-edit__buttons">
				<a class="printess-slim-edit__back" href="<?php echo esc_url( $printess_v2_back_url ); ?>"><?php echo esc_html( $printess_v2_back_label ); ?></a>
				<button type="button" class="printess-slim-edit__save" data-printess-slim-save disabled><?php echo esc_html( $printess_v2_save_label ); ?></button>
			</p>
		</div>

		<?php // SlimUi's own preview elements; the design is shown in the panel above instead (P29). ?>
		<div class="printess-slim__offscreen" aria-hidden="true">
			<div class="printess-slim__preview" data-printess-slim-preview>
				<img alt="" data-printess-slim-preview-image />
				<div data-printess-slim-loader></div>
			</div>
		</div>
	</main>
	<?php
	if ( $printess_v2_theme_head ) {
		wp_footer();
	} else {
		wp_print_scripts( array( $printess_v2_script ) );
	}
	?>
</body>
</html>
