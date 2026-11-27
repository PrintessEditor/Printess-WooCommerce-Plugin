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
 * Server-side staging for a personalized design between the editor and the cart.
 */

namespace Printess\EditorV2\Cart;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Settings;
use Printess\EditorV2\Support\Logger;

/**
 * Holds a finished design in the shopper's session and hands back an opaque reference.
 *
 * When the shopper finishes in the editor, the browser posts the design here and gets a
 * short random `ref`. From that point on only the ref travels: through the theme's
 * add-to-cart form, through the Store API, or through this plugin's own add endpoint. The
 * design itself never goes back into the page.
 *
 * This is deliberately not how version 1 worked, and the reasons are worth stating because
 * they are the same on any shop system:
 *
 * - **Nothing the browser sends decides what the line is worth.** The save token, thumbnail,
 *   page count and price-relevant fields are validated once, here, against the product being
 *   personalized. A form field cannot be edited into a cheaper line later.
 * - **A reload stops losing the design.** Version 1 kept it in hidden inputs and a
 *   `localStorage` retry queue; anything that re-rendered the form dropped it.
 * - **The page stays small.** An 89-character save token and a long thumbnail URL are not
 *   written into the DOM where a page cache can pick them up and serve them to someone else.
 *
 * A ref is **not consumed on read**. A double-submitted form or a shopper who goes back and
 * adds again should personalize both lines rather than silently drop the second; entries
 * expire on time and on count instead.
 */
final class Design_Session {

	/**
	 * Session key the staged designs live under.
	 */
	private const SESSION_KEY = 'printess_v2_designs';

	/**
	 * How long a staged design stays usable, in seconds.
	 *
	 * Generous, because it only has to cover the gap between finishing in the editor and the
	 * add-to-cart request, and a shopper may be interrupted in between.
	 */
	private const TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * How many staged designs one shopper may hold at once.
	 *
	 * Enough that designing several products before adding any of them works, small enough
	 * that the session payload stays trivial.
	 */
	private const MAX_ENTRIES = 25;

	/**
	 * Longest accepted save token.
	 */
	private const MAX_TOKEN_LENGTH = 512;

	/**
	 * Longest accepted thumbnail URL.
	 */
	private const MAX_URL_LENGTH = 2048;

	/**
	 * Most price-relevant form fields accepted from one design.
	 */
	private const MAX_FORM_FIELDS = 200;

	/**
	 * Longest accepted form field name or value.
	 */
	private const MAX_FIELD_LENGTH = 1024;

	/**
	 * Highest accepted page count.
	 */
	private const MAX_PAGE_COUNT = 10000;

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Debug logger.
	 *
	 * @var Logger
	 */
	private Logger $logger;

	/**
	 * Counts a circulation design's prints (W139); null: none counted.
	 *
	 * @var Circulation|null
	 */
	private ?Circulation $circulation;

	/**
	 * Builds the staging area.
	 *
	 * @param Product_Settings $products    Product settings resolver.
	 * @param Logger           $logger      Debug logger.
	 * @param Circulation|null $circulation Circulation counter.
	 */
	public function __construct( Product_Settings $products, Logger $logger, ?Circulation $circulation = null ) {
		$this->products    = $products;
		$this->logger      = $logger;
		$this->circulation = $circulation;
	}

	/**
	 * Validates a finished design and stages it.
	 *
	 * @param array<string, mixed> $input Raw design as posted by the browser.
	 * @return string The reference to carry, or an empty string when the design was rejected.
	 */
	public function stage( array $input ): string {
		$design = $this->validate( $input );

		if ( null === $design ) {
			return '';
		}

		$session = $this->session();

		if ( null === $session ) {
			$this->logger->error( 'A design could not be staged because there is no shopper session.' );

			return '';
		}

		$ref = bin2hex( random_bytes( 16 ) );

		$designs         = $this->prune( $this->all() );
		$designs[ $ref ] = $design;

		$session->set( self::SESSION_KEY, $designs );

		/*
		 * Make sure the shopper can find this again on the next request.
		 *
		 * Storing session data does not by itself give the browser a session cookie. For a
		 * guest with no cookie yet — which is most people designing something — the data is
		 * written under a customer id the browser never learns, so the add-to-cart request
		 * that follows arrives as a different session and the design is simply gone. This is
		 * the one place that knows a later request will need to find something, so it is the
		 * place that asks for the cookie.
		 */
		if ( method_exists( $session, 'set_customer_session_cookie' ) ) {
			$session->set_customer_session_cookie( true );
		}

		$this->logger->debug(
			'Staged a design.',
			array(
				'ref'        => $ref,
				'product'    => $design['product_id'],
				'variation'  => $design['variation_id'],
				'page_count' => $design['page_count'],
			)
		);

		return $ref;
	}

