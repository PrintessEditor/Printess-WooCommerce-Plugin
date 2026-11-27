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
 * Dropshipping (step 10): which lines are dropshipped, where to, and what Printess is told.
 */

namespace Printess\EditorV2\Order;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Api\Client;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Settings;
use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Support\Logger;
use WC_Order;
use WC_Order_Item;
use WC_Order_Item_Product;

/**
 * Decides how a paid line is dropshipped and creates the address record Printess ships to.
 *
 * **The configuration** is `{mode, productDefinitionId}`, globally and per product:
 *
 * - `dropshipping` — ship through this product definition;
 * - `template` — ship as the Printess template's own dropshipping says (sent as definition `-1`);
 * - `none` — on a product: no setting of its own, so the shop default applies; globally: none;
 * - `off` — products only: never dropshipped, whatever the shop default says.
 *
 * `off` is this plugin's addition to the integration guide's three modes. The guide's global
 * setting is a default with no way for a product to opt out, while version 1's product choice
 * "No dropshipping" did opt out; without `off`, a version 1 product set that way would start
 * shipping the day a merchant switched (merchant's decision, 2026-10-06).
 *
 * A line resolves its variation's own setting, then the parent's, then the shop default (P16:
 * an empty variation must never hide the parent's setting).
 *
 * **The address record** is one per distinct address per order: the order keeps a map from a
 * hash of the address to the `dropshipDataId` Printess returned, so several lines to one address
 * share a record, and an address the merchant corrects before restarting gets a new one.
 */
final class Dropshipping {

	/**
	 * Modes a product can have.
	 */
	public const PRODUCT_MODES = array( 'none', 'off', 'dropshipping', 'template' );

	/**
	 * Modes the shop default can have.
	 */
	public const GLOBAL_MODES = array( 'none', 'dropshipping', 'template' );

	/**
	 * The definition id that tells Printess to use the template's own dropshipping.
	 */
	public const TEMPLATE_DEFINITION = -1;

	/**
	 * Backend client.
	 *
	 * @var Client
	 */
	private Client $client;

	/**
	 * Global settings.
	 *
	 * @var Settings
	 */
	private Settings $settings;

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
	 * Builds the dropshipping service.
	 *
	 * @param Client           $client   Backend client.
	 * @param Settings         $settings Global settings.
	 * @param Product_Settings $products Product settings resolver.
	 * @param Logger           $logger   Debug logger.
	 */
	public function __construct( Client $client, Settings $settings, Product_Settings $products, Logger $logger ) {
		$this->client   = $client;
		$this->settings = $settings;
		$this->products = $products;
		$this->logger   = $logger;
	}

	/**
	 * Normalizes a dropshipping configuration.
	 *
	 * Anything unusable becomes `none`: an unknown mode, `dropshipping` without a positive
	 * definition id, `off` at the shop level.
	 *
	 * @param mixed $raw           Stored or posted value: an array or a JSON string.
	 * @param bool  $product_level Whether `off` is allowed.
	 * @return array{mode: string, productDefinitionId: int|null}
	 */
	public static function sanitize( $raw, bool $product_level = true ): array {
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}

		$raw   = is_array( $raw ) ? $raw : array();
		$mode  = is_scalar( $raw['mode'] ?? null ) ? (string) $raw['mode'] : 'none';
		$modes = $product_level ? self::PRODUCT_MODES : self::GLOBAL_MODES;
		$id    = is_numeric( $raw['productDefinitionId'] ?? null ) ? (int) $raw['productDefinitionId'] : 0;

		if ( ! in_array( $mode, $modes, true ) || ( 'dropshipping' === $mode && $id <= 0 ) ) {
			$mode = 'none';
		}

