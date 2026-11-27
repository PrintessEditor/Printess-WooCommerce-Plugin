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
 * Result of one Printess backend call.
 */

namespace Printess\EditorV2\Api;

defined( 'ABSPATH' ) || exit;

/**
 * A value object carrying either a decoded payload or an error.
 *
 * Callers never see a `WP_Error` and a decoded body and an HTTP status as three separate
 * things to juggle. Three kinds of failure look the same to a caller that only wants to
 * know whether it may use the data: a transport failure, an HTTP error status, and a body
 * that is not the JSON it claimed to be.
 */
final class Response {

	/**
	 * Whether the call succeeded.
	 *
	 * @var bool
	 */
	private bool $ok;

	/**
	 * Decoded response body.
	 *
	 * @var mixed
	 */
	private $data;

	/**
	 * Human readable error, empty on success.
	 *
	 * @var string
	 */
	private string $error;

	/**
	 * HTTP status code, or 0 when the request never got that far.
	 *
	 * @var int
	 */
	private int $status;

	/**
	 * Constructor.
	 *
	 * @param bool   $ok     Whether the call succeeded.
	 * @param mixed  $data   Decoded response body.
	 * @param string $error  Human readable error.
	 * @param int    $status HTTP status code.
	 */
	private function __construct( bool $ok, $data, string $error, int $status ) {
		$this->ok     = $ok;
		$this->data   = $data;
		$this->error  = $error;
		$this->status = $status;
	}

	/**
	 * Builds a successful response.
	 *
	 * @param mixed $data   Decoded response body.
	 * @param int   $status HTTP status code.
	 * @return Response
	 */
	public static function success( $data, int $status = 200 ): Response {
		return new self( true, $data, '', $status );
	}

	/**
	 * Builds a failed response.
	 *
	 * @param string $error  Human readable error.
	 * @param int    $status HTTP status code, or 0 when there was none.
	 * @param mixed  $data   Decoded body, when there was one.
	 * @return Response
	 */
	public static function failure( string $error, int $status = 0, $data = null ): Response {
		return new self( false, $data, $error, $status );
	}

	/**
	 * Whether the call succeeded.
	 *
	 * @return bool
	 */
	public function ok(): bool {
		return $this->ok;
	}

	/**
	 * Decoded response body.
	 *
	 * @return mixed
	 */
	public function data() {
		return $this->data;
	}

	/**
	 * Decoded response body as an array, empty when it was not one.
	 *
	 * @return array<mixed>
	 */
	public function to_array(): array {
		return is_array( $this->data ) ? $this->data : array();
	}

	/**
	 * Human readable error, empty on success.
	 *
	 * @return string
	 */
	public function error(): string {
		return $this->error;
	}

	/**
	 * HTTP status code, or 0 when the request never got that far.
	 *
	 * @return int
	 */
	public function status(): int {
		return $this->status;
	}
}
