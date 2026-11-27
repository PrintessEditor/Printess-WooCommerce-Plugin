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
 * A customer's saved designs at Printess (step 13).
 */

namespace Printess\EditorV2\Designs;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Api\Client;
use RuntimeException;

/**
 * Reads, renames and deletes saved designs through the `shop/*` endpoints, always for one
 * customer.
 *
 * Saved designs live at Printess, not in the shop. Creating one only happens in the browser
 * (the editor's Save dialog or `api.saveTemplateToShop`); there is no endpoint for it.
 *
 * **Rename and delete take only a `sortKey`, with no customer in it (P22).** So neither is ever
 * called on a key that has not just been found among the current customer's own designs:
 * {@see Saved_Designs::owned()} reloads them and looks.
 */
final class Saved_Designs {

	/**
	 * Printess client.
	 *
	 * @var Client
	 */
	private Client $client;

	/**
	 * Builds the reader.
	 *
	 * @param Client $client Printess client.
	 */
	public function __construct( Client $client ) {
		$this->client = $client;
	}

	/**
	 * The products a customer has saved designs for.
	 *
	 * @param string $shop_user_id The customer's `shopUserId`.
	 * @return array<int, array{id: string, displayName: string, thumbnailUrl: string, shopUrl: string}>
	 * @throws RuntimeException When Printess does not answer.
	 */
	public function products( string $shop_user_id ): array {
		$entries = $this->entries(
			'/shop/products/load',
			array(
				'shopId'     => Shop_User::shop_id(),
				'shopUserId' => $shop_user_id,
			)
		);

		$products = array();

		foreach ( $entries as $entry ) {
			$id = (string) ( $entry['id'] ?? '' );

			if ( '' === $id ) {
				continue;
			}

			$products[] = array(
				'id'           => $id,
				'displayName'  => (string) ( $entry['displayName'] ?? '' ),
				'thumbnailUrl' => (string) ( $entry['thumbnailUrl'] ?? '' ),
				'shopUrl'      => (string) ( $entry['shopUrl'] ?? '' ),
			);
		}

		return $products;
	}

	/**
	 * A customer's saved designs of one product.
	 *
	 * @param string $shop_user_id The customer's `shopUserId`.
	 * @param string $product_id   Product id, as saved (the parent product).
	 * @return array<int, array<string, mixed>> `{shopData, displayName, saveToken, sortKey, thumbnailUrl, savedOn, expiresOn}`.
	 * @throws RuntimeException When Printess does not answer.
	 */
	public function designs( string $shop_user_id, string $product_id ): array {
		$entries = $this->entries(
			'/shop/data/load',
			array(
				'shopId'     => Shop_User::shop_id(),
				'shopUserId' => $shop_user_id,
				'productId'  => $product_id,
			)
		);

		return array_values(
			array_filter(
				$entries,
				static function ( $entry ) {
					return is_array( $entry ) && '' !== (string) ( $entry['sortKey'] ?? '' ) && '' !== (string) ( $entry['saveToken'] ?? '' );
				}
			)
		);
	}

	/**
	 * One of the customer's own saved designs, by `sortKey`, freshly loaded (P22).
	 *
	 * @param string $shop_user_id The customer's `shopUserId`.
	 * @param string $product_id   Product id it was saved under.
	 * @param string $sort_key     The saved entry.
	 * @return array<string, mixed>|null Null when it is not this customer's.
	 * @throws RuntimeException When Printess does not answer.
	 */
	public function owned( string $shop_user_id, string $product_id, string $sort_key ): ?array {
		if ( '' === $shop_user_id || '' === $product_id || '' === $sort_key ) {
			return null;
		}

		foreach ( $this->designs( $shop_user_id, $product_id ) as $design ) {
			if ( hash_equals( (string) $design['sortKey'], $sort_key ) ) {
				return $design;
			}
		}

		return null;
	}

	/**
	 * Renames a saved design. Only ever called on a key {@see Saved_Designs::owned()} returned.
	 *
	 * @param string $sort_key     The saved entry.
	 * @param string $display_name New name.
	 * @return void
	 * @throws RuntimeException When Printess refuses.
	 */
	public function rename( string $sort_key, string $display_name ): void {
		$response = $this->client->post_with_shop_token(
			'/shop/data/rename',
			array(
				'sortKey'     => $sort_key,
				'displayName' => $display_name,
			)
		);

		if ( ! $response->ok() ) {
			throw new RuntimeException( esc_html( $response->error() ) );
		}
	}

	/**
	 * Deletes a saved design. Only ever called on a key {@see Saved_Designs::owned()} returned.
	 *
	 * @param string $sort_key The saved entry.
	 * @return void
	 * @throws RuntimeException When Printess refuses.
	 */
	public function delete( string $sort_key ): void {
		$response = $this->client->post_with_shop_token( '/shop/data/delete', array( 'sortKey' => $sort_key ) );

		if ( ! $response->ok() ) {
			throw new RuntimeException( esc_html( $response->error() ) );
		}
	}

	/**
	 * Calls a list endpoint and returns its entries.
	 *
	 * @param string               $path Endpoint.
	 * @param array<string, mixed> $body Request body.
	 * @return array<int, array<string, mixed>>
	 * @throws RuntimeException When Printess does not answer.
	 */
	private function entries( string $path, array $body ): array {
		$response = $this->client->post_with_shop_token( $path, $body );

		if ( ! $response->ok() ) {
			throw new RuntimeException( esc_html( $response->error() ) );
		}

		$data = $response->to_array();

		return array_values( array_filter( (array) ( $data['entries'] ?? array() ), 'is_array' ) );
	}
}
