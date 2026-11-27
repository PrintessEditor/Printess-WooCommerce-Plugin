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
 * Account data that populates the back-office pickers.
 */

namespace Printess\EditorV2\Api;

defined( 'ABSPATH' ) || exit;

use Printess\EditorV2\Settings\Defaults;
use Printess\EditorV2\Settings\Settings;
use Printess\EditorV2\Support\Languages;

/**
 * Reads lists out of the merchant's Printess account and normalizes them for the UI.
 *
 * Every method returns rows shaped for `<printess-select>`:
 * `{ value, label, description?, thumbnail?, group? }`. Keeping the normalization here
 * rather than in each screen means a response-shape surprise is fixed in one place, and
 * there are several of those: `/user/settings/read` double-encodes its values,
 * `/productDefinitions/load` insists on an object body, and `/templates/list` sometimes
 * puts its templates at the top level instead of under `uts`.
 *
 * Results are cached briefly. These lists change when a merchant edits their Printess
 * account, not when they edit a product, so a short cache removes a request per screen
 * without anyone noticing staleness.
 */
final class Catalog {

	/**
	 * How long a cached list stays valid, in seconds.
	 */
	private const CACHE_TTL = 300;

	/**
	 * Transient key prefix.
	 */
	private const CACHE_PREFIX = 'printess_v2_cat_';

	/**
	 * Account snippet id that is global although the API does not flag it as such.
	 *
	 * Without this, its snippets are stored without the `~gid` suffix and then fail to merge.
	 */
	private const FORCE_GLOBAL_SNIPPET_UID = 'gy8z44EmLiZ0vrUKrXlWtiZY15D2';

	/**
	 * Editor theme every Printess account has, whether or not the API reports it.
	 */
	public const FALLBACK_THEME = 'DEFAULT';

	/**
	 * Backend client.
	 *
	 * @var Client
	 */
	private Client $client;

	/**
	 * Global settings accessor.
	 *
	 * @var Settings
	 */
	private Settings $settings;

	/**
	 * Constructor.
	 *
	 * @param Client   $client   Backend client.
	 * @param Settings $settings Global settings accessor.
	 */
	public function __construct( Client $client, Settings $settings ) {
		$this->client   = $client;
		$this->settings = $settings;
	}

	/**
	 * Published templates in the account.
	 *
	 * The endpoint supports neither search nor paging, so the whole list is fetched and
	 * filtered in the browser.
	 *
	 * @return Response Data is a list of picker rows.
	 */
	public function templates(): Response {
		return $this->cached(
			'templates',
			function (): Response {
				$response = $this->client->post( '/templates/list', array() );

				if ( ! $response->ok() ) {
					return $response;
				}

				$payload   = $response->to_array();
				$templates = array();

				// Most accounts answer with `uts[].ts[]`; some answer with a top-level `ts[]`.
				if ( isset( $payload['uts'] ) && is_array( $payload['uts'] ) ) {
					foreach ( $payload['uts'] as $user ) {
						if ( isset( $user['ts'] ) && is_array( $user['ts'] ) ) {
							$templates = array_merge( $templates, $user['ts'] );
						}
					}
				} elseif ( isset( $payload['ts'] ) && is_array( $payload['ts'] ) ) {
					$templates = $payload['ts'];
				}

				$rows = array();

				foreach ( $templates as $template ) {
					$name = isset( $template['n'] ) ? (string) $template['n'] : '';

					if ( '' === $name ) {
						continue;
					}

					$rows[] = array(
						'value'     => $name,
						'label'     => $name,
						'thumbnail' => isset( $template['turl'] ) ? (string) $template['turl'] : '',
						'published' => ! empty( $template['hpv'] ),
					);
				}

				usort(
					$rows,
					static function ( array $a, array $b ): int {
						return strcasecmp( $a['label'], $b['label'] );
					}
				);

				return Response::success( $rows );
			}
		);
	}

	/**
	 * Print settings templates configured in the account.
	 *
	 * @return Response Data is a list of picker rows.
	 */
	public function print_settings(): Response {
		return $this->cached(
			'print_settings',
			function (): Response {
				$response = $this->user_setting( 'print-settings-list' );

				if ( ! $response->ok() ) {
					return $response;
				}

				$rows = array();

				foreach ( (array) $response->data() as $name ) {
					if ( is_string( $name ) && '' !== $name ) {
						$rows[] = array(
							'value' => $name,
							'label' => $name,
						);
					}
				}

				return Response::success( $rows );
			}
		);
	}

