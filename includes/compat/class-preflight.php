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
 * The pre-flight check: what a switch to version 2 changes for this shop.
 */

namespace Printess\EditorV2\Compat;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Engine\Engine;
use Printess\EditorV2\Product\Preselected_Fields;
use WC_Order;
use WP_Query;

/**
 * One check per thing version 2 does not do the way version 1 did, run against this shop's data.
 *
 * Each check returns `ok`, `info`, `warning` or `blocker`, a title, a sentence, and up to ten
 * links to what it found. A blocker is a feature whose loss changes prices, production data or a
 * customer's data; the Engine screen asks for an explicit "switch anyway" while one is listed.
 * Everything else is said, not prevented.
 *
 * Runs on the Engine screen only (admin, manage_woocommerce), in either engine, so it must work
 * on version 1's minimums. Nothing here writes.
 */
final class Preflight {

	/**
	 * Most links listed per check.
	 */
	private const LINKS = 10;

	/**
	 * Most open orders looked at for lines in flight.
	 */
	private const ORDERS = 200;

	/**
	 * Runs every check.
	 *
	 * @return array<int, array{id: string, status: string, title: string, detail: string, links: array<int, array{0: string, 1: string}>}>
	 */
	public function run(): array {
		$checks = array_merge(
			array( $this->requirements() ),
			$this->product_settings(),
			array( $this->saved_designs(), $this->in_flight(), $this->unconfigured_dropshipping() ),
			$this->shop_options(),
			array( $this->code_references() )
		);

		return array_values( array_filter( $checks ) );
	}

	/**
	 * Whether any check is a blocker.
	 *
	 * @param array<int, array<string, mixed>> $checks From run().
	 * @return bool
	 */
	public static function has_blockers( array $checks ): bool {
		return array() !== array_filter( $checks, static fn( $check ) => 'blocker' === $check['status'] );
	}

	/**
	 * WordPress and WooCommerce versions.
	 *
	 * @return array<string, mixed>
	 */
	private function requirements(): array {
		$missing = Engine::v2_requirements_missing();

		return self::check(
			'requirements',
			array() === $missing ? 'ok' : 'blocker',
			__( 'WordPress and WooCommerce', 'printess-editor' ),
			array() === $missing
				/* translators: 1: WordPress version, 2: WooCommerce version. */
				? sprintf( __( 'Version 2 needs WordPress %1$s and WooCommerce %2$s or newer. This shop has them.', 'printess-editor' ), Engine::MIN_WP, PRINTESS_V2_MIN_WC )
				: __( 'Version 2 cannot run on this shop until WordPress or WooCommerce is updated; see above.', 'printess-editor' )
		);
	}

