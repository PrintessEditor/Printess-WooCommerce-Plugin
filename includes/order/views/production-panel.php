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
 * The Printess design and production state under one order line.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Order\Production_Service;
use Printess\EditorV2\Support\View;

$printess_v2_item_id   = (int) $printess_v2_view_vars['item_id'];
$printess_v2_token     = (string) $printess_v2_view_vars['save_token'];
$printess_v2_original  = (string) ( $printess_v2_view_vars['original'] ?? '' );
$printess_v2_v1        = (array) ( $printess_v2_view_vars['v1'] ?? array() );
$printess_v2_edit_url  = (string) ( $printess_v2_view_vars['edit_url'] ?? '' );
$printess_v2_thumbnail = (string) $printess_v2_view_vars['thumbnail'];
$printess_v2_state     = (array) $printess_v2_view_vars['state'];
$printess_v2_status    = (string) $printess_v2_state['status'];
$printess_v2_error     = (string) $printess_v2_state['error'];
$printess_v2_result    = (array) $printess_v2_state['result'];
$printess_v2_dropship  = (array) ( $printess_v2_state['dropship'] ?? array() );
$printess_v2_waiting   = (array) ( $printess_v2_view_vars['waiting'] ?? array() );
$printess_v2_shipped   = ! empty( $printess_v2_view_vars['dropshipped'] );
$printess_v2_sent      = ! empty( $printess_v2_view_vars['sent'] );
$printess_v2_awaiting  = Production_Service::STATUS_AWAITING_APPROVAL === $printess_v2_status;
$printess_v2_n_waiting = (int) ( $printess_v2_waiting['lines'] ?? 0 );
$printess_v2_n_drop    = (int) ( $printess_v2_waiting['dropship'] ?? 0 );

$printess_v2_labels = array(
	Production_Service::STATUS_NONE              => __( 'Not produced yet', 'printess-editor' ),
	Production_Service::STATUS_AWAITING_APPROVAL => __( 'Waiting for your approval', 'printess-editor' ),
	Production_Service::STATUS_IN_PRODUCTION     => __( 'In production', 'printess-editor' ),
	Production_Service::STATUS_COMPLETED         => __( 'Produced', 'printess-editor' ),
	Production_Service::STATUS_ERROR             => __( 'Production failed', 'printess-editor' ),
);

