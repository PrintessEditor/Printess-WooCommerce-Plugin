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
 * PSR-4 style autoloader that resolves to WordPress file naming.
 */

namespace Printess\EditorV2\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Maps `Printess\EditorV2\Api\Client` to `includes/api/class-client.php`.
 *
 * Using an autoloader rather than a list of includes keeps the bootstrap small, and
 * translating the class name to WordPress' `class-*.php` convention keeps the files
 * compliant with `WordPress.Files.FileName` without any sniff suppressions.
 */
final class Autoloader {

	/**
	 * Namespace prefix handled by this autoloader, with a trailing separator.
	 */
	private const PREFIX = 'Printess\\EditorV2\\';

	/**
	 * Registers the autoloader with SPL.
	 *
	 * @return void
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Includes the file that defines the given class, if this plugin owns it.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( string $class_name ): void {
		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( self::PREFIX ) );
		$parts    = explode( '\\', $relative );
		$file     = 'class-' . self::to_slug( (string) array_pop( $parts ) ) . '.php';

		$directories = array( 'includes' );

		foreach ( $parts as $part ) {
			$directories[] = self::to_slug( $part );
		}

		$path = PRINTESS_V2_PATH . implode( '/', $directories ) . '/' . $file;

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}

	/**
	 * Converts a class or namespace segment to its lowercase, hyphenated file name.
	 *
	 * @param string $segment Class or namespace segment.
	 * @return string
	 */
	private static function to_slug( string $segment ): string {
		return strtolower( str_replace( '_', '-', $segment ) );
	}
}
