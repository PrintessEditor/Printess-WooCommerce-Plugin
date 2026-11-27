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
 * Shell for every Printess settings tab.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings_Page;
use Printess\EditorV2\Support\View;

defined( 'ABSPATH' ) || exit;

$printess_v2_tabs       = (array) $printess_v2_view_vars['tabs'];
$printess_v2_active     = (string) $printess_v2_view_vars['active'];
$printess_v2_settings   = $printess_v2_view_vars['settings'];
$printess_v2_notice     = (string) $printess_v2_view_vars['notice'];
$printess_v2_configured = (bool) $printess_v2_view_vars['configured'];
$printess_v2_keys       = Defaults::keys_for_group( $printess_v2_active );
?>
<div class="wrap printess-admin">
	<h1><?php echo esc_html( $printess_v2_tabs[ $printess_v2_active ] ?? __( 'Printess', 'printess-editor' ) ); ?></h1>

	<nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php esc_attr_e( 'Printess settings', 'printess-editor' ); ?>">
		<?php foreach ( $printess_v2_tabs as $printess_v2_tab => $printess_v2_label ) : ?>
			<a
				href="<?php echo esc_url( Settings_Page::tab_url( $printess_v2_tab ) ); ?>"
				class="nav-tab<?php echo $printess_v2_tab === $printess_v2_active ? ' nav-tab-active' : ''; ?>"
				<?php echo $printess_v2_tab === $printess_v2_active ? 'aria-current="page"' : ''; ?>
			><?php echo esc_html( $printess_v2_label ); ?></a>
		<?php endforeach; ?>
	</nav>

	<?php if ( 'saved' === $printess_v2_notice ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'printess-editor' ); ?></p></div>
	<?php endif; ?>

	<?php
	if ( ! $printess_v2_configured && 'connection' !== $printess_v2_active ) {
		View::render(
			'includes/settings/views/connection-notice.php',
			array( 'missing' => $printess_v2_settings->missing_tokens() )
		);
	}
	?>

	<?php if ( array() !== $printess_v2_keys ) : ?>
		<form method="post" action="<?php echo esc_url( (string) $printess_v2_view_vars['save_url'] ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( (string) $printess_v2_view_vars['action'] ); ?>" />
			<input type="hidden" name="printess_v2_tab" value="<?php echo esc_attr( $printess_v2_active ); ?>" />
			<?php wp_nonce_field( (string) $printess_v2_view_vars['nonce'] ); ?>

			<?php
			View::render( 'includes/settings/views/tab-' . $printess_v2_active . '.php', $printess_v2_view_vars );
			?>

			<?php submit_button(); ?>
		</form>
	<?php else : ?>
		<?php
		View::render( 'includes/settings/views/tab-' . $printess_v2_active . '.php', $printess_v2_view_vars );
		?>
	<?php endif; ?>
</div>