	/**
	 * Reads a staged design.
	 *
	 * @param string $ref Reference returned by {@see self::stage()}.
	 * @return array<string, mixed>|null Null when the reference is unknown or has expired.
	 */
	public function get( string $ref ): ?array {
		$ref = $this->normalize_ref( $ref );

		if ( '' === $ref ) {
			return null;
		}

		$designs = $this->all();

		if ( ! isset( $designs[ $ref ] ) ) {
			return null;
		}

		$design = $designs[ $ref ];

		if ( $this->has_expired( $design ) ) {
			$this->forget( $ref );

			return null;
		}

		return $design;
	}

	/**
	 * Drops one staged design.
	 *
	 * @param string $ref Reference.
	 * @return void
	 */
	public function forget( string $ref ): void {
		$ref     = $this->normalize_ref( $ref );
		$designs = $this->all();

		if ( '' === $ref || ! isset( $designs[ $ref ] ) ) {
			return;
		}

		unset( $designs[ $ref ] );

		$session = $this->session();

		if ( null !== $session ) {
			$session->set( self::SESSION_KEY, $designs );
		}
	}

	/**
	 * Checks and normalizes everything the browser sent.
	 *
	 * Public so that an edited cart line ({@see Cart_Line_Editor}) goes through exactly the
	 * checks a new one does: the same save token rule, the same bounds, the same
	 * personalizability test against the product the line will be.
	 *
	 * @param array<string, mixed> $input Raw design.
	 * @return array<string, mixed>|null Null when the design is not usable.
	 */
	public function validate( array $input ): ?array {
		$product_id   = isset( $input['product_id'] ) ? absint( $input['product_id'] ) : 0;
		$variation_id = isset( $input['variation_id'] ) ? absint( $input['variation_id'] ) : 0;
		$personalized = $variation_id > 0 ? $variation_id : $product_id;

		if ( 0 === $personalized || ! $this->products->is_personalizable( $personalized ) ) {
			$this->logger->error(
				'A design was rejected because the product is not personalizable.',
				array(
					'product'   => $product_id,
					'variation' => $variation_id,
				)
			);

			return null;
		}

		$save_token = $this->accept_save_token( isset( $input['save_token'] ) ? (string) $input['save_token'] : '' );

		if ( '' === $save_token ) {
			return null;
		}

		// Circulation: the prints, read from the design itself (W139).
		$circulation = null !== $this->circulation ? $this->circulation->count_for( $product_id, $save_token, $input['circulation'] ?? 0 ) : 0;

		return array(
			'product_id'    => $product_id,
			'variation_id'  => $variation_id,
			'save_token'    => $save_token,
			'thumbnail_url' => $this->accept_thumbnail_url( isset( $input['thumbnail_url'] ) ? (string) $input['thumbnail_url'] : '' ),
			'page_count'    => self::page_count( $input['page_count'] ?? 0 ),
			'form_fields'   => self::form_fields( $input['form_fields'] ?? array() ),
			'slim_ui'       => ! empty( $input['slim_ui'] ),

			// Only for a product set to use it: the count becomes the line's quantity. Never
			// together with circulation, whose prints are the price and not the quantity.
			'record_count'  => 0 === $circulation && $this->products->get_bool( $product_id, Meta_Keys::RECORD_COUNT_QUANTITY ) ? min( 99999, absint( $input['record_count'] ?? 0 ) ) : 0,
			'circulation'   => $circulation,
			'staged_at'     => time(),
		);
	}

	/**
	 * Validates the save token.
	 *
	 * A save token always starts with `st:`. Checking that is what stops an arbitrary string
	 * from being carried to production as if it were a design, and it costs nothing. The
	 * filter exists because a prefix is a convention rather than a contract, and a shop
	 * should not need a plugin update if it ever changes.
	 *
	 * Public because every design that arrives from an editor passes the same check, the one a
	 * merchant saves on an order line (step 12) included.
	 *
	 * @param string $raw Raw token.
	 * @return string Empty when the token is not usable.
	 */
	public function accept_save_token( string $raw ): string {
		$token = trim( $raw );

		$looks_right = '' !== $token
			&& strlen( $token ) <= self::MAX_TOKEN_LENGTH
			&& 0 === strpos( $token, 'st:' )
			&& 1 !== preg_match( '/[\s\x00-\x1f]/', $token );

		/**
		 * Filters whether a save token is accepted from the browser.
		 *
		 * @since 2.0.0
		 *
		 * @param bool   $looks_right Whether the token passed the built-in check.
		 * @param string $token       The token.
		 */
		if ( ! apply_filters( 'printess_v2_accept_save_token', $looks_right, $token ) ) {
			$this->logger->error(
				'A design was rejected because its save token is not a save token.',
				array( 'length' => strlen( $token ) )
			);

			return '';
		}

		return $token;
	}

