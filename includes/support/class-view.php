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
 * Template partial rendering.
 */

namespace Printess\EditorV2\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Renders a PHP partial with a bounded set of variables.
 *
 * Admin screens are written as partials rather than as strings concatenated in PHP,
 * which keeps escaping visible at the point of output. Plugin Check forbids heredocs,
 * and long `sprintf` templates hide exactly the escaping a reviewer needs to see.
 */
final class View {

	/**
	 * Includes a partial from the plugin directory.
	 *
	 * @param string               $relative_path Path below the plugin root, without a leading slash.
	 * @param array<string, mixed> $vars          Variables extracted into the partial's scope.
	 * @return void
	 */
	public static function render( string $relative_path, array $vars = array() ): void {
		$path = PRINTESS_V2_PATH . ltrim( $relative_path, '/' );

		if ( ! is_readable( $path ) ) {
			return;
		}

		// The partial reads this array directly; nothing is extracted into local scope.
		$printess_v2_view_vars = $vars;

		require $path;
	}

	/**
	 * Renders a partial and returns it instead of printing it.
	 *
	 * For the places that answer a request with a fragment of markup. Going through the same
	 * partial as the page does is the point: a second renderer in JavaScript would be a second
	 * place for escaping to be got wrong.
	 *
	 * @param string               $relative_path Path below the plugin root, without a leading slash.
	 * @param array<string, mixed> $vars          Variables passed to the partial.
	 * @return string
	 */
	public static function capture( string $relative_path, array $vars = array() ): string {
		ob_start();
		self::render( $relative_path, $vars );

		return (string) ob_get_clean();
	}
}
