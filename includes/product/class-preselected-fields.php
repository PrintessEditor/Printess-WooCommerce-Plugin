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
 * Preselected form field values: stored rows, and how each one resolves.
 */

namespace Printess\EditorV2\Product;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use WC_Customer;
use WC_Product;

/**
 * The form field values a merchant presets for a product, beyond what its variation decides.
 *
 * Stored under {@see Meta_Keys::FORM_FIELDS} as a list of rows:
 *
 *     [ { name, value }, { name, value, source: "variable", variable } ]
 *
 * A missing `source` means a fixed value. For a variable row, `value` is the **fallback**,
 * used whenever the variable cannot be resolved: a guest, an empty profile field, a product
 * without that property.
 *
 * Resolution is split in two on purpose, along the line a full-page cache draws:
 *
 * - {@see public_rows()} resolves everything that is the same for every visitor — fixed values
 *   and product properties — and may go into the page;
 * - {@see resolve_customer()} resolves the shopper's own name and addresses, and is only ever
 *   answered by an uncached request. A cached product page carrying one visitor's address to
 *   the next is the classic way this feature leaks personal data (pitfall P30); version 1 and
 *   the Shopware reference both put it in the page.
 */
final class Preselected_Fields {

	/**
	 * Prefix of a variable that reads a product property.
	 */
	public const PROPERTY_PREFIX = 'property.';

	/**
	 * Prefix of a variable that reads one of the customer's Advanced Custom Fields user fields,
	 * by the field's name (W131).
	 */
	public const ACF_PREFIX = 'acf.';

	/**
	 * The shopper variables a row can read, in the order the picker offers them.
	 */
	public const CUSTOMER_VARIABLES = array(
		'customer.firstName',
		'customer.lastName',
		'customer.fullName',
		'customer.email',
		'customer.customerNumber',
		'customer.company',
		'billingAddress.street',
		'billingAddress.zipcode',
		'billingAddress.city',
		'billingAddress.country',
		'shippingAddress.street',
		'shippingAddress.zipcode',
		'shippingAddress.city',
		'shippingAddress.country',

		// Version 1's "Push user fields" had these too (W131).
		'customer.displayName',
		'customer.description',
		'billingAddress.firstName',
		'billingAddress.lastName',
		'billingAddress.company',
		'billingAddress.email',
		'billingAddress.phone',
		'billingAddress.address1',
		'billingAddress.address2',
		'billingAddress.state',
		'billingAddress.countryCode',
		'shippingAddress.firstName',
		'shippingAddress.lastName',
		'shippingAddress.company',
		'shippingAddress.phone',
		'shippingAddress.address1',
		'shippingAddress.address2',
		'shippingAddress.state',
		'shippingAddress.countryCode',
	);

