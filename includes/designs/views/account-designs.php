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
 * The customer's saved designs, one card per product (step 13).
 *
 * @var array<string, mixed> $printess_v2_view_vars Passed in by Support\View::render().
 */

defined( 'ABSPATH' ) || exit;

$printess_v2_products = (array) $printess_v2_view_vars['products'];
$printess_v2_failed   = ! empty( $printess_v2_view_vars['failed'] );
$printess_v2_button   = (string) ( $printess_v2_view_vars['button'] ?? 'button' );
?>
<div class="printess-saved" data-printess-saved="1">

	<?php if ( $printess_v2_failed ) : ?>
		<p class="woocommerce-info"><?php esc_html_e( 'Your saved designs could not be loaded right now. Please try again in a moment.', 'printess-editor' ); ?></p>
	<?php elseif ( array() === $printess_v2_products ) : ?>
		<p class="woocommerce-info"><?php esc_html_e( 'You haven’t saved any designs yet.', 'printess-editor' ); ?></p>
	<?php else : ?>

		<p class="printess-saved__search">
			<label class="screen-reader-text" for="printess-saved-search"><?php esc_html_e( 'Search your saved designs', 'printess-editor' ); ?></label>
			<input type="search" id="printess-saved-search" class="input-text" placeholder="<?php esc_attr_e( 'Search your saved designs', 'printess-editor' ); ?>" data-printess-saved-search="1" />
		</p>

		<p class="woocommerce-info" data-printess-saved-none="1" hidden><?php esc_html_e( 'No saved designs match your search.', 'printess-editor' ); ?></p>

		<?php foreach ( $printess_v2_products as $printess_v2_entry ) : ?>
			<?php $printess_v2_product = (array) $printess_v2_entry['product']; ?>
			<section class="printess-saved__product" data-printess-saved-product="1" data-name="<?php echo esc_attr( (string) $printess_v2_product['displayName'] ); ?>">
				<h3 class="printess-saved__product-title">
					<?php if ( '' !== (string) $printess_v2_product['shopUrl'] ) : ?>
						<a href="<?php echo esc_url( (string) $printess_v2_product['shopUrl'] ); ?>">
					<?php endif; ?>
					<?php if ( '' !== (string) $printess_v2_product['thumbnailUrl'] ) : ?>
						<img src="<?php echo esc_url( (string) $printess_v2_product['thumbnailUrl'] ); ?>" alt="" />
					<?php endif; ?>
					<span><?php echo esc_html( (string) $printess_v2_product['displayName'] ); ?></span>
					<?php if ( '' !== (string) $printess_v2_product['shopUrl'] ) : ?>
						</a>
					<?php endif; ?>
				</h3>

				<ul class="printess-saved__designs">
					<?php foreach ( (array) $printess_v2_entry['designs'] as $printess_v2_design ) : ?>
						<li class="printess-saved__design" data-printess-saved-design="1" data-name="<?php echo esc_attr( $printess_v2_design['name'] ); ?>">
							<a class="printess-saved__thumb" href="<?php echo esc_url( $printess_v2_design['openUrl'] ); ?>">
								<?php if ( '' !== $printess_v2_design['thumbnail'] ) : ?>
									<img src="<?php echo esc_url( $printess_v2_design['thumbnail'] ); ?>" alt="" />
								<?php endif; ?>
							</a>
							<div class="printess-saved__meta">
								<strong class="printess-saved__name"><?php echo esc_html( $printess_v2_design['name'] ); ?></strong>
								<?php if ( '' !== $printess_v2_design['savedOn'] ) : ?>
									<small>
										<?php
										/* translators: %s: date the design was saved. */
										echo esc_html( sprintf( __( 'Saved on %s', 'printess-editor' ), $printess_v2_design['savedOn'] ) );
										?>
									</small>
								<?php endif; ?>
								<?php if ( '' !== $printess_v2_design['expiresOn'] ) : ?>
									<small>
										<?php
										/* translators: %s: date until which the design can be opened. */
										echo esc_html( sprintf( __( 'Available until %s', 'printess-editor' ), $printess_v2_design['expiresOn'] ) );
										?>
									</small>
								<?php endif; ?>
							</div>
							<div class="printess-saved__actions">
								<a class="<?php echo esc_attr( $printess_v2_button ); ?>" href="<?php echo esc_url( $printess_v2_design['openUrl'] ); ?>"><?php esc_html_e( 'Continue designing', 'printess-editor' ); ?></a>
								<button type="button" class="<?php echo esc_attr( $printess_v2_button ); ?>" data-printess-saved-rename="1" data-product="<?php echo esc_attr( $printess_v2_design['productId'] ); ?>" data-sort-key="<?php echo esc_attr( $printess_v2_design['sortKey'] ); ?>" data-name="<?php echo esc_attr( $printess_v2_design['name'] ); ?>"><?php esc_html_e( 'Rename', 'printess-editor' ); ?></button>
								<button type="button" class="<?php echo esc_attr( $printess_v2_button ); ?>" data-printess-saved-delete="1" data-product="<?php echo esc_attr( $printess_v2_design['productId'] ); ?>" data-sort-key="<?php echo esc_attr( $printess_v2_design['sortKey'] ); ?>"><?php esc_html_e( 'Delete', 'printess-editor' ); ?></button>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
		<?php endforeach; ?>

		<dialog class="printess-saved__dialog" data-printess-saved-dialog="1" aria-labelledby="printess-saved-rename-title">
			<form method="dialog" data-printess-saved-form="1">
				<h3 id="printess-saved-rename-title"><?php esc_html_e( 'Rename design', 'printess-editor' ); ?></h3>
				<p>
					<label for="printess-saved-name"><?php esc_html_e( 'Name', 'printess-editor' ); ?></label>
					<input type="text" id="printess-saved-name" class="input-text" maxlength="255" required data-printess-saved-name="1" />
				</p>
				<p class="printess-saved__error" data-printess-saved-error="1" hidden></p>
				<p class="printess-saved__buttons">
					<button type="button" class="<?php echo esc_attr( $printess_v2_button ); ?>" value="cancel" data-printess-saved-cancel="1"><?php esc_html_e( 'Cancel', 'printess-editor' ); ?></button>
					<button type="submit" class="<?php echo esc_attr( $printess_v2_button ); ?>" value="save"><?php esc_html_e( 'Save', 'printess-editor' ); ?></button>
				</p>
			</form>
		</dialog>

	<?php endif; ?>
</div>