		return array(
			'mode'                => $mode,
			'productDefinitionId' => 'dropshipping' === $mode ? $id : null,
		);
	}

	/**
	 * The dropshipping that applies to an order line.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return array{mode: string, productDefinitionId: int|null} Mode `none` when it is not dropshipped.
	 */
	public function config_for( WC_Order_Item $item ): array {
		$none = self::sanitize( array() );

		if ( ! $item instanceof WC_Order_Item_Product ) {
			return $none;
		}

		$ids = array_values( array_filter( array( (int) $item->get_variation_id(), (int) $item->get_product_id() ) ) );

		foreach ( $ids as $id ) {
			$own = self::sanitize( $this->products->get_own( $id, Meta_Keys::DROPSHIPPING ) );

			if ( 'off' === $own['mode'] ) {
				return $none;
			}

			if ( 'none' !== $own['mode'] ) {
				return $own;
			}
		}

		return self::sanitize( $this->settings->get( Defaults::DEFAULT_DROPSHIPPING ), false );
	}

	/**
	 * Says in a few words what a configuration does, for a label.
	 *
	 * @param array{mode: string, productDefinitionId: int|null} $config Configuration.
	 * @param string                                             $label  The definition's name, if known.
	 * @return string
	 */
	public static function summary( array $config, string $label = '' ): string {
		switch ( $config['mode'] ) {
			case 'dropshipping':
				return '' !== $label
					? $label
					/* translators: %d: dropship product definition id. */
					: sprintf( __( 'product definition %d', 'printess-editor' ), (int) $config['productDefinitionId'] );

			case 'template':
				return __( 'the template’s dropshipping', 'printess-editor' );

			default:
				return __( 'no dropshipping', 'printess-editor' );
		}
	}

	/**
	 * The product definition id to send, or null when the line is not dropshipped.
	 *
	 * @param array{mode: string, productDefinitionId: int|null} $config Resolved configuration.
	 * @return int|null
	 */
	public static function definition_id( array $config ): ?int {
		if ( 'template' === $config['mode'] ) {
			return self::TEMPLATE_DEFINITION;
		}

		if ( 'dropshipping' === $config['mode'] && (int) $config['productDefinitionId'] > 0 ) {
			return (int) $config['productDefinitionId'];
		}

		return null;
	}

	/**
	 * Returns the order's address record at Printess, creating it the first time.
	 *
	 * @param WC_Order $order Order.
	 * @return int The `dropshipDataId`.
	 * @throws Production_Exception When Printess does not store the address.
	 */
	public function address_id( WC_Order $order ): int {
		$address = self::address( $order );
		$hash    = md5( (string) wp_json_encode( $address ) );
		$map     = $order->get_meta( Meta_Keys::ORDER_DROPSHIP_ADDRESS_IDS, true );
		$map     = is_array( $map ) ? $map : array();

		if ( isset( $map[ $hash ] ) && (int) $map[ $hash ] > 0 ) {
			return (int) $map[ $hash ];
		}

		$response = $this->client->post(
			'/dropshipData/save',
			array(
				'userId' => $order->get_customer_id() > 0 ? (string) $order->get_customer_id() : '',
				'type'   => 'printess-shipping',
				'json'   => (string) wp_json_encode( $address ),
			)
		);

		if ( ! $response->ok() ) {
			throw new Production_Exception( esc_html( $response->error() ) );
		}

		$id = self::address_record_id( $response->data() );

		if ( $id <= 0 ) {
			throw new Production_Exception( esc_html__( 'Printess did not return an id for the shipping address.', 'printess-editor' ) );
		}

		$map[ $hash ] = $id;
		$order->update_meta_data( Meta_Keys::ORDER_DROPSHIP_ADDRESS_IDS, $map );
		$order->save_meta_data();

		$this->logger->debug(
			'Saved a dropship address.',
			array(
				'order'          => $order->get_id(),
				'dropshipDataId' => $id,
			)
		);

		return $id;
	}

	/**
	 * Reads the id out of a `/dropshipData/save` answer.
	 *
	 * It is a bare JSON number (P18); `{id}` and `{dropshipDataId}` are accepted as well.
	 *
	 * @param mixed $data Decoded response.
	 * @return int 0 when there is none.
	 */
	public static function address_record_id( $data ): int {
		if ( is_numeric( $data ) ) {
			return (int) $data;
		}

		if ( is_array( $data ) ) {
			foreach ( array( 'dropshipDataId', 'id' ) as $key ) {
				if ( isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ) {
					return (int) $data[ $key ];
				}
			}
		}

		return 0;
	}

	/**
	 * The address a dropshipper ships to, in the shape `/dropshipData/save` wants.
	 *
	 * The order's shipping address, or its billing address when it has none (a WooCommerce
	 * order has one shipping address for all its lines). The phone is the shipping phone, or
	 * the billing phone; the email is always the billing email, the customer's own.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, string>
	 */
	public static function address( WC_Order $order ): array {
		$type = $order->has_shipping_address() ? 'shipping' : 'billing';

		$read = static function ( string $field ) use ( $order, $type ): string {
			$getter = 'get_' . $type . '_' . $field;

			return method_exists( $order, $getter ) ? trim( (string) $order->{$getter}() ) : '';
		};

		$phone = 'shipping' === $type ? $read( 'phone' ) : '';
		$notes = trim( (string) $order->get_customer_note() );

		$address = array(
			'companyName'    => $read( 'company' ),
			'firstName'      => $read( 'first_name' ),
			'lastName'       => $read( 'last_name' ),
			'address1'       => $read( 'address_1' ),
			'address2'       => $read( 'address_2' ),
			'city'           => $read( 'city' ),
			'zip'            => $read( 'postcode' ),
			'country'        => $read( 'country' ),
			'countryState'   => $read( 'state' ),
			'phone'          => '' !== $phone ? $phone : trim( (string) $order->get_billing_phone() ),
			'email'          => trim( (string) $order->get_billing_email() ),
			'shipping'       => self::shipping_method( $order ),
			'dispatchNotice' => $notes,
		);

		/**
		 * Filters the address sent to Printess for dropshipping.
		 *
		 * @since 2.0.0
		 *
		 * @param array<string, string> $address Address in the `/dropshipData/save` shape.
		 * @param WC_Order              $order   Order.
		 */
		return (array) apply_filters( 'printess_v2_dropship_address', $address, $order );
	}

	/**
	 * The name of the order's (first) shipping method, or an empty string.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	private static function shipping_method( WC_Order $order ): string {
		foreach ( $order->get_items( 'shipping' ) as $shipping ) {
			if ( method_exists( $shipping, 'get_method_title' ) ) {
				return trim( (string) $shipping->get_method_title() );
			}
		}

		return '';
	}
}
