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
 * The Printess panel on the product screen.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Tab;
use Printess\EditorV2\Settings\Fields;
use Printess\EditorV2\Storefront\Cart_Redirect;
use Printess\EditorV2\Support\View;

defined( 'ABSPATH' ) || exit;

$printess_v2_template   = (string) $printess_v2_view_vars['template'];
$printess_v2_configured = (bool) $printess_v2_view_vars['configured'];
?>
<div id="printess_v2_product_data" class="panel woocommerce_options_panel printess-product-panel">

	<?php
	View::render(
		'includes/settings/views/connection-notice.php',
		array(
			'missing' => (array) $printess_v2_view_vars['missing'],
			'inline'  => true,
		)
	);
	?>

	<div class="printess-cards">
		<section class="printess-card printess-card--wide">
			<h2 class="printess-card__title"><?php esc_html_e( 'Template', 'printess-editor' ); ?></h2>
			<p class="printess-card__intro">
				<?php esc_html_e( 'Choosing a template is what makes this product personalizable. Leave it empty and the product behaves like any other.', 'printess-editor' ); ?>
			</p>

			<?php
			Fields::printess_select(
				array(
					'key'          => Meta_Keys::TEMPLATE_NAME,
					'name'         => Meta_Keys::TEMPLATE_NAME,
					'label'        => __( 'Printess template', 'printess-editor' ),
					'value'        => $printess_v2_template,
					'source'       => 'templates',
					'layout'       => 'grid',
					'allow_clear'  => true,
					'allow_custom' => true,
					'empty_label'  => __( 'Not personalizable', 'printess-editor' ),
					'placeholder'  => __( 'Not personalizable', 'printess-editor' ),
					'help'         => __( 'The published templates in your Printess account. A name that is not in the list yet can be typed into the search box and chosen from there.', 'printess-editor' ),
				)
			);
			?>

			<p class="printess-field__help">
				<?php esc_html_e( 'Variations can override this on the Variations tab. A variation left empty uses the value set here.', 'printess-editor' ); ?>
			</p>

			<?php
			Fields::printess_select(
				array(
					'key'          => Meta_Keys::EDITOR_THEME,
					'name'         => Meta_Keys::EDITOR_THEME,
					'label'        => __( 'Editor theme', 'printess-editor' ),
					'value'        => (string) $printess_v2_view_vars['editor_theme'],
					'source'       => 'editor-themes',
					'allow_clear'  => true,
					'allow_custom' => true,
					'empty_label'  => __( 'Use the shop default', 'printess-editor' ),
					'placeholder'  => __( 'Use the shop default', 'printess-editor' ),
					'help'         => __( 'The theme the editor opens in for this product: on the product page, when a design of it is edited in the cart, reordered or opened from the saved designs, and when you edit an ordered design. Left empty, the default editor theme from the Editor tab applies.', 'printess-editor' ),
				)
			);
			?>
		</section>

		<?php View::render( 'includes/product/views/slim-ui-card.php', (array) $printess_v2_view_vars['slim'] ); ?>

		<section class="printess-card printess-card--wide" data-printess-form-fields data-variables="<?php echo esc_attr( (string) wp_json_encode( $printess_v2_view_vars['variables'] ) ); ?>" data-group-names="<?php echo esc_attr( (string) wp_json_encode( array_values( (array) $printess_v2_view_vars['group_names'] ) ) ); ?>" data-options="<?php echo esc_attr( (string) wp_json_encode( array_values( (array) $printess_v2_view_vars['options'] ) ) ); ?>" data-product="<?php echo esc_attr( (string) (int) $printess_v2_view_vars['product_id'] ); ?>">
			<h2 class="printess-card__title"><?php esc_html_e( 'Form fields', 'printess-editor' ); ?></h2>
			<p class="printess-card__intro">
				<?php esc_html_e( 'The options a shopper picks on the product page are passed to the template’s form fields of the same name, and changing such a field in the editor switches the product to that option.', 'printess-editor' ); ?>
			</p>

			<div class="printess-ff-sync" data-printess-ff-sync hidden>
				<div class="printess-ff-sync__head">
					<h3 class="printess-ff-sync__title"><?php esc_html_e( 'Template check', 'printess-editor' ); ?></h3>
					<button type="button" class="button button-small" data-printess-ff-recheck><?php esc_html_e( 'Check again', 'printess-editor' ); ?></button>
					<span class="printess-ff-sync__stamp" data-printess-ff-stamp aria-live="polite"></span>
				</div>
				<div data-printess-ff-sync-list></div>
				<p class="printess-field__help">
					<?php esc_html_e( 'Fixed something in the Printess template, or saved the product’s attributes? Check again to re-read both.', 'printess-editor' ); ?>
				</p>
			</div>

			<div class="notice notice-error inline printess-sync-unsaved" data-printess-sync-unsaved role="alert" hidden>
				<p><?php esc_html_e( 'Save the product first, then build the options.', 'printess-editor' ); ?></p>
			</div>
			<p class="printess-ff-sync-actions" data-printess-sync-actions hidden>
				<button type="button" class="button" data-printess-sync-open><?php esc_html_e( 'Build product options from the template…', 'printess-editor' ); ?></button>
				<span class="printess-field__help"><?php esc_html_e( 'Adds the template’s list fields as options and creates the variations, with a preview first.', 'printess-editor' ); ?></span>
			</p>

			<?php View::render( 'includes/product/views/variant-sync-dialog.php' ); ?>

			<div class="printess-ff-subhead">
				<h3 class="printess-ff-subtitle"><?php esc_html_e( 'Preselected form field values', 'printess-editor' ); ?></h3>
				<button type="button" class="button button-small" data-printess-ff-refresh><?php esc_html_e( 'Refresh', 'printess-editor' ); ?></button>
				<span class="printess-ff-sync__stamp" data-printess-ff-refresh-stamp aria-live="polite"></span>
			</div>
			<p class="printess-card__intro">
				<?php esc_html_e( 'Preset any other form field of the template — with a fixed value, or from the shopper’s account or a product attribute.', 'printess-editor' ); ?>
			</p>

			<input type="hidden" name="<?php echo esc_attr( Product_Tab::FORM_FIELDS_MARKER ); ?>" value="1" />

			<?php
			$printess_v2_stored  = array_values( (array) $printess_v2_view_vars['form_fields'] );
			$printess_v2_refused = array_values( (array) $printess_v2_view_vars['refused'] );

			if ( array() !== $printess_v2_refused ) :
				?>
				<div class="notice notice-error inline printess-ff-refused" role="alert">
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: comma-separated form field names. */
								_n(
									'Not saved: %s. The product has an option with the same name, and that option always decides the field. Rename the row below or remove it, then update the product.',
									'Not saved: %s. The product has options with the same names, and an option always decides its field. Rename the rows below or remove them, then update the product.',
									count( $printess_v2_refused ),
									'printess-editor'
								),
								implode( ', ', array_unique( array_column( $printess_v2_refused, 'name' ) ) )
							)
						);
						?>
					</p>
				</div>
				<?php
			endif;
			?>

			<div class="printess-ff-rows" data-printess-ff-rows>
				<?php
				foreach ( $printess_v2_stored as $printess_v2_index => $printess_v2_row ) {
					View::render(
						'includes/product/views/form-field-row.php',
						array(
							'index' => (string) $printess_v2_index,
							'row'   => (array) $printess_v2_row,
						)
					);
				}

				// Back in the form, so fixing them is a rename rather than retyping them.
				foreach ( $printess_v2_refused as $printess_v2_offset => $printess_v2_row ) {
					View::render(
						'includes/product/views/form-field-row.php',
						array(
							'index'   => (string) ( count( $printess_v2_stored ) + $printess_v2_offset ),
							'row'     => (array) $printess_v2_row,
							'refused' => true,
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
					)
				);
				?>
			</template>

			<p>
				<button type="button" class="button" data-printess-ff-add><?php esc_html_e( 'Add preselected form field value', 'printess-editor' ); ?></button>
			</p>
			<p class="printess-field__help">
				<?php esc_html_e( 'A form field missing from the list? It may have been added to the template in Printess after this page was loaded. Click Refresh next to the heading to read the template’s form fields again.', 'printess-editor' ); ?>
			</p>

			<p class="printess-field__help">
				<?php esc_html_e( 'For a variable, the value is the fallback, used when the variable is empty — for a guest, a missing profile field, or a product without that attribute. A form field named like one of the product’s options cannot be preset: the option always decides it.', 'printess-editor' ); ?>
			</p>
		</section>

		<section class="printess-card printess-card--wide" data-printess-slim-hide>
			<h2 class="printess-card__title"><?php esc_html_e( 'Merge templates and layout snippets', 'printess-editor' ); ?></h2>
			<p class="printess-card__intro">
				<?php esc_html_e( 'Merged into the template each time a shopper starts a new design, for example a shared back side or a layout snippet on a particular spread. A design reopened from the cart is never merged again.', 'printess-editor' ); ?>
			</p>

			<?php
			View::render(
				'includes/product/views/merge-templates-editor.php',
				array(
					'base'   => Meta_Keys::MERGE_TEMPLATES,
					'dom'    => 'printess-v2-mt',
					'rows'   => (array) $printess_v2_view_vars['merge_templates'],
					'marker' => Product_Tab::MERGE_MARKER,
				)
			);
			?>

			<p class="printess-field__help">
				<?php esc_html_e( 'Document is a document of the merged template, not of this product’s; leave it empty for its primary document. Spread counts from 0. A layout snippet on spread 0, or with no spread, sits underneath the card’s own content, so place it on the spread where it should show.', 'printess-editor' ); ?>
			</p>
			<p class="printess-field__help">
				<?php esc_html_e( 'Variations can have their own list on the Variations tab. A variation left empty uses this one.', 'printess-editor' ); ?>
			</p>
		</section>

		<section class="printess-card printess-card--wide">
			<h2 class="printess-card__title"><?php esc_html_e( 'Production', 'printess-editor' ); ?></h2>
			<p class="printess-card__intro">
				<?php esc_html_e( 'How this product is printed once an order for it has been paid.', 'printess-editor' ); ?>
			</p>

			<div class="printess-box printess-box--narrow">
			<?php
			Fields::printess_select(
				array(
					'key'         => Meta_Keys::PRINT_SETTING,
					'name'        => Meta_Keys::PRINT_SETTING,
					'label'       => __( 'Print setting', 'printess-editor' ),
					'value'       => (string) $printess_v2_view_vars['print_setting'],
					'source'      => 'print-settings',
					'allow_clear' => true,
					'empty_label' => __( 'Use the shop default', 'printess-editor' ),
					'placeholder' => __( 'Use the shop default', 'printess-editor' ),
					'help'        => __( 'The print settings in your Printess account. Left empty, this product is produced with the shop default from the Production tab.', 'printess-editor' ),
				)
			);
			?>
			</div>

			<div class="printess-box printess-box--narrow">
			<?php
			$printess_v2_dropship = (array) $printess_v2_view_vars['dropshipping'];

			View::render(
				'includes/settings/views/dropshipping-field.php',
				array(
					'key'              => Meta_Keys::DROPSHIPPING,
					'name'             => Meta_Keys::DROPSHIPPING,
					'value'            => (array) $printess_v2_dropship['value'],
					'product'          => true,
					'definition_label' => (string) $printess_v2_dropship['label'],
					'default_summary'  => (string) $printess_v2_dropship['default_summary'],
				)
			);
			?>
			</div>
		</section>

		<section class="printess-card printess-card--wide">
			<h2 class="printess-card__title"><?php esc_html_e( 'After adding to the cart', 'printess-editor' ); ?></h2>
			<div class="printess-box printess-box--narrow">
			<?php
			$printess_v2_redirect = (string) $printess_v2_view_vars['redirect_page'];
			$printess_v2_pages    = array( '' => __( 'WooCommerce default', 'printess-editor' ) );

			foreach ( Cart_Redirect::pages() as $printess_v2_slug => $printess_v2_page ) {
				$printess_v2_pages[ $printess_v2_slug ] = '' !== $printess_v2_page['title'] ? $printess_v2_page['title'] : $printess_v2_slug;
			}

			// A page that has gone since keeps its slug, so saving the product does not drop it.
			if ( '' !== $printess_v2_redirect && ! isset( $printess_v2_pages[ $printess_v2_redirect ] ) ) {
				/* translators: %s: page slug. */
				$printess_v2_pages[ $printess_v2_redirect ] = sprintf( __( '%s (no published page)', 'printess-editor' ), $printess_v2_redirect );
			}

			Fields::select(
				array(
					'key'     => Meta_Keys::CART_REDIRECT_PAGE,
					'name'    => Meta_Keys::CART_REDIRECT_PAGE,
					'label'   => __( 'Page after add to cart', 'printess-editor' ),
					'value'   => $printess_v2_redirect,
					'choices' => $printess_v2_pages,
					'help'    => __( 'Where shoppers go once they have added this product to the cart. With WooCommerce default, the shop behaves as for any other product. Editing a cart line and adding a saved design always go to the cart. Version 1 called this “Redirect page”.', 'printess-editor' ),
				)
			);
			?>
			</div>
		</section>

		<?php
		View::render( 'includes/product/views/book-card.php', (array) $printess_v2_view_vars['book'] );

		View::render(
			'includes/product/views/pricing-card.php',
			array(
				'config'            => (array) $printess_v2_view_vars['price_config'],
				'show_pages'        => (bool) $printess_v2_view_vars['show_pages'],
				'languages'         => (array) $printess_v2_view_vars['languages'],
				'record_quantity'   => (bool) $printess_v2_view_vars['record_quantity'],
				'circulation_field' => (string) $printess_v2_view_vars['circulation_field'],
			)
		);
		?>
	</div>
</div>
