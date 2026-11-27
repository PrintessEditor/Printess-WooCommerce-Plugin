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
 * The Pricing card on the product screen (step 08), and the page count display switch.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Tab;
use Printess\EditorV2\Support\View;

defined( 'ABSPATH' ) || exit;

$printess_v2_config     = (array) $printess_v2_view_vars['config'];
$printess_v2_languages  = (array) $printess_v2_view_vars['languages'];
$printess_v2_rules      = array_values( (array) ( $printess_v2_config['formFieldPrices'] ?? array() ) );
$printess_v2_units      = array_values( (array) ( $printess_v2_config['pricePerUnit'] ?? array() ) );
$printess_v2_base       = Meta_Keys::PRICE_CONFIG;
$printess_v2_included   = (int) ( $printess_v2_config['includedPageCount'] ?? 0 );
$printess_v2_per_page   = (float) ( $printess_v2_config['pricePerPage'] ?? 0 );
$printess_v2_circ_field = (string) ( $printess_v2_view_vars['circulation_field'] ?? '' );
?>
<section class="printess-card printess-card--wide" data-printess-pricing>
	<h2 class="printess-card__title"><?php esc_html_e( 'Pricing and page count', 'printess-editor' ); ?></h2>
	<p class="printess-card__intro">
		<?php esc_html_e( 'Charge for the design on top of this product’s own price: for pages beyond those included, and for form field values. The cart works the price out itself; the editor shows the same price while the shopper designs.', 'printess-editor' ); ?>
	</p>

	<input type="hidden" name="<?php echo esc_attr( Product_Tab::PRICING_MARKER ); ?>" value="1" />

	<div class="printess-box-pair" data-printess-slim-hide>
		<div class="printess-box">
			<p class="printess-box__title"><?php esc_html_e( 'Additional pages', 'printess-editor' ); ?></p>
			<div class="printess-box-grid">
				<div class="printess-box-field">
					<label class="printess-field__label" for="printess-v2-pr-included"><?php esc_html_e( 'Pages included in the price', 'printess-editor' ); ?></label>
					<input type="number" min="0" step="1" id="printess-v2-pr-included" name="<?php echo esc_attr( $printess_v2_base . '[includedPageCount]' ); ?>" value="<?php echo esc_attr( $printess_v2_included > 0 ? (string) $printess_v2_included : '' ); ?>" placeholder="0" />
				</div>
				<div class="printess-box-field">
					<label class="printess-field__label" for="printess-v2-pr-per-page"><?php esc_html_e( 'Price per additional page', 'printess-editor' ); ?></label>
					<input type="text" inputmode="decimal" id="printess-v2-pr-per-page" class="wc_input_price" name="<?php echo esc_attr( $printess_v2_base . '[pricePerPage]' ); ?>" value="<?php echo esc_attr( $printess_v2_per_page > 0 ? wc_format_localized_price( (string) $printess_v2_per_page ) : '' ); ?>" placeholder="0" />
				</div>
			</div>
			<p class="printess-field__help"><?php esc_html_e( 'Pages up to the included count cost nothing extra. Compare it with the page count the book starts with in the editor: a book that starts below it is not charged until it grows past it.', 'printess-editor' ); ?></p>
		</div>

		<div class="printess-box">
			<label class="printess-pr-check printess-book-switch">
				<input type="checkbox" name="<?php echo esc_attr( Meta_Keys::SHOW_PAGE_COUNT ); ?>" value="yes"<?php checked( (bool) $printess_v2_view_vars['show_pages'] ); ?> />
				<strong><?php esc_html_e( 'Show the page count on cart and order lines', 'printess-editor' ); ?></strong>
			</label>
			<p class="printess-field__help"><?php esc_html_e( 'Shown as “Pages: 24” in the cart, checkout, order and emails. For most products the page count means nothing to the shopper, so it is off unless you switch it on.', 'printess-editor' ); ?></p>
		</div>

		<div class="printess-box">
			<label class="printess-pr-check printess-book-switch">
				<input type="checkbox" name="<?php echo esc_attr( Meta_Keys::RECORD_COUNT_QUANTITY ); ?>" value="yes"<?php checked( ! empty( $printess_v2_view_vars['record_quantity'] ) ); ?> />
				<strong><?php esc_html_e( 'The record count is the quantity', 'printess-editor' ); ?></strong>
			</label>
			<p class="printess-field__help"><?php esc_html_e( 'For templates with a data table: the number of records becomes the cart quantity, and the editor shows the price for all of them. Shoppers cannot change that quantity on the product page or in the cart.', 'printess-editor' ); ?></p>
		</div>

		<div class="printess-box" data-printess-circulation>
			<p class="printess-box__title"><?php esc_html_e( 'Circulation', 'printess-editor' ); ?></p>
			<div class="printess-box-grid">
				<div class="printess-box-field">
					<label class="printess-field__label" for="printess-v2-circulation-field"><?php esc_html_e( 'Table form field', 'printess-editor' ); ?></label>
					<printess-select name="<?php echo esc_attr( Meta_Keys::CIRCULATION_FIELD ); ?>" value="<?php echo esc_attr( $printess_v2_circ_field ); ?>" data-printess-circ="field" allow-custom allow-clear empty-label="<?php esc_attr_e( 'No circulation', 'printess-editor' ); ?>" placeholder="<?php esc_attr_e( 'No circulation', 'printess-editor' ); ?>" search-placeholder="<?php esc_attr_e( 'Type to search', 'printess-editor' ); ?>">
						<input type="text" id="printess-v2-circulation-field" data-printess-value="1" class="regular-text" name="<?php echo esc_attr( Meta_Keys::CIRCULATION_FIELD ); ?>" value="<?php echo esc_attr( $printess_v2_circ_field ); ?>" />
					</printess-select>
				</div>
			</div>
			<p class="printess-field__help"><?php esc_html_e( 'For templates whose data table says how often each row is printed. The price is the product’s price, surcharges included, times the prints; the cart and the order show the prints, and the quantity stays the shopper’s: two are two complete sets. The prints are read from the design itself when it is added to the cart. Left empty, the product has no circulation.', 'printess-editor' ); ?></p>
			<p class="printess-field__help"><?php esc_html_e( 'The table must have a column named “circulation” that holds each row’s print count. A row is printed as often as its number says, not at all for 0, and once when it has no number. Use either this or “The record count is the quantity”, not both: with a table form field set here, the record count does not change the quantity.', 'printess-editor' ); ?></p>
			<p class="printess-field__help" data-printess-circ="note" hidden></p>
		</div>
	</div>

	<div class="printess-ff-subhead">
		<h3 class="printess-ff-subtitle"><?php esc_html_e( 'Form field prices', 'printess-editor' ); ?></h3>
	</div>
	<p class="printess-card__intro">
		<?php esc_html_e( 'Each rule adds its surcharge when all its conditions match. Rules that match together are added up. The editor only reports form fields marked “Price Relevant” in the Printess template.', 'printess-editor' ); ?>
	</p>

	<div class="printess-pr-rules" data-printess-pr-rules>
		<?php
		foreach ( $printess_v2_rules as $printess_v2_index => $printess_v2_rule ) {
			View::render(
				'includes/product/views/price-rule-row.php',
				array(
					'base'      => $printess_v2_base . '[formFieldPrices][' . $printess_v2_index . ']',
					'dom'       => 'printess-v2-pr-' . $printess_v2_index,
					'rule'      => (array) $printess_v2_rule,
					'languages' => $printess_v2_languages,
				)
			);
		}
		?>
	</div>

	<template data-printess-pr-rule-template>
		<?php
		View::render(
			'includes/product/views/price-rule-row.php',
			array(
				'base'      => $printess_v2_base . '[formFieldPrices][__RULE__]',
				'dom'       => 'printess-v2-pr-__RULE__',
				'rule'      => array(),
				'languages' => $printess_v2_languages,
			)
		);
		?>
	</template>

	<template data-printess-pr-condition-template>
		<?php
		View::render(
			'includes/product/views/price-condition-row.php',
			array(
				'base'      => $printess_v2_base . '[formFieldPrices][__RULE__][formFields][__COND__]',
				'dom'       => 'printess-v2-pr-__RULE__-c__COND__',
				'condition' => array(),
			)
		);
		?>
	</template>

	<p>
		<button type="button" class="button" data-printess-pr-add-rule><?php esc_html_e( 'Add price rule', 'printess-editor' ); ?></button>
	</p>

	<div class="printess-ff-subhead">
		<h3 class="printess-ff-subtitle"><?php esc_html_e( 'Prices per item', 'printess-editor' ); ?></h3>
	</div>
	<p class="printess-card__intro">
		<?php esc_html_e( 'For a form field that holds a number of items, such as stickers or extra photos: each item adds its price. A value that does not start with a whole number above 0 adds nothing. Version 1 called this “Item Usage”.', 'printess-editor' ); ?>
	</p>

	<div class="printess-pr-rules" data-printess-pr-units>
		<?php
		foreach ( $printess_v2_units as $printess_v2_index => $printess_v2_unit ) {
			View::render(
				'includes/product/views/price-unit-row.php',
				array(
					'base'      => $printess_v2_base . '[pricePerUnit][' . $printess_v2_index . ']',
					'dom'       => 'printess-v2-pu-' . $printess_v2_index,
					'unit'      => (array) $printess_v2_unit,
					'languages' => $printess_v2_languages,
				)
			);
		}
		?>
	</div>

	<template data-printess-pr-unit-template>
		<?php
		View::render(
			'includes/product/views/price-unit-row.php',
			array(
				'base'      => $printess_v2_base . '[pricePerUnit][__UNIT__]',
				'dom'       => 'printess-v2-pu-__UNIT__',
				'unit'      => array(),
				'languages' => $printess_v2_languages,
			)
		);
		?>
	</template>

	<p>
		<button type="button" class="button" data-printess-pr-add-unit><?php esc_html_e( 'Add price per item', 'printess-editor' ); ?></button>
	</p>
	<p class="printess-field__help">
		<?php esc_html_e( 'Amounts are per item, entered like your product prices, and taxed like them. A percentage coupon also applies to the surcharge.', 'printess-editor' ); ?>
	</p>
</section>