	/**
	 * Editor themes configured in the account.
	 *
	 * Not to be confused with photobook themes: these style the editor's own buyer-side
	 * interface. An account that has never had one built still has the built-in `DEFAULT`
	 * theme, which the endpoint does not report, so it is added when the list comes back
	 * empty.
	 *
	 * @return Response Data is a list of picker rows.
	 */
	public function editor_themes(): Response {
		return $this->cached(
			'editor_themes',
			function (): Response {
				$response = $this->user_setting( 'bcui-all-themes' );

				if ( ! $response->ok() ) {
					return $response;
				}

				$rows = array();

				foreach ( (array) $response->data() as $theme ) {
					$name = is_array( $theme ) ? (string) ( $theme['name'] ?? '' ) : (string) $theme;

					if ( '' === $name ) {
						continue;
					}

					$rows[] = array(
						'value' => $name,
						'label' => $name,
					);
				}

				if ( array() === $rows ) {
					$rows[] = array(
						'value' => self::FALLBACK_THEME,
						'label' => self::FALLBACK_THEME,
					);
				}

				return Response::success( $rows );
			}
		);
	}

	/**
	 * Languages the editor can be shown in.
	 *
	 * Two sources, deliberately kept apart in the picker. The account endpoint reports the
	 * languages this merchant has **customised**; the bundled identifier list is every
	 * language the editor ships translations for. A merchant normally wants one of their
	 * own, but either is a valid translation key.
	 *
	 * @return Response Data is a list of picker rows carrying a `group`.
	 */
	public function editor_languages(): Response {
		return $this->cached(
			'editor_languages',
			function (): Response {
				$response = $this->client->post( '/user/translations/load', new \stdClass() );
				$own      = array();

				if ( $response->ok() ) {
					foreach ( array_keys( $response->to_array() ) as $key ) {
						// Keys arrive as `translation.<identifier>`.
						if ( 0 !== strpos( (string) $key, 'translation.' ) ) {
							continue;
						}

						$identifier = Languages::canonical( substr( (string) $key, strlen( 'translation.' ) ) );

						if ( null !== $identifier ) {
							$own[ $identifier ] = true;
						}
					}
				}

				$mine   = array();
				$others = array();

				foreach ( Languages::all() as $identifier => $label ) {
					$row = array(
						'value'       => $identifier,
						'label'       => $label,
						'description' => $identifier,
					);

					if ( isset( $own[ $identifier ] ) ) {
						$row['group'] = __( 'Translated in your Printess account', 'printess-editor' );
						$mine[]       = $row;
					} else {
						$row['group'] = __( 'Other languages Printess supports', 'printess-editor' );
						$others[]     = $row;
					}
				}

				return Response::success( array_merge( $mine, $others ) );
			}
		);
	}

	/**
	 * Magic photobook themes configured in the account.
	 *
	 * @return Response Data is a list of picker rows.
	 */
	public function photobook_themes(): Response {
		return $this->cached(
			'photobook_themes',
			function (): Response {
				$response = $this->user_setting( 'magicPhotobookThemes' );

				if ( ! $response->ok() ) {
					return $response;
				}

				$rows = array();

				foreach ( (array) $response->data() as $theme ) {
					if ( ! is_array( $theme ) || empty( $theme['n'] ) ) {
						continue;
					}

					$rows[] = array(
						'value'     => (string) $theme['n'],
						'label'     => (string) $theme['n'],
						'thumbnail' => isset( $theme['t'] ) ? (string) $theme['t'] : '',
					);
				}

				return Response::success( $rows );
			}
		);
	}

	/**
	 * Impositions configured in the account.
	 *
	 * @return Response Data is a list of picker rows.
	 */
	public function impositions(): Response {
		return $this->cached(
			'impositions',
			function (): Response {
				$response = $this->user_setting( 'impositions' );

				if ( ! $response->ok() ) {
					return $response;
				}

				$rows = array();

				foreach ( (array) $response->data() as $imposition ) {
					if ( ! is_array( $imposition ) || empty( $imposition['name'] ) ) {
						continue;
					}

					$rows[] = array(
						'value'     => (string) $imposition['name'],
						'label'     => (string) $imposition['name'],
						'thumbnail' => $this->svg_to_data_uri( isset( $imposition['svg'] ) ? (string) $imposition['svg'] : '' ),
					);
				}

				return Response::success( $rows );
			}
		);
	}

