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
 * The Photobook card on the product screen (step 07).
 *
 * Magic Photobook and the fixed inside page count each have a switch. While a switch is off its
 * fields are read-only and their stored values are kept. Only one of the two can be on.
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Tab;
use Printess\EditorV2\Settings\Fields;

defined( 'ABSPATH' ) || exit;

$printess_v2_book     = (array) $printess_v2_view_vars['settings'];
$printess_v2_magic_on = (bool) $printess_v2_view_vars['magic_on'];
$printess_v2_pages_on = (bool) $printess_v2_view_vars['pages_on'];
$printess_v2_pages    = (int) $printess_v2_view_vars['pages'];
$printess_v2_groups   = array_values( (array) $printess_v2_view_vars['groups'] );
$printess_v2_option   = (string) $printess_v2_view_vars['page_option'];
$printess_v2_refused  = (string) $printess_v2_view_vars['refused'];
$printess_v2_base     = Meta_Keys::BOOK_SETTINGS;

$printess_v2_lengths = array(
	'spine'  => array( __( 'Spine', 'printess-editor' ), '=spine.pages * 0.3mm' ),
	'hinge'  => array( __( 'Hinge', 'printess-editor' ), '1cm' ),
	'edgeX'  => array( __( 'Edge left and right', 'printess-editor' ), '' ),
	'edgeY'  => array( __( 'Edge top and bottom', 'printess-editor' ), '' ),
	'bleedX' => array( __( 'Bleed left and right', 'printess-editor' ), '' ),
	'bleedY' => array( __( 'Bleed top and bottom', 'printess-editor' ), '' ),
);

$printess_v2_numbers = array(
	'minPages'                       => __( 'Minimum pages', 'printess-editor' ),
	'maxPages'                       => __( 'Maximum pages', 'printess-editor' ),
	'initialFreestylePhotobookPages' => __( 'Pages when designing freestyle', 'printess-editor' ),
	'debossedCoverImageCount'        => __( 'Images on the debossed cover (0–4)', 'printess-editor' ),
);

$printess_v2_impositions = array(
	'bookImposition'  => __( 'Inside pages imposition', 'printess-editor' ),
	'coverImposition' => __( 'Cover imposition', 'printess-editor' ),
);

$printess_v2_switches = array(
	'layflat'          => __( 'Layflat', 'printess-editor' ),
	'lockCoverInside'  => __( 'Hide the inside of the cover', 'printess-editor' ),
	'useDebossedCover' => __( 'Debossed cover', 'printess-editor' ),
);

/**
 * The stored value as the three-way choice of a select: template, yes, no.
 *
 * @param mixed $value Stored value.
 * @return string
 */