	/**
	 * Version 1's "Push user fields" keys: the form field it filled, and the variable that reads
	 * the same value (`printess_get_custom_formfields()`). The `client*` keys were aliases.
	 */
	public const V1_USER_FIELDS = array(
		'email'             => array( 'eMail', 'customer.email' ),
		'displayname'       => array( 'Displayname', 'customer.displayName' ),
		'firstname'         => array( 'Firstname', 'customer.firstName' ),
		'lastname'          => array( 'Lastname', 'customer.lastName' ),
		'description'       => array( 'Description', 'customer.description' ),
		'billingfirstname'  => array( 'BillingFirstname', 'billingAddress.firstName' ),
		'billinglastname'   => array( 'BillingLastname', 'billingAddress.lastName' ),
		'billingcompany'    => array( 'BillingCompany', 'billingAddress.company' ),
		'billingemail'      => array( 'BillingEmail', 'billingAddress.email' ),
		'billingphone'      => array( 'BillingPhone', 'billingAddress.phone' ),
		'billingcity'       => array( 'BillingCity', 'billingAddress.city' ),
		'billingstate'      => array( 'BillingState', 'billingAddress.state' ),
		'billingpostcode'   => array( 'BillingPostcode', 'billingAddress.zipcode' ),
		'billingcountry'    => array( 'BillingCountry', 'billingAddress.countryCode' ),
		'billingaddress1'   => array( 'BillingAddress1', 'billingAddress.address1' ),
		'billingaddress2'   => array( 'BillingAddress2', 'billingAddress.address2' ),
		'clientfirstname'   => array( 'ClientFirstname', 'customer.firstName' ),
		'clientlastname'    => array( 'ClientLastname', 'customer.lastName' ),
		'clientcompany'     => array( 'ClientCompany', 'billingAddress.company' ),
		'clientemail'       => array( 'ClientEmail', 'customer.email' ),
		'clientphone'       => array( 'ClientPhone', 'billingAddress.phone' ),
		'clientcity'        => array( 'ClientCity', 'billingAddress.city' ),
		'clientstate'       => array( 'ClientState', 'billingAddress.state' ),
		'clientpostcode'    => array( 'ClientPostcode', 'billingAddress.zipcode' ),
		'clientcountry'     => array( 'ClientCountry', 'billingAddress.countryCode' ),
		'clientaddress1'    => array( 'ClientAddress1', 'billingAddress.address1' ),
		'clientaddress2'    => array( 'ClientAddress2', 'billingAddress.address2' ),
		'shippingfirstname' => array( 'ShippingFirstname', 'shippingAddress.firstName' ),
		'shippinglastname'  => array( 'ShippingLastname', 'shippingAddress.lastName' ),
		'shippingcompany'   => array( 'ShippingCompany', 'shippingAddress.company' ),
		'shippingphone'     => array( 'ShippingPhone', 'shippingAddress.phone' ),
		'shippingcity'      => array( 'ShippingCity', 'shippingAddress.city' ),
		'shippingstate'     => array( 'ShippingState', 'shippingAddress.state' ),
		'shippingpostcode'  => array( 'ShippingPostcode', 'shippingAddress.zipcode' ),
		'shippingcountry'   => array( 'ShippingCountry', 'shippingAddress.countryCode' ),
		'shippingaddress1'  => array( 'ShippingAddress1', 'shippingAddress.address1' ),
		'shippingaddress2'  => array( 'ShippingAddress2', 'shippingAddress.address2' ),
	);

	/**
	 * Most rows a product may carry. Far beyond any real template; a bound, not a feature.
	 */
	private const MAX_ROWS = 50;

	/**
	 * Longest name or value kept, matching what a staged design may carry back.
	 */
	private const MAX_LENGTH = 1024;

	/**
	 * Product settings resolver.
	 *
	 * @var Product_Settings
	 */
	private Product_Settings $products;

	/**
	 * Attribute reader.
	 *
	 * @var Option_Map
	 */
	private Option_Map $options;

	/**
	 * Shop settings, for the rows every product gets; null leaves them out.
	 *
	 * @var Settings|null
	 */
	private ?Settings $settings;

	/**
	 * Builds the resolver.
	 *
	 * @param Product_Settings $products Product settings resolver.
	 * @param Option_Map       $options  Attribute reader.
	 * @param Settings|null    $settings Shop settings, for the shop-wide rows (W131).
	 */
	public function __construct( Product_Settings $products, Option_Map $options, ?Settings $settings = null ) {
		$this->products = $products;
		$this->options  = $options;
		$this->settings = $settings;
	}

	/**
	 * Normalizes rows from any source — the product screen, stored meta, an import.
	 *
	 * Unknown variables are dropped rather than kept as text: a row that silently never
	 * resolves is worse than no row, because the merchant believes it works. Rows without a
	 * name are dropped; a fixed row with an empty value is kept, because "clear this field" is
	 * a legitimate thing to preset.
	 *
	 * @param mixed $raw Decoded rows.
	 * @return array<int, array{name: string, value: string, source?: string, variable?: string}>
	 */
	public function sanitize( $raw ): array {
		return self::sanitize_rows( $raw );
	}

