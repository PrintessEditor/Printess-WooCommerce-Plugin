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
 * Storage keys for product, cart and order data.
 */

namespace Printess\EditorV2\Product;

defined( 'ABSPATH' ) || exit;

/**
 * Every key this plugin stores data under, in one place.
 *
 * Two naming schemes live here on purpose, and the reason matters:
 *
 * - **Product meta** uses `_printess_v2_*`. Version 2 owns these, reading version 1's key
 *   as a fallback, so both plugins can be installed at once. The leading underscore keeps
 *   them out of the Custom Fields box, which version 1's unprefixed keys did not.
 * - **Cart and order keys reuse version 1's names verbatim**, hyphens and all. These are a
 *   wire format, not an implementation detail: an order placed under version 1 has to stay
 *   produceable, and Printess is already holding callback URLs for jobs in flight. New
 *   fields follow the same style so one order line does not mix two conventions.
 *
 * What version 1 called each of these, and how it shaped the value, is declared in
 * {@see Legacy_Product_Meta}. A new product setting is added in both files.
 */
final class Meta_Keys {

	/* -------------------------------------------------------- product meta */

	public const TEMPLATE_NAME                  = '_printess_v2_template_name';
	public const FORM_FIELDS                    = '_printess_v2_form_fields';
	public const MERGE_TEMPLATES                = '_printess_v2_merge_templates';
	public const PRINT_SETTING                  = '_printess_v2_print_setting';
	public const DROPSHIPPING                   = '_printess_v2_dropshipping';
	public const PRICE_CONFIG                   = '_printess_v2_price_config';
	public const SHOW_PAGE_COUNT                = '_printess_v2_show_page_count';
	public const BOOK_SETTINGS                  = '_printess_v2_book_settings';
	public const BOOK_SETTINGS_ENABLED          = '_printess_v2_book_settings_enabled';
	public const BOOK_INSIDE_PAGE_COUNT         = '_printess_v2_book_inside_page_count';
	public const BOOK_INSIDE_PAGE_COUNT_ENABLED = '_printess_v2_book_inside_page_count_enabled';
	public const PHOTOBOOK_THEME                = '_printess_v2_photobook_theme';
	public const PAGE_COUNT_OPTION              = '_printess_v2_page_count_option';
	public const SLIM_UI_ENABLED                = '_printess_v2_slim_ui_enabled';
	public const SLIM_UI_MERGE_TEMPLATE         = '_printess_v2_slim_ui_merge_template';
	public const SLIM_UI_FEATURES               = '_printess_v2_slim_ui_features';

	/**
	 * `yes`: the cart quantity is the design's data-table record count (v1's
	 * `printess_use_record_count_as_quantity`).
	 */
	public const RECORD_COUNT_QUANTITY = '_printess_v2_record_count_quantity';

	/**
	 * Circulation (W139): the table form field whose rows say how often each is printed, by name
	 * or label. Empty: no circulation. New in version 2; version 1 had no such setting.
	 */
	public const CIRCULATION_FIELD = '_printess_v2_circulation_field';

	/**
	 * The page shoppers go to after adding the product: a page slug, as version 1 stored it (W128).
	 */
	public const CART_REDIRECT_PAGE = '_printess_v2_cart_redirect_page';

	/**
	 * The editor theme this product opens in, over the shop's default; a Printess theme name (W129).
	 */
	public const EDITOR_THEME = '_printess_v2_editor_theme';

	/* ----------------------------------------- cart item data (version 1 names) */

	public const CART_SAVE_TOKEN      = 'printess-save-token';
	public const CART_THUMBNAIL_URL   = 'printess-thumbnail-url';
	public const CART_PAGE_COUNT      = 'printess-page-count';
	public const CART_FORM_FIELDS     = 'printess-price-relevant-form-fields';
	public const CART_PRICE_BREAKDOWN = 'printess-price-breakdown';
	public const CART_SLIM_UI_ITEM    = 'printess-slim-ui-item';
	public const CART_RECORD_COUNT    = 'printess-record-count';