	/**
	 * The name of one dropship product definition, with its dropshipper.
	 *
	 * From the same cached list the picker uses, so a page that shows a stored definition
	 * costs no extra request once the list is cached.
	 *
	 * @param int $id Product definition id.
	 * @return string Empty when it is not in the account's list (or the list cannot be read).
	 */
	public function product_definition_label( int $id ): string {
		if ( $id <= 0 ) {
			return '';
		}

		$response = $this->dropship_product_definitions();

		if ( ! $response->ok() ) {
			return '';
		}

		foreach ( (array) $response->data() as $row ) {
			if ( is_array( $row ) && (string) ( $row['value'] ?? '' ) === (string) $id ) {
				$group = (string) ( $row['group'] ?? '' );

				return '' !== $group ? $row['label'] . ' (' . $group . ')' : (string) $row['label'];
			}
		}

		return '';
	}

	/**
	 * Dropshipping product definitions, grouped by dropshipper.
	 *
	 * @return Response Data is a list of picker rows.
	 */
	public function dropship_product_definitions(): Response {
		return $this->cached(
			'product_definitions',
			function (): Response {
				/*
				 * The body must be a JSON object. `wp_json_encode( array() )` produces `[]`,
				 * which this endpoint answers with a 400.
				 */
				$response = $this->client->post( '/productDefinitions/load', new \stdClass() );

				if ( ! $response->ok() ) {
					return $response;
				}

				$payload      = $response->to_array();
				$dropshippers = array();

				foreach ( (array) ( $payload['dropshippers'] ?? array() ) as $dropshipper ) {
					if ( isset( $dropshipper['id'] ) ) {
						$dropshippers[ (string) $dropshipper['id'] ] = (string) ( $dropshipper['display'] ?? '' );
					}
				}

				$rows = array();

				foreach ( (array) ( $payload['productDefinitions'] ?? array() ) as $definition ) {
					if ( ! isset( $definition['id'] ) ) {
						continue;
					}

					$dropshipper_id = (string) ( $definition['dropshipperId'] ?? '' );

					$rows[] = array(
						'value' => (string) $definition['id'],
						'label' => (string) ( $definition['display'] ?? $definition['id'] ),
						'group' => $dropshippers[ $dropshipper_id ] ?? '',
					);
				}

				usort(
					$rows,
					static function ( array $a, array $b ): int {
						return array( $a['group'], $a['label'] ) <=> array( $b['group'], $b['label'] );
					}
				);

				return Response::success( $rows );
			}
		);
	}

	/**
	 * Layout snippet tags that actually contain layouts.
	 *
	 * @return Response Data is a list of picker rows.
	 */
	public function layout_snippet_tags(): Response {
		return $this->cached(
			'snippet_tags',
			function (): Response {
				$response = $this->client->post( '/snippets/tags/load', array( 'includeGlobal' => true ) );

				if ( ! $response->ok() ) {
					return $response;
				}

				$rows = array();

				foreach ( $response->to_array() as $tag ) {
					// A tag with no layouts can never produce a snippet result, so offering it is a dead end.
					if ( ! is_array( $tag ) || empty( $tag['tag'] ) || (int) ( $tag['layout'] ?? 0 ) <= 0 ) {
						continue;
					}

					$name = (string) $tag['tag'];

					$rows[] = array(
						'value'  => $name,
						'label'  => $name,
						'global' => 0 === strpos( $name, 'printess-' ),
					);
				}

				return Response::success( $rows );
			}
		);
	}

	/**
	 * Layout snippets for a set of tags and optional keywords.
	 *
	 * Not cached: the result depends on arguments the merchant changes while looking at it.
	 *
	 * @param string[] $tags     Snippet tags.
	 * @param string[] $keywords Optional narrowing keywords.
	 * @return Response Data is a list of picker rows.
	 */
	public function layout_snippets( array $tags, array $keywords = array() ): Response {
		if ( array() === $tags ) {
			return Response::success( array() );
		}

		$response = $this->client->post(
			'/layoutSnippets/load',
			array(
				'tags'          => array_values( $tags ),
				'keywords'      => array_values( $keywords ),
				'includeGlobal' => true,
				'productType'   => '*',
			)
		);

		return $response->ok() ? Response::success( $this->normalize_snippets( $response->to_array() ) ) : $response;
	}

