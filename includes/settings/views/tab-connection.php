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
 * Connection settings: credentials and the two domains.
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
		<h2 class="printess-card__title"><?php esc_html_e( 'Credentials', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'Copy both tokens from your Printess account. The shop token runs the editor in the browser and is public by design. The service token is different: it grants access to your whole Printess account, so this plugin only ever uses it from your server. Never paste it into a web page, a theme file, a tracking script or anything else a visitor can read.', 'printess-editor' ); ?>
		</p>

		<?php
		Fields::secret(
			array(
				'key'   => Defaults::SERVICE_TOKEN,
				'label' => __( 'Service token', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::SERVICE_TOKEN ),
			)
		);

		Fields::secret(
			array(
				'key'   => Defaults::SHOP_TOKEN,
				'label' => __( 'Shop token', 'printess-editor' ),
				'value' => $printess_v2_settings->get( Defaults::SHOP_TOKEN ),
			)
		);
		?>

		<div class="printess-field">
			<button type="button" class="button" id="printess-test-connection">
				<?php esc_html_e( 'Test connection', 'printess-editor' ); ?>
			</button>
			<p class="printess-field__help" id="printess-test-result" role="status"></p>
		</div>
	</section>

	<section class="printess-card">
		<h2 class="printess-card__title"><?php esc_html_e( 'Endpoints', 'printess-editor' ); ?></h2>
		<p class="printess-card__intro">
			<?php esc_html_e( 'Leave these at their defaults unless Printess support has asked you to change them.', 'printess-editor' ); ?>
		</p>

		<?php
		Fields::text(
			array(
				'key'         => Defaults::API_DOMAIN,
				'label'       => __( 'API domain', 'printess-editor' ),
				'value'       => $printess_v2_settings->get( Defaults::API_DOMAIN ),
				'placeholder' => 'api.printess.com',
			)
		);

		Fields::text(
			array(
				'key'         => Defaults::EDITOR_DOMAIN,
				'label'       => __( 'Editor domain', 'printess-editor' ),
				'value'       => $printess_v2_settings->get( Defaults::EDITOR_DOMAIN ),
				'placeholder' => 'editor.printess.com',
			)
		);

		Fields::select(
			array(
				'key'     => Defaults::EDITOR_VERSION,
				'label'   => __( 'Editor build', 'printess-editor' ),
				'value'   => $printess_v2_settings->get( Defaults::EDITOR_VERSION ),
				'choices' => array(
					'live'    => __( 'Live (recommended)', 'printess-editor' ),
					'nightly' => __( 'Nightly', 'printess-editor' ),
					'custom'  => __( 'Pinned version', 'printess-editor' ),
				),
				'help'    => __( 'This selects which build of the editor loads. It does not affect which version of your templates is used: shops always load the published version.', 'printess-editor' ),
			)
		);

		Fields::text(
			array(
				'key'          => Defaults::EDITOR_CUSTOM_VERSION,
				'label'        => __( 'Pinned version', 'printess-editor' ),
				'value'        => $printess_v2_settings->get( Defaults::EDITOR_CUSTOM_VERSION ),
				'placeholder'  => '1.2.3',
				'visible_when' => array(
					'key'    => Defaults::EDITOR_VERSION,
					'values' => array( 'custom' ),
				),
			)
		);
		?>
	</section>

</div>
