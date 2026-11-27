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
 * Sending paid personalized order lines to Printess for production.
 */

namespace Printess\EditorV2\Order;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Api\Client;
use Printess\EditorV2\Product\Meta_Keys;
use Printess\EditorV2\Product\Product_Settings;
use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Support\Logger;
use Throwable;
use WC_Order;
use WC_Order_Item;

/**
 * Turns paid orders into print files.
 *
 * This is the part of the integration that spends the merchant's money, so the rules it
 * follows are stricter than anywhere else in the plugin:
 *
 * - **Only payment triggers it.** Never order creation. A produced job is billed whether or
 *   not the order is ever paid for.
 * - **A line is produced exactly once.** The guard is the line's own production status: empty
 *   means "never handled", and it is written before anything else can happen. Payment events
 *   repeat — a gateway retry, a partial capture, a merchant flipping a status by hand — and
 *   the second one must be a no-op rather than a second invoice.
 * - **Settings are read at production time, not at order time.** A restart three days later
 *   has to use the print setting the merchant has now, which is also why the variation to
 *   parent fallback has to hold here on the server and not only on the product screen.
 * - **Nothing retries by itself.** An error waits for a person. Automatic retries against a
 *   billed endpoint turn one mistake into many.
 */
final class Production_Service {

	/** Line has never been handled. */
	public const STATUS_NONE = '';

	/** The merchant has to approve the design before it is produced. */
	public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';

	/** Sent to Printess; waiting for the result. */
	public const STATUS_IN_PRODUCTION = 'in_production';

	/** Print files are ready. */
	public const STATUS_COMPLETED = 'completed';

	/** Something went wrong and a person has to look at it. */
	public const STATUS_ERROR = 'error';

	/**
	 * Action Scheduler hook production is handed off to.
	 */
	public const ASYNC_HOOK = 'printess_v2_produce_order';

	/**
	 * Action Scheduler group, so a merchant can find these on the Scheduled Actions screen.
	 */
	private const ASYNC_GROUP = 'printess';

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
	 * Dropshipping (step 10).
	 *
	 * @var Dropshipping
	 */
	private Dropshipping $dropshipping;

	/**
	 * Builds the production service.
	 *
	 * @param Client            $client       Backend client.
	 * @param Settings          $settings     Global settings.
	 * @param Product_Settings  $products     Product settings resolver.
	 * @param Logger            $logger       Debug logger.
	 * @param Dropshipping|null $dropshipping Dropshipping; built from the others when omitted.
	 */
	public function __construct( Client $client, Settings $settings, Product_Settings $products, Logger $logger, ?Dropshipping $dropshipping = null ) {
		$this->client       = $client;
		$this->settings     = $settings;
		$this->products     = $products;
		$this->logger       = $logger;
		$this->dropshipping = $dropshipping ?? new Dropshipping( $client, $settings, $products, $logger );
	}