	/**
	 * {@see sanitize()} without an instance, for the shop-wide rows in the settings (W131).
	 *
	 * @param mixed $raw Decoded rows.
	 * @return array<int, array{name: string, value: string, source?: string, variable?: string}>
	 */
	public static function sanitize_rows( $raw ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$rows = array();

		foreach ( $raw as $row ) {
			if ( ! is_array( $row ) || count( $rows ) >= self::MAX_ROWS ) {
				continue;
			}

			$name  = self::clip( sanitize_text_field( (string) ( $row['name'] ?? '' ) ) );
			$value = self::clip( sanitize_textarea_field( (string) ( $row['value'] ?? '' ) ) );

			if ( '' === $name ) {
				continue;
			}

			$clean = array(
				'name'  => $name,
				'value' => $value,
			);

			if ( 'variable' === ( $row['source'] ?? '' ) ) {
				$variable = self::variable( (string) ( $row['variable'] ?? '' ) );

				if ( '' === $variable ) {
					continue;
				}

				$clean['source']   = 'variable';
				$clean['variable'] = $variable;
			}

			$rows[] = $clean;
		}

		return $rows;
	}

	/**
	 * Splits off the rows that are named like one of the product's variant options.
	 *
	 * A variant option always wins, because it decides what is actually bought; a preset
	 * value for the same field would either be overwritten or, worse, disagree with the cart.
	 * The match is exact, as the editor's own is (pitfall P13: no heuristics).
	 *
	 * @param array<int, array<string, string>> $rows        Sanitized rows.
	 * @param string[]                          $group_names Default-language option group names.
	 * @return array{0: array<int, array<string, string>>, 1: string[], 2: array<int, array<string, string>>} Kept rows, rejected names, rejected rows.
	 */
	public function split_collisions( array $rows, array $group_names ): array {
		$kept     = array();
		$rejected = array();
		$refused  = array();

		foreach ( $rows as $row ) {
			if ( in_array( $row['name'], $group_names, true ) ) {
				$rejected[] = $row['name'];
				$refused[]  = $row;
				continue;
			}

			$kept[] = $row;
		}

		return array( $kept, array_values( array_unique( $rejected ) ), $refused );
	}

	/**
	 * The rows that apply to a product, with variation to parent fallback.
	 *
	 * @param int $product_id Product or variation id.
	 * @return array<int, array<string, string>>
	 */
	public function rows( int $product_id ): array {
		$own = $this->sanitize( $this->products->get_array( $product_id, Meta_Keys::FORM_FIELDS ) );

		if ( null === $this->settings ) {
			return $own;
		}

		/*
		 * The shop-wide rows come first; a product's own row of the same name replaces one
		 * (W131). They are sent whether or not the template has the field, as version 1 sent its
		 * user fields: the editor ignores a name its template does not have.
		 */
		$names  = array_column( $own, 'name' );
		$global = array_values(
			array_filter(
				self::sanitize_rows( $this->settings->get( Defaults::GLOBAL_FORM_FIELDS ) ),
				static fn( array $row ): bool => ! in_array( $row['name'], $names, true )
			)
		);

		return array_merge( $global, $own );
	}

	/**
	 * Resolves what is the same for every visitor, for the product page configuration.
	 *
	 * Each entry is `{name, value}`; a shopper variable also carries `variable`, with its
	 * fallback as the value, for the browser to resolve through the uncached endpoint.
	 * A value is `null` when nothing is left to send — the browser skips it rather than
	 * sending an empty string, which would clear whatever the template has as its default.
	 *
	 * @param WC_Product $product Product being rendered.
	 * @return array<int, array{name: string, value: string|null, variable?: string}>
	 */
	public function public_rows( WC_Product $product ): array {
		list( $rows ) = $this->split_collisions( $this->rows( $product->get_id() ), $this->options->group_names( $product ) );

		$public = array();

		foreach ( $rows as $row ) {
			$variable = $row['variable'] ?? '';
			$fallback = $this->present( $row['value'] );

			if ( '' === $variable ) {
				// A fixed empty value is a deliberate "clear", and is sent as such.
				$public[] = array(
					'name'  => $row['name'],
					'value' => $row['value'],
				);
				continue;
			}

			if ( 0 === strpos( $variable, self::PROPERTY_PREFIX ) ) {
				$value = $this->options->property_value( $product, substr( $variable, strlen( self::PROPERTY_PREFIX ) ) );

				$public[] = array(
					'name'  => $row['name'],
					'value' => null !== $value ? $value : $fallback,
				);
				continue;
			}

			$public[] = array(
				'name'     => $row['name'],
				'value'    => $fallback,
				'variable' => $variable,
			);
		}

		return $public;
	}