	/**
	 * Validates the thumbnail URL.
	 *
	 * @param string $raw Raw URL.
	 * @return string Empty when there is no usable URL.
	 */
	public function accept_thumbnail_url( string $raw ): string {
		$url = esc_url_raw( trim( $raw ), array( 'http', 'https' ) );

		if ( '' === $url || strlen( $url ) > self::MAX_URL_LENGTH ) {
			return '';
		}

		return $url;
	}

	/**
	 * Validates the page count.
	 *
	 * Public so the price preview bounds what it is sent exactly as a staged design is.
	 *
	 * @param mixed $raw Raw value.
	 * @return int
	 */
	public static function page_count( $raw ): int {
		return min( absint( $raw ), self::MAX_PAGE_COUNT );
	}

	/**
	 * Flattens and bounds the price-relevant form fields.
	 *
	 * The editor reports `{name: {value, tag}}`; the contract stores `{name: value}`. Both
	 * shapes arrive in practice, so both are accepted here and only the flat one is stored.
	 *
	 * Public so the price preview reads its fields exactly as a staged design does: a rule
	 * that matches in the editor's price has to match in the cart's.
	 *
	 * @param mixed $raw Raw value: an object, or the JSON string a form field carries.
	 * @return array<string, string>
	 */
	public static function form_fields( $raw ): array {
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}

		if ( ! is_array( $raw ) ) {
			return array();
		}

		$fields = array();

		foreach ( $raw as $name => $value ) {
			if ( count( $fields ) >= self::MAX_FORM_FIELDS ) {
				break;
			}

			if ( is_array( $value ) ) {
				$value = $value['value'] ?? '';
			}

			if ( ! is_scalar( $value ) ) {
				continue;
			}

			$name = sanitize_text_field( (string) $name );

			if ( '' === $name || strlen( $name ) > self::MAX_FIELD_LENGTH ) {
				continue;
			}

			$fields[ $name ] = substr( sanitize_text_field( (string) $value ), 0, self::MAX_FIELD_LENGTH );
		}

		return $fields;
	}

	/**
	 * Returns every staged design for this shopper.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function all(): array {
		$session = $this->session();

		if ( null === $session ) {
			return array();
		}

		$designs = $session->get( self::SESSION_KEY, array() );

		return is_array( $designs ) ? $designs : array();
	}

	/**
	 * Drops expired entries, then the oldest ones over the limit.
	 *
	 * @param array<string, array<string, mixed>> $designs Staged designs.
	 * @return array<string, array<string, mixed>>
	 */
	private function prune( array $designs ): array {
		foreach ( $designs as $ref => $design ) {
			if ( $this->has_expired( $design ) ) {
				unset( $designs[ $ref ] );
			}
		}

		$total = count( $designs );

		while ( $total >= self::MAX_ENTRIES ) {
			array_shift( $designs );
			--$total;
		}

		return $designs;
	}

	/**
	 * Tells whether a staged design is past its lifetime.
	 *
	 * @param mixed $design Staged design.
	 * @return bool
	 */
	private function has_expired( $design ): bool {
		if ( ! is_array( $design ) || ! isset( $design['staged_at'] ) ) {
			return true;
		}

		return ( time() - (int) $design['staged_at'] ) > self::TTL;
	}

	/**
	 * Reduces a reference to the shape this class issues.
	 *
	 * @param string $ref Raw reference.
	 * @return string Empty when it cannot be one of ours.
	 */
	private function normalize_ref( string $ref ): string {
		$ref = trim( $ref );

		return 1 === preg_match( '/^[0-9a-f]{32}$/', $ref ) ? $ref : '';
	}

	/**
	 * Returns the WooCommerce session, when there is one.
	 *
	 * There is none during REST requests that carry no cart, on some cached paths, and
	 * before WooCommerce has initialised. Every caller has to cope with that rather than
	 * assume it away.
	 *
	 * @return \WC_Session|null
	 */
	private function session(): ?\WC_Session {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$wc = WC();

		return isset( $wc->session ) && $wc->session instanceof \WC_Session ? $wc->session : null;
	}
}