	/**
	 * Resolves labels and thumbnails for snippet ids already stored on a product.
	 *
	 * Accepts stored references (`sid~<id>`, `sid~<id>~gid`) as well as bare ids. The endpoint
	 * wants the **bare** id: given a reference it answers `200` with an empty list, no error,
	 * so every stored snippet would quietly show as unknown.
	 *
	 * @param string[] $ids Snippet ids or references.
	 * @return Response Data is a list of picker rows.
	 */
	public function layout_snippets_by_id( array $ids ): Response {
		$bare = array();

		foreach ( $ids as $id ) {
			$parts = explode( '~', (string) $id );
			$id    = 'sid' === $parts[0] && isset( $parts[1] ) ? $parts[1] : $parts[0];

			if ( '' !== $id ) {
				$bare[ $id ] = $id;
			}
		}

		if ( array() === $bare ) {
			return Response::success( array() );
		}

		$response = $this->client->post( '/layoutSnippets/loadbyid', array( 'ids' => array_values( $bare ) ) );

		return $response->ok() ? Response::success( $this->normalize_snippets( $response->to_array() ) ) : $response;
	}

	/**
	 * Form fields defined in a template, with their allowed values.
	 *
	 * This is what lets the preselected-form-fields, price-rule and merge-template screens
	 * offer real choices instead of a text box the merchant has to type a field name into.
	 *
	 * A design template names a base template, and the storefront opens the base template with
	 * the design merged into it. Form fields meant for every product therefore live on the base
	 * template, and the template the shopper gets has them — so they are read as well, or the
	 * template check would report every one of them as missing. The template's own fields win
	 * over the base template's of the same name.
	 *
	 * @param string $template_name Template name or id.
	 * @param bool   $fresh         Skip the cache: the merchant has just changed the template
	 *                              in Printess and asked to check again.
	 * @return Response Data is `{ formFields: rows, documents: rows, baseTemplate: string, baseTemplateError: string }`.
	 */
	public function template_form_fields( string $template_name, bool $fresh = false ): Response {
		$template_name = trim( $template_name );

		if ( '' === $template_name ) {
			return Response::success(
				array(
					'formFields'        => array(),
					'documents'         => array(),
					'baseTemplate'      => '',
					'baseTemplateError' => '',
				)
			);
		}

		if ( $fresh ) {
			delete_transient( $this->cache_key( 'form_fields_' . md5( $template_name ) ) );
		}

		return $this->cached(
			'form_fields_' . md5( $template_name ),
			function () use ( $template_name ): Response {
				$response = $this->client->post(
					'/template/formFields/list',
					array(
						'templateName'        => $template_name,
						'usePublishedVersion' => true,
					)
				);

				if ( ! $response->ok() ) {
					return $response;
				}

				$payload = $response->to_array();
				$fields  = array();

				foreach ( (array) ( $payload['formFields'] ?? array() ) as $field ) {
					$row = $this->normalize_form_field( $field );

					if ( null !== $row ) {
						$fields[] = $row;
					}
				}

				$documents = array();

				foreach ( (array) ( $payload['documentFormFields'] ?? array() ) as $document ) {
					$name = (string) ( $document['documentName'] ?? '' );

					if ( '' === $name ) {
						continue;
					}

					$documents[] = array(
						'value' => $name,
						'label' => $name,
					);

					foreach ( (array) ( $document['formFields'] ?? array() ) as $field ) {
						$row = $this->normalize_form_field( $field );

						if ( null !== $row ) {
							$row['group'] = $name;
							$fields[]     = $row;
						}
					}
				}

				$base = $this->base_template_fields( $template_name );

				return Response::success(
					array(
						'formFields'        => $this->unique_by_value( array_merge( $fields, $base['formFields'] ) ),
						'documents'         => $documents,
						'baseTemplate'      => $base['name'],
						'baseTemplateError' => $base['error'],
					)
				);
			}
		);
	}