	/**
	 * Hooks production to the events that mean money has been received.
	 *
	 * More than one event is listened to on purpose. `woocommerce_payment_complete` covers
	 * gateways that capture online, and it is the accurate one; but offline gateways never
	 * fire it and simply move the order to a paid status. Listening to both, with the
	 * idempotency guard doing the real work, is what makes this correct on a shop that takes
	 * both card and cash on delivery.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'woocommerce_payment_complete', array( $this, 'on_order_paid' ), 20 );

		foreach ( $this->paid_statuses() as $status ) {
			add_action( 'woocommerce_order_status_' . $status, array( $this, 'on_order_paid' ), 20 );
		}

		add_action( self::ASYNC_HOOK, array( $this, 'produce_order_by_id' ) );
	}

	/**
	 * Produces an order that a background job has picked up.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function produce_order_by_id( $order_id ): void {
		$order = wc_get_order( (int) $order_id );

		if ( $order instanceof WC_Order ) {
			$this->produce_order( $order );
		}
	}

	/**
	 * Handles an order that has been paid for.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public function on_order_paid( $order_id ): void {
		try {
			$order = wc_get_order( (int) $order_id );

			if ( ! $order instanceof WC_Order ) {
				return;
			}

			$this->schedule( $order );
		} catch ( Throwable $error ) {
			/*
			 * A failure here must never stop the order from being paid, and must never bubble
			 * into a payment gateway's callback. The merchant can restart production from the
			 * order screen once the log says what went wrong.
			 */
			$this->logger->error(
				'Production could not be started for an order.',
				array(
					'order' => $order_id,
					'error' => $error->getMessage(),
				)
			);
		}
	}

	/**
	 * Hands an order's production to a background job, or does it now if it cannot.
	 *
	 * **Production must not happen inside the request that triggered it.** `/production/produce`
	 * is a job submission against a rendering service, and it answers when it answers; the
	 * shopper who just pressed *Place order* is sitting in front of a spinner until it does,
	 * and a merchant changing an order status in the back office is staring at the same one.
	 * Neither of them can do anything with the answer.
	 *
	 * WooCommerce ships Action Scheduler, and an async action runs within seconds, so the cost
	 * of moving it is a few seconds of latency on a job that takes minutes to render anyway.
	 * When Action Scheduler is not available the work still happens inline rather than not at
	 * all — a slow checkout is bad, an unproduced order is worse.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	private function schedule( WC_Order $order ): void {
		$order_id = $order->get_id();

		if ( ! function_exists( 'as_enqueue_async_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			$this->produce_order( $order );

			return;
		}

		/*
		 * Payment events repeat, and each one would otherwise queue its own job. The status
		 * guard would still stop a second production, but two runners racing on the same order
		 * is a way to find out that it does not, in front of a customer.
		 */
		if ( as_has_scheduled_action( self::ASYNC_HOOK, array( $order_id ), self::ASYNC_GROUP ) ) {
			return;
		}

		as_enqueue_async_action( self::ASYNC_HOOK, array( $order_id ), self::ASYNC_GROUP );

		$this->logger->debug( 'Queued production for an order.', array( 'order' => $order_id ) );
	}

	/**
	 * Produces every line of an order that qualifies.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public function produce_order( WC_Order $order ): void {
		$approval = (bool) $this->settings->get( Defaults::APPROVE_BEFORE_PRODUCTION );
		$lines    = array();

		foreach ( $order->get_items() as $item ) {
			if ( ! $this->qualifies( $item ) ) {
				continue;
			}

			if ( $approval ) {
				$this->set_status( $order, $item, self::STATUS_AWAITING_APPROVAL );

				continue;
			}

			$lines[] = $item;
		}

		$link = $this->link_for( $order, $lines );

		foreach ( $lines as $item ) {
			$this->produce_line( $order, $item, isset( $link['lines'][ $item->get_id() ] ) ? $link : null );
		}
	}

	/**
	 * Links the dropshipped lines of one production run into one shipment (step 10).
	 *
	 * Printess packs linked lines together once all of them have arrived: every line carries the
	 * count and one shared id. **The id is new for every run**: the shop's address, the order
	 * id and the run's time. Printess matches linked lines by that id, so an id used again — a
	 * restart, a reorder, a second shop on the same account with the same order number — would
	 * attach the new lines to an old shipment whose count no longer fits, which is what broke
	 * linked reorders on Shopify (merchant, 2026-10-06).
	 *
	 * A run is what is produced together: an order's lines when it is paid, or one line approved
	 * or restarted on its own, which is then a shipment of its own. With fewer than two dropship
	 * lines there is nothing to link.
	 *
	 * @param WC_Order                  $order Order.
	 * @param array<int, WC_Order_Item> $lines Lines produced in this run.
	 * @return array{id: string, count: int, lines: array<int, bool>}|null
	 */
	private function link_for( WC_Order $order, array $lines ): ?array {
		$dropshipped = array();

		foreach ( $lines as $item ) {
			if ( null !== Dropshipping::definition_id( $this->dropshipping->config_for( $item ) ) ) {
				$dropshipped[ $item->get_id() ] = true;
			}
		}

		if ( count( $dropshipped ) < 2 ) {
			return null;
		}

		$now  = microtime( true );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		return array(
			'id'    => sprintf( '%s-%d-%s%03d', $host, $order->get_id(), gmdate( 'YmdHis', (int) $now ), (int) ( ( $now - floor( $now ) ) * 1000 ) ),
			'count' => count( $dropshipped ),
			'lines' => $dropshipped,
		);
	}

	/**
	 * Tells whether a line should be produced now.
	 *
	 * Both halves matter. A line without a save token is an ordinary product. A line that
	 * already has a status has been handled, and handling it again would bill the merchant
	 * twice for one design.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return bool
	 */
	private function qualifies( WC_Order_Item $item ): bool {
		return Order_Line_Data::is_personalized( $item ) && self::STATUS_NONE === $this->status( $item );
	}

	/**
	 * Sends one line to Printess.
	 *
	 * @param WC_Order                           $order Order.
	 * @param WC_Order_Item                      $item  Order line.
	 * @param array{id: string, count: int}|null $link The shipment this line is linked into (step 10).
	 * @return array<string, mixed> The line's state afterwards.
	 */
	public function produce_line( WC_Order $order, WC_Order_Item $item, ?array $link = null ): array {
		$save_token = Order_Line_Data::save_token( $item );

		if ( '' === $save_token ) {
			return $this->state( $item );
		}

		if ( '' === (string) $this->settings->get( Defaults::SERVICE_TOKEN ) ) {
			return $this->fail( $order, $item, __( 'The Printess service token is not configured.', 'printess-editor' ) );
		}

		/*
		 * Claim the line before the call goes out. A payment webhook that arrives twice in
		 * quick succession would otherwise pass the qualification check twice and produce two
		 * jobs, and the second one is a real invoice for a design nobody asked twice for.
		 */
		$body       = $this->produce_body( $order, $item, $save_token );
		$definition = Dropshipping::definition_id( $this->dropshipping->config_for( $item ) );

		if ( null !== $definition ) {
			/*
			 * Step 10: the address record comes first. If Printess does not take it, the line
			 * fails here and nothing is produced — a parcel must never leave without an address
			 * (merchant's decision, 2026-10-06). "Restart production" tries again.
			 */
			try {
				$address_id = $this->dropshipping->address_id( $order );
			} catch ( Throwable $error ) {
				return $this->fail(
					$order,
					$item,
					/* translators: %s: the error Printess returned. */
					sprintf( __( 'The shipping address could not be sent to Printess for dropshipping: %s', 'printess-editor' ), $error->getMessage() )
				);
			}

			$body['dropship'] = $this->dropship_block( $order, $address_id, $definition, $link );

			/*
			 * The block goes under a key of its own. `_printess-dropshipping` keeps version 1's
			 * shape, a bare definition id with 0 for "the template's", so version 1 still reads
			 * the line correctly if the shop switches back (W120).
			 */
			$item->update_meta_data( Meta_Keys::ORDER_DROPSHIP_RECORD, $body['dropship'] );
			$item->update_meta_data( Meta_Keys::ORDER_DROPSHIPPING, (string) max( 0, $definition ) );
			$item->save_meta_data();
		}

		$this->set_status( $order, $item, self::STATUS_IN_PRODUCTION );

		$response = $this->client->post( null !== $definition ? '/dropship/produce' : '/production/produce', $body );

		if ( ! $response->ok() ) {
			return $this->fail( $order, $item, $response->error() );
		}

		$data   = (array) $response->data();
		$job_id = (string) ( $data['jobId'] ?? '' );

		if ( '' === $job_id ) {
			return $this->fail(
				$order,
				$item,
				__( 'Printess did not return a job id for this production request.', 'printess-editor' )
			);
		}

		$item->update_meta_data( Meta_Keys::ORDER_JOB_ID, $job_id );
		$item->delete_meta_data( Meta_Keys::ORDER_PRODUCTION_ERROR );
		$item->save();

		$this->logger->debug(
			'Started production.',
			array(
				'order' => $order->get_id(),
				'line'  => $item->get_id(),
				'job'   => $job_id,
			)
		);

		return $this->state( $item );
	}

	/**
	 * The `dropship` block of a `/dropship/produce` request.
	 *
	 * Callback type 0: results arrive through the job's own `callbackUrl`, as for every other
	 * line (step 09). `data` must be an object.
	 *
	 * `data.shopOrderId` is the order number the dropshipper shows: the email dropshipper prints
	 * it, Siteflow uses it as its order reference. Without it the dropshipper sees no shop order
	 * number at all (W132). A resend goes out under the same number on purpose; the merchant who
	 * needs a new one duplicates the order (reproduce dialog).
	 *
	 * @param WC_Order                           $order      Order.
	 * @param int                                $address_id `dropshipDataId`.
	 * @param int                                $definition Product definition id, or -1 for the template's.
	 * @param array{id: string, count: int}|null $link       The shipment this line is linked into.
	 * @return array<string, mixed>
	 */
	private function dropship_block( WC_Order $order, int $address_id, int $definition, ?array $link ): array {
		$order_number = (string) $order->get_order_number();

		$block = array(
			'dropshipDataId'      => $address_id,
			'productDefinitionId' => $definition,
			'callbackType'        => 0,
			'data'                => '' !== $order_number ? array( 'shopOrderId' => $order_number ) : new \stdClass(),
		);

		if ( null !== $link ) {
			$block['linkedOrderLineItems']   = (int) $link['count'];
			$block['linkedOrderLineItemsId'] = (string) $link['id'];
		}

		return $block;
	}

	/**
	 * Builds the produce request body.
	 *
	 * @param WC_Order      $order      Order.
	 * @param WC_Order_Item $item       Order line.
	 * @param string        $save_token The design.
	 * @return array<string, mixed>
	 */
	private function produce_body( WC_Order $order, WC_Order_Item $item, string $save_token ): array {
		$reference = array(
			'orderId'         => (string) $order->get_id(),
			'orderLineItemId' => (string) $item->get_id(),
		);
		$product   = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
		$product   = $product instanceof \WC_Product ? $product : null;

		/*
		 * Version 1's late form fields come first, under version 1's names, so a template made
		 * for version 1 finds what it binds (Production_Fields, W121). `orderLineItemId` is this
		 * plugin's own and follows.
		 */
		$form = Production_Fields::form( $order, $item, $product ) + $reference;

		$body = array(
			'templateName'    => $save_token,
			'externalOrderId' => (string) $order->get_id(),
			// The line quantity, as version 1 sends it; for "Record count is quantity" that is the
			// record count (merchant's decision, W126).
			'copies'          => max( 1, (int) $item->get_quantity() ),

			// A JSON *string*, not an object. Printess echoes it back in the callback verbatim.
			'meta'            => (string) wp_json_encode( $reference ),
			'callbackUrl'     => Production_Callback_Url::for_line( $order, $item ),
			'origin'          => 'WooCommerce ' . home_url(),

			/*
			 * Late-binding form fields, so a template can print the order reference on the
			 * product itself — a barcode on a packing slip, an order number on a label.
			 */
			'vdp'             => array(
				'data' => $reference + array(
					'lineItemId' => (string) $item->get_id(),
					'sku'        => (string) $form['sku'],
				),
				'form' => $form,
			),
		);

		$print_setting = $this->print_setting( $item );

		// Only when non-empty: an unknown or blank print setting has the job rejected outright.
		if ( '' !== $print_setting ) {
			$body['printSettingsTemplate'] = $print_setting;
		}

		// Version 1's output settings and output files, for the shops that configured them.
		$body += Production_Fields::output( $product, $print_setting );

		$files = Production_Fields::output_files( $product, $form );

		if ( array() !== $files ) {
			$body['outputFiles'] = $files;
		}

		// Version 1 also sent the form as a JSON string; some production setups read it there.
		$body['orderMetaData'] = (string) wp_json_encode( $form );

		/**
		 * Filters the body of a Printess produce request.
		 *
		 * @since 2.0.0
		 *
		 * @param array<string, mixed> $body  Request body.
		 * @param WC_Order             $order Order.
		 * @param WC_Order_Item        $item  Order line.
		 */
		return (array) apply_filters( 'printess_v2_produce_body', $body, $order, $item );
	}

	/**
	 * Resolves the print setting for a line, product first and then the shop default.
	 *
	 * Read now rather than remembered from checkout, so a merchant who fixes a print setting
	 * and restarts gets the fixed one. The product lookup goes through the resolver, which is
	 * what makes a variation fall back to its parent — the bug that produced dropship orders
	 * without dropshipping came from skipping exactly this on the server.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return string
	 */
	private function print_setting( WC_Order_Item $item ): string {
		$product_id = 0;

		if ( method_exists( $item, 'get_variation_id' ) && $item->get_variation_id() > 0 ) {
			$product_id = (int) $item->get_variation_id();
		} elseif ( method_exists( $item, 'get_product_id' ) ) {
			$product_id = (int) $item->get_product_id();
		}

		$setting = $product_id > 0
			? trim( (string) $this->products->get( $product_id, Meta_Keys::PRINT_SETTING ) )
			: '';

		if ( '' !== $setting ) {
			return $setting;
		}

		return trim( (string) $this->settings->get( Defaults::DEFAULT_PRINT_SETTING ) );
	}

	/**
	 * Approves a line that is waiting for it, and produces it.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @return array<string, mixed>
	 * @throws Production_Exception When the line is not waiting for approval.
	 */
	public function approve( WC_Order $order, WC_Order_Item $item ): array {
		/*
		 * Checked on the server, not just hidden in the UI. Without this, a double click or a
		 * replayed request produces a second job for a design that is already in production.
		 */
		if ( self::STATUS_AWAITING_APPROVAL !== $this->status( $item ) ) {
			throw new Production_Exception(
				esc_html__( 'This line is not waiting for approval.', 'printess-editor' )
			);
		}

		$this->clear( $item );

		return $this->produce_line( $order, $item );
	}

	/**
	 * Approves every line of an order that is waiting for approval, as one production run.
	 *
	 * The dropship lines among them are produced together, so they are linked into one shipment
	 * (step 10); approved one by one, each is a run, and a dropship order, of its own (W87).
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, array<string, mixed>> Each approved line's state, by line id.
	 * @throws Production_Exception When no line is waiting for approval.
	 */
	public function approve_all( WC_Order $order ): array {
		$lines = $this->awaiting_approval( $order );

		if ( array() === $lines ) {
			throw new Production_Exception( esc_html__( 'No line of this order is waiting for approval.', 'printess-editor' ) );
		}

		foreach ( $lines as $item ) {
			$this->clear( $item );
		}

		$link   = $this->link_for( $order, $lines );
		$states = array();

		foreach ( $lines as $item ) {
			$states[ $item->get_id() ] = $this->produce_line( $order, $item, isset( $link['lines'][ $item->get_id() ] ) ? $link : null );
		}

		return $states;
	}

	/**
	 * The order's lines waiting for approval.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, WC_Order_Item>
	 */
	public function awaiting_approval( WC_Order $order ): array {
		$lines = array();

		foreach ( $order->get_items() as $item ) {
			if ( Order_Line_Data::is_personalized( $item ) && self::STATUS_AWAITING_APPROVAL === $this->status( $item ) ) {
				$lines[] = $item;
			}
		}

		return $lines;
	}

	/**
	 * Tells whether a line is dropshipped, as things are configured now.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return bool
	 */
	public function is_dropshipped( WC_Order_Item $item ): bool {
		return null !== Dropshipping::definition_id( $this->dropshipping->config_for( $item ) );
	}

	/**
	 * Throws away a line's production state and produces it again.
	 *
	 * Needed more often than it sounds: print files expire, a merchant reprints a damaged
	 * item, or a failed job is retried after the cause is fixed.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @return array<string, mixed>
	 */
	public function restart( WC_Order $order, WC_Order_Item $item ): array {
		$this->clear( $item );

		return $this->produce_line( $order, $item );
	}

	/**
	 * Produces the given lines of an order again, as one production run.
	 *
	 * Each line's previous state is cleared first, whatever it was. The dropship lines among them
	 * are linked into one new shipment (step 10), so "all dropship lines" ships together.
	 *
	 * @param WC_Order                  $order Order.
	 * @param array<int, WC_Order_Item> $lines Lines of that order.
	 * @return array<int, array<string, mixed>> Each line's state, by line id.
	 */
	public function reproduce( WC_Order $order, array $lines ): array {
		foreach ( $lines as $item ) {
			$this->clear( $item );
		}

		$link   = $this->link_for( $order, $lines );
		$states = array();

		foreach ( $lines as $item ) {
			$states[ $item->get_id() ] = $this->produce_line( $order, $item, isset( $link['lines'][ $item->get_id() ] ) ? $link : null );
		}

		return $states;
	}

	/**
	 * The order's personalized lines that are dropshipped, as things are configured now.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, WC_Order_Item>
	 */
	public function dropship_lines( WC_Order $order ): array {
		$lines = array();

		foreach ( $order->get_items() as $item ) {
			if ( Order_Line_Data::is_personalized( $item ) && $this->is_dropshipped( $item ) ) {
				$lines[] = $item;
			}
		}

		return $lines;
	}

	/**
	 * Tells whether a line has been sent to Printess for dropshipping before.
	 *
	 * The `dropship` block is written on the line before the produce call and kept through a
	 * reset, so it is the record that this order number already reached the dropshipper — the
	 * moment to ask whether to send it again under the same number (some dropshippers refuse).
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return bool
	 */
	public function sent_to_dropshipper( WC_Order_Item $item ): bool {
		return array() !== $this->dropship_record( $item );
	}

	/**
	 * Marks a line as waiting for approval without producing anything.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @return void
	 */
	public function hold_for_approval( WC_Order $order, WC_Order_Item $item ): void {
		$this->clear( $item );
		$this->set_status( $order, $item, self::STATUS_AWAITING_APPROVAL );
	}

	/**
	 * Replaces a line's design with one the merchant edited, and resets its production (step 12).
	 *
	 * The line waits for approval afterwards **whatever the approval setting says**: a design
	 * the merchant changed by hand always needs a conscious start. The previous job id goes,
	 * so a callback still on its way for the old design is refused rather than recorded against
	 * the new one. A job already running at Printess is not stopped by this.
	 *
	 * The one exception is a line of an order that is not paid yet and was never handled: it
	 * stays as it is, so the payment produces the edited design like any other.
	 *
	 * Price, quantity and variation are left alone: the order is what the customer paid for.
	 *
	 * @param WC_Order      $order         Order.
	 * @param WC_Order_Item $item          Order line.
	 * @param string        $save_token    The edited design, already validated.
	 * @param string        $thumbnail_url Its thumbnail, already validated; may be empty.
	 * @return array<string, mixed> The line's state afterwards.
	 * @throws Production_Exception When the line has no design to replace.
	 */
	public function replace_design( WC_Order $order, WC_Order_Item $item, string $save_token, string $thumbnail_url ): array {
		$previous = Order_Line_Data::save_token( $item );

		if ( '' === $previous ) {
			throw new Production_Exception( esc_html__( 'This line has no design to replace.', 'printess-editor' ) );
		}

		// The first edit keeps what the customer ordered; later edits must not overwrite it.
		if ( '' === trim( (string) $item->get_meta( Meta_Keys::ORDER_ORIGINAL_SAVE_TOKEN, true ) ) ) {
			$item->update_meta_data( Meta_Keys::ORDER_ORIGINAL_SAVE_TOKEN, $previous );
		}

		$item->update_meta_data( Meta_Keys::ORDER_SAVE_TOKEN, $save_token );

		// No thumbnail is better than the old design's: the product photo shows instead.
		if ( '' !== $thumbnail_url ) {
			$item->update_meta_data( Meta_Keys::ORDER_THUMBNAIL_URL, $thumbnail_url );
		} else {
			$item->delete_meta_data( Meta_Keys::ORDER_THUMBNAIL_URL );
		}

		/*
		 * Version 1's extension date belonged to the old token. The new one was never extended,
		 * and a date that outlives it would offer the customer a reorder that cannot open.
		 */
		$item->delete_meta_data( Meta_Keys::ORDER_VALID_UNTIL );
		$item->save();

		$unpaid = ! in_array( $order->get_status(), $this->paid_statuses(), true );

		if ( ! ( $unpaid && self::STATUS_NONE === $this->status( $item ) ) ) {
			$this->clear( $item );
			$this->set_status( $order, $item, self::STATUS_AWAITING_APPROVAL );
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: order line name, 2: previous save token, 3: new save token. */
				__( 'Printess: the design of “%1$s” was changed in the editor. Previous design: %2$s. New design: %3$s.', 'printess-editor' ),
				$item->get_name(),
				$previous,
				$save_token
			),
			0,
			true
		);

		$this->logger->debug(
			'Replaced the design of an order line.',
			array(
				'order' => $order->get_id(),
				'line'  => $item->get_id(),
			)
		);

		/**
		 * Fires after a merchant replaced the design of an order line (step 12).
		 *
		 * @since 2.0.0
		 *
		 * @param WC_Order_Item $item     Order line, already carrying the new design.
		 * @param WC_Order      $order    Order.
		 * @param string        $previous The save token the line had before.
		 */
		do_action( 'printess_v2_order_design_replaced', $item, $order, $previous );

		return $this->state( $item );
	}

	/**
	 * Asks Printess how a job is doing and applies the answer.
	 *
	 * @param WC_Order      $order Order.
	 * @param WC_Order_Item $item  Order line.
	 * @return array<string, mixed>
	 */
	public function check_status( WC_Order $order, WC_Order_Item $item ): array {
		$job_id = (string) $item->get_meta( Meta_Keys::ORDER_JOB_ID, true );

		if ( '' === $job_id || '' === (string) $this->settings->get( Defaults::SERVICE_TOKEN ) ) {
			// Nothing to ask about; report what is stored rather than inventing an error.
			return $this->state( $item );
		}

		$response = $this->client->post( '/production/status/get', array( 'jobId' => $job_id ) );

		if ( ! $response->ok() ) {
			return $this->fail( $order, $item, $response->error() );
		}

		return $this->apply_result( $order, $item, (array) $response->data() );
	}

	/**
	 * Applies a production result, from the callback or from a status check.
	 *
	 * One function for both, because the two payloads disagree about names and a shop that
	 * handles them separately ends up with two subtly different notions of "finished". The
	 * callback says `isFailure` and `failureDetails`; the status endpoint says `isSuccess`,
	 * `errorDetails` and `isFinalStatus`.
	 *
	 * @param WC_Order             $order   Order.
	 * @param WC_Order_Item        $item    Order line.
	 * @param array<string, mixed> $payload Either payload shape.
	 * @return array<string, mixed>
	 */
	public function apply_result( WC_Order $order, WC_Order_Item $item, array $payload ): array {
		// An explicit "not finished yet" is the one case where nothing is written at all.
		if ( array_key_exists( 'isFinalStatus', $payload ) && ! $payload['isFinalStatus'] ) {
			return $this->state( $item );
		}

		if ( $this->is_success( $payload ) ) {
			$result = (array) ( $payload['result'] ?? array() );

			/*
			 * Version 1's shape: a JSON string with `isFailure` and the files under `result.r`
			 * and `result.p`. Version 1 json_decode()s this key on its order screen, and an array
			 * there is a fatal error once a shop switches back (W120). result() reads both.
			 */
			$item->update_meta_data(
				Meta_Keys::ORDER_RESULT,
				wp_json_encode(
					array(
						'isFailure' => false,
						'result'    => array(
							'r' => $result['r'] ?? array(),
							'p' => $result['p'] ?? array(),
						),
					)
				)
			);
			$item->delete_meta_data( Meta_Keys::ORDER_PRODUCTION_ERROR );
			$item->save();

			$this->set_status( $order, $item, self::STATUS_COMPLETED );

			return $this->state( $item );
		}

		$message = (string) ( $payload['failureDetails'] ?? $payload['errorDetails'] ?? '' );

		return $this->fail(
			$order,
			$item,
			'' !== $message ? $message : __( 'Printess reported a production failure.', 'printess-editor' )
		);
	}

	/**
	 * Reads success out of whichever payload shape arrived.
	 *
	 * @param array<string, mixed> $payload Payload.
	 * @return bool
	 */
	private function is_success( array $payload ): bool {
		if ( array_key_exists( 'isFailure', $payload ) ) {
			return ! $payload['isFailure'];
		}

		if ( array_key_exists( 'isSuccess', $payload ) ) {
			return (bool) $payload['isSuccess'];
		}

		// Neither flag: a result having arrived at all is the only signal left.
		return ! empty( $payload['result'] );
	}

	/**
	 * Returns a line's production status.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return string
	 */
	public function status( WC_Order_Item $item ): string {
		$status = (string) $item->get_meta( Meta_Keys::ORDER_PRODUCTION_STATUS, true );

		if ( self::STATUS_NONE !== $status ) {
			return $status;
		}

		/*
		 * A line produced by version 1 has no status, because version 1 never had one — it
		 * only wrote the job id and, later, the result. Left alone, such a line looks like
		 * "never handled" to the guard above and gets produced a second time the next time the
		 * order changes status. That is a real invoice for a design the merchant already paid
		 * to produce, and it would happen to every order in flight at the moment they switch.
		 *
		 * So the version 1 keys are read as what they mean: a job id is a job, and a result is
		 * a finished one.
		 */
		if ( '' !== (string) $item->get_meta( Meta_Keys::ORDER_JOB_ID, true ) ) {
			$result = $item->get_meta( Meta_Keys::ORDER_RESULT, true );

			if ( empty( $result ) ) {
				return self::STATUS_IN_PRODUCTION;
			}

			/*
			 * Version 1 stored failures in the same place as successes — the whole callback
			 * payload — so a stored result is not by itself good news. Reporting a failed job
			 * as "Produced" would send the merchant looking for files that were never made.
			 */
			$files = $this->result( $item );

			return array() === $files['documents'] && array() === $files['pages']
				? self::STATUS_ERROR
				: self::STATUS_COMPLETED;
		}

		/*
		 * A version 1 line that was never sent: version 1 was waiting for approval, its send
		 * failed, or the order was not paid yet when the shop switched. Version 2 does not
		 * guess which. It waits for the merchant's Approve instead of producing the line by
		 * itself on the next status change, which could be the second job for a design that
		 * version 1 had sent by a path this plugin cannot see. Version 1 writes
		 * `_printess-valid-until` on every line at checkout; this plugin never does.
		 */
		if ( Order_Line_Data::is_personalized( $item ) && $item->meta_exists( Meta_Keys::ORDER_VALID_UNTIL ) ) {
			return self::STATUS_AWAITING_APPROVAL;
		}

		return self::STATUS_NONE;
	}

	/**
	 * Returns everything the order screen needs to redraw one line.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return array<string, mixed>
	 */
	public function state( WC_Order_Item $item ): array {
		return array(
			'status'   => $this->status( $item ),
			'jobId'    => (string) $item->get_meta( Meta_Keys::ORDER_JOB_ID, true ),
			'error'    => $this->error( $item ),
			'result'   => $this->result( $item ),
			'dropship' => $this->dropship_record( $item ),
		);
	}

	/**
	 * What a line was dropshipped with, as sent to Printess (step 10).
	 *
	 * Version 1 stored the product's bare dropshipping id under the same key at checkout, so
	 * only the array this plugin writes when it produces counts.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return array<string, mixed> Empty when the line was not dropshipped by this plugin.
	 */
	private function dropship_record( WC_Order_Item $item ): array {
		$record = $item->get_meta( Meta_Keys::ORDER_DROPSHIP_RECORD, true );

		// Before 2.x (the beta) the block was stored under version 1's key.
		if ( ! is_array( $record ) || array() === $record ) {
			$record = $item->get_meta( Meta_Keys::ORDER_DROPSHIPPING, true );
		}

		return is_array( $record ) && isset( $record['productDefinitionId'] ) ? $record : array();
	}

	/**
	 * Reads why a line failed, in whichever version recorded it.
	 *
	 * Version 1 had no error field: a failed job left the same stored payload a successful one
	 * did, with the reason inside it. "Production failed" with no reason sends a merchant to
	 * support; "Production failed: the template could not be rendered" sends them to the
	 * template.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return string
	 */
	public function error( WC_Order_Item $item ): string {
		$stored = trim( (string) $item->get_meta( Meta_Keys::ORDER_PRODUCTION_ERROR, true ) );

		if ( '' !== $stored ) {
			return $stored;
		}

		$raw = $item->get_meta( Meta_Keys::ORDER_RESULT, true );

		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}

		if ( ! is_array( $raw ) ) {
			return '';
		}

		return trim( (string) ( $raw['failureDetails'] ?? $raw['errorDetails'] ?? '' ) );
	}

	/**
	 * Reads a line's print files, in whichever version wrote them.
	 *
	 * Version 2 stores `{documents, pages}`. **Version 1 stored the entire callback payload,
	 * JSON-encoded into a string**, with the files nested under its `result` key as `r` and
	 * `p`. Without this, an order produced before the merchant switched shows "Produced" and
	 * then no files at all — which is worse than either being right or being obviously wrong,
	 * because the merchant concludes the print files are gone and re-produces the job.
	 *
	 * These files also expire, so an old order may legitimately have links that no longer
	 * resolve. That is what the Restart button is for; it is not a reason to hide them.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return array{documents: array<string, string>, pages: array<int, mixed>}
	 */
	public function result( WC_Order_Item $item ): array {
		$raw = $item->get_meta( Meta_Keys::ORDER_RESULT, true );

		if ( is_string( $raw ) && '' !== $raw ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}

		if ( ! is_array( $raw ) || array() === $raw ) {
			return array(
				'documents' => array(),
				'pages'     => array(),
			);
		}

		// Already this plugin's own shape.
		if ( isset( $raw['documents'] ) || isset( $raw['pages'] ) ) {
			return array(
				'documents' => (array) ( $raw['documents'] ?? array() ),
				'pages'     => (array) ( $raw['pages'] ?? array() ),
			);
		}

		/*
		 * Version 1's shape, or a bare Printess result. `r` maps a document name to its PDF
		 * and `p` lists the page images; both live under `result` in a callback payload and at
		 * the top level in a status response, so both are accepted.
		 */
		$inner = isset( $raw['result'] ) && is_array( $raw['result'] ) ? $raw['result'] : $raw;

		return array(
			'documents' => (array) ( $inner['r'] ?? array() ),
			'pages'     => (array) ( $inner['p'] ?? array() ),
		);
	}

	/**
	 * Records a failure against a line.
	 *
	 * @param WC_Order      $order   Order.
	 * @param WC_Order_Item $item    Order line.
	 * @param string        $message What went wrong, in words a merchant can act on.
	 * @return array<string, mixed>
	 */
	private function fail( WC_Order $order, WC_Order_Item $item, string $message ): array {
		$item->update_meta_data( Meta_Keys::ORDER_PRODUCTION_ERROR, $message );
		$item->save();

		$this->set_status( $order, $item, self::STATUS_ERROR );

		$this->logger->error(
			'A production request failed.',
			array(
				'order' => $order->get_id(),
				'line'  => $item->get_id(),
				'error' => $message,
			)
		);

		return $this->state( $item );
	}

	/**
	 * Clears everything a previous production attempt left behind.
	 *
	 * @param WC_Order_Item $item Order line.
	 * @return void
	 */
	private function clear( WC_Order_Item $item ): void {
		$item->delete_meta_data( Meta_Keys::ORDER_PRODUCTION_STATUS );
		$item->delete_meta_data( Meta_Keys::ORDER_JOB_ID );
		$item->delete_meta_data( Meta_Keys::ORDER_RESULT );
		$item->delete_meta_data( Meta_Keys::ORDER_PRODUCTION_ERROR );
		$item->save();
	}

	/**
	 * Writes a line's production status and lets the rest of the shop know.
	 *
	 * @param WC_Order      $order  Order.
	 * @param WC_Order_Item $item   Order line.
	 * @param string        $status New status.
	 * @return void
	 */
	private function set_status( WC_Order $order, WC_Order_Item $item, string $status ): void {
		$item->update_meta_data( Meta_Keys::ORDER_PRODUCTION_STATUS, $status );
		$item->save();

		/**
		 * Fires after a line's Printess production status changes.
		 *
		 * @since 2.0.0
		 *
		 * @param string        $status New status.
		 * @param WC_Order_Item $item   Order line.
		 * @param WC_Order      $order  Order.
		 */
		do_action( 'printess_v2_production_status_changed', $status, $item, $order );
	}

	/**
	 * The order statuses that mean the shop has been paid.
	 *
	 * @return string[]
	 */
	private function paid_statuses(): array {
		/**
		 * Filters the order statuses that start production.
		 *
		 * @since 2.0.0
		 *
		 * @param string[] $statuses Status slugs, without the `wc-` prefix.
		 */
		return array_map( 'sanitize_key', (array) apply_filters( 'printess_v2_paid_statuses', array( 'processing', 'completed' ) ) );
	}
}