	/** Circulation (W139): the design's prints per item, its price multiplier. */
	public const CART_CIRCULATION = 'printess-circulation';

	/**
	 * Version 1's cart key for "Item Usage": `{"<field>": count}` as JSON. Read, never written:
	 * a version 1 line still in a cart after the switch keeps its price from it (W127).
	 */
	public const CART_V1_ITEM_USAGE = 'printess-item-usage';

	/* ---------------------------------------- order item meta (version 1 names) */

	public const ORDER_SAVE_TOKEN        = '_printess-save-token';
	public const ORDER_THUMBNAIL_URL     = '_printess-thumbnail-url';
	public const ORDER_JOB_ID            = '_printess-job-id';
	public const ORDER_RESULT            = '_printess-result';
	public const ORDER_DROPSHIPPING      = '_printess-dropshipping';
	public const ORDER_PRODUCTION_STATUS = '_printess-production-status';
	public const ORDER_PRODUCTION_ERROR  = '_printess-production-error';
	public const ORDER_PAGE_COUNT        = '_printess-page-count';
	public const ORDER_FORM_FIELDS       = '_printess-price-relevant-form-fields';
	public const ORDER_PRICE_BREAKDOWN   = '_printess-price-breakdown';
	public const ORDER_SLIM_UI_ITEM      = '_printess-slim-ui-item';
	public const ORDER_RECORD_COUNT      = '_printess-record-count';
	public const ORDER_CIRCULATION       = '_printess-circulation';
	public const ORDER_SHOW_PAGE_COUNT   = '_printess-show-page-count';

	/**
	 * Until when version 1 had extended the line's save token (`Y-m-d H:i:s`, UTC). Version 2
	 * writes nothing here; it only reads it to decide whether a design can still be reopened.
	 */
	public const ORDER_VALID_UNTIL = '_printess-valid-until';

	/**
	 * The customer's own save token, kept when a merchant replaces the line's design (step 12).
	 * Written once, by the first edit, so later edits never lose what was actually ordered.
	 * Version 1's key and meaning.
	 */
	public const ORDER_ORIGINAL_SAVE_TOKEN = '_printess-original-save-token';

	/**
	 * The `dropship` block this plugin sent for a line (step 10). Kept apart from
	 * `_printess-dropshipping`, which stays version 1's scalar product definition id, so a shop
	 * that switches back to version 1 reads its own shape there (W120).
	 */
	public const ORDER_DROPSHIP_RECORD = '_printess-dropship-record';

	/* ------------------------------------- version 1's dropship status (read and written) */

	/** Per line, sent to Printess with a version 1 dropship order; its status callback must quote it. */
	public const ORDER_DROPSHIP_NONCE = '_printess-dropship-nonce';

	/** Tracking id from a version 1 dropship status callback. */
	public const ORDER_DROPSHIP_TRACKING_ID = '_printess-dropship-tracking-id';

	/** Tracking URL from a version 1 dropship status callback. */
	public const ORDER_DROPSHIP_TRACKING_URL = '_printess-dropship-tracking-url';

	/** Shipping status from a version 1 dropship status callback (`shipped` completes the order). */
	public const ORDER_SHIPPING_STATUS = '_printess_shipping-status';

	/** The design's form fields, fetched from a version 1 job's result (`result.ff`). */
	public const ORDER_V1_FORM_FIELDS = '_printess-form-fields';

	/* ---------------------------------------------------- order and customer */

	public const ORDER_DROPSHIP_ADDRESS_IDS = '_printess-dropship-address-ids';
	public const CUSTOMER_SHOP_USER_ID      = '_printess-shop-user-id';

	/**
	 * On an order this plugin copied to produce lines again: the id of the order it copies.
	 */
	public const ORDER_REPRODUCTION_OF = '_printess-reproduction-of';
}