	/**
	 * Product settings of version 1 that version 2 does not have.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function product_settings(): array {
		$settings = array(
			'printess_custom_formfield_mappings' => array( 'blocker', __( 'Form field mappings', 'printess-editor' ), __( 'Version 1 renamed form fields for these products. Version 2 does not; rename the fields in the templates to the product\'s attribute names before switching.', 'printess-editor' ) ),
		);
		$checks   = array();

		foreach ( $settings as $key => list( $status, $title, $detail ) ) {
			// Every one of these is text, in use when not empty.
			$found = self::products_with(
				$key,
				array(
					'value'   => '',
					'compare' => '!=',
				)
			);

			if ( 0 === $found['count'] ) {
				continue;
			}

			$checks[] = self::check( $key, $status, $title, self::counted( $detail, $found['count'] ), $found['links'] );
		}

		$classic = self::products_with( 'printess_ui_version', array( 'value' => 'classical' ) );

		if ( $classic['count'] > 0 ) {
			$checks[] = self::check(
				'printess_ui_version',
				'info',
				__( 'Deprecated iframe editor', 'printess-editor' ),
				self::counted( __( 'These products use version 1\'s old iframe editor. Version 2 opens every product in the panel editor, which looks different.', 'printess-editor' ), $classic['count'] ),
				$classic['links']
			);
		}

		return $checks;
	}

	/**
	 * Saved designs: how long they live under each version (P88).
	 *
	 * Version 1 kept its designs in its own table until each row's `valid_until`, often a year.
	 * Version 2 lists those rows until then (Legacy_Designs), but a design saved under version 2
	 * lives at Printess, as long as the lifetime set in the Printess account. The merchant must
	 * know before switching.
	 *
	 * Also the two lifetimes version 1 set in its own settings ("Saved Design lifetime", "Ordered
	 * Design lifetime"), which version 2 does not have: under version 2 the Printess account portal
	 * decides how long save tokens and saved designs live (merchant, prompt 142).
	 *
	 * @return array<string, mixed>
	 */
	private function saved_designs(): array {
		global $wpdb;

		$rows = null;
		$name = esc_sql( $wpdb->prefix . 'printess_saved_designs' );

		// Version 1's own table: no WordPress API reads it. Admin only, once per screen.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Version 1's custom table; see PITFALLS W124.
		if ( $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Version 1's custom table, its name from $wpdb->prefix; see PITFALLS W124.
			$rows = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS designs, COUNT(DISTINCT customer_id) AS customers, MAX(valid_until) AS latest FROM {$name} WHERE valid_until > %s", current_time( 'mysql', true ) ) );
		}

		$designs = $rows ? (int) $rows->designs : 0;

		$lifetime = static function ( string $option ): string {
			$days = (int) get_option( $option, 30 );

			/* translators: %d: number of days. */
			return $days <= 0 ? __( 'unlimited', 'printess-editor' ) : sprintf( _n( '%d day', '%d days', $days, 'printess-editor' ), $days );
		};

		// Every version 1 shop had these two settings, with or without saved designs.
		$detail = sprintf(
			/* translators: 1: e.g. "30 days", 2: e.g. "365 days". */
			__( 'Version 1 set how long designs live in its own settings: saved designs %1$s, ordered designs %2$s. Version 2 has no such settings: how long new save tokens and ordered designs are kept, and how long saved designs stay in your customers\' accounts, is set in your Printess account portal. Check it there before switching.', 'printess-editor' ),
			$lifetime( 'printess_saved_design_lifetime' ),
			$lifetime( 'printess_ordered_design_lifetime' )
		);

		if ( $designs > 0 ) {
			$detail = sprintf(
				/* translators: 1: e.g. "3 saved designs of 1 customer", 2: date of the last one to expire. */
				__( '%1$s stay in the customers\' "Saved designs" until their own expiry (the last on %2$s); they can open them as before. Saving one again in the editor makes it a version 2 design.', 'printess-editor' ),
				sprintf(
					/* translators: 1: number of designs, 2: "1 customer" or "n customers". */
					_n( '%1$d saved design of %2$s', '%1$d saved designs of %2$s', $designs, 'printess-editor' ),
					$designs,
					/* translators: %d: number of customers. */
					sprintf( _n( '%d customer', '%d customers', (int) $rows->customers, 'printess-editor' ), (int) $rows->customers )
				),
				date_i18n( (string) get_option( 'date_format' ), (int) strtotime( (string) $rows->latest ) )
			) . ' ' . $detail;
		}

		return self::check( 'saved_designs', 'warning', __( 'How long designs are kept', 'printess-editor' ), $detail );
	}

	/**
	 * Version 1 order lines that are still running or waiting.
	 *
	 * @return array<string, mixed>
	 */
	private function in_flight(): array {
		$running = 0;
		$waiting = 0;
		$links   = array();
		$orders  = wc_get_orders(
			array(
				'status' => array( 'pending', 'on-hold', 'processing' ),
				'limit'  => self::ORDERS,
				'return' => 'objects',
			)
		);

		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}

			$found = false;

			foreach ( $order->get_items() as $item ) {
				if ( '' === (string) $item->get_meta( '_printess-save-token', true ) || ! $item->meta_exists( '_printess-valid-until' ) || '' !== (string) $item->get_meta( '_printess-production-status', true ) ) {
					continue;
				}

				$found = true;

				if ( '' === (string) $item->get_meta( '_printess-job-id', true ) ) {
					++$waiting;
				} elseif ( '' === (string) $item->get_meta( '_printess-result', true ) ) {
					++$running;
				}
			}