	/**
	 * The form fields of the template's base template, if it is built on one.
	 *
	 * A base template that cannot be read is reported rather than thrown: the rest of the
	 * answer is still worth having, and a base template owned by the global account cannot be
	 * read at all, because Printess resolves the name in the account the token belongs to.
	 *
	 * @param string $template_name Template name or id.
	 * @return array{name: string, error: string, formFields: array<int, array<string, mixed>>} Name without its suffix, empty when there is none.
	 */
	private function base_template_fields( string $template_name ): array {
		$result = array(
			'name'       => '',
			'error'      => '',
			'formFields' => array(),
		);

		$details = $this->client->post( '/template/details', array( 'templateName' => $template_name ) );

		if ( ! $details->ok() ) {
			$result['error'] = $details->error();

			return $result;
		}

		$template = (array) ( $details->to_array()['template'] ?? array() );
		$stored   = trim( (string) ( $template['baseTemplate'] ?? '' ) );

		if ( '' === $stored ) {
			return $result;
		}

		$result['name'] = $this->clean_template_name( $stored );

		$response = $this->client->post(
			'/template/formFields/list',
			array(
				'templateName'        => $result['name'],

				/*
				 * The published version, which is what the storefront opens, unless the stored
				 * name asks for the draft.
				 */
				'usePublishedVersion' => ! str_contains( $stored, '~draft' ),
			)
		);

		if ( ! $response->ok() ) {
			$result['error'] = $response->error();

			return $result;
		}

		$payload = $response->to_array();
		$raw     = (array) ( $payload['formFields'] ?? array() );

		foreach ( (array) ( $payload['documentFormFields'] ?? array() ) as $document ) {
			if ( is_array( $document ) && isset( $document['formFields'] ) && is_array( $document['formFields'] ) ) {
				$raw = array_merge( $raw, $document['formFields'] );
			}
		}

		foreach ( $raw as $field ) {
			$row = $this->normalize_form_field( $field );

			if ( null !== $row ) {
				$result['formFields'][] = $row;
			}
		}

		return $result;
	}

	/**
	 * Strips what Printess stores alongside a base template's name.
	 *
	 * The name carries the version and where the template lives: `~draft`, `~published`,
	 * `~merged`, and `~gid` for a template of the global account. Printess strips them the same
	 * way when it loads the template for the editor.
	 *
	 * @param string $base_template The stored name.
	 * @return string
	 */
	private function clean_template_name( string $base_template ): string {
		$name = str_replace( array( '~draft', '~published', '~merged' ), '', $base_template );

		return str_ends_with( $name, '~gid' ) ? substr( $name, 0, -4 ) : $name;
	}

	/**
	 * Clears every cached list.
	 *
	 * Called when the connection settings change and from the "Refresh" action, so a
	 * merchant who has just added a template in Printess does not have to wait out the TTL.
	 *
	 * @return void
	 */
	public function flush_cache(): void {
		$version = (int) get_option( 'printess_v2_catalog_cache_version', 1 );

		update_option( 'printess_v2_catalog_cache_version', $version + 1, false );
	}

	/**
	 * Reads one key from the account settings, undoing the double JSON encoding.
	 *
	 * The endpoint answers with a map whose values are themselves JSON-encoded strings.
	 * Decoding once yields a string that looks like a list and is not one.
	 *
	 * @param string $key Account setting key.
	 * @return Response Data is the twice-decoded value.
	 */
	private function user_setting( string $key ): Response {
		$response = $this->client->post( '/user/settings/read', array( 'keys' => array( $key ) ) );

		if ( ! $response->ok() ) {
			return $response;
		}

		$payload = $response->to_array();
		$value   = $payload[ $key ] ?? null;

		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = ( JSON_ERROR_NONE === json_last_error() ) ? $decoded : array();
		}

