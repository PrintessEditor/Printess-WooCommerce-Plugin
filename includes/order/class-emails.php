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
 * The design thumbnail in order emails.
 */

namespace Printess\EditorV2\Order;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;

/**
 * Shows the shopper's own design in the emails they receive.
 *
 * The swap happens **at render time, in memory**. Nothing is written into the email
 * templates, and no template text is patched. That is deliberate: merchants translate and
 * override those templates constantly, and a plugin that edits them either breaks on the
 * next customization or quietly stops working when one is added.
 *
 * `woocommerce_order_item_thumbnail` is already filtered for the storefront by
 * {@see \Printess\EditorV2\Storefront\Cart}, and emails render through the same filter, so
 * this class only has to decide whether it applies to email at all — and get out of the way
 * again afterwards, because the same request often renders the order screen too.
 */
final class Emails {

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Builds the email integration.
	 *
	 * @param Settings $settings Global settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers the email hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_email_before_order_table', array( $this, 'start_email' ), 1 );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'end_email' ), 1000 );
	}

	/**
	 * Suppresses the design thumbnail for the email being rendered, if the merchant asked.
	 *
	 * @return void
	 */
	public function start_email(): void {
		if ( $this->thumbnails_enabled() ) {
			return;
		}

		add_filter( 'printess_v2_use_design_thumbnail', '__return_false' );
	}

	/**
	 * Restores normal behaviour once the email's item table has been rendered.
	 *
	 * @return void
	 */
	public function end_email(): void {
		remove_filter( 'printess_v2_use_design_thumbnail', '__return_false' );
	}

	/**
	 * Tells whether design thumbnails belong in emails.
	 *
	 * @return bool
	 */
	private function thumbnails_enabled(): bool {
		return (bool) $this->settings->get( Defaults::EMAIL_THUMBNAIL );
	}
}
