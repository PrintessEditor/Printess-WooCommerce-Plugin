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
 * Form control rendering for the settings screens.
 */

namespace Printess\EditorV2\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the handful of control types the settings screens need.
 *
 * Every method echoes directly and escapes at the point of output, so a reviewer can see
 * the escaping next to the value rather than tracing it back through a template engine.
 */
final class Fields {

	/**
	 * Name of the POST array every control writes into.
	 */
	public const INPUT_NAME = 'printess_v2_settings';

	/**
	 * Name of the POST array carrying "clear this credential" checkboxes.
	 */
	public const CLEAR_NAME = 'printess_v2_clear';

	/**
	 * Renders a single-line text control.
	 *
	 * @param array<string, mixed> $args Control arguments: key, label, value, help, placeholder, type.
	 * @return void
	 */
	public static function text( array $args ): void {
		$args = self::defaults( $args );
		$type = in_array( $args['type'], array( 'text', 'password', 'number', 'url' ), true ) ? $args['type'] : 'text';

		self::open( $args );

		printf(
			'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" placeholder="%5$s" class="regular-text"%6$s%7$s />',
			esc_attr( $type ),
			esc_attr( self::input_id( $args['key'] ) ),
			esc_attr( self::input_name( $args ) ),
			esc_attr( (string) $args['value'] ),
			esc_attr( (string) $args['placeholder'] ),
			'password' === $type ? ' autocomplete="off" spellcheck="false"' : '',
			'number' === $type ? ' min="0" step="1"' : ''
		);

		self::close( $args );
	}

	/**
	 * Renders a multi-line text control.
	 *
	 * @param array<string, mixed> $args Control arguments: key, label, value, help, placeholder.
	 * @return void
	 */
	public static function textarea( array $args ): void {
		$args = self::defaults( $args );

		self::open( $args );

		printf(
			'<textarea id="%1$s" name="%2$s" placeholder="%3$s" rows="4" class="large-text">%4$s</textarea>',
			esc_attr( self::input_id( $args['key'] ) ),
			esc_attr( self::input_name( $args ) ),
			esc_attr( (string) $args['placeholder'] ),
			esc_textarea( (string) $args['value'] )
		);

		self::close( $args );
	}

	/**
	 * Renders a credential field that never shows the stored value.
	 *
	 * The control submits empty when it is left alone, and the save handler reads that as
	 * "keep what is stored". A separate checkbox is the only way to clear a credential, so
	 * a half-finished edit or a stray click cannot silently unset a live token.
	 *
	 * @param array<string, mixed> $args Control arguments: key, label, value, help.
	 * @return void
	 */
	public static function secret( array $args ): void {
		$args   = self::defaults( $args );
		$stored = (string) $args['value'];
		$length = strlen( $stored );

		self::open( $args );

		if ( '' === $stored ) {
			printf(
				'<p><span class="printess-status printess-status--warn">%s</span></p>',
				esc_html__( 'Not set', 'printess-editor' )
			);
		} else {
			printf(
				'<p><span class="printess-status printess-status--ok">%s</span></p>',
				esc_html(
					sprintf(
						/* translators: %d: number of characters in the stored token. */
						__( 'Stored and in use (%d characters)', 'printess-editor' ),
						$length
					)
				)
			);
		}

		printf(
			'<input type="password" id="%1$s" name="%2$s" value="" placeholder="%3$s" class="regular-text" autocomplete="new-password" spellcheck="false" />',
			esc_attr( self::input_id( $args['key'] ) ),
			esc_attr( self::input_name( $args ) ),
			esc_attr(
				'' === $stored
					? __( 'Paste your token here', 'printess-editor' )
					: __( 'Leave empty to keep the stored token', 'printess-editor' )
			)
		);

		if ( '' !== $stored ) {
			printf(
				'<p class="printess-field__help"><label><input type="checkbox" name="%1$s" value="1" /> %2$s</label></p>',
				esc_attr( self::CLEAR_NAME . '[' . $args['key'] . ']' ),
				esc_html__( 'Remove the stored token', 'printess-editor' )
			);
		}

		self::close( $args );
	}

	/**
	 * Renders a checkbox.
	 *
	 * @param array<string, mixed> $args Control arguments: key, label, value, help.
	 * @return void
	 */
	public static function checkbox( array $args ): void {
		$args = self::defaults( $args );

		self::wrapper_open( $args );

		printf(
			'<label for="%1$s"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s /> %4$s</label>',
			esc_attr( self::input_id( $args['key'] ) ),
			esc_attr( self::input_name( $args ) ),
			checked( (bool) $args['value'], true, false ),
			esc_html( (string) $args['label'] )
		);

		self::help( (string) $args['help'] );

		echo '</div>';
	}

	/**
	 * Renders a native select, for short fixed lists where a search box would be noise.
	 *
	 * @param array<string, mixed> $args Control arguments: key, label, value, help, choices.
	 * @return void
	 */
	public static function select( array $args ): void {
		$args = self::defaults( $args );

		self::open( $args );

		printf(
			'<select id="%1$s" name="%2$s">',
			esc_attr( self::input_id( $args['key'] ) ),
			esc_attr( self::input_name( $args ) )
		);

		foreach ( (array) $args['choices'] as $value => $label ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( (string) $value ),
				selected( (string) $args['value'], (string) $value, false ),
				esc_html( (string) $label )
			);
		}

		echo '</select>';

