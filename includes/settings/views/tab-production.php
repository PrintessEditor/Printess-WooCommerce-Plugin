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
 * Production settings: print settings, approval, reproduction and dropshipping defaults.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Order\Dropshipping;
use Printess\EditorV2\Order\Reproduction;
use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Fields;
use Printess\EditorV2\Support\View;

defined( 'ABSPATH' ) || exit;

$printess_v2_settings = $printess_v2_view_vars['settings'];
?>
<div class="printess-cards">

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Print settings', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'The output settings production uses, as configured in your Printess account. A product can override this.', 'printess-editor' ); ?>
		</p>

		<?php
		Fields::printess_select(
			array(
				'key'         => Defaults::DEFAULT_PRINT_SETTING,
				'label'       => __( 'Default print setting', 'printess-editor' ),
				'value'       => $printess_v2_settings->get( Defaults::DEFAULT_PRINT_SETTING ),
				'source'      => 'print-settings',
				'allow_clear' => true,
				'empty_label' => __( 'No print setting', 'printess-editor' ),
				'placeholder' => __( 'No print setting', 'printess-editor' ),
				'help'        => __( 'With no print setting, production runs with the template defaults. An empty value is never sent, because an unknown print setting gets the job rejected.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Approval', 'printess-editor' ); ?></h2>

		<?php
		Fields::checkbox(
			array(
				'key'   => Defaults::APPROVE_BEFORE_PRODUCTION,
				'label' => __( 'Review designs before sending them to production', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::APPROVE_BEFORE_PRODUCTION ),
				'help'  => __( 'Paid order lines wait for you to approve them in the order screen instead of going straight into production. Production is billed, so this is worth switching on while you are still testing.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Reproduction', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'When a dropshipped line is produced again, it can be sent as a free copy of the order, so the dropshipper receives a new order number. The copy appears in the customer’s account with this notice.', 'printess-editor' ); ?>
		</p>

		<?php
		Fields::textarea(
			array(
				'key'         => Defaults::REPRODUCTION_NOTICE,
				'label'       => __( 'Default notice on a copied order', 'printess-editor' ),
				'value'       => $printess_v2_settings->get( Defaults::REPRODUCTION_NOTICE ),
				'placeholder' => Reproduction::builtin_notice(),
				'help'        => __( '{order} stands for the original order number. Leave empty for the text shown in the box. You can change the wording for each copy before it is made.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Dropshipping', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'The shop default for dropshipping. A product can use it, choose its own, or opt out.', 'printess-editor' ); ?>
		</p>

		<?php
		View::render(
			'includes/settings/views/dropshipping-field.php',
			array(
				'key'              => Defaults::DEFAULT_DROPSHIPPING,
				'name'             => Fields::INPUT_NAME . '[' . Defaults::DEFAULT_DROPSHIPPING . ']',
				'value'            => Dropshipping::sanitize( $printess_v2_settings->get( Defaults::DEFAULT_DROPSHIPPING ), false ),
				'product'          => false,
				'definition_label' => (string) ( $printess_v2_view_vars['dropship'] ?? '' ),
			)
		);
		?>
	</section>

</div>