$printess_v2_tristate = static function ( $value ): string {
	if ( null === $value ) {
		return '';
	}

	return $value ? '1' : '0';
};
?>
<section class="printess-card printess-card--wide" data-printess-book data-printess-slim-hide>
	<h2 class="printess-card__title"><?php esc_html_e( 'Photobook', 'printess-editor' ); ?></h2>
	<p class="printess-card__intro">
		<?php esc_html_e( 'For book templates: how the book is set up when a shopper starts a new design. A design reopened from the cart keeps the pages it has.', 'printess-editor' ); ?>
	</p>

	<input type="hidden" name="<?php echo esc_attr( Product_Tab::BOOK_MARKER ); ?>" value="1" />

	<?php if ( '' !== $printess_v2_refused ) : ?>
		<div class="notice notice-error inline printess-book-refused" role="alert"><p><?php echo esc_html( $printess_v2_refused ); ?></p></div>
	<?php endif; ?>

	<div class="printess-book-row">
		<div class="printess-book-field">
			<?php
			Fields::printess_select(
				array(
					'key'         => Meta_Keys::PHOTOBOOK_THEME,
					'name'        => Meta_Keys::PHOTOBOOK_THEME,
					'label'       => __( 'Photobook theme', 'printess-editor' ),
					'value'       => (string) $printess_v2_view_vars['theme'],
					'source'      => 'photobook-themes',
					'layout'      => 'grid',
					'allow_clear' => true,
					'empty_label' => __( 'Do not use', 'printess-editor' ),
					'placeholder' => __( 'Do not use', 'printess-editor' ),
				)
			);
			?>
		</div>
	</div>

	<div class="printess-book-pair">
		<div class="printess-book-mode printess-book-field" data-printess-book-mode="option">
			<label class="printess-field__label" for="printess-v2-page-option"><?php esc_html_e( 'Use a product option for the page count', 'printess-editor' ); ?></label>
			<p class="printess-field__help" data-printess-book-blocked="option" hidden><?php esc_html_e( 'Switch off the fixed inside page count first: the page count comes either from a product option or from a fixed count, not both.', 'printess-editor' ); ?></p>
			<select id="printess-v2-page-option" data-printess-book-option name="<?php echo esc_attr( Meta_Keys::PAGE_COUNT_OPTION ); ?>">
				<option value=""><?php esc_html_e( 'None', 'printess-editor' ); ?></option>
				<?php foreach ( $printess_v2_groups as $printess_v2_group ) : ?>
					<option value="<?php echo esc_attr( (string) $printess_v2_group ); ?>"<?php selected( $printess_v2_option, (string) $printess_v2_group ); ?>><?php echo esc_html( (string) $printess_v2_group ); ?></option>
				<?php endforeach; ?>
				<?php if ( '' !== $printess_v2_option && ! in_array( $printess_v2_option, $printess_v2_groups, true ) ) : ?>
					<option value="<?php echo esc_attr( $printess_v2_option ); ?>" selected><?php echo esc_html( sprintf( /* translators: %s: attribute name. */ __( '%s (not an option of this product)', 'printess-editor' ), $printess_v2_option ) ); ?></option>
				<?php endif; ?>
			</select>
			<p class="printess-field__help"><?php esc_html_e( 'For a product with an option such as “Pages: 24 / 36 / 48”: the chosen value opens the book with that many inside pages, and adding or removing pages in the editor switches the option, so that variation’s price applies.', 'printess-editor' ); ?></p>
			<p class="printess-field__help printess-book-warning"><?php esc_html_e( 'Works when the shopper designs the book themselves (freestyle). When the Magic Photobook assistant distributes the photos, it decides the page count on its own and the option does not follow.', 'printess-editor' ); ?></p>
			<p class="printess-field__help"><?php esc_html_e( 'For a Magic Photobook template, switch on the Magic Photobook settings below (the fields may stay empty): the freestyle book then starts with the option’s page count.', 'printess-editor' ); ?></p>
		</div>

		<div class="printess-book-mode" data-printess-book-mode="pages">
			<label class="printess-pr-check printess-book-switch">
				<input type="checkbox" name="<?php echo esc_attr( Meta_Keys::BOOK_INSIDE_PAGE_COUNT_ENABLED ); ?>" value="yes"<?php checked( $printess_v2_pages_on ); ?> data-printess-book-switch="pages" />
				<strong><?php esc_html_e( 'Fixed inside page count', 'printess-editor' ); ?></strong>
			</label>
			<p class="printess-field__help" data-printess-book-blocked="pages" hidden><?php esc_html_e( 'Switch off the Magic Photobook settings first: a book takes its pages either from those settings or from a fixed count, not both.', 'printess-editor' ); ?></p>
			<p class="printess-field__help" data-printess-book-blocked-by-option hidden><?php esc_html_e( 'Set “Use a product option for the page count” to None first: the page count comes either from a product option or from a fixed count, not both.', 'printess-editor' ); ?></p>

			<fieldset class="printess-book-fields" data-printess-book-fields="pages"<?php disabled( ! $printess_v2_pages_on ); ?>>
				<div class="printess-book-field">
					<label class="printess-field__label" for="printess-v2-book-inside-pages"><?php esc_html_e( 'Inside pages', 'printess-editor' ); ?></label>
					<input type="number" min="4" step="1" id="printess-v2-book-inside-pages" name="<?php echo esc_attr( Meta_Keys::BOOK_INSIDE_PAGE_COUNT ); ?>" value="<?php echo esc_attr( $printess_v2_pages > 0 ? (string) $printess_v2_pages : '' ); ?>" placeholder="<?php esc_attr_e( 'As the template says', 'printess-editor' ); ?>" />
					<p class="printess-field__help"><?php esc_html_e( 'At least 4. For book templates with a variable page count. A Magic Photobook starts its freestyle book from “Pages when designing freestyle” in the Magic Photobook settings instead.', 'printess-editor' ); ?></p>
				</div>
			</fieldset>
		</div>
	</div>

	<div class="printess-book-mode" data-printess-book-mode="magic">
		<label class="printess-pr-check printess-book-switch">
			<input type="checkbox" name="<?php echo esc_attr( Meta_Keys::BOOK_SETTINGS_ENABLED ); ?>" value="yes"<?php checked( $printess_v2_magic_on ); ?> data-printess-book-switch="magic" />
			<strong><?php esc_html_e( 'Magic Photobook settings', 'printess-editor' ); ?></strong>
		</label>
		<p class="printess-field__help"><?php esc_html_e( 'Only needed when products that share one template need different book settings. Otherwise configure the book in the Printess template itself and leave these empty.', 'printess-editor' ); ?></p>
		<p class="printess-field__help" data-printess-book-blocked="magic" hidden><?php esc_html_e( 'Switch off the inside page count first: a book takes its pages either from these settings or from a fixed count, not both.', 'printess-editor' ); ?></p>

		<fieldset class="printess-book-fields" data-printess-book-fields="magic"<?php disabled( ! $printess_v2_magic_on ); ?>>
			<div class="printess-book-grid">
				<?php foreach ( $printess_v2_lengths as $printess_v2_key => list( $printess_v2_label, $printess_v2_hint ) ) : ?>
					<div class="printess-book-field">
						<label class="printess-field__label" for="<?php echo esc_attr( 'printess-v2-book-' . $printess_v2_key ); ?>"><?php echo esc_html( $printess_v2_label ); ?></label>
						<input type="text" id="<?php echo esc_attr( 'printess-v2-book-' . $printess_v2_key ); ?>" name="<?php echo esc_attr( $printess_v2_base . '[' . $printess_v2_key . ']' ); ?>" value="<?php echo esc_attr( (string) ( $printess_v2_book[ $printess_v2_key ] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $printess_v2_hint ); ?>" />
					</div>
				<?php endforeach; ?>

				<?php foreach ( $printess_v2_numbers as $printess_v2_key => $printess_v2_label ) : ?>
					<div class="printess-book-field">
						<label class="printess-field__label" for="<?php echo esc_attr( 'printess-v2-book-' . $printess_v2_key ); ?>"><?php echo esc_html( $printess_v2_label ); ?></label>
						<input type="number" min="0" step="1" id="<?php echo esc_attr( 'printess-v2-book-' . $printess_v2_key ); ?>" name="<?php echo esc_attr( $printess_v2_base . '[' . $printess_v2_key . ']' ); ?>" value="<?php echo esc_attr( isset( $printess_v2_book[ $printess_v2_key ] ) ? (string) $printess_v2_book[ $printess_v2_key ] : '' ); ?>" />
					</div>
				<?php endforeach; ?>

				<div class="printess-book-field">
					<label class="printess-field__label" for="printess-v2-book-addSpreads"><?php esc_html_e( 'Spreads added at a time', 'printess-editor' ); ?></label>
					<select id="printess-v2-book-addSpreads" name="<?php echo esc_attr( $printess_v2_base . '[addSpreads]' ); ?>">
						<option value=""><?php esc_html_e( 'As the template says', 'printess-editor' ); ?></option>
						<option value="1"<?php selected( 1, $printess_v2_book['addSpreads'] ?? null ); ?>>1</option>
						<option value="2"<?php selected( 2, $printess_v2_book['addSpreads'] ?? null ); ?>><?php esc_html_e( '2 (spread count must be even)', 'printess-editor' ); ?></option>
					</select>
				</div>

				<div class="printess-book-field">
					<label class="printess-field__label" for="printess-v2-book-previewCoverType"><?php esc_html_e( 'Cover shown in the preview', 'printess-editor' ); ?></label>
					<select id="printess-v2-book-previewCoverType" name="<?php echo esc_attr( $printess_v2_base . '[previewCoverType]' ); ?>">
						<option value=""><?php esc_html_e( 'As the template says', 'printess-editor' ); ?></option>
						<option value="hard"<?php selected( 'hard', $printess_v2_book['previewCoverType'] ?? '' ); ?>><?php esc_html_e( 'Hard cover', 'printess-editor' ); ?></option>
						<option value="soft"<?php selected( 'soft', $printess_v2_book['previewCoverType'] ?? '' ); ?>><?php esc_html_e( 'Soft cover', 'printess-editor' ); ?></option>
					</select>
				</div>

				<?php foreach ( $printess_v2_switches as $printess_v2_key => $printess_v2_label ) : ?>
					<div class="printess-book-field">
						<label class="printess-field__label" for="<?php echo esc_attr( 'printess-v2-book-' . $printess_v2_key ); ?>"><?php echo esc_html( $printess_v2_label ); ?></label>
						<select id="<?php echo esc_attr( 'printess-v2-book-' . $printess_v2_key ); ?>" name="<?php echo esc_attr( $printess_v2_base . '[' . $printess_v2_key . ']' ); ?>">
							<option value=""><?php esc_html_e( 'As the template says', 'printess-editor' ); ?></option>
							<option value="1"<?php selected( '1', $printess_v2_tristate( $printess_v2_book[ $printess_v2_key ] ?? null ) ); ?>><?php esc_html_e( 'Yes', 'printess-editor' ); ?></option>
							<option value="0"<?php selected( '0', $printess_v2_tristate( $printess_v2_book[ $printess_v2_key ] ?? null ) ); ?>><?php esc_html_e( 'No', 'printess-editor' ); ?></option>
						</select>
					</div>
				<?php endforeach; ?>

				<?php foreach ( $printess_v2_impositions as $printess_v2_key => $printess_v2_label ) : ?>
					<div class="printess-book-field">
						<?php
						Fields::printess_select(
							array(
								'key'         => $printess_v2_base . '_' . $printess_v2_key,
								'name'        => $printess_v2_base . '[' . $printess_v2_key . ']',
								'label'       => $printess_v2_label,
								'value'       => (string) ( $printess_v2_book[ $printess_v2_key ] ?? '' ),
								'source'      => 'impositions',
								'layout'      => 'grid',
								'allow_clear' => true,
								'empty_label' => __( 'Do not use', 'printess-editor' ),
								'placeholder' => __( 'Do not use', 'printess-editor' ),
							)
						);
						?>
					</div>
				<?php endforeach; ?>
			</div>
			<p class="printess-field__help"><?php esc_html_e( 'Only the fields you fill in are passed to the editor; the rest stay as the template has them. Lengths take a unit (2cm, 0.5in), an equation (=spine.pages * 0.3mm) or a number of pixels.', 'printess-editor' ); ?></p>
		</fieldset>
	</div>

</section>