		self::close( $args );
	}

	/**
	 * Renders a `<printess-select>`, the searchable control backed by a Printess list.
	 *
	 * The JavaScript attaches a loader to the element by its `data-source`, so the control
	 * only fetches when a merchant opens it.
	 *
	 * @param array<string, mixed> $args Control arguments: key, label, value, help, source,
	 *                                   placeholder, layout, allow_clear, allow_custom, empty_label.
	 * @return void
	 */
	public static function printess_select( array $args ): void {
		$args = self::defaults( $args );

		self::open( $args );

		/*
		 * The text input inside the element is the control when JavaScript does not run:
		 * the field stays visible, editable and saveable, and the custom element demotes it
		 * to a hidden value carrier once it takes over. A picker that silently disappears
		 * would make a product impossible to configure.
		 *
		 * It carries the id the label points at, so the label works before the script runs.
		 * The element moves that id onto its button when it takes over, because a label
		 * pointing at a hidden input focuses nothing.
		 */
		printf(
			'<printess-select name="%1$s" value="%2$s" data-source="%3$s" placeholder="%4$s" search-placeholder="%5$s" layout="%6$s"%7$s%8$s empty-label="%9$s" empty-value="%10$s"><input type="text" id="%11$s" data-printess-value="1" class="regular-text" name="%1$s" value="%2$s" placeholder="%4$s" /></printess-select>',
			esc_attr( self::input_name( $args ) ),
			esc_attr( (string) $args['value'] ),
			esc_attr( (string) $args['source'] ),
			esc_attr( (string) ( '' !== $args['placeholder'] ? $args['placeholder'] : __( 'Choose…', 'printess-editor' ) ) ),
			esc_attr__( 'Type to search', 'printess-editor' ),
			esc_attr( (string) $args['layout'] ),
			$args['allow_clear'] ? ' allow-clear' : '',
			$args['allow_custom'] ? ' allow-custom' : '',
			esc_attr( (string) ( '' !== $args['empty_label'] ? $args['empty_label'] : __( 'No selection', 'printess-editor' ) ) ),
			esc_attr( (string) $args['empty_value'] ),
			esc_attr( self::input_id( (string) $args['key'] ) )
		);

		self::close( $args );
	}

	/**
	 * Opens a labelled field wrapper.
	 *
	 * @param array<string, mixed> $args Control arguments.
	 * @return void
	 */
	private static function open( array $args ): void {
		self::wrapper_open( $args );

		if ( '' !== (string) $args['label'] ) {
			printf(
				'<label class="printess-field__label" for="%1$s">%2$s</label>',
				esc_attr( self::input_id( $args['key'] ) ),
				esc_html( (string) $args['label'] )
			);
		}
	}

	/**
	 * Closes a labelled field wrapper.
	 *
	 * @param array<string, mixed> $args Control arguments.
	 * @return void
	 */
	private static function close( array $args ): void {
		self::help( (string) $args['help'] );

		echo '</div>';
	}

	/**
	 * Renders help text below a control.
	 *
	 * @param string $help Help text.
	 * @return void
	 */
	private static function help( string $help ): void {
		if ( '' === $help ) {
			return;
		}

		printf( '<p class="printess-field__help">%s</p>', esc_html( $help ) );
	}

	/**
	 * Opens the field wrapper, optionally tying its visibility to another field.
	 *
	 * A merchant should not have to read help text to work out that a field does not apply.
	 * The attributes are inert without JavaScript, so the field simply stays visible, which
	 * is the safe direction to fail in: a setting you can see and ignore beats one you
	 * cannot find.
	 *
	 * @param array<string, mixed> $args Control arguments.
	 * @return void
	 */
	private static function wrapper_open( array $args ): void {
		$condition = $args['visible_when'] ?? null;

		if ( ! is_array( $condition ) || empty( $condition['key'] ) ) {
			echo '<div class="printess-field">';

			return;
		}

		printf(
			'<div class="printess-field" data-printess-show-if="%1$s" data-printess-show-if-value="%2$s">',
			esc_attr( self::input_id( (string) $condition['key'] ) ),
			esc_attr( implode( ',', array_map( 'strval', (array) ( $condition['values'] ?? array() ) ) ) )
		);
	}

	/**
	 * Fills in the arguments a control may omit.
	 *
	 * @param array<string, mixed> $args Control arguments.
	 * @return array<string, mixed>
	 */
	private static function defaults( array $args ): array {
		return array_merge(
			array(
				'key'          => '',
				'label'        => '',
				'value'        => '',
				'help'         => '',
				'placeholder'  => '',
				'type'         => 'text',
				'choices'      => array(),
				'source'       => '',
				'layout'       => 'list',
				'allow_clear'  => false,
				'allow_custom' => false,
				'empty_label'  => '',
				'visible_when' => null,
				'empty_value'  => '',
				'name'         => '',
			),
			$args
		);
	}

	/**
	 * Builds the `name` attribute for a setting key.
	 *
	 * The settings screens post one array; the product screen posts individual meta fields
	 * under their own names, so a control may override the name it submits under.
	 *
	 * @param array<string, mixed> $args Control arguments.
	 * @return string
	 */
	private static function input_name( array $args ): string {
		$name = (string) ( $args['name'] ?? '' );

		return '' !== $name ? $name : self::INPUT_NAME . '[' . $args['key'] . ']';
	}

	/**
	 * Builds the `id` attribute for a setting key.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function input_id( string $key ): string {
		return 'printess-v2-' . str_replace( array( '_', '[', ']' ), array( '-', '-', '' ), $key );
	}
}
