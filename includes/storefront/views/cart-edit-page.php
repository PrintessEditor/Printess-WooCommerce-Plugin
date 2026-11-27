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
 * The page that reopens a design — a cart line's (step 05), an ordered line's (step 11), or an
 * ordered line the merchant edits (step 12): a document of its own, whatever the theme.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

defined( 'ABSPATH' ) || exit;

$printess_v2_script     = (string) $printess_v2_view_vars['script'];
$printess_v2_style      = (string) $printess_v2_view_vars['style'];
$printess_v2_back_url   = (string) $printess_v2_view_vars['back_url'];
$printess_v2_theme_head = (bool) $printess_v2_view_vars['theme_head'];
$printess_v2_title      = (string) ( $printess_v2_view_vars['title'] ?? __( 'Edit your design', 'printess-editor' ) );
$printess_v2_back_label = (string) ( $printess_v2_view_vars['back_label'] ?? __( 'Back to cart', 'printess-editor' ) );
$printess_v2_opening    = (string) ( $printess_v2_view_vars['status_text'] ?? __( 'Opening your design…', 'printess-editor' ) );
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
<body class="printess-cart-edit">
	<main class="printess-cart-edit__status">
		<p role="status" data-printess-edit-status><?php echo esc_html( $printess_v2_opening ); ?></p>
		<noscript>
			<p><?php esc_html_e( 'Editing a design needs JavaScript. Please switch it on and reload the page.', 'printess-editor' ); ?></p>
		</noscript>
		<p><a class="printess-cart-edit__back" href="<?php echo esc_url( $printess_v2_back_url ); ?>"><?php echo esc_html( $printess_v2_back_label ); ?></a></p>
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
