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
 * Editor settings: appearance, language, thumbnails and logging.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Product\Preselected_Fields;
use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Fields;
use Printess\EditorV2\Support\Logger;
use Printess\EditorV2\Support\View;

defined( 'ABSPATH' ) || exit;

$printess_v2_settings = $printess_v2_view_vars['settings'];
?>
<div class="printess-cards">

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Appearance and language', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'Applies to every product unless a product overrides it.', 'printess-editor' ); ?>
		</p>

		<?php
		Fields::printess_select(
			array(
				'key'          => Defaults::DEFAULT_THEME,
				'label'        => __( 'Default editor theme', 'printess-editor' ),
				'value'        => $printess_v2_settings->get( Defaults::DEFAULT_THEME ),
				'source'       => 'editor-themes',
				'allow_clear'  => true,
				'allow_custom' => true,
				'empty_label'  => __( 'Use the account default', 'printess-editor' ),
				'placeholder'  => __( 'Use the account default', 'printess-editor' ),
				'help'         => __( 'The themes built in your Printess account. Every account has DEFAULT.', 'printess-editor' ),
			)
		);

		Fields::printess_select(
			array(
				'key'         => Defaults::EDITOR_LANGUAGE,
				'label'       => __( 'Editor language', 'printess-editor' ),
				'value'       => $printess_v2_settings->get( Defaults::EDITOR_LANGUAGE ),
				'source'      => 'editor-languages',
				'allow_clear' => true,
				'empty_value' => 'auto',
				'empty_label' => __( 'Match the shopper', 'printess-editor' ),
				'placeholder' => __( 'Match the shopper', 'printess-editor' ),
				'help'        => __( 'Languages you have translated in your Printess account are listed first. Leave this on "Match the shopper" to let the editor pick from the browser; choosing one forces it for every visitor.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Price and product', 'printess-editor' ); ?></h2>

		<?php
		Fields::checkbox(
			array(
				'key'   => Defaults::SHOW_PRICE,
				'label' => __( 'Show the price in the editor', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::SHOW_PRICE ),
				'help'  => __( 'Off: the editor shows no price, product name or legal notice. The cart charges the same either way.', 'printess-editor' ),
			)
		);

		Fields::checkbox(
			array(
				'key'   => Defaults::SHOW_PRODUCT_NAME,
				'label' => __( 'Show the product name in the editor', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::SHOW_PRODUCT_NAME ),
				'help'  => __( 'Above the price. Off: the editor shows the template’s title there.', 'printess-editor' ),
			)
		);

		Fields::text(
			array(
				'key'         => Defaults::LEGAL_NOTICE,
				'label'       => __( 'Legal notice under the price', 'printess-editor' ),
				'value'       => $printess_v2_settings->get( Defaults::LEGAL_NOTICE ),
				'placeholder' => __( 'WooCommerce’s price suffix', 'printess-editor' ),
				'help'        => __( 'For example “incl. VAT, plus shipping”. Leave empty to show the price suffix from WooCommerce’s tax settings, when it has one without an amount in it.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Images in preset form fields', 'printess-editor' ); ?></h2>

		<?php
		Fields::checkbox(
			array(
				'key'   => Defaults::IMPORT_IMAGE_URLS,
				'label' => __( 'Import image URLs from preset form fields into the editor', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::IMPORT_IMAGE_URLS ),
				'help'  => __( 'When a preset form field’s value is the address of an image (png, jpg, gif, webp, svg or heic), for example a customer’s profile photo from an Advanced Custom Fields image field, the image is put into the editor and the form field points to it. Only when a design starts from the template, never when a saved or ordered design is opened. An image on another site has to be reachable from the internet.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Leaving the editor', 'printess-editor' ); ?></h2>

		<?php
		Fields::checkbox(
			array(
				'key'   => Defaults::WARN_ON_LEAVE,
				'label' => __( 'Warn shoppers before they close or reload the page with unsaved changes', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::WARN_ON_LEAVE ),
				'help'  => __( 'The browser asks whether to leave the page. Browsers show their own wording for it, which cannot be changed. Adding to the cart or going back from the editor never asks.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Cart thumbnails', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'The size of the preview image the editor renders when a design is added to the cart. Leave both empty to let Printess decide. Values above 1000 pixels are capped.', 'printess-editor' ); ?>
		</p>

		<div class="printess-field-pair">
			<?php
			Fields::text(
				array(
					'key'   => Defaults::THUMBNAIL_WIDTH,
					'type'  => 'number',
					'label' => __( 'Maximum width (px)', 'printess-editor' ),
					'value' => $printess_v2_settings->get( Defaults::THUMBNAIL_WIDTH ) > 0 ? $printess_v2_settings->get( Defaults::THUMBNAIL_WIDTH ) : '',
				)
			);

			Fields::text(
				array(
					'key'   => Defaults::THUMBNAIL_HEIGHT,
					'type'  => 'number',
					'label' => __( 'Maximum height (px)', 'printess-editor' ),
					'value' => $printess_v2_settings->get( Defaults::THUMBNAIL_HEIGHT ) > 0 ? $printess_v2_settings->get( Defaults::THUMBNAIL_HEIGHT ) : '',
				)
			);
			?>
		</div>
	</section>

	<section class="printess-card printess-card--wide">
		<h2 class="printess-card__title"><?php esc_html_e( 'Diagnostics', 'printess-editor' ); ?></h2>

		<?php
		Fields::checkbox(
			array(
				'key'   => Defaults::DEBUG,
				'label' => __( 'Log Printess activity', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::DEBUG ),
				'help'  => __( 'The first thing to switch on when a design, a form field or a variant does not behave. Leave it off on a busy shop: it writes a line per Printess request.', 'printess-editor' ),
			)
		);
		?>

		<p class="printess-field__help">
			<?php esc_html_e( 'Switched on, it adds to the WooCommerce log: every request to Printess (the endpoint and whether the service or the shop token was used — never the token itself, and never the request body), every design staged from the editor, every personalized line added to a cart, and every production job started or result applied. It also prints lines beginning with [Printess] into your browser’s developer tools, on the Console tab — press F12 in the shop to open them, or Option-Command-I on a Mac — including which add-to-cart method the page used.', 'printess-editor' ); ?>
		</p>

		<p class="printess-field__help">
			<?php esc_html_e( 'Errors are written to the WooCommerce log whether this is on or off, so a shop that has never switched it on still has a record of what failed. It also never weakens security: certificate verification stays on either way.', 'printess-editor' ); ?>
		</p>

		<p class="printess-field__help">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-status&tab=logs' ) ); ?>">
				<?php
				printf(
					/* translators: %s: the log source name to look for in the WooCommerce log viewer. */
					esc_html__( 'Open the WooCommerce logs and choose the %s source', 'printess-editor' ),
					esc_html( Logger::SOURCE )
				);
				?>
			</a>
		</p>
	</section>

	<?php
	$printess_v2_rows = array_values( (array) $printess_v2_settings->get( Defaults::GLOBAL_FORM_FIELDS ) );
	$printess_v2_base = Fields::INPUT_NAME . '[' . Defaults::GLOBAL_FORM_FIELDS . ']';
	?>
	<section class="printess-card printess-card--wide" data-printess-form-fields data-variables="<?php echo esc_attr( (string) wp_json_encode( Preselected_Fields::shop_variable_choices() ) ); ?>">
		<h2 class="printess-card__title"><?php esc_html_e( 'Form fields for every product', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'Preset form fields in every personalizable product: with a fixed value, or from the shopper’s account (including Advanced Custom Fields user fields). They are sent to the editor whether or not a template has the field; a template without it ignores it. A product that presets the same form field on its own Printess tab wins, and a product option of that name always decides the field.', 'printess-editor' ); ?>
		</p>

		<div class="printess-ff-rows" data-printess-ff-rows>
			<?php
			foreach ( $printess_v2_rows as $printess_v2_index => $printess_v2_row ) {
				View::render(
					'includes/product/views/form-field-row.php',
					array(
						'index' => (string) $printess_v2_index,
						'row'   => (array) $printess_v2_row,
						'base'  => $printess_v2_base,
					)
				);
			}
			?>
		</div>

		<template data-printess-ff-template>
			<?php
			View::render(
				'includes/product/views/form-field-row.php',
				array(
					'index' => '__INDEX__',
					'row'   => array(),
					'base'  => $printess_v2_base,
				)
			);
			?>
		</template>

		<p>
			<button type="button" class="button" data-printess-ff-add><?php esc_html_e( 'Add form field', 'printess-editor' ); ?></button>
		</p>
		<p class="printess-field__help">
			<?php esc_html_e( 'Values from the shopper’s account are filled in for logged-in shoppers only; for guests the fallback is used, and a row without one is left out. Version 1 called the account values “Push user fields”; the switch takes over the fields listed there, but not “all”.', 'printess-editor' ); ?>
		</p>
	</section>

</div>
