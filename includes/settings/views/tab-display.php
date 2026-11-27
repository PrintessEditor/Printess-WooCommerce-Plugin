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
 * Storefront settings: saved designs, emails, translations and the add-to-cart transport.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Fields;

defined( 'ABSPATH' ) || exit;

$printess_v2_settings = $printess_v2_view_vars['settings'];
?>
<div class="printess-cards">

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Saved designs', 'printess-editor' ); ?></h2>

		<?php
		Fields::checkbox(
			array(
				'key'   => Defaults::ENABLE_DESIGN_SAVE,
				'label' => __( 'Allow customers to save designs to their account', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::ENABLE_DESIGN_SAVE ),
				'help'  => __( 'Adds Save and Load to the editor, and a “Saved designs” page to the customer account where designs can be continued, renamed and deleted. Visitors who are not logged in are asked to log in or register when they save. Saved designs are kept by Printess for a limited time; the page shows until when.', 'printess-editor' ),
			)
		);

		Fields::text(
			array(
				'key'          => Defaults::SAVE_REMINDER_MINUTES,
				'type'         => 'number',
				'label'        => __( 'Remind shoppers to save after (minutes)', 'printess-editor' ),
				'value'        => $printess_v2_settings->get( Defaults::SAVE_REMINDER_MINUTES ) > 0 ? $printess_v2_settings->get( Defaults::SAVE_REMINDER_MINUTES ) : '',
				'placeholder'  => __( 'No reminder', 'printess-editor' ),
				'help'         => __( 'While the editor is open, a short message asks the shopper to press Save once this many minutes have passed without a save, and again after as many more. Only when the design has unsaved changes. Leave empty for no reminder.', 'printess-editor' ),
				'visible_when' => array(
					'key'    => Defaults::ENABLE_DESIGN_SAVE,
					'values' => array( '1' ),
				),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Adding to the cart', 'printess-editor' ); ?></h2>

		<?php
		Fields::checkbox(
			array(
				'key'   => Defaults::ADD_TO_CART_AFTER_DESIGN,
				'label' => __( 'Add the design to the cart when the shopper finishes it', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::ADD_TO_CART_AFTER_DESIGN ),
				'help'  => __( 'Off: the editor closes, the button changes to “Edit design” and your shop’s own add-to-cart button appears, so the shopper adds the design themselves. Choosing another variation afterwards drops the design. Needs your theme’s add-to-cart form; without one the design is added straight away.', 'printess-editor' ),
			)
		);

		Fields::checkbox(
			array(
				'key'   => Defaults::LOOP_BUTTON,
				'label' => __( 'Show a button on shop and category pages', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::LOOP_BUTTON ),
				'help'  => __( 'Personalizable products get a “Personalize” button that leads to the product page, in place of “Add to cart”. Off: no button at all for them on those pages.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Design button', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'The button wears your theme’s button style by itself. These are for a theme that needs more.', 'printess-editor' ); ?>
		</p>

		<?php
		Fields::text(
			array(
				'key'         => Defaults::BUTTON_CLASSES,
				'label'       => __( 'Extra CSS classes', 'printess-editor' ),
				'value'       => $printess_v2_settings->get( Defaults::BUTTON_CLASSES ),
				'placeholder' => 'my-button my-button--large',
				'help'        => __( 'Separated by spaces. Also on the button on shop and category pages.', 'printess-editor' ),
			)
		);

		Fields::text(
			array(
				'key'         => Defaults::BUTTON_ID,
				'label'       => __( 'Button id', 'printess-editor' ),
				'value'       => $printess_v2_settings->get( Defaults::BUTTON_ID ),
				'placeholder' => __( 'No id', 'printess-editor' ),
				'help'        => __( 'For your own CSS or analytics. With several personalizable products on one page, only the first button gets it.', 'printess-editor' ),
			)
		);

		Fields::checkbox(
			array(
				'key'   => Defaults::BUTTON_PLAIN,
				'label' => __( 'Leave out WooCommerce’s button classes', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::BUTTON_PLAIN ),
				'help'  => __( 'Only your extra classes style the button. For a theme whose button style does not suit it.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'While the editor is open', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'The editor covers the page by itself. If something of your theme still shows on top of it, such as a sticky header or a chat button, list it here and it is hidden until the editor closes.', 'printess-editor' ); ?>
		</p>

		<?php
		Fields::text(
			array(
				'key'         => Defaults::HIDE_IDS,
				'label'       => __( 'Hide elements with these ids', 'printess-editor' ),
				'value'       => $printess_v2_settings->get( Defaults::HIDE_IDS ),
				'placeholder' => 'masthead, chat-widget',
				'help'        => __( 'Separated by commas, without #.', 'printess-editor' ),
			)
		);

		Fields::text(
			array(
				'key'         => Defaults::HIDE_CLASSES,
				'label'       => __( 'Hide elements with these classes', 'printess-editor' ),
				'value'       => $printess_v2_settings->get( Defaults::HIDE_CLASSES ),
				'placeholder' => 'site-header, sticky-bar',
				'help'        => __( 'Separated by commas, without a dot.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Order emails', 'printess-editor' ); ?></h2>

		<?php
		Fields::checkbox(
			array(
				'key'   => Defaults::EMAIL_THUMBNAIL,
				'label' => __( 'Show the design instead of the product photo in order emails', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::EMAIL_THUMBNAIL ),
				'help'  => __( 'The image is swapped while the email is rendered, so no email template is modified. A theme with a heavily customised email template may not show it, in which case the product photo appears as before.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Cart', 'printess-editor' ); ?></h2>

		<?php
		Fields::checkbox(
			array(
				'key'   => Defaults::NEWEST_CART_ITEMS_FIRST,
				'label' => __( 'Show the newest items first in the cart', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::NEWEST_CART_ITEMS_FIRST ),
				'help'  => __( 'The item added last is listed at the top: in the cart, the mini cart, the checkout and the order. This applies to every product, personalized or not. Raising the quantity of an item already in the cart, or editing its design, leaves it where it is. Off: the order the items were added in, as WooCommerce lists them.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Tracking events', 'printess-editor' ); ?></h2>

		<?php
		Fields::checkbox(
			array(
				'key'   => Defaults::WRITE_TRACKING_EVENTS,
				'label' => __( 'Report what shoppers do in the editor to your analytics', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::WRITE_TRACKING_EVENTS ),
				'help'  => __( 'Five events: editor_opened_new_design, editor_opened_save_token, design_saved, add_to_cart_clicked and editor_closed_without_add_to_cart. Each carries the product (id, name, chosen options), the design, the price, the quantity and the currency. When the page has a Google Tag Manager dataLayer they are pushed to it as { event, ecommerce: { items } }; otherwise they are sent as browser events named printess:<event>. Nothing is sent to Printess or anywhere else. Version 1 called this “Write tracking events to DOM”.', 'printess-editor' ),
			)
		);
		?>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Wording on the storefront', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'Every text this plugin puts on your storefront, such as the personalize and edit buttons, uses the standard WordPress translation system. Translate them with any translation plugin, or by dropping a language file next to the plugin. There is nothing to configure here.', 'printess-editor' ); ?>
		</p>
		<p class="printess-field__help">
			<?php esc_html_e( 'Text domain:', 'printess-editor' ); ?> <code>printess-editor</code>
		</p>
		<p class="printess-field__help">
			<?php esc_html_e( 'Printess product settings themselves are stored once and apply in every language. The editor has its own language setting on the Editor tab.', 'printess-editor' ); ?>
		</p>
	</section>

	<section class="printess-card printess-card--wide">
		<h2 class="printess-card__title"><?php esc_html_e( 'Theme compatibility', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'How a personalized design gets from the editor into the cart. Leave this on automatic unless a theme gives you trouble: the automatic choice is re-made per page and reported in the diagnostics below.', 'printess-editor' ); ?>
		</p>

		<?php
		Fields::select(
			array(
				'key'     => Defaults::ADD_TO_CART_TRANSPORT,
				'label'   => __( 'Add to cart method', 'printess-editor' ),
				'value'   => $printess_v2_settings->get( Defaults::ADD_TO_CART_TRANSPORT ),
				'choices' => array(
					'auto'      => __( 'Automatic (recommended)', 'printess-editor' ),
					'form'      => __( 'Use the theme add to cart form', 'printess-editor' ),
					'store-api' => __( 'Use the WooCommerce Store API', 'printess-editor' ),
					'direct'    => __( 'Let Printess add to the cart directly', 'printess-editor' ),
				),
				'help'    => __( 'The theme form is preferred where it exists, because other add-to-cart extensions rely on that form being submitted normally.', 'printess-editor' ),
			)
		);
		?>

		<div id="printess-theme-report" class="printess-field"></div>
	</section>

</div>