$printess_v2_tones = array(
	Production_Service::STATUS_COMPLETED         => 'ok',
	Production_Service::STATUS_ERROR             => 'error',
	Production_Service::STATUS_AWAITING_APPROVAL => 'warn',
);
?>
<div class="printess-order-line" data-printess-line="<?php echo esc_attr( (string) $printess_v2_item_id ); ?>" data-printess-line-status="<?php echo esc_attr( $printess_v2_status ); ?>"<?php echo $printess_v2_shipped ? ' data-printess-dropship-line="1"' : ''; ?><?php echo $printess_v2_sent ? ' data-printess-dropship-sent="1"' : ''; ?>>

	<?php if ( '' !== $printess_v2_thumbnail ) : ?>
		<a href="<?php echo esc_url( $printess_v2_thumbnail ); ?>" target="_blank" rel="noreferrer noopener"
			class="printess-order-line__thumb">
			<img src="<?php echo esc_url( $printess_v2_thumbnail ); ?>" alt="<?php esc_attr_e( 'The design on this line', 'printess-editor' ); ?>" />
		</a>
	<?php endif; ?>

	<div class="printess-order-line__body">
		<p class="printess-order-line__status">
			<span class="printess-status printess-status--<?php echo esc_attr( $printess_v2_tones[ $printess_v2_status ] ?? '' ); ?>"
				data-printess-status="1">
				<?php echo esc_html( $printess_v2_labels[ $printess_v2_status ] ?? $printess_v2_status ); ?>
			</span>
		</p>

		<p class="printess-order-line__error" data-printess-error="1"<?php echo '' === $printess_v2_error ? ' hidden' : ''; ?>>
			<?php echo esc_html( $printess_v2_error ); ?>
		</p>

		<?php if ( array() !== $printess_v2_dropship ) : ?>
			<p class="printess-order-line__dropship">
				<span><?php esc_html_e( 'Dropshipping', 'printess-editor' ); ?></span>
				<?php
				$printess_v2_definition = (int) $printess_v2_dropship['productDefinitionId'];

				echo esc_html(
					-1 === $printess_v2_definition
						? __( 'as set in the template', 'printess-editor' )
						/* translators: %d: dropship product definition id. */
						: sprintf( __( 'product definition %d', 'printess-editor' ), $printess_v2_definition )
				);

				if ( ! empty( $printess_v2_dropship['linkedOrderLineItems'] ) ) {
					echo ' · ' . esc_html(
						sprintf(
							/* translators: %d: number of order lines in the shipment, this one included. */
							_n( 'one shipment of %d line', 'one shipment of %d lines', (int) $printess_v2_dropship['linkedOrderLineItems'], 'printess-editor' ),
							(int) $printess_v2_dropship['linkedOrderLineItems']
						)
					);
				}
				?>
			</p>
		<?php endif; ?>

		<?php
		/*
		 * The save token identifies the design itself. It is shown because it is the one thing
		 * that lets support reproduce what a customer ordered; "Edit design" below opens it.
		 * After a merchant edit (step 12) the customer's own design is shown as well.
		 */
		?>
		<p class="printess-order-line__token">
			<span><?php esc_html_e( 'Design', 'printess-editor' ); ?></span>
			<code><?php echo esc_html( $printess_v2_token ); ?></code>
		</p>

		<?php if ( '' !== $printess_v2_original && $printess_v2_original !== $printess_v2_token ) : ?>
			<p class="printess-order-line__token">
				<span><?php esc_html_e( 'Customer’s original design', 'printess-editor' ); ?></span>
				<code><?php echo esc_html( $printess_v2_original ); ?></code>
			</p>
		<?php endif; ?>

		<?php if ( '' !== (string) ( $printess_v2_v1['design_id'] ?? '' ) ) : ?>
			<p class="printess-order-line__token">
				<span><?php esc_html_e( 'Saved design (version 1)', 'printess-editor' ); ?></span>
				<code><?php echo esc_html( (string) $printess_v2_v1['design_id'] ); ?></code>
			</p>
		<?php endif; ?>

		<?php if ( array() !== (array) ( $printess_v2_v1['form_fields'] ?? array() ) ) : ?>
			<details class="printess-order-line__fields">
				<summary><?php esc_html_e( 'Form fields', 'printess-editor' ); ?></summary>
				<table class="display_meta">
					<tbody>
						<?php foreach ( (array) $printess_v2_v1['form_fields'] as $printess_v2_field => $printess_v2_value ) : ?>
							<tr><th><?php echo esc_html( (string) $printess_v2_field ); ?></th><td><?php echo esc_html( (string) $printess_v2_value ); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</details>
		<?php endif; ?>

		<div class="printess-order-line__results" data-printess-results="1">
			<?php View::render( 'includes/order/views/production-results.php', array( 'result' => $printess_v2_result ) ); ?>
		</div>

		<?php
		/*
		 * Step 10: approved on its own, a dropship line is a production run of its own, and so a
		 * dropship order of its own. Said where the choice is made, and only while it matters:
		 * this line waits, and so does at least one other dropship line.
		 */
		?>
		<p class="printess-order-line__note" data-printess-dropship-note="1"<?php echo $printess_v2_awaiting && $printess_v2_shipped && $printess_v2_n_drop >= 2 ? '' : ' hidden'; ?>>
			<?php esc_html_e( 'Approved on its own, this line is sent as a separate dropship order and shipped on its own. “Approve all lines” sends the waiting dropship lines of this order as one shipment.', 'printess-editor' ); ?>
		</p>

		<p class="printess-order-line__actions">
			<?php if ( '' !== $printess_v2_edit_url ) : ?>
				<a class="button" href="<?php echo esc_url( $printess_v2_edit_url ); ?>" data-printess-edit="1">
					<?php esc_html_e( 'Edit design', 'printess-editor' ); ?>
				</a>
			<?php endif; ?>

			<?php if ( $printess_v2_awaiting ) : ?>
				<button type="button" class="button button-primary" data-printess-action="approve">
					<?php esc_html_e( 'Approve and send to production', 'printess-editor' ); ?>
				</button>
			<?php endif; ?>

			<button type="button" class="button" data-printess-action="approve-all"<?php echo $printess_v2_awaiting && $printess_v2_n_waiting >= 2 ? '' : ' hidden'; ?>>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: number of order lines waiting for approval. */
						__( 'Approve all %d lines', 'printess-editor' ),
						$printess_v2_n_waiting
					)
				);
				?>
			</button>

			<?php if ( Production_Service::STATUS_IN_PRODUCTION === $printess_v2_status ) : ?>
				<button type="button" class="button" data-printess-action="check">
					<?php esc_html_e( 'Check status', 'printess-editor' ); ?>
				</button>
			<?php endif; ?>

			<?php
			/*
			 * Offered in every state, including success. Print files expire, items get damaged
			 * and reprinted, and a failure needs a retry once its cause is fixed — so this is a
			 * routine action rather than an escape hatch.
			 */
			?>
			<button type="button" class="button" data-printess-action="restart" data-printess-confirm="1">
				<?php esc_html_e( 'Restart production', 'printess-editor' ); ?>
			</button>

			<span class="printess-order-line__busy" data-printess-busy="1" hidden></span>
		</p>
	</div>
</div>
