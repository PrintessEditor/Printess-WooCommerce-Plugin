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
 * HTTP client for the Printess backend API.
 */

namespace Printess\EditorV2\Api;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Support\Logger;

/**
 * Sends authenticated JSON requests to `https://{apiDomain}` and decodes the replies.
 *
 * Every Printess backend endpoint is a POST that carries a JSON body and a bearer token,
 * so there is exactly one request shape here. What varies is which token is used, and
 * that is an argument rather than a second client, because getting it wrong is the
 * mistake worth making hard: the service token must never be used from a context that
 * could end up rendering it.
 */
final class Client {

	/**
	 * Request timeout in seconds.
	 *
	 * Production calls are slow by nature; the default of 5 seconds times out on them.
	 */
	private const TIMEOUT = 45;

	/**
	 * Global settings accessor.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Global settings accessor.
	 * @param Logger   $logger   Debug logger.
	 */
	public function __construct( Settings $settings, Logger $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	/**
	 * Calls an endpoint with the service token.
	 *
	 * Only ever call this from server-side code. The service token grants access to the
	 * whole Printess account and must never be rendered into a page or handed to a browser.
	 *
	 * @param string $path Endpoint path, with or without a leading slash.
	 * @param mixed  $body Request body; arrays are encoded as JSON.
	 * @return Response
	 */
	public function post( string $path, $body = array() ): Response {
		return $this->request( $path, $body, (string) $this->settings->get( Defaults::SERVICE_TOKEN ), 'service' );
	}

	/**
	 * Calls an endpoint with the shop token.
	 *
	 * The `shop/*` saved-design endpoints authenticate with the shop token, not the
	 * service token, and reject the service token.
	 *
	 * @param string $path Endpoint path, with or without a leading slash.
	 * @param mixed  $body Request body; arrays are encoded as JSON.
	 * @return Response
	 */
	public function post_with_shop_token( string $path, $body = array() ): Response {
		return $this->request( $path, $body, (string) $this->settings->get( Defaults::SHOP_TOKEN ), 'shop' );
	}

	/**
	 * Performs one request.
	 *
	 * @param string $path       Endpoint path.
	 * @param mixed  $body       Request body.
	 * @param string $token      Bearer token.
	 * @param string $token_kind Which token is in use, for log lines only.
	 * @return Response
	 */
	private function request( string $path, $body, string $token, string $token_kind ): Response {
		if ( '' === $token ) {
			/*
			 * Two whole strings rather than one with the token name substituted in. The
			 * substituted word would never have been translated, and its position in the
			 * sentence is not the same in every language.
			 */
			return Response::failure(
				'service' === $token_kind
					? __( 'No Printess service token is set, so nothing can be read from your Printess account. Add it under Printess, Connection.', 'printess-editor' )
					: __( 'No Printess shop token is set. Add it under Printess, Connection.', 'printess-editor' )
			);
		}

		$url     = $this->settings->api_base_url() . '/' . ltrim( $path, '/' );
		$encoded = wp_json_encode( $body );

		if ( false === $encoded ) {
			return Response::failure( __( 'The request could not be encoded as JSON.', 'printess-editor' ) );
		}

		$this->logger->debug(
			'API request',
			array(
				'path'  => $path,
				'token' => $token_kind,
			)
		);

		try {
			$result = wp_remote_post(
				$url,
				array(
					'timeout'       => self::TIMEOUT,
					'headers'       => array(
						'Authorization' => 'Bearer ' . $token,
						'Content-Type'  => 'application/json',
						'Accept'        => 'application/json',
					),
					'body'          => $encoded,

					/*
					 * Certificate verification is never switched off, not even in debug mode.
					 * Version 1 tied it to its debug setting, which turned a diagnostic toggle
					 * into a way to send the service token over an unverified connection.
					 */
						'sslverify' => true,
				)
			);
		} catch ( \Throwable $error ) {
			// wp_remote_post normally reports failure as a WP_Error, but a transport filtered
			// by another plugin can throw instead, and that must not escape this client.
			$this->logger->error(
				'API transport exception',
				array(
					'path'  => $path,
					'error' => $error->getMessage(),
				)
			);

			return Response::failure( $error->getMessage() );
		}

		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();

			$this->logger->error(
				'API transport failure',
				array(
					'path'  => $path,
					'error' => $message,
				)
			);

			return Response::failure( $message );
		}

		$status = (int) wp_remote_retrieve_response_code( $result );
		$raw    = (string) wp_remote_retrieve_body( $result );
		$data   = $this->decode( $raw );

		if ( $status >= 200 && $status < 300 ) {
			return Response::success( $data, $status );
		}

		$this->logger->error(
			'API error response',
			array(
				'path'   => $path,
				'status' => $status,
				'body'   => mb_substr( $raw, 0, 500 ),
			)
		);

		return Response::failure( $this->error_message( $data, $status ), $status, $data );
	}

	/**
	 * Decodes a response body.
	 *
	 * Not every endpoint answers with an object. `/dropshipData/save` replies with a bare
	 * JSON number, and treating that as an object is how an earlier integration silently
	 * lost every dropship address it created.
	 *
	 * @param string $raw Raw response body.
	 * @return mixed Decoded value, or the raw string when it is not JSON.
	 */
	private function decode( string $raw ) {
		$trimmed = trim( $raw );

		if ( '' === $trimmed ) {
			return null;
		}

		$decoded = json_decode( $trimmed, true );

		return ( JSON_ERROR_NONE === json_last_error() ) ? $decoded : $trimmed;
	}

	/**
	 * Turns an error response into a message worth showing a merchant.
	 *
	 * Printess rejects a production request with `{c, m}` and an HTTP 402 when the account
	 * has no funds, or 406 when the job is not accepted. `m` is the only useful text in
	 * those replies.
	 *
	 * @param mixed $data   Decoded response body.
	 * @param int   $status HTTP status code.
	 * @return string
	 */
	private function error_message( $data, int $status ): string {
		if ( is_array( $data ) ) {
			foreach ( array( 'm', 'message', 'error', 'errorDetails' ) as $key ) {
				if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) && '' !== $data[ $key ] ) {
					return $data[ $key ];
				}
			}
		}

		if ( 401 === $status || 403 === $status ) {
			return __( 'Printess rejected the token. Check the tokens on the Connection tab.', 'printess-editor' );
		}

		return sprintf(
			/* translators: %d: HTTP status code. */
			__( 'Printess answered with HTTP status %d.', 'printess-editor' ),
			$status
		);
	}
}