	/**
	 * Tells whether any row needs the shopper's own data.
	 *
	 * @param array<int, array<string, mixed>> $public_rows Rows from public_rows().
	 * @return bool
	 */
	public static function needs_customer( array $public_rows ): bool {
		foreach ( $public_rows as $row ) {
			if ( isset( $row['variable'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolves every shopper variable for one user.
	 *
	 * Only non-empty values are returned; an absent key is what tells the browser to use the
	 * row's fallback. A guest resolves to nothing at all.
	 *
	 * The user's own profile is read, never the session: a guest's half-typed checkout address
	 * is not something to print onto a product.
	 *
	 * @param int $user_id User id; 0 for a guest.
	 * @return array<string, string>
	 */
	public static function resolve_customer( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return array();
		}

		$customer = new WC_Customer( $user_id );
		$values   = array();

		foreach ( self::CUSTOMER_VARIABLES as $variable ) {
			$value = self::customer_value( $customer, $variable );

			/**
			 * Filters one resolved shopper variable.
			 *
			 * The place to map `customer.customerNumber` to an ERP number, for example; by
			 * default it is the WordPress user id, as WooCommerce has no customer number.
			 *
			 * @since 2.0.0
			 *
			 * @param string      $value    Resolved value; empty means "use the fallback".
			 * @param string      $variable Variable, e.g. `customer.firstName`.
			 * @param WC_Customer $customer Customer.
			 */
			$value = trim( (string) apply_filters( 'printess_v2_customer_variable', $value, $variable, $customer ) );

			if ( '' !== $value ) {
				$values[ $variable ] = $value;
			}
		}

		foreach ( self::acf_values( $user_id ) as $variable => $value ) {
			/** This filter is documented above. */
			$value = trim( (string) apply_filters( 'printess_v2_customer_variable', $value, $variable, $customer ) );

			if ( '' !== $value ) {
				$values[ $variable ] = $value;
			}
		}

		return $values;
	}

	/**
	 * The customer's Advanced Custom Fields user fields, as `acf.<name>` => text (W131).
	 *
	 * Text, numbers and yes/no as they are; a list of plain values (checkboxes, a multiple
	 * select) joined with ", "; an image or a file field as its URL, whatever ACF's return format
	 * (array, attachment id or URL), so the browser can import it into the editor (W138).
	 * Anything else is left out: relationships, groups.
	 *
	 * @param int $user_id User id.
	 * @return array<string, string>
	 */
	public static function acf_values( int $user_id ): array {
		if ( $user_id <= 0 || ! function_exists( 'get_field_objects' ) ) {
			return array();
		}

		$fields = get_field_objects( 'user_' . $user_id );
		$values = array();

		foreach ( is_array( $fields ) ? $fields : array() as $field ) {
			$name = is_array( $field ) ? (string) ( $field['name'] ?? '' ) : '';
			$raw  = is_array( $field ) ? ( $field['value'] ?? null ) : null;

			if ( 1 !== preg_match( '/^[A-Za-z0-9_-]{1,200}$/', $name ) ) {
				continue;
			}

			if ( in_array( (string) ( $field['type'] ?? '' ), array( 'image', 'file' ), true ) ) {
				$raw = self::attachment_url( $raw );
			}

			// ACF answers `false` for "nothing" in several field types; only a True / False field means it.
			if ( is_bool( $raw ) ) {
				if ( 'true_false' !== ( $field['type'] ?? '' ) ) {
					continue;
				}

				$raw = $raw ? '1' : '0';
			}

			if ( is_array( $raw ) && array() !== $raw && array_is_list( $raw ) && count( $raw ) === count( array_filter( $raw, 'is_scalar' ) ) ) {
				$raw = implode( ', ', array_map( 'strval', $raw ) );
			}

			if ( is_scalar( $raw ) ) {
				$values[ self::ACF_PREFIX . $name ] = (string) $raw;
			}
		}

		return $values;
	}

	/**
	 * The URL of an ACF image or file field's value, in any of its return formats (W138).
	 *
	 * @param mixed $raw The field's value: an array with `url`, an attachment id, or a URL.
	 * @return string Empty when there is none.
	 */
	private static function attachment_url( $raw ): string {
		if ( is_array( $raw ) ) {
			return isset( $raw['url'] ) && is_string( $raw['url'] ) ? $raw['url'] : ( isset( $raw['ID'] ) ? self::attachment_url( (int) $raw['ID'] ) : '' );
		}

		if ( is_int( $raw ) || ( is_string( $raw ) && ctype_digit( $raw ) ) ) {
			$url = wp_get_attachment_url( (int) $raw );

			return is_string( $url ) ? $url : '';
		}

		return is_string( $raw ) ? $raw : '';
	}

	/**
	 * The Advanced Custom Fields fields shown on a user's profile, as name => label (W131).
	 *
	 * The field groups whose location rules name a user form or role. Empty when ACF is not active.
	 *
	 * @return array<string, string>
	 */
	public static function acf_user_fields(): array {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
			return array();
		}

		$fields = array();

		foreach ( (array) acf_get_field_groups() as $group ) {
			$for_users = false;

			foreach ( (array) ( $group['location'] ?? array() ) as $rules ) {
				foreach ( (array) $rules as $rule ) {
					if ( is_array( $rule ) && 0 === strpos( (string) ( $rule['param'] ?? '' ), 'user_' ) ) {
						$for_users = true;
					}
				}
			}

			if ( ! $for_users ) {
				continue;
			}

			foreach ( (array) acf_get_fields( $group ) as $field ) {
				$name = is_array( $field ) ? (string) ( $field['name'] ?? '' ) : '';

				if ( 1 === preg_match( '/^[A-Za-z0-9_-]{1,200}$/', $name ) ) {
					$fields[ $name ] = (string) ( $field['label'] ?? '' ) !== '' ? (string) $field['label'] : $name;
				}
			}
		}

		return $fields;
	}

	/**
	 * Version 1's "Push user fields" and ACF settings as shop-wide rows (W131).
	 *
	 * - Each listed user key becomes the form field version 1 filled (`Firstname`, `BillingCity`,
	 *   …), reading the same value. Keys were case-insensitive, separated by commas or lines.
	 * - Every other listed entry names an ACF user field: by its label, or by its name when
	 *   "Use names instead of labels" was on. Its form field is that label or name, or what the
	 *   ACF mapping (JSON, or "acf field: form field" per line) renames it to. A label is looked
	 *   up in ACF; while ACF is off, only names can be taken over.
	 * - `all` is ignored: version 2 pushes only fields that are listed. The Engine screen says so.
	 * - The fallback is empty, as version 1 sent nothing for a guest.
	 *
	 * @param mixed $user_fields Version 1's `printess_user_fields`.
	 * @param mixed $mapping     Version 1's `printess_acf_field_mapping`.
	 * @param bool  $use_names   Version 1's `printess_use_acf_name_instead_of_label` was on.
	 * @return array<int, array<string, string>>
	 */
	public static function from_v1( $user_fields, $mapping, bool $use_names ): array {
		return self::read_v1( $user_fields, $mapping, $use_names )['rows'];
	}

	/**
	 * {@see from_v1()}, plus the listed entries it could not take over (not `all`), for the
	 * Engine screen: an ACF label while ACF is off, or a key nobody knows.
	 *
	 * @param mixed $user_fields Version 1's `printess_user_fields`.
	 * @param mixed $mapping     Version 1's `printess_acf_field_mapping`.
	 * @param bool  $use_names   Version 1's `printess_use_acf_name_instead_of_label` was on.
	 * @return array{rows: array<int, array<string, string>>, skipped: string[], all: bool}
	 */
	public static function read_v1( $user_fields, $mapping, bool $use_names ): array {
		$entries = array_filter( array_map( 'trim', preg_split( '/[,\r\n]+/', is_string( $user_fields ) ? $user_fields : '' ) ) );
		$renames = self::v1_acf_mapping( $mapping );
		$acf     = self::acf_user_fields();
		$by_key  = array();

		foreach ( $acf as $name => $label ) {
			$by_key[ strtolower( $use_names ? $name : $label ) ] = array( $name, $use_names ? $name : $label );
		}

		$rows    = array();
		$seen    = array();
		$skipped = array();
		$all     = false;

		foreach ( $entries as $entry ) {
			$lower = strtolower( $entry );

			if ( 'all' === $lower ) {
				$all = true;
				continue;
			}

			if ( isset( $seen[ $lower ] ) ) {
				continue;
			}

			$seen[ $lower ] = true;

			if ( isset( self::V1_USER_FIELDS[ $lower ] ) ) {
				list( $form_field, $variable ) = self::V1_USER_FIELDS[ $lower ];
			} elseif ( isset( $by_key[ $lower ] ) ) {
				list( $name, $key ) = $by_key[ $lower ];
				$variable           = self::ACF_PREFIX . $name;
				$form_field         = $renames[ $key ] ?? $key;
			} elseif ( $use_names && 1 === preg_match( '/^[A-Za-z0-9_-]{1,200}$/', $entry ) ) {
				// ACF is off, but a name is a name.
				$variable   = self::ACF_PREFIX . $entry;
				$form_field = $renames[ $entry ] ?? $entry;
			} else {
				$skipped[] = $entry;
				continue;
			}

			$rows[] = array(
				'name'     => $form_field,
				'value'    => '',
				'source'   => 'variable',
				'variable' => $variable,
			);
		}

		return array(
			'rows'    => self::sanitize_rows( $rows ),
			'skipped' => $skipped,
			'all'     => $all,
		);
	}

	/**
	 * Version 1's ACF mapping: JSON, or one "acf field: form field" per line.
	 *
	 * @param mixed $raw Stored value.
	 * @return array<string, string>
	 */
	private static function v1_acf_mapping( $raw ): array {
		$raw     = is_string( $raw ) ? $raw : '';
		$decoded = json_decode( $raw, true );
		$pairs   = array();

		if ( is_array( $decoded ) ) {
			foreach ( $decoded as $key => $value ) {
				if ( is_scalar( $value ) ) {
					$pairs[ trim( (string) $key ) ] = trim( (string) $value );
				}
			}
		} else {
			foreach ( explode( "\n", str_replace( "\r\n", "\n", $raw ) ) as $line ) {
				$parts = explode( ':', $line );

				if ( count( $parts ) > 1 ) {
					$pairs[ trim( $parts[0] ) ] = trim( $parts[1] );
				}
			}
		}

		return array_filter(
			$pairs,
			static fn( $value, $key ) => '' !== $key && '' !== $value,
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * The variables the product screen offers, with their labels.
	 *
	 * @param WC_Product|null $product Product being edited, for its properties.
	 * @return array<int, array{value: string, label: string, group: string}>
	 */
	public function variable_choices( ?WC_Product $product ): array {
		$choices = self::shop_variable_choices();

		if ( $product instanceof WC_Product ) {
			foreach ( $this->options->property_groups( $product ) as $property ) {
				$choices[] = array(
					'value' => self::PROPERTY_PREFIX . $property['id'],
					'label' => $property['label'],
					'group' => __( 'Product attribute', 'printess-editor' ),
				);
			}
		}

		return $choices;
	}

	/**
	 * The variables that do not depend on a product: the customer's, and their ACF user fields.
	 * What the shop-wide rows offer (W131).
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function shop_variable_choices(): array {
		$customer = __( 'Customer', 'printess-editor' );
		$billing  = __( 'Billing address', 'printess-editor' );
		$shipping = __( 'Shipping address', 'printess-editor' );

		$labels = array(
			'customer.firstName'      => array( $customer, __( 'First name', 'printess-editor' ) ),
			'customer.lastName'       => array( $customer, __( 'Last name', 'printess-editor' ) ),
			'customer.fullName'       => array( $customer, __( 'Full name', 'printess-editor' ) ),
			'customer.email'          => array( $customer, __( 'Email address', 'printess-editor' ) ),
			'customer.customerNumber' => array( $customer, __( 'Customer number', 'printess-editor' ) ),
			'customer.company'        => array( $customer, __( 'Company', 'printess-editor' ) ),
			'billingAddress.street'   => array( $billing, __( 'Street', 'printess-editor' ) ),
			'billingAddress.zipcode'  => array( $billing, __( 'Postcode', 'printess-editor' ) ),
			'billingAddress.city'     => array( $billing, __( 'City', 'printess-editor' ) ),
			'billingAddress.country'  => array( $billing, __( 'Country', 'printess-editor' ) ),
			'shippingAddress.street'  => array( $shipping, __( 'Street', 'printess-editor' ) ),
			'shippingAddress.zipcode' => array( $shipping, __( 'Postcode', 'printess-editor' ) ),
			'shippingAddress.city'    => array( $shipping, __( 'City', 'printess-editor' ) ),
			'shippingAddress.country' => array( $shipping, __( 'Country', 'printess-editor' ) ),
		);

		// Version 1's user fields (W131).
		$labels += array(
			'customer.displayName'        => array( $customer, __( 'Display name', 'printess-editor' ) ),
			'customer.description'        => array( $customer, __( 'Biographical info', 'printess-editor' ) ),
			'billingAddress.firstName'    => array( $billing, __( 'First name', 'printess-editor' ) ),
			'billingAddress.lastName'     => array( $billing, __( 'Last name', 'printess-editor' ) ),
			'billingAddress.company'      => array( $billing, __( 'Company', 'printess-editor' ) ),
			'billingAddress.email'        => array( $billing, __( 'Email address', 'printess-editor' ) ),
			'billingAddress.phone'        => array( $billing, __( 'Phone', 'printess-editor' ) ),
			'billingAddress.address1'     => array( $billing, __( 'Address line 1', 'printess-editor' ) ),
			'billingAddress.address2'     => array( $billing, __( 'Address line 2', 'printess-editor' ) ),
			'billingAddress.state'        => array( $billing, __( 'State or county', 'printess-editor' ) ),
			'billingAddress.countryCode'  => array( $billing, __( 'Country code', 'printess-editor' ) ),
			'shippingAddress.firstName'   => array( $shipping, __( 'First name', 'printess-editor' ) ),
			'shippingAddress.lastName'    => array( $shipping, __( 'Last name', 'printess-editor' ) ),
			'shippingAddress.company'     => array( $shipping, __( 'Company', 'printess-editor' ) ),
			'shippingAddress.phone'       => array( $shipping, __( 'Phone', 'printess-editor' ) ),
			'shippingAddress.address1'    => array( $shipping, __( 'Address line 1', 'printess-editor' ) ),
			'shippingAddress.address2'    => array( $shipping, __( 'Address line 2', 'printess-editor' ) ),
			'shippingAddress.state'       => array( $shipping, __( 'State or county', 'printess-editor' ) ),
			'shippingAddress.countryCode' => array( $shipping, __( 'Country code', 'printess-editor' ) ),
		);

		$choices = array();

		foreach ( self::CUSTOMER_VARIABLES as $variable ) {
			$choices[] = array(
				'value' => $variable,
				'label' => $labels[ $variable ][1],
				'group' => $labels[ $variable ][0],
			);
		}

		foreach ( self::acf_user_fields() as $name => $label ) {
			$choices[] = array(
				'value'       => self::ACF_PREFIX . $name,
				'label'       => $label,
				'description' => $name,
				'group'       => __( 'ACF user field', 'printess-editor' ),
			);
		}

		return $choices;
	}

	/**
	 * Reads one shopper variable.
	 *
	 * @param WC_Customer $customer Customer.
	 * @param string      $variable Variable name.
	 * @return string
	 */
	private static function customer_value( WC_Customer $customer, string $variable ): string {
		switch ( $variable ) {
			case 'customer.firstName':
				return self::first_filled( $customer->get_first_name(), $customer->get_billing_first_name() );
			case 'customer.lastName':
				return self::first_filled( $customer->get_last_name(), $customer->get_billing_last_name() );
			case 'customer.fullName':
				return trim(
					self::first_filled( $customer->get_first_name(), $customer->get_billing_first_name() ) . ' ' .
					self::first_filled( $customer->get_last_name(), $customer->get_billing_last_name() )
				);
			case 'customer.email':
				return self::first_filled( $customer->get_email(), $customer->get_billing_email() );
			case 'customer.customerNumber':
				return (string) $customer->get_id();
			case 'customer.company':
				return (string) $customer->get_billing_company();
			case 'customer.displayName':
				return (string) $customer->get_display_name();
			case 'customer.description':
				return (string) get_user_meta( $customer->get_id(), 'description', true );
		}

		list( $type, $field ) = array_pad( explode( '.', $variable, 2 ), 2, '' );
		$address              = 'shippingAddress' === $type ? $customer->get_shipping() : $customer->get_billing();

		switch ( $field ) {
			case 'street':
				return implode(
					', ',
					array_filter(
						array(
							trim( (string) ( $address['address_1'] ?? '' ) ),
							trim( (string) ( $address['address_2'] ?? '' ) ),
						)
					)
				);
			case 'zipcode':
				return (string) ( $address['postcode'] ?? '' );
			case 'city':
				return (string) ( $address['city'] ?? '' );
			case 'country':
				return self::country_name( (string) ( $address['country'] ?? '' ) );
			case 'countryCode':
				return (string) ( $address['country'] ?? '' );
			case 'firstName':
				return (string) ( $address['first_name'] ?? '' );
			case 'lastName':
				return (string) ( $address['last_name'] ?? '' );
			case 'company':
				return (string) ( $address['company'] ?? '' );
			case 'email':
				return (string) ( $address['email'] ?? '' );
			case 'phone':
				return (string) ( $address['phone'] ?? '' );
			case 'address1':
				return (string) ( $address['address_1'] ?? '' );
			case 'address2':
				return (string) ( $address['address_2'] ?? '' );
			case 'state':
				return (string) ( $address['state'] ?? '' );
		}

		return '';
	}

	/**
	 * Turns a country code into the name a person would write on a card.
	 *
	 * @param string $code ISO country code.
	 * @return string
	 */
	private static function country_name( string $code ): string {
		if ( '' === $code || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return $code;
		}

		$countries = WC()->countries->get_countries();

		return isset( $countries[ $code ] ) ? html_entity_decode( (string) $countries[ $code ], ENT_QUOTES, 'UTF-8' ) : $code;
	}

	/**
	 * Returns the first non-empty value.
	 *
	 * @param mixed ...$values Candidates.
	 * @return string
	 */
	private static function first_filled( ...$values ): string {
		foreach ( $values as $value ) {
			$value = trim( (string) $value );

			if ( '' !== $value ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Validates a variable name against what can actually be resolved.
	 *
	 * @param string $variable Raw variable.
	 * @return string The variable, or an empty string when it is not one.
	 */
	private static function variable( string $variable ): string {
		$variable = trim( $variable );

		if ( in_array( $variable, self::CUSTOMER_VARIABLES, true ) ) {
			return $variable;
		}

		if ( 1 === preg_match( '/^property\.[\p{Ll}\p{Lo}\p{N}_-]{1,200}$/u', $variable ) ) {
			return $variable;
		}

		// An ACF field name; kept even while ACF is off, so an imported row survives that.
		if ( 1 === preg_match( '/^acf\.[A-Za-z0-9_-]{1,200}$/', $variable ) ) {
			return $variable;
		}

		return '';
	}

	/**
	 * Treats an empty string as absent.
	 *
	 * @param string $value Value.
	 * @return string|null
	 */
	private function present( string $value ): ?string {
		return '' === $value ? null : $value;
	}

	/**
	 * Bounds a string to the longest value a design may carry.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private static function clip( string $value ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, self::MAX_LENGTH ) : substr( $value, 0, self::MAX_LENGTH );
	}
}