		return Response::success( is_array( $value ) ? $value : array() );
	}

	/**
	 * Normalizes one snippet into a picker row.
	 *
	 * @param array<mixed> $snippets Raw snippet list.
	 * @return array<int, array<string, mixed>>
	 */
	private function normalize_snippets( array $snippets ): array {
		$rows = array();

		foreach ( $snippets as $snippet ) {
			if ( ! is_array( $snippet ) || ! isset( $snippet['id'] ) ) {
				continue;
			}

			$is_global = ! empty( $snippet['igs'] )
				|| ( isset( $snippet['uid'] ) && self::FORCE_GLOBAL_SNIPPET_UID === $snippet['uid'] );

			$reference = 'sid~' . $snippet['id'] . ( $is_global ? '~gid' : '' );
			$label     = (string) ( $snippet['title'] ?? $snippet['name'] ?? $snippet['id'] );

			$rows[] = array(
				'value'     => $reference,
				'label'     => $label,
				'thumbnail' => (string) ( $snippet['iurl'] ?? $snippet['thumbnailUrl'] ?? '' ),
				'keywords'  => $this->snippet_keywords( $snippet ),
			);
		}

		return $rows;
	}

	/**
	 * Collects a snippet's keywords from both places they can live.
	 *
	 * There is no endpoint that lists the keywords available for a set of tags, so the
	 * keyword filter is built from the union across the current result set.
	 *
	 * @param array<string, mixed> $snippet Raw snippet.
	 * @return string[]
	 */
	private function snippet_keywords( array $snippet ): array {
		$keywords = array();

		foreach ( (array) ( $snippet['layoutKeywords'] ?? array() ) as $keyword ) {
			if ( is_string( $keyword ) && '' !== $keyword ) {
				$keywords[] = $keyword;
			}
		}

		// `meta` is a JSON string that may carry its own keywords.
		if ( isset( $snippet['meta'] ) && is_string( $snippet['meta'] ) ) {
			$meta = json_decode( $snippet['meta'], true );

			if ( is_array( $meta ) ) {
				foreach ( (array) ( $meta['keywords'] ?? array() ) as $keyword ) {
					if ( is_string( $keyword ) && '' !== $keyword ) {
						$keywords[] = $keyword;
					}
				}
			}
		}

		return array_values( array_unique( $keywords ) );
	}

	/**
	 * Normalizes one form field into a picker row carrying its allowed values.
	 *
	 * @param mixed $field Raw form field.
	 * @return array<string, mixed>|null Null when the field has no usable name.
	 */
	private function normalize_form_field( $field ): ?array {
		if ( ! is_array( $field ) || empty( $field['name'] ) ) {
			return null;
		}

		$name    = (string) $field['name'];
		$display = (string) ( $field['display'] ?? '' );
		$entries = array();

		foreach ( (array) ( $field['entries'] ?? array() ) as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['key'] ) ) {
				continue;
			}

			$entries[] = array(
				'value' => (string) $entry['key'],
				'label' => (string) ( $entry['label'] ?? $entry['key'] ),
			);
		}

		$control = (string) ( $field['userInterface'] ?? '' );

		return array(
			'value'           => $name,
			'label'           => ( '' !== $display && $display !== $name ) ? $display : $name,
			'description'     => ( '' !== $display && $display !== $name ) ? $name : '',
			'isPriceRelevant' => ! empty( $field['isPriceRelevant'] ),
			'isMandatory'     => ! empty( $field['isMandatory'] ),
			'dataType'        => (string) ( $field['dataType'] ?? '' ),
			'userInterface'   => $control,
			'isList'          => self::is_list_interface( $control ) || 'color' === (string) ( $field['dataType'] ?? '' ) || array() !== $entries,
			'entries'         => $entries,
			'columns'         => 'table' === (string) ( $field['dataType'] ?? '' ) ? self::table_columns( $field ) : array(),
		);
	}

	/**
	 * A table form field's column names, for the circulation column picker (W139).
	 *
	 * `/template/formFields/list` does not return a table's column definitions (the template keeps
	 * them as `tcs`, the API's `FormFieldsDto` leaves them out), so they are read from the rows of
	 * the table's default value: every key of every row, in the order first seen. A table whose
	 * default is empty has none to offer; the merchant types the column then. Should the API
	 * start returning `tableColumns`, those are used instead.
	 *
	 * @param array<string, mixed> $field Raw form field.
	 * @return string[]
	 */
	public static function table_columns( array $field ): array {
		$names = array();

		foreach ( (array) ( $field['tableColumns'] ?? array() ) as $column ) {
			$name = is_array( $column ) ? (string) ( $column['name'] ?? $column['n'] ?? '' ) : (string) $column;

			if ( '' !== $name ) {
				$names[ $name ] = true;
			}
		}

		if ( array() === $names ) {
			$rows = $field['value'] ?? null;
			$rows = is_string( $rows ) ? json_decode( $rows, true ) : $rows;

			foreach ( is_array( $rows ) ? $rows : array() as $row ) {
				foreach ( is_array( $row ) ? array_keys( $row ) : array() as $name ) {
					if ( '' !== (string) $name ) {
						$names[ (string) $name ] = true;
					}
				}
			}
		}

		return array_map( 'strval', array_keys( $names ) );
	}

	/**
	 * Tells whether a form field's editor control offers a fixed list of values.
	 *
	 * The editor's list controls, per the typings' `iExternalFFUiType`: `select-list`,
	 * `select-list+info`, `tab-list`, `image-list`, `image-list+caption`, `color-list` and
	 * `color`. Seen on a real account: a `color-list` entry carries the hex code as its key and
	 * the colour's name as its label, and an `image-list` entry often has no label at all.
	 *
	 * A field with `dataType: color` is a list too — the editor offers the template's colours —
	 * but `/template/formFields/list` returns **no entries** for it, so its values cannot be
	 * read from the API. Callers treat "a list with no entries" as "values unknown", never as
	 * "not a list". Matched by prefix, so a future `+variant` of a list is still a list.
	 *
	 * @param string $control The field's `userInterface`.
	 * @return bool
	 */
	public static function is_list_interface( string $control ): bool {
		foreach ( array( 'select-list', 'tab-list', 'image-list', 'color' ) as $list ) {
			if ( 0 === strpos( $control, $list ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Drops rows whose value was already seen.
	 *
	 * A field appears once per document as well as in the flat list, and the picker should
	 * offer it once.
	 *
	 * @param array<int, array<string, mixed>> $rows Picker rows.
	 * @return array<int, array<string, mixed>>
	 */
	private function unique_by_value( array $rows ): array {
		$seen   = array();
		$unique = array();

		foreach ( $rows as $row ) {
			$value = (string) $row['value'];

			if ( isset( $seen[ $value ] ) ) {
				continue;
			}

			$seen[ $value ] = true;
			$unique[]       = $row;
		}

		return $unique;
	}

	/**
	 * Renders inline SVG markup as a data URI.
	 *
	 * Impositions arrive as raw SVG source rather than as a URL, so there is nothing to put
	 * in an `src` until it is encoded. Percent-encoding is used rather than base64: both are
	 * valid here, but base64 reads as obfuscation to static analysis and grows the payload by
	 * a third for no benefit. The URI is only ever used as the `src` of an `img`, which cannot
	 * execute script in the document however the markup was encoded.
	 *
	 * @param string $svg Raw SVG markup.
	 * @return string Data URI, or an empty string.
	 */
	private function svg_to_data_uri( string $svg ): string {
		$svg = trim( $svg );

		if ( '' === $svg ) {
			return '';
		}

		return 'data:image/svg+xml;charset=utf-8,' . rawurlencode( $svg );
	}

	/**
	 * Runs a producer, caching a successful result for a short while.
	 *
	 * @param string   $key      Cache key suffix.
	 * @param callable $producer Returns a Response.
	 * @return Response
	 */
	private function cached( string $key, callable $producer ): Response {
		$transient = $this->cache_key( $key );
		$cached    = get_transient( $transient );

		if ( false !== $cached ) {
			return Response::success( $cached );
		}

		/*
		 * Every producer reshapes a response from Printess, and those responses are only as
		 * predictable as the account behind them. A shape nobody anticipated must come back
		 * as a failed Response that a picker can report, never as an exception that takes
		 * down whichever admin screen happened to ask.
		 */
		try {
			$response = $producer();
		} catch ( \Throwable $error ) {
			return Response::failure(
				sprintf(
					/* translators: %s: error message. */
					__( 'Printess returned something this plugin could not read: %s', 'printess-editor' ),
					$error->getMessage()
				)
			);
		}

		if ( $response->ok() ) {
			set_transient( $transient, $response->data(), self::CACHE_TTL );
		}

		return $response;
	}

	/**
	 * Builds a transient key scoped to the account the tokens point at.
	 *
	 * Changing a token or the API domain has to invalidate every cached list, otherwise
	 * a merchant who switches accounts keeps seeing the previous account's templates.
	 * Only a hash of the token goes into the key, never the token.
	 *
	 * @param string $key Cache key suffix.
	 * @return string
	 */
	private function cache_key( string $key ): string {
		$scope = md5(
			implode(
				'|',
				array(
					$this->settings->api_base_url(),
					(string) $this->settings->get( Defaults::SERVICE_TOKEN ),
					(string) get_option( 'printess_v2_catalog_cache_version', 1 ),
				)
			)
		);

		return self::CACHE_PREFIX . substr( $scope, 0, 12 ) . '_' . $key;
	}
}