			if ( $found && count( $links ) < self::LINKS ) {
				$links[] = array( $order->get_order_number(), $order->get_edit_order_url() );
			}
		}

		return self::check(
			'in_flight',
			0 === $running + $waiting ? 'ok' : 'info',
			__( 'Orders in progress', 'printess-editor' ),
			sprintf(
				/* translators: 1: lines in production, 2: lines not sent yet. */
				__( '%1$d version 1 lines are in production and %2$d were not sent yet. Version 2 takes the results of the first, and holds the second for your Approve on the order screen.', 'printess-editor' ),
				$running,
				$waiting
			),
			$links
		);
	}

	/**
	 * Personalized products whose dropshipping setting was never saved in version 1 (W115).
	 *
	 * @return array<string, mixed>|null
	 */
	private function unconfigured_dropshipping(): ?array {
		$found = self::query(
			array(
				'relation' => 'AND',
				array(
					'key'     => 'printess_template',
					'value'   => '',
					'compare' => '!=',
				),
				array(
					'key'     => 'printess_dropshipping',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_printess_v2_dropshipping',
					'compare' => 'NOT EXISTS',
				),
			)
		);

		if ( 0 === $found['count'] ) {
			return null;
		}

		return self::check(
			'unconfigured_dropshipping',
			'info',
			__( 'Products without a dropshipping setting', 'printess-editor' ),
			self::counted( __( 'Version 1 sent these to dropshipping with the template\'s product definition (or the shop\'s override). Version 2 uses its shop default for them; check it on the Production tab.', 'printess-editor' ), $found['count'] ),
			$found['links']
		);
	}

	/**
	 * Shop settings of version 1 that version 2 does not have, where they are in use.
	 *
	 * Every storefront option version 1 had is taken over at the switch since W133–W137 (the
	 * Engine screen lists them with the other settings), so only the user fields are left
	 * here: they are taken over too, but not all of them can be.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function shop_options(): array {
		return $this->user_fields();
	}

	/**
	 * Version 1's "Push user fields" and ACF fields: what the switch takes over (W131).
	 *
	 * They become "Form fields for every product" on the Editor tab. `all` is not taken over,
	 * and neither is an entry that cannot be resolved (an ACF label while ACF is off).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function user_fields(): array {
		$raw = (string) get_option( 'printess_user_fields', '' );

		if ( '' === trim( $raw ) ) {
			return array();
		}

		$read   = Preselected_Fields::read_v1( $raw, get_option( 'printess_acf_field_mapping', '' ), 'on' === get_option( 'printess_use_acf_name_instead_of_label', '' ) );
		$checks = array();

		if ( $read['all'] ) {
			$checks[] = self::check(
				'printess_user_fields_all',
				'warning',
				__( 'Customer data in the editor: “all”', 'printess-editor' ),
				__( 'Version 1 pushed every customer field and every ACF user field to every template (“Push user fields: all”). Version 2 ignores “all”: it pushes only the fields listed under “Form fields for every product” on the Editor tab. Add the ones your templates use there, choosing from the customer and ACF variables.', 'printess-editor' )
			);
		}

		if ( array() !== $read['skipped'] ) {
			$checks[] = self::check(
				'printess_user_fields_skipped',
				'warning',
				__( 'Customer data in the editor: not taken over', 'printess-editor' ),
				sprintf(
					/* translators: %s: comma-separated entries of version 1's "Push user fields". */
					__( 'These entries of “Push user fields” are neither a customer field nor an ACF user field version 2 can find: %s. With labels (not names), ACF fields are found only while Advanced Custom Fields is active. Add them under “Form fields for every product” on the Editor tab after switching.', 'printess-editor' ),
					implode( ', ', $read['skipped'] )
				)
			);
		}

		if ( array() !== $read['rows'] ) {
			$checks[] = self::check(
				'printess_user_fields',
				'info',
				__( 'Customer data in the editor', 'printess-editor' ),
				sprintf(
					/* translators: %s: comma-separated form field names. */
					__( 'Taken over as “Form fields for every product” on the Editor tab, with the same form field names: %s. They are filled for logged-in shoppers, as in version 1.', 'printess-editor' ),
					implode( ', ', array_column( $read['rows'], 'name' ) )
				)
			);
		}

		return $checks;
	}

	/**
	 * Theme and must-use plugin code that talks to version 1.
	 *
	 * @return array<string, mixed>
	 */
	private function code_references(): array {
		$needles = array( 'printessGlobalConfig', 'showPrintessEditor', 'printessWooEditor', "'printess:", '"printess:', 'PrintessAdminSettings', 'PrintessApi', 'PrintessProductHelpers', 'printess_get_' );
		$hits    = array();
		$roots   = array_unique( array_filter( array( get_stylesheet_directory(), get_template_directory(), defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : '' ) ) );

		foreach ( $roots as $root ) {
			foreach ( self::files( $root ) as $file ) {
				$contents = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file, read to search it.

				foreach ( $needles as $needle ) {
					if ( false !== strpos( $contents, $needle ) ) {
						$hits[] = array( str_replace( ABSPATH, '', $file ) . ' (' . trim( $needle, '\'"' ) . ')', '' );
						break;
					}
				}

				if ( count( $hits ) >= self::LINKS ) {
					break 2;
				}
			}
		}

		return self::check(
			'code',
			array() === $hits ? 'ok' : 'warning',
			__( 'Customizations in the theme', 'printess-editor' ),
			array() === $hits
				? __( 'Neither the theme nor a must-use plugin calls version 1\'s code.', 'printess-editor' )
				: __( 'These files call version 1\'s scripts or functions, which do not exist under version 2. Check what they do before switching.', 'printess-editor' ),
			$hits
		);
	}

	/**
	 * PHP and JavaScript files under a directory, skipping dependencies; at most 2000.
	 *
	 * @param string $root Directory.
	 * @return string[]
	 */
	private static function files( string $root ): array {
		if ( ! is_dir( $root ) ) {
			return array();
		}

		$files    = array();
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS ),
				static fn( \SplFileInfo $file ): bool => ! ( $file->isDir() && in_array( $file->getFilename(), array( 'node_modules', 'vendor', '.git' ), true ) )
			)
		);

		foreach ( $iterator as $file ) {
			if ( $file->isFile() && in_array( strtolower( $file->getExtension() ), array( 'php', 'js' ), true ) && $file->getSize() < 1048576 ) {
				$files[] = $file->getPathname();
			}

			if ( count( $files ) >= 2000 ) {
				break;
			}
		}

		return $files;
	}

	/**
	 * Products and variations with a meta value, counted, and the first few linked.
	 *
	 * @param string               $key    Meta key.
	 * @param array<string, mixed> $clause Further clause fields (value, compare).
	 * @return array{count: int, links: array<int, array{0: string, 1: string}>}
	 */
	private static function products_with( string $key, array $clause ): array {
		// Only personalized products: on a plain product version 1 never read these settings.
		return self::query(
			array(
				'relation' => 'AND',
				array( 'key' => $key ) + $clause,
				array(
					'key'     => 'printess_template',
					'value'   => '',
					'compare' => '!=',
				),
			)
		);
	}

	/**
	 * Runs a product meta query.
	 *
	 * @param array<int|string, mixed> $meta_query Meta query.
	 * @return array{count: int, links: array<int, array{0: string, 1: string}>}
	 */
	private static function query( array $meta_query ): array {
		$query = new WP_Query(
			array(
				'post_type'      => array( 'product', 'product_variation' ),
				'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'fields'         => 'ids',
				'posts_per_page' => self::LINKS,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin only, on the Engine screen; see PITFALLS W124.
				'meta_query'     => $meta_query,
			)
		);
		$links = array();

		foreach ( $query->posts as $id ) {
			$parent  = (int) wp_get_post_parent_id( (int) $id );
			$links[] = array( (string) get_the_title( (int) $id ), (string) get_edit_post_link( $parent > 0 ? $parent : (int) $id, 'raw' ) );
		}

		return array(
			'count' => (int) $query->found_posts,
			'links' => $links,
		);
	}

	/**
	 * Appends "(n products)" to a sentence.
	 *
	 * @param string $detail Sentence.
	 * @param int    $count  Products.
	 * @return string
	 */
	private static function counted( string $detail, int $count ): string {
		/* translators: %d: number of products. */
		return $detail . ' ' . sprintf( _n( '(%d product)', '(%d products)', $count, 'printess-editor' ), $count );
	}

	/**
	 * One check's result.
	 *
	 * @param string                                  $id     Check id.
	 * @param string                                  $status ok, info, warning or blocker.
	 * @param string                                  $title  Title.
	 * @param string                                  $detail Sentence.
	 * @param array<int, array{0: string, 1: string}> $links  Label and URL; URL may be empty.
	 * @return array<string, mixed>
	 */
	private static function check( string $id, string $status, string $title, string $detail, array $links = array() ): array {
		return array(
			'id'     => $id,
			'status' => $status,
			'title'  => $title,
			'detail' => $detail,
			'links'  => $links,
		);
	}
}
