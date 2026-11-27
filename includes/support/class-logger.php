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
 * Debug logging.
 */

namespace Printess\EditorV2\Support;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;

/**
 * Writes to the WooCommerce log when debug logging is switched on.
 *
 * Everything lands in one source so a merchant can hand over a single file.
 * Version 1 wrote to `error_log()` in places and swallowed exceptions in eight
 * others; nothing here is silent and nothing bypasses the WooCommerce logger.
 */
final class Logger {

	/**
	 * WooCommerce log source used for every line.
	 */
	public const SOURCE = 'printess-editor-v2';

	/**
	 * Global settings accessor.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Global settings accessor.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Tells whether debug logging is switched on.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return (bool) $this->settings->get( Defaults::DEBUG );
	}

	/**
	 * Logs a debug line. Dropped entirely when debug logging is off.
	 *
	 * @param string               $message Human readable message.
	 * @param array<string, mixed> $context Extra values appended as JSON.
	 * @return void
	 */
	public function debug( string $message, array $context = array() ): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		$this->write( 'debug', $message, $context );
	}

	/**
	 * Logs an error. Always written, whatever the debug setting.
	 *
	 * @param string               $message Human readable message.
	 * @param array<string, mixed> $context Extra values appended as JSON.
	 * @return void
	 */
	public function error( string $message, array $context = array() ): void {
		$this->write( 'error', $message, $context );
	}

	/**
	 * Writes one line to the WooCommerce log.
	 *
	 * @param string               $level   Log level.
	 * @param string               $message Human readable message.
	 * @param array<string, mixed> $context Extra values appended as JSON.
	 * @return void
	 */
	private function write( string $level, string $message, array $context ): void {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		if ( array() !== $context ) {
			$message .= ' ' . wp_json_encode( $context );
		}

		wc_get_logger()->log( $level, $message, array( 'source' => self::SOURCE ) );
	}
}
