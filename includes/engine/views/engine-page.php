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
 * The Engine screen.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Engine\Engine;
use Printess\EditorV2\Engine\Engine_Page;

defined( 'ABSPATH' ) || exit;

$printess_v2_current = (string) $printess_v2_view_vars['current'];
$printess_v2_other   = (string) $printess_v2_view_vars['other'];
$printess_v2_forced  = (bool) $printess_v2_view_vars['forced'];
$printess_v2_missing = (array) $printess_v2_view_vars['missing'];
$printess_v2_blocked = $printess_v2_forced || ( Engine::V2 === $printess_v2_other && array() !== $printess_v2_missing );
$printess_v2_import  = (array) ( $printess_v2_view_vars['import'] ?? array() );
$printess_v2_reverse = $printess_v2_view_vars['reverse'] ?? null;
$printess_v2_checks  = (array) ( $printess_v2_view_vars['checks'] ?? array() );
$printess_v2_refused = ! empty( $printess_v2_view_vars['refused'] );
$printess_v2_block   = array() !== array_filter( $printess_v2_checks, static fn( $c ) => 'blocker' === $c['status'] );
$printess_v2_labels  = array(
	'ok'      => __( 'OK', 'printess-editor' ),
	'info'    => __( 'Note', 'printess-editor' ),
	'warning' => __( 'Changes', 'printess-editor' ),
	'blocker' => __( 'Blocker', 'printess-editor' ),
);
$printess_v2_colors  = array(
	'ok'      => '#00a32a',
	'info'    => '#2271b1',
	'warning' => '#dba617',
	'blocker' => '#d63638',
);
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Printess: Engine', 'printess-editor' ); ?></h1>

	<p>
		<?php esc_html_e( 'This plugin contains two versions of the Printess integration. Exactly one of them runs in your shop.', 'printess-editor' ); ?>
	</p>

	<table class="widefat striped" style="max-width:60em">
		<tbody>
			<tr>
				<th scope="row" style="width:12em"><strong><?php echo esc_html( Engine_Page::label( Engine::LEGACY ) ); ?></strong></th>
				<td>
					<?php esc_html_e( 'The integration of Printess Editor 1.x, unchanged.', 'printess-editor' ); ?>
					<?php if ( Engine::LEGACY === $printess_v2_current ) : ?>
						<strong><?php esc_html_e( 'Runs now.', 'printess-editor' ); ?></strong>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><strong><?php echo esc_html( Engine_Page::label( Engine::V2 ) ); ?></strong></th>
				<td>
					<?php esc_html_e( 'The rewritten integration, for block and classic themes alike. It has its own settings; when you switch, it can take over version 1\'s (see below).', 'printess-editor' ); ?>
					<?php if ( Engine::V2 === $printess_v2_current ) : ?>
						<strong><?php esc_html_e( 'Runs now.', 'printess-editor' ); ?></strong>
					<?php endif; ?>
				</td>
			</tr>
		</tbody>
	</table>

	<div class="notice notice-warning inline" style="max-width:60em">
		<p><strong><?php esc_html_e( 'Development build: do not switch a live shop yet.', 'printess-editor' ); ?></strong></p>
		<ul style="list-style:disc;margin-left:20px">
			<li><?php esc_html_e( 'Some version 1 options have no version 2 equivalent yet: user and ACF fields in the editor.', 'printess-editor' ); ?></li>
			<li><?php esc_html_e( 'Products dropshipped by version 2 get no tracking from Printess yet.', 'printess-editor' ); ?></li>
		</ul>
	</div>

	<?php if ( $printess_v2_forced ) : ?>
		<div class="notice notice-info inline" style="max-width:60em">
			<p>
				<?php
				printf(
					/* translators: 1: PRINTESS_ENGINE, 2: wp-config.php */
					esc_html__( 'The constant %1$s in %2$s selects the engine. Remove it to switch here.', 'printess-editor' ),
					'<code>PRINTESS_ENGINE</code>',
					'<code>wp-config.php</code>'
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php foreach ( $printess_v2_missing as $printess_v2_message ) : ?>
		<?php if ( Engine::V2 === $printess_v2_other ) : ?>
			<div class="notice notice-error inline" style="max-width:60em"><p><?php echo esc_html( $printess_v2_message ); ?></p></div>
		<?php endif; ?>
	<?php endforeach; ?>

	<?php if ( $printess_v2_refused ) : ?>
		<div class="notice notice-error inline" style="max-width:60em"><p><?php esc_html_e( 'Not switched: the pre-flight check found blockers. Tick “Switch anyway” to switch regardless.', 'printess-editor' ); ?></p></div>
	<?php endif; ?>

	<?php if ( array() !== $printess_v2_checks ) : ?>
		<h2><?php esc_html_e( 'Pre-flight check', 'printess-editor' ); ?></h2>
		<p><?php esc_html_e( 'What switching to version 2 changes for this shop, checked against your products, orders, settings and theme.', 'printess-editor' ); ?></p>
		<table class="widefat striped" style="max-width:60em">
			<tbody>
				<?php foreach ( $printess_v2_checks as $printess_v2_check ) : ?>
					<tr>
						<td style="width:7em"><strong style="color:<?php echo esc_attr( $printess_v2_colors[ $printess_v2_check['status'] ] ?? '#50575e' ); ?>"><?php echo esc_html( $printess_v2_labels[ $printess_v2_check['status'] ] ?? $printess_v2_check['status'] ); ?></strong></td>
						<td>
							<strong><?php echo esc_html( (string) $printess_v2_check['title'] ); ?></strong><br>
							<?php echo esc_html( (string) $printess_v2_check['detail'] ); ?>
							<?php if ( array() !== (array) $printess_v2_check['links'] ) : ?>
								<br>
								<?php
								$printess_v2_parts = array();
								foreach ( (array) $printess_v2_check['links'] as $printess_v2_link ) {
									$printess_v2_parts[] = '' !== (string) $printess_v2_link[1]
										? '<a href="' . esc_url( (string) $printess_v2_link[1] ) . '">' . esc_html( (string) $printess_v2_link[0] ) . '</a>'
										: '<code>' . esc_html( (string) $printess_v2_link[0] ) . '</code>';
								}
								echo wp_kses_post( implode( ', ', $printess_v2_parts ) );
								?>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( (string) $printess_v2_view_vars['post_url'] ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( (string) $printess_v2_view_vars['action'] ); ?>">
		<input type="hidden" name="engine" value="<?php echo esc_attr( $printess_v2_other ); ?>">
		<?php wp_nonce_field( (string) $printess_v2_view_vars['action'] ); ?>

		<?php if ( Engine::V2 === $printess_v2_other && array() !== $printess_v2_import ) : ?>
			<h2><?php esc_html_e( 'Settings that differ', 'printess-editor' ); ?></h2>
			<p><?php esc_html_e( 'Version 2 has its own settings. These are set differently in version 1:', 'printess-editor' ); ?></p>
			<table class="widefat striped" style="max-width:60em">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Setting', 'printess-editor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Version 1', 'printess-editor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Version 2 now', 'printess-editor' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $printess_v2_import as $printess_v2_row ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $printess_v2_row['label'] ); ?></td>
							<td><?php echo esc_html( (string) $printess_v2_row['v1'] ); ?></td>
							<td><?php echo esc_html( (string) $printess_v2_row['v2'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<fieldset style="margin:1em 0">
				<label><input type="radio" name="import" value="overwrite" checked> <?php esc_html_e( 'Take over version 1\'s values (recommended: what your shop runs on now)', 'printess-editor' ); ?></label><br>
				<label><input type="radio" name="import" value="keep"> <?php esc_html_e( 'Keep version 2\'s values; take over only what version 2 never had', 'printess-editor' ); ?></label>
			</fieldset>
		<?php endif; ?>

		<?php if ( is_array( $printess_v2_reverse ) ) : ?>
			<?php $printess_v2_writes = array_merge( (array) $printess_v2_reverse['options'], (array) $printess_v2_reverse['products'] ); ?>
			<h2><?php esc_html_e( 'Settings version 1 will be given', 'printess-editor' ); ?></h2>
			<?php if ( array() === $printess_v2_writes ) : ?>
				<p><?php esc_html_e( 'Version 1 already has every setting version 2 holds. Nothing needs copying.', 'printess-editor' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Version 2 never changes version 1\'s settings while it runs. What you set up under version 2 is copied back like this; nothing is deleted, and what is overwritten is kept.', 'printess-editor' ); ?></p>
				<table class="widefat striped" style="max-width:60em">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Where', 'printess-editor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Setting', 'printess-editor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Version 1 now', 'printess-editor' ); ?></th>
							<th scope="col"><?php esc_html_e( 'From version 2', 'printess-editor' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( (array) $printess_v2_reverse['options'] as $printess_v2_write ) : ?>
							<tr>
								<td><?php esc_html_e( 'Shop', 'printess-editor' ); ?></td>
								<td><?php echo esc_html( (string) $printess_v2_write['label'] ); ?></td>
								<td><?php echo esc_html( $printess_v2_write['secret'] ? __( 'set (hidden)', 'printess-editor' ) : ( is_scalar( $printess_v2_write['from'] ) && '' !== (string) $printess_v2_write['from'] ? (string) $printess_v2_write['from'] : __( 'not set', 'printess-editor' ) ) ); ?></td>
								<td><?php echo esc_html( $printess_v2_write['secret'] ? __( 'set (hidden)', 'printess-editor' ) : (string) $printess_v2_write['to'] ); ?></td>
							</tr>
						<?php endforeach; ?>
						<?php foreach ( (array) $printess_v2_reverse['products'] as $printess_v2_write ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( (string) get_edit_post_link( (int) $printess_v2_write['id'] ) ); ?>"><?php echo esc_html( (string) $printess_v2_write['product'] ); ?></a></td>
								<td><?php echo esc_html( (string) $printess_v2_write['label'] ); ?></td>
								<td><?php echo esc_html( '' !== (string) $printess_v2_write['from'] ? (string) $printess_v2_write['from'] : __( 'not set', 'printess-editor' ) ); ?></td>
								<td><?php echo esc_html( (string) $printess_v2_write['to'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( 'Dropshipping values are product definitions at your dropshipper: version 1 sends real orders there.', 'printess-editor' ); ?></p>
				<fieldset style="margin:1em 0">
					<label><input type="radio" name="reverse" value="copy" checked> <?php esc_html_e( 'Copy these to version 1 (recommended)', 'printess-editor' ); ?></label><br>
					<label><input type="radio" name="reverse" value="leave"> <?php esc_html_e( 'Leave version 1\'s settings as they are', 'printess-editor' ); ?></label>
				</fieldset>
			<?php endif; ?>
			<?php if ( array() !== (array) $printess_v2_reverse['unavailable'] ) : ?>
				<p><?php esc_html_e( 'Not available in version 1, so these products lose them while version 1 runs (they are kept for version 2):', 'printess-editor' ); ?></p>
				<ul style="list-style:disc;margin-left:20px">
					<?php foreach ( (array) $printess_v2_reverse['unavailable'] as $printess_v2_label => $printess_v2_count ) : ?>
						<li>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: setting name, 2: number of products. */
									_n( '%1$s (%2$d product)', '%1$s (%2$d products)', (int) $printess_v2_count, 'printess-editor' ),
									(string) $printess_v2_label,
									(int) $printess_v2_count
								)
							);
							?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( Engine::V2 === $printess_v2_other && $printess_v2_block ) : ?>
			<p>
				<label><input type="checkbox" name="accept_blockers" value="1"> <?php esc_html_e( 'Switch anyway: I know the blockers above stop working under version 2.', 'printess-editor' ); ?></label>
			</p>
		<?php endif; ?>
		<p>
			<button type="submit" class="button button-primary"<?php disabled( $printess_v2_blocked ); ?>>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: Version 1 or Version 2. */
						__( 'Switch to %s', 'printess-editor' ),
						Engine_Page::label( $printess_v2_other )
					)
				);
				?>
			</button>
		</p>
		<p class="description">
			<?php esc_html_e( 'Nothing is deleted when you switch: products, orders and the settings of both versions stay as they are, and you can switch back at any time.', 'printess-editor' ); ?>
		</p>
	</form>
</div>
