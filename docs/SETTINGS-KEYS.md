# Settings and data keys

What Printess Editor V2 stores, where, and how each value relates to the same value in
Printess Editor v1. It is the basis for the upgrade guide merchants get. (A **Printess → Migration**
screen for saved designs was planned for phase 4 and **does not exist yet**; nothing in the code reads
version 1's `{prefix}printess_saved_designs` table — corrected 2026-11-04.)

Last reviewed: 2026-09-24 against v1 `1.6.93`.

---

## The rule

| Layer | Strategy | Why |
|---|---|---|
| **Global options** | V2 owns `printess_v2_*`. A read falls back to the v1 option when V2's own is unset. | Both plugins can be installed at once without writing over each other, and a fresh V2 install behaves like the v1 install it replaces before anyone touches a setting. |
| **Product meta** | V2 owns `_printess_v2_*`, reading the v1 key as a fallback. | Same reason. The leading underscore also keeps the values out of the Custom Fields box, which v1's unprefixed keys did not. |
| **Cart item data** | **v1 keys reused verbatim**, extended with new ones. | A cart that exists at the moment a merchant switches plugins keeps working. |
| **Order item meta** | **v1 keys reused verbatim**, extended with new ones. | Order lines are load-bearing for production. An order placed under v1 must stay produceable under V2, and Printess already holds v1 `callbackUrl`s for jobs in flight. |

Reads resolve in three steps: the V2 option, then the v1 option it replaces, then the declared
default.

**The import is automatic and needs no screen.** `Compat\Installer` runs on activation, and on any
request where the plugin version recorded in `printess_v2_db_version` does not match the running one.
That second path is what covers a plugin **update**, which never fires an activation hook: WordPress
deactivates the old copy silently, swaps the files, and brings it back. The routine fills only the
settings V2 has no value of its own for, never modifies v1's options, and reports what it took over
as a one-time admin notice.

Because reads already fall through to v1, **correctness never depends on the import having run** —
it materializes values that were already being used.

> **Correction (2026-11-04).** That holds only for settings whose `legacy` entry in
> `class-defaults.php` names a v1 option. Three do not, because their v1 value needs translating:
> `printess_v2_approve_before_production` (from `printess_approval`),
> `printess_v2_default_dropshipping` (from `printess_system_default_dropshipping`) and
> `printess_v2_editor_domain` (from `printess_embed_html_url`). For these the importer is the
> **only** path, it runs once per site (`printess_v2_v1_import_done`), and a v1 value changed
> afterwards is never seen. Under the engine switch (SESSION-STATE, phase 6) the import is to run
> at the moment the merchant switches, with a before-and-after diff, which closes this gap. The whole map lives in one place in the code,
[`includes/settings/class-defaults.php`](../includes/settings/class-defaults.php); this document is
written against it.

---

## Global options

| V2 option | Reads v1 | Type | Default | Notes |
|---|---|---|---|---|
| `printess_v2_service_token` | `printess_service_token` | secret | — | Server only. v1 additionally abused this value as an AES key; V2 does not. |
| `printess_v2_shop_token` | `printess_shop_token` | secret-ish | — | May appear in page HTML. |
| `printess_v2_api_domain` | `printess_api_domain` | domain | `api.printess.com` | Normalized on read and write. |
| `printess_v2_editor_domain` | *(derived, see below)* | domain | `editor.printess.com` | |
| `printess_v2_editor_version` | — | `live`/`nightly`/`custom` | `live` | Selects the editor **build**, not the template version. |
| `printess_v2_editor_custom_version` | — | text | — | Only read when the version is `custom`. |
| `printess_v2_default_theme` | `printess_default_theme` | text | — | No API lists themes, so this stays a text field. |
| `printess_v2_editor_language` | — | `auto` or ISO 639-1 | `auto` | `auto` means the parameter is **omitted**, not sent empty. |
| `printess_v2_thumbnail_width` | `printess_thumbnail_width` | int px | `0` | `0` means "do not send". Capped at 1000. |
| `printess_v2_thumbnail_height` | `printess_thumbnail_height` | int px | `0` | Same. |
| `printess_v2_debug` | `printess_debug` | bool | `false` | **Behaviour change:** in v1 this also disabled `sslverify` on every outbound call. V2 only logs. |
| `printess_v2_default_print_setting` | — | text (picker) | — | Empty means `printSettingsTemplate` is omitted. |
| `printess_v2_approve_before_production` | `printess_approval` | bool | `false` | v1 stored `auto` / `manual`; `manual` imports as `true`. |
| `printess_v2_default_dropshipping` | `printess_system_default_dropshipping` | JSON | `{"mode":"none","productDefinitionId":null}` | v1 stored a bare id with sentinels; see the remap below. |
| `printess_v2_enable_design_save` | `printess_enable_design_save` | bool | `false` | Storefront tab, "Saved designs" card (step 13; it was in a `designs` group that no tab rendered). |
| `printess_v2_global_form_fields` | `printess_user_fields` (+ `printess_acf_field_mapping`, `printess_use_acf_name_instead_of_label`) | rows `[{name, value, source?: "variable", variable?}]` | `[]` | Editor tab, "Form fields for every product" (3b, W131). Preselected form fields for every personalizable product, sent whether or not the template has the field; a product's own row of the same name wins, a product option of that name decides. Read from v1 until stored: each listed user key becomes v1's form field (`Firstname` ← `customer.firstName`, `BillingCountry` ← `billingAddress.countryCode`, …), each listed ACF field (label, or name with the flag) its label/name or the mapping's rename ← `acf.<name>`. `all` is ignored (pre-flight warning). The switch back writes the user keys and unrenamed ACF fields into `printess_user_fields`, unless v1 says `all`. |
| `printess_v2_write_tracking_events` | `printess_write_tracking_events` (`on`) | bool | `false` | Storefront tab, "Tracking events" card (3b, W130). v1's events, same names and fields, to `dataLayer` or as `printess:<event>`. Read from v1's option until stored; the switch imports it, the switch back writes `on`. Product config `tracking` (`{name, labels}`) only while on; design page lines carry `quantity` for it. |
| `printess_v2_loop_button` | `printess_show_customize_on_archive_page` (any non-empty = on; `''` = off; unsaved says nothing) | bool | `true` | Storefront tab, "Adding to the cart" (3b, W134). Off: no button at all for a personalizable product on shop and category pages, as in v1. Filter `printess_v2_show_loop_button`. |
| `printess_v2_add_to_cart_after_design` | `printess_add_to_cart_after_customization` (as above) | bool | `true` | Storefront tab, "Adding to the cart" (W134). Off: the design waits in the theme form (`printess-design--designed`), the shop's button comes back, the design button says "Edit design". Filter `printess_v2_add_to_cart_after_design`. Config `addToCartAfterDesign`. |
| `printess_v2_button_classes` | `printess_customize_button_class` | text, class names separated by spaces | `''` | Storefront tab, "Design button" (W135). Added to the design button and the archive link, before `printess_v2_button_classes`. |
| `printess_v2_button_id` | `printess_customize_button_id`; v1's default `printess-customize-button` counts as unset | text, one class-safe word | `''` (no id) | Storefront tab, "Design button" (W135). First design button of the page only. Filter `printess_v2_button_id`. |
| `printess_v2_button_plain` | `printess_hide_internal_customize_button_classes` (`on`) | bool | `false` | Storefront tab, "Design button" (W135). Leaves out `button`, `alt` and the theme's element class. |
| `printess_v2_hide_ids` | `printess_ids_to_hide`; v1's default `wpadminbar, page` (any spacing) counts as unset | text, ids separated by commas | `''` | Storefront tab, "While the editor is open" (W136). Filter `printess_v2_hide_while_editing` (`{ids, classes}`). Config `hideWhileEditing`. |
| `printess_v2_hide_classes` | `printess_class_names_to_hide` | text, class names separated by commas | `''` | As above. |
| `printess_v2_save_reminder_minutes` | `printess_display_save_warning` (minutes) | int, 0–1440 | `0` (none) | Storefront tab, "Saved designs" card, shown only with saving on (W137). Config `saveReminder` (0 without saving). |
| `printess_v2_show_price_in_editor` | `printess_show_prices_in_editor` (only `on` is on; unsaved = off on a shop with a v1 token, unset otherwise) | bool | `true` | Editor tab, "Price and product" (W137). Off: `ui.writeSetting( 'pricing', 'hide' )`, the callback still answered. Config `editorPrice.show`. |
| `printess_v2_show_product_name_in_editor` | `printess_show_product_name_in_editor` (`on`) | bool | `false` | Editor tab (W137). Product config `price.name` only while on. |
| `printess_v2_legal_notice` | `printess_legal_notice` | text | `''` (WooCommerce's suffix) | Editor tab (W137). Replaces WooCommerce's price suffix in the editor only. Config `editorPrice.legalNotice`. |
| `printess_v2_warn_on_leave` | `printess_warn_on_tab_change` (`on`) | bool | `false` | Editor tab, "Leaving the editor" (W137). `beforeunload` while the editor is open with unsaved changes. Config `warnOnLeave`. |
| `printess_v2_import_image_urls` | `printess_image_autoupload_disabled` (inverted: `on` = off) | bool | `true` | Editor tab, "Images in preset form fields" (W138). Preset form field values that are image addresses are imported into the editor when a design starts from the template. Config `importImageUrls`. The switch back writes `on` for off, `''` for on. |
| `printess_v2_email_thumbnail` | — | bool | **`true`** | Design thumbnail in order emails. |
| `printess_v2_add_to_cart_transport` | — | `auto`/`form`/`store-api`/`direct` | `auto` | Manual override for the theme compatibility layer. |
| `printess_v2_db_version` | — | internal | — | Written on activation. |
| `printess_v2_saved_design_migration_state` | — | internal | — | Resumable cursor for the saved-design migration. |
| `printess_engine` | *(resolved, see below)* | `legacy`/`v2` | — | **Both engines (2.x).** Which engine `printess.php` runs. Not prefixed `printess_v2_`: it belongs to the bootstrap, not to version 2. Autoloaded. Removed by `uninstall.php`. W118. |
| `printess_engine_reverse_backup` | — | internal | — | **2.x.** What the last switch back overwrote: `{time, options: {name: old or null}, products: [{id, key, value or null}]}` (W122). Not autoloaded; removed by `uninstall.php`. |


**`printess_engine`** — read while the plugin file is included. When it is unset or invalid, it is
resolved once and stored at once: `legacy` if `printess_shop_token` or `printess_service_token` is
non-blank, or any product or variation (publish, private, draft, pending, future) has a non-empty
`printess_template`; otherwise `v2`, unless WordPress < 6.5 or WooCommerce < 9.0, which also gives
`legacy`. Changed only by the Engine screen (`admin_post_printess_engine_switch`,
`manage_woocommerce`, nonce) or by deleting the option. The constant **`PRINTESS_ENGINE`**
(`legacy`/`v2`, wp-config.php) overrides it without writing it. The per-user transient
`printess_engine_switched_{user id}` (60 s) carries the confirmation to the next screen:
`{engine, imported, copied}`. Switch form fields: `engine`, `import` (`overwrite` default / `keep`,
into v2), `reverse` (`copy` default / `leave`, back to v1).

**Version 1 links (2.x, W123).** Public query vars `printess-save-token` and `design_name` on the
product page → `printessProducts[id].openDesign = {saveToken, displayName}` for the main product.
v1's add-to-cart fields `printess-save-token` and `printess-thumbnail-url` are taken by v2's
`Cart_Item_Data` when no `printess_v2_design_ref` came.

### Deliberately not carried over: per-language product settings

The Shopware integration has a "per-language product settings" switch, because in Shopware every
custom field is language-scoped by default and merchants kept configuring a product in one language
and then finding it unconfigured in another.

**WordPress has no equivalent problem.** Post meta is not language-scoped; the multilingual plugins
that do translate a shop (WPML, Polylang) work by duplicating the product as a separate post, which
the product settings resolver already follows through the parent chain. A switch here would be a
setting that does nothing, so there is none: Printess product settings are stored once and apply in
every language.

Storefront wording is a different matter and is handled the normal WordPress way — every user-facing
string goes through the `printess-editor-v2` text domain, so any translation plugin can translate it.

### Values that need translating, not copying

**`printess_v2_editor_domain`** — v1 had no editor domain setting. It stored
`printess_embed_html_url`, defaulting to `https://editor.printess.com/printess-editor/embed.html`,
and derived the loader URL by stripping the query, the fragment and the last path segment. The
importer takes the scheme and host of that URL and discards the rest. A merchant who pointed v1 at
a custom editor build through this URL should check the Connection tab afterwards.

**`printess_v2_approve_before_production`** — v1's `printess_approval` is the string `auto` or
`manual`. `manual` imports as `true`, anything else as `false`.

**`printess_v2_default_dropshipping`** — v1's `printess_system_default_dropshipping` is a bare
integer with sentinel values. The importer maps it:

| v1 value | V2 value |
|---|---|
| `-2`, empty | `{"mode":"none","productDefinitionId":null}` |
| `-1` | `{"mode":"none","productDefinitionId":null}` |
| `0` | `{"mode":"template","productDefinitionId":null}` |
| a positive id | `{"mode":"dropshipping","productDefinitionId":<id>}` |

**Booleans generally** — v1 stored these as the string `on`, as an empty string, and in a few
places as `auto`. Several v1 options also declared a default in `register_setting()` that
contradicted the default in their own getter, so the value a merchant saw was not always the value
that was stored. The importer reads through the same tolerant boolean normalizer everywhere, and
a before-and-after diff is planned for the moment of switching engines (no such screen exists yet).

### v1 options V2 does not carry over

These belong to features that are out of scope, or to features scheduled for phase 5 and not yet
implemented. **Nothing is deleted** — v1's options stay untouched, so switching back is possible.

*Out of scope:* `printess_embed_html_url` (superseded), `printess_output_format`,
`printess_jpg_compression`, `printess_saved_design_lifetime`,
`printess_ordered_design_lifetime`, `printess_access_token`, `printess_ask_for_name_on_resave`,
`printess_show_original_product_in_basket`, `printess_enforce_design_name`,
`printess_delete_original_basket_item_only_on_same_design_name`,
`printess_disable_basket_warning_on_unpersonalized_items`. (`printess_image_autoupload_disabled` is
`printess_v2_import_image_urls` since W138.)

*Carried over since 3b, W133–W137 (2026-11-26):* `printess_customize_button_class`,
`printess_hide_internal_customize_button_classes`, `printess_customize_button_id`,
`printess_ids_to_hide`, `printess_class_names_to_hide`, `printess_add_to_cart_after_customization`,
`printess_show_customize_on_archive_page`, `printess_show_prices_in_editor`,
`printess_show_product_name_in_editor`, `printess_legal_notice`, `printess_display_save_warning`,
`printess_warn_on_tab_change` — see the table above. Version 2 stores its booleans as `1`/`0`
since W133 (an empty string reads as unset).

`printess_ordered_design_lifetime` stays out by the merchant's decision of 2026-10-06: ordered
designs are not extended, so reorder (step 11) is offered only within the token lifetime (W79).

*Deferred to phase 5:* `printess_displaylineitemid`. (`printess_user_fields`,
`printess_acf_field_mapping` and `printess_use_acf_name_instead_of_label` are read into
`printess_v2_global_form_fields` since 3b, W131.) (`printess_write_tracking_events` is
`printess_v2_write_tracking_events` since 3b, W130.)

*Internal to v1:* `printess_saved_designs_db_version`, `printess_last_cleanup`.

*Since 1.7.0 (v1, legacy engine):* `printess_last_cleanup` is written by the weekly Action Scheduler
job `printess_cleanup_saved_designs` (group `printess-editor`), which deletes saved designs expired
more than 30 days ago. Filter `printess_saved_designs_cleanup_grace_days` (int, default 30). W110.

---

## Product meta

V2 writes `_printess_v2_<name>` and falls back to the v1 key on read.

| V2 product meta | Reads v1 | Shape |
|---|---|---|
| `_printess_v2_template_name` | `printess_template` (product), `printess_template_name` (variation) | string. **Non-empty means the product is personalizable.** |
| `_printess_v2_form_fields` | — | `[{name, value, source?: "variable", variable?}]`, stored as a PHP array. No `source` means fixed. For a variable row `value` is the fallback. `variable` is one of `customer.firstName\|lastName\|fullName\|email\|customerNumber\|company`, `billingAddress.*` / `shippingAddress.*` × `street\|zipcode\|city\|country`, or `property.<id>` where `<id>` is the attribute key, decoded (`pa_material`, `material`, `размер`). Rows named like a variation attribute are refused on save. Edited on the product only; variations inherit it |
| `_printess_v2_merge_templates` | `printess_merge_template_1..3`; on a variation flagged `printess_template_is_merge_template = on`, the parent's v1 list plus the variation's `printess_template_name` | `[{templateName, mergeMode?, documentName?, spreadIndex?}]` as a PHP array, only keys that are set; `mergeMode` absent = `merge`; `templateName` a template or `sid~<id>[~gid]`; `documentName` a document of the **merged** template. Also on variations: a variation's list replaces the parent's, an empty one inherits. The JSON string `[]` is an explicit empty list, stored only when a v1 list would otherwise come back. Every legacy shape (strings, JSON, HTML-encoded JSON) is read by `Merge_Templates::normalize()` |
| `_printess_v2_print_setting` | — | string |
| `_printess_v2_dropshipping` | `printess_dropshipping` | same JSON shape as the global default, remapped from v1's bare id the same way |
| `_printess_v2_book_settings` | — | sparse `iExternalBookSettings` as a PHP array, typed by `Product\Book_Settings::sanitize()`: text `spine`, `hinge`, `edgeX`, `edgeY`, `bleedX`, `bleedY` (a bare number becomes a pixel number), `bookImposition`, `coverImposition`; int `minPages`, `maxPages`, `initialFreestylePhotobookPages` (> 0), `debossedCoverImageCount` (0–4), `addSpreads` (1 or 2); bool `layflat`, `lockCoverInside`, `useDebossedCover` (absent = template decides); `previewCoverType` hard/soft |
| `_printess_v2_book_settings_enabled` | — | `"yes"` or absent. Applies the settings; also marks the product as a Magic Photobook (W75) |
| `_printess_v2_book_inside_page_count` | — | int ≥ 4 as a string |
| `_printess_v2_book_inside_page_count_enabled` | — | `"yes"` or absent; never on together with the Magic switch |
| `_printess_v2_photobook_theme` | — | theme name, sent as form field `PHOTOBOOK_THEME` |
| `_printess_v2_page_count_option` | `printess_page_count_option` | the name of the variation attribute whose values are page counts. Never set together with the fixed count (refused on save; the fixed count is ignored if both are stored) |
| `_printess_v2_cart_redirect_page` | `printess_cart_redirect_page` (3b, W128) | The page shoppers go to after adding the product: a page slug, its published page's address or else `site_url( slug )`. `#none` = WooCommerce's own behaviour, stored only where v1's value would otherwise show through; deleted otherwise. Product only; variations use the parent's |
| `_printess_v2_editor_theme` | `printess_editor_theme` (3b, W129) | The Printess theme the editor opens this product in, over the shop's `default_theme`, everywhere the editor opens for it (product page, SlimUi, cart edit, reorder, saved designs, admin order editor). `#none` = the shop default over a v1 value; deleted otherwise. Product only; variations use the parent's |
| `_printess_v2_circulation_field` | new (W139) | Circulation: the table form field (name or label, free text) whose rows say how often each is printed. Empty = no circulation. Product only; variations use the parent's. Pricing card |
| ~~`_printess_v2_circulation_column`~~ | removed 2026-11-27 (prompt 175) | Was the table's column with the print count. The column is always `circulation`, the only one Printess's renderer repeats rows for; never stored on a product here |
| `_printess_v2_price_config` | `printess_item_usage` (as `pricePerUnit`, 3b, W127) | `{includedPageCount: int, pricePerPage: float, formFieldPrices: [{formFields: [{name, value, compareBy?: "length", operator?}], label?: string\|{lang: text}, price: float, pricePerPage: float}], pricePerUnit: [{name, label?: string\|{lang: text}, price: float}]}` as a PHP array, canonical (`Pricing\Price_Config::sanitize()`); defaults (`compareBy: value`, `operator: equals`) not stored; a list field's condition value is the entry **key**. `pricePerUnit` is v1's "Item Usage": the field's leading whole number above 0 times `price`, per unit. v1's JSON (`[{formFieldName, pricePerUsage}]` or `{"<field>": price}`) is read as the fallback; the reverse import writes the list form back. Product only; variations use the parent's. Deleted when it charges nothing and includes no pages, **except** when v1's `printess_item_usage` still prices something: then an empty configuration is kept, so the fallback does not come back |
| `_printess_v2_show_page_count` | — (v1's `printess_page_count_option` is unrelated) | `"yes"` or absent. Shows "Pages: n" on cart and order lines. Off by default |
| `_printess_v2_book_settings` | — | sparse object passed to `adjustBook()` |
| `_printess_v2_book_settings_enabled` | — | bool |
| `_printess_v2_book_inside_page_count` | — | int, at least 4 |
| `_printess_v2_book_inside_page_count_enabled` | — | bool |
| `_printess_v2_photobook_theme` | — | string, sent as the form field `PHOTOBOOK_THEME` |
| `_printess_v2_slim_ui_enabled` | — | `"yes"` or absent. Product only (a variation reads its parent). While on, the product page shows SlimUi and ignores the merge templates, book settings and page-based pricing, which stay stored |
| `_printess_v2_slim_ui_merge_template` | — | string, sent as `merge1` on the product page only, never with a save token. Kept while SlimUi is off |
| `_printess_v2_slim_ui_features` | — | list of `pageNavigation`, `thumbnailNavigation`, in that order (`Product\Slim_Ui::features()` is the one list); absent for none; `none`, a bare string or JSON are read too. `thumbnailNavigation` is ignored while `pageNavigation` is on |

**Every one of these is read with variation → parent fallback**, through one resolver. An empty
value on a variation must never hide the parent's value.

### Where the v1 translation lives, and why it is a complete list

`includes/product/class-legacy-product-meta.php` declares **every** key in the table above,
including the ones with nothing to inherit — those carry an empty alias list and a comment
saying why. It is a complete statement rather than a list of the interesting cases, so that
adding a setting to `Meta_Keys` without deciding what v1 called it is a visible omission
rather than a silent loss of history. A test asserts the two stay in step.

Three of them cannot be a plain key alias, because v1 stored a different shape:

| V2 key | v1 shape | Conversion |
|---|---|---|
| `_printess_v2_template_name` | sometimes `array( 'printess_template' => 'Name' )` instead of the bare name | unwrapped on read. v1's own reader guards against this and logs an error, so it exists in live databases |
| `_printess_v2_merge_templates` | three numbered scalars, each a name or hand-typed JSON; on a flagged variation the template name | collapsed into one ordered list, empties skipped, JSON and HTML-encoded JSON decoded; a flagged variation gets the parent's list plus its own template and keeps the parent's template (W67) |
| `_printess_v2_dropshipping` | a bare id with sentinels | `-2`/`-1` → none, `0` → template, positive → that product definition. The **same** function serves the global default and the per-product override, so the two readings cannot drift |

`printess_custom_formfield_mappings` is **dropped, not migrated** (decided 2026-09-25). It was v1's
free-text rename from an attribute (and its values) to a differently named form field. V2 matches
option names to form field names exactly, as the integration guide specifies, and the product
screen now reports per option whether the template has a matching field. A merchant who relied on
the rename renames the template field or the attribute instead. No product on this shop used it.
`printess_ui_version` (`classical`/`bcui`) is likewise not SlimUi — it selects the editor's own
interface.

### The edit screen reads the same fallback

The product screen shows a v1-configured product's real settings, not empty fields. Two
readers exist for this, and picking the wrong one is a bug in both directions:

| Reader | Used by | Behaviour |
|---|---|---|
| `Product_Settings::get()` | storefront, production, pricing | walks variation → parent, applies the `printess_v2_product_setting` filter |
| `Product_Settings::get_own()` | edit screens only | the value stored **on that post**, v1 keys included, no parent walk and no filter |

A field must show what is stored at the level being edited. Showing the parent's value on a
variation would claim an override that does not exist and create one on the next save; showing
a filtered value would invite the merchant to save a computed value as stored data.

v1 product meta with no V2 equivalent yet:
`printess_ui_version` (by design: every product opens in the panel editor).
(`printess_cart_redirect_page` is read since 3b as `_printess_v2_cart_redirect_page`, W128: a page
slug. `printess_editor_theme` is read since 3b as `_printess_v2_editor_theme`, W129. For both,
`#none` (`Product_Settings::NO_VALUE`) stored = the default chosen over a v1 value: reads as empty, no fallback. POST field
`printess_ignore_redirect` = go to the cart, from v1's pages and v2's linked designs.)
(`printess_output_type`, `printess_dpi`, `printess_jpg_compression` and `printess_output_files` are
read when producing since 3a, W121. `printess_use_record_count_as_quantity` is read since 3b as
`_printess_v2_record_count_quantity`, W126: `yes` or empty; cart key `printess-record-count`, order
key `_printess-record-count`. v1's cart key `printess_hide_quantity` was never read by v1 and is not
carried over. `printess_item_usage` is read since 3b as `_printess_v2_price_config[pricePerUnit]`,
W127; v1's cart key `printess-item-usage` (`{"<field>": count}`) is read for v1 lines still in a cart
and posted by cached v1 pages as `printess_item_usage`, never written.)
(`printess_page_count_option` is read since step 07 as `_printess_v2_page_count_option`.)
(`printess_custom_formfield_mappings` is dropped, see above. `printess_template_is_merge_template`
is read since step 06: see `_printess_v2_merge_templates` and W67.)

### Product screen form fields

| Posted field | Meaning |
|---|---|
| `_printess_v2_form_fields[<i>][name\|source\|variable\|value]` | One preselected row. `<i>` is the stored index or `new<n>` for an added row; order is kept, keys are not |
| `_printess_v2_form_fields_present` | Marker: the rows editor was on the page. Without it the stored rows are left alone, so a panel that failed to render cannot wipe them |
| `_printess_v2_merge_templates[<i>][mergeMode\|templateName\|documentName\|spreadIndex]` | One merge row on the product, indexed like the form field rows |
| `_printess_v2_merge_templates_present` | Marker for the merge rows, same purpose |
| `_printess_v2_price_config[includedPageCount\|pricePerPage]`, `[formFieldPrices][<i>][price\|pricePerPage\|label]`, `[…][label][<lang>]`, `[…][formFields][<j>][name\|compareBy\|operator\|value]`, `[pricePerUnit][<i>][name\|price\|label]` | The Pricing card. Numbers in the shop's decimal format |
| `_printess_v2_show_page_count` | Checkbox, `yes` |
| `_printess_v2_price_config_present` | Marker for the Pricing card and the page count checkbox |
| `_printess_v2_book_settings[<key>]`, `_printess_v2_book_settings_enabled`, `_printess_v2_book_inside_page_count`, `_printess_v2_book_inside_page_count_enabled`, `_printess_v2_photobook_theme`, `_printess_v2_page_count_option` | The Photobook card. A switched-off mode's fields are disabled and not posted |
| `_printess_v2_book_present` | Marker for the Photobook card |
| `_printess_v2_slim_ui_enabled`, `_printess_v2_slim_ui_merge_template`, `_printess_v2_slim_ui_features[]` | The SlimUi card (step 14). The merge template and the features are posted, and kept, while SlimUi is off; the cards SlimUi hides are still posted too |
| `_printess_v2_slim_ui_present` | Marker for the SlimUi card |
| `_printess_v2_merge_templates_variation[<loop>][<i>][…]` | One merge row on the variation in row `<loop>` of the variations list |
| `_printess_v2_merge_templates_present_variation[<loop>]` | Marker for that variation's merge rows |

Transient `printess_v2_ff_refused_<product>_<user>` (10 minutes) carries rows a save refused
because they are named like a variation option, to the next render of the panel, which shows
them in place and deletes it.

### Storefront page configuration (step 04)

Added to `window.printessProducts[<id>]`. None of it is personal; the page stays cacheable.

| Key | Shape |
|---|---|
| `optionMap` | `[{groupId: "attribute_pa_size", optionId: "<slug or text>", name: "<default-language group>", value: "<default-language option>"}]`, every variation attribute and option |
| `groupNames` | default-language variation attribute names; a preset row with one of these names is ignored |
| `preselected` | `[{name, value: string\|null, variable?}]`. Fixed and `property.*` rows arrive resolved; a customer row keeps its `variable` and carries its fallback as `value` |
| `hasCustomerFields` | whether the browser needs to ask for the shopper's own values |
| `price` | `{display: float, regular: float, suffix: string}` — the product's own display price (on a variable product the lowest variation's), shown until WooCommerce settles on a variation. `suffix` is the tax note, empty when it carries a `{price_…}` placeholder. Display only (W62) |
| `recordQuantity` | "record count is quantity" (W126); `false` when the product has circulation |
| `circulation` | `{field, column}` or `null` (W139): the editor's price is multiplied by the prints the page counts (`core.circulationCount`). Also on the design pages' `printessCartLine` |

Added to `window.printessConfig` (shop-wide):

| Key | Shape |
|---|---|
| `currency` | `{code, symbol, format, decimals, decimal, thousand, trimZeros}` — WooCommerce's own price formatting. `symbol` and `format` (a `sprintf` pattern, `%1$s` symbol, `%2$s` amount) are entity-decoded. `trimZeros` is read from `wc_price( 1 )` (W62) |

`window.printessConfig.customer` is the URL of the admin-ajax action
`printess_v2_customer_fields`: no input, `no-store`, returns `{variable: value}` for the logged-in
user and `{}` for a guest (W52). Filter `printess_v2_customer_variable` adjusts a value (for
example an ERP customer number). Filters `printess_v2_default_language_product_id` and
`printess_v2_default_language_term_id` cover multilingual setups other than WPML and Polylang.

### SlimUi (step 14, 2026-10-09)

No new stored key: the product meta above, the cart's `printess-slim-ui-item` and the order's
`_printess-slim-ui-item` existed since phase 0 and are now written and read.

| Name | Kind | Meaning |
|---|---|---|
| `printess-slim-ui-on` | body class, product screen | SlimUi is on: the merge template cards (product and variations), the Photobook card and the "Additional pages" pair of the Pricing card are hidden (`[data-printess-slim-hide]`). Set by `admin_body_class` and by the switch |
| `window.printessProducts[<id>].slimUi` | page config | `{features: string[], mergeTemplate?: string, variations: [{variation_id, attributes, display_price, display_regular_price, is_purchasable, is_in_stock}]}`. Present only on a SlimUi product, whose config then has no `mergeTemplates`, `variationMerge` or `book` |
| `window.printessConfig.slimUi` | page config | `{loaderUrl, selectors: {variations, gallery: {root, slide, clone, active, controls}, price}}` |
| `window.printessCartLine.slimUi` | page config | `true` for a cart or ordered line made in SlimUi: the edit and reorder page is SlimUi's (`views/slim-ui-edit-page.php`) |
| `printess_v2_slim_ui_selectors` | filter | The selectors above; theme quirks go here |
| `printess_v2_slim_ui_button_label` | filter | `(string, $product)`: the SlimUi page's add-to-cart button, default the product's own add-to-cart text |
| `data-printess-media` | attribute on gallery images | The index of the product image an image shows (P25) |

### Product screen routes (admin, `manage_woocommerce` + `edit_product`)

| Route | Purpose |
|---|---|
| `GET /catalog/template-form-fields?template=&refresh=1` | template fields; `refresh` skips the transient |
| `GET /product/options?product=` | the product's saved variation options, grouped, for "Check again" |
| `POST /product/sync` `{product, template, fields[], keep{options[], values{option: []}, variations[]}, apply}` | preview the template sync, or apply it (W59) |

Filter `printess_v2_sync_max_new_variations` (default `WC_MAX_LINKED_VARIATIONS`, 50) caps how many
variations one sync run creates. Nothing new is stored: the sync writes WooCommerce's own product
attributes, default attributes and variations.

---

## Cart item data

v1 keys are reused so a live cart survives the switch.

| Key | From v1 | Meaning |
|---|---|---|
| `printess-save-token` | yes | The design. Its presence is what makes a line personalized. |
| `printess-thumbnail-url` | yes | Preview image, stored only when non-empty. |
| `printess-page-count` | new | Page count from `priceInfo.pageCount`; `0` for SlimUi and non-book templates. |
| `printess-price-relevant-form-fields` | new | Flat `{name: value}` map. |
| `printess-price-breakdown` | new | Written by the server-side calculator, never by the browser. |
| `printess-slim-ui-item` | new | Makes edit and reorder open SlimUi. |
| `printess-record-count` | new (W126) | "Record count is quantity": the design's records, pinned as the line's quantity. |
| `printess-circulation` | new (W139) | Circulation: the design's prints per item, read on the server from the save token's form fields (`/template/formFields`); the browser's count only when Printess cannot be asked. The line's price is (product price + surcharges) × prints; the quantity stays the shopper's. |

Every personalized add gets its **own cart line**, so two different designs of the same product
never stack into one line and lose a save token. Quantity stays editable within a line.

### Cart order (2026-10-06)

| Name | Kind | Meaning |
|---|---|---|
| `printess_v2_newest_cart_items_first` | option, bool, default `false`, Storefront tab (`display` group) | Sort the cart newest first. No v1 option: version 1 always sorted newest first |
| `printess-added-at` | cart item field (not item data: set on `woocommerce_add_cart_item`, after the key is computed) | Unix time with microseconds; one value per request. Kept by the session and by a step 05 edit. Never copied to the order |
| `printess_date_added` | v1 cart item data, **read only** | `Y-m-d H:i:s` UTC; the sort's fallback for carts filled under version 1 |

### Cart line editing (step 05)

No new cart key. An edit **replaces** the line (`Cart\Cart_Line_Editor`): every key on the line
travels to the clone except WooCommerce's computed ones (`key`, `product_id`, `variation_id`,
`variation`, `quantity`, `data`, `data_hash`, `line_*`); `printess-save-token`, `-page-count` and
`-price-relevant-form-fields` are overwritten, `-thumbnail-url` only when a new one was sent, and
`printess-price-breakdown` is dropped for step 08 to recompute.

| Name | Kind | Meaning |
|---|---|---|
| `printess-edit-design` | public query var on the cart URL | The line to edit (its cart item key). Answered at `template_redirect` with the standalone edit page, or a redirect to the cart when this cart has no such personalized line |
| `POST /printess/v2/cart/replace` | REST | `{key, nonce, save_token, thumbnail_url?, attributes?, page_count?, form_fields?}` → `200 {cart_item_key, redirect}`, `403` bad nonce, `409 {message}` with WooCommerce's refusal |
| `printess_v2_edit_line_<key>` | nonce action | Printed into the edit page; for guests WooCommerce binds it to the session |
| `window.printessCartLine` | page config | `{mode: "edit", key, nonce, request: {key, nonce}, saveUrl, afterSaveUrl, backUrl, saveToken, thumbnailUrl, productId, variationId, attributes, optionMap, variations[{variation_id, attributes, display_price, display_regular_price, is_purchasable, is_in_stock}], price, customPricing, book}`. The script posts `request` plus the design to `saveUrl`, then goes to `afterSaveUrl`. Before 2026-10-06 the route was `replaceUrl`, which the script still reads |
| `extensions['printess-editor-v2'].editUrl` | Store API cart item | The edit page address, for custom block carts |
| `printess_v2_show_edit_design_link` | filter | `(bool, $item)`: show the "Design: Edit design" item data row |
| `printess_v2_edit_design_label` | filter | Link text |
| `printess_v2_edit_design_classes` | filter | `(string[])`: classes on the link. Default `printess-edit-design printess-edit-design--button button` plus the theme's button element class: a compact button at the foot of the line's details, "Design:" label hidden. Return only `printess-edit-design` for the plain text link |
| `printess_v2_edit_design_page_url` | filter | `(url, key)`: change the edit page address |
| `printess_v2_edit_design_url` | filter | Ask for a line's address: `apply_filters( 'printess_v2_edit_design_url', '', $key )`, empty for a line without a design |
| `printess_v2_cart_edit_theme_head` | filter | `true` prints the theme's `wp_head`/`wp_footer` on the edit page (default: only the plugin's assets) |

Scripts: `printess-v2-core` (`core.js`, carries `window.printessConfig`), `printess-v2-editor`
and `printess-v2-cart-edit`, both depending on the core.

### Reorder (step 11)

No new key is written anywhere; **the order is only read.** "Add to basket" on a personalized
order line opens a copy of its design on the same standalone page as step 05
(`Storefront\Design_Page`); the save adds a **new** cart line through the normal staging and
add-to-cart path, with the editor's new token, the ordered quantity, the variation the editor
ended on, and `printess-slim-ui-item` taken from the ordered line.

| Name | Kind | Meaning |
|---|---|---|
| `printess-reorder`, `printess-order`, `printess-key` | public query vars on the cart URL | Order line id, order id, and the order key (guest orders only). Answered at `template_redirect` with the reopen page, or a redirect to My Account (logged in) or the shop |
| `printess-add-again` (+ `printess-order`, `printess-key`, `_wpnonce`) | public query var on the cart URL | A plain line of an order whose "Order again" is hidden: added to the cart through `WC()->cart->add_to_cart()` with the ordered product, variation, attributes and quantity; then back to the order (referer) with WooCommerce's "added to your cart", or to the cart when `woocommerce_cart_redirect_after_add` is `yes`. Nonce action as below |
| `POST /printess/v2/cart/reorder` | REST | `{order_id, item_id, order_key?, nonce, save_token, thumbnail_url?, attributes?, page_count?, form_fields?}` → `201 {cart_item_key, cart_hash, redirect}`; `403` bad nonce or not this visitor's line; `409 {message}` the ordered token sent back, or WooCommerce's refusal |
| `printess_v2_reorder_<order>_<item>` | nonce action | Printed into the reopen page |
| `window.printessCartLine` (reorder) | page config | As above with `mode: "reorder"`, `request: {order_id, item_id, order_key?, nonce}`, `afterSaveUrl` = the cart, `backUrl` = the order (or the referer), and `strings: {loadFailed, saveFailed}` |
| `printess_v2_show_reorder_button` | filter | `(bool, $item, $order)`: show "Add to basket" (design lines and, on orders with a design, plain lines) |
| `printess_v2_reorder_label` | filter | Button text, default "Add to basket" |
| `printess_v2_reorder_statuses` | filter | `(string[], $order)`: statuses whose lines offer it; default `wc_get_is_paid_statuses()` |
| `printess_v2_reorder_design_lifetime_days` | filter | `(int, $order)`: days after the order a design can be reopened; default 30 (Printess's save token lifetime), 0 for no limit. A line's `_printess-valid-until` wins |
| `printess_v2_hide_order_again_button` | filter | `(bool, $order)`: hide WooCommerce's "Order again" on orders with a design; default `true`. Where it is hidden, plain lines get "Add to basket" too; `false` keeps the button and gives plain lines none |
| `printess-v2-order-again-design` | transient cart item data | Set by `woocommerce_order_again_cart_item_data` on a personalized line; the line is then refused in validation and never reaches a cart |

---

## Order item meta

Reused verbatim from v1, including the kebab-case style, so that orders placed under v1 stay
produceable and so that production callbacks already registered with Printess still match.

| Key | From v1 | Meaning |
|---|---|---|
| `_printess-save-token` | yes | The design. |
| `_printess-thumbnail-url` | yes | Preview image. |
| `_printess-job-id` | yes | Production job id. |
| `_printess-result` | yes | **v1's shape** since 2.x (W120): a JSON string `{"isFailure": false, "result": {"r": …, "p": …}}`; v1's order screen `json_decode()`s it. Before 2.x v2 stored an array `{documents, pages}`; both, and v1's whole payload, are read. |
| `_printess-dropshipping` | yes (v1: the product's bare id at checkout) | **Stays v1's shape** (W120): v2 writes the bare definition id it dropshipped with (0 = template) when it produces. Before 2.x v2 wrote its array here; that is still read. |
| `_printess-dropship-record` | new (2.x) | The `dropship` block v2 sent: `{dropshipDataId, productDefinitionId (-1 = template), callbackType: 0, data: {shopOrderId}, linkedOrderLineItems?, linkedOrderLineItemsId?}` (`shopOrderId` = the order number since 2026-11-11, W132; older records have `data: {}`). |
| `_printess-dropship-nonce` | yes, read | Per v1 dropship line; `printess/v1/order/status/changed` must quote it (v2 answers that route, W120). |
| `_printess-dropship-tracking-id`, `_printess-dropship-tracking-url`, `_printess_shipping-status` | yes, read and written | Written by `printess/v1/order/status/changed` (also under v2); shown as line rows "Tracking" (linked) and "Shipping status". `shipped` on every line with a nonce completes the order. |
| `_printess-form-fields` | yes, read and written | The design's form fields from a v1 job's `result.ff` (JSON); v2's `printess/v1/job/finished` stores them too (https only, `wp_safe_remote_get`); shown in the order panel. |
| `_printess-record-count` | new (3b) | The design's record count when its product uses "record count is quantity"; the line's quantity was pinned to it (W126). Hidden. |
| `_printess-circulation` | new (W139) | Circulation: the design's prints per item, shown as "Prints: N per item". Production `copies` stays the line quantity: the PDF already repeats each row. Hidden. |
| `_printess-design-name`, `_printess-design-id` | yes, read | v1's design name (shown as a line row) and v1 saved-design id (order panel). |
| `printess-additional-settings` | yes, hidden | v1's raw client JSON; hidden from the order screen and from the line's rows everywhere (W120). |
| `_printess-production-status` | new | `null` (unhandled — this is the idempotency guard), `awaiting_approval`, `in_production`, `completed`, `error`. |
| `_printess-production-error` | new | Last error text. |
| `_printess-page-count` | new | Copied from the cart line. |
| `_printess-price-relevant-form-fields` | new | Copied from the cart line. |
| `_printess-price-breakdown` | new | Copied from the cart line. |
| `_printess-slim-ui-item` | new | Copied from the cart line. |
| `_printess-valid-until` | yes, **read only** | Until when v1 extended the line's save token (`Y-m-d H:i:s`, UTC). V2 writes nothing; it reads it to decide whether "Add to basket" is still offered (step 11), and **deletes** it when a merchant replaces the design (step 12), because it belonged to the old token. Hidden from the raw meta list. |
| `_printess-original-save-token` | yes, same meaning | The customer's own save token, written by the first merchant edit only (step 12); shown in the panel as "Customer's original design". Hidden from the raw meta list. |

Two v1 keys are **not** reused, and the reasons are worth recording: `printess-additional-settings`
had no leading underscore, so raw client-supplied data showed up in the admin order meta box; and
`_printess_shipping-status` used an underscore where every sibling key used a hyphen.

Order-level (HPOS order meta): `_printess-dropship-address-ids`, a map from **an md5 of the address
JSON sent** to Printess `dropshipDataId`, so one address record is created per distinct address per
order. A WooCommerce order has one shipping address, so there is one entry, plus one per correction
made before a restart.

### Dropshipping (step 10)

| Name | Kind | Meaning |
|---|---|---|
| `printess_v2_default_dropshipping` | option, type `dropshipping` | Shop default `{mode: none\|dropshipping\|template, productDefinitionId}`; sanitized by `Order\Dropshipping::sanitize( …, false )` (no `off`) |
| `_printess_v2_dropshipping` | product meta | `{mode: none\|off\|dropshipping\|template, productDefinitionId}`. `none` = use the shop default; `off` = never dropshipped (this plugin's addition). Always stored when the product form posts it, `none` included, so a v1 value cannot show through |
| `printess_dropshipping` (v1 product) | read via `Legacy_Product_Meta::product_dropshipping_from_id()` | -1/-2 → `off`; 0 → `none` if v1's `printess_system_default_dropshipping` was set and not -2, else `template`; >0 → `dropshipping` with it |
| `printess_dropshipping` = `''` (v1 product, never saved) | product meta | v1 dropships it as definition 0, or as `printess_system_default_dropshipping` when set (pinned by `production-dropship-unconfigured`); v2 maps it to `none`, the v2 shop default. An intended difference; the pre-flight should list these products (W115) |
| `printess_system_default_dropshipping` (v1 shop) | imported by `V1_Importer` | -2/-1 → `none`; 0 → `template`; >0 → `dropshipping`. v1 meant it as an override for template-mode products; with the product mapping above, v2 ships exactly what v1 shipped |
| `POST /printess/v2/production/approve-all` | REST, `edit_shop_orders` | `{order}` → `{lines: {lineId: state}}`: approves every waiting line in one run (linked dropship shipment); `409` when none waits |
| `printess_v2_dropship_address` | filter | `(array $address, WC_Order)`: the `/dropshipData/save` address before it is sent |

### Producing dropship lines again (2026-10-07)

| Name | Kind | Meaning |
|---|---|---|
| `printess_v2_reproduction_notice` | option, type `textarea`, Production tab | Default notice on a copied order; empty = the built-in text; `{order}` = original order number. New, nothing in v1. |
| `_printess-reproduction-of` | order meta (HPOS) | On a free copy made to produce lines again: the original order's id. Switches WooCommerce's order emails off for it. |
| `POST /printess/v2/production/reproduce` | REST, `edit_shop_orders` | `{order, line, scope: line\|dropship\|all, copy: bool, copy_lines: selected\|all, notice}` (`all` scope = every personalized line item) → `{lines: {lineId: state}}` on the same order, or `{copy: {id, number, editUrl, lines}}`. `404` for a line without a design. |
| `data-printess-dropship-sent` | panel attribute | The line has been sent to Printess for dropshipping before; Approve then opens "Produce again" (Restart does on every dropship line). |
| `printess_reproduce=<line>` | order screen query argument | Opens "Produce again" for that line on load (the step 12 editor's way back); removed from the address at once. |

### Merchant design editing (step 12)

| Name | Kind | Meaning |
|---|---|---|
| `admin.php?page=printess-v2-order-design&printess_order=&printess_line=&_wpnonce=` | hidden admin page, `edit_shop_orders` | The full-page editor for one order line; nonce action `printess_v2_order_design_{order}_{line}`. Built by `Order\Design_Editor::url()`. |
| `POST /printess/v2/production/design` | REST, `edit_shop_orders` | `{order, line, save_token, thumbnail_url?}` → the line's state plus `askToStart` and `dropshipped`. Replaces the design, resets production (see W94). `400` bad token, `404` no order or line, `409` line without a design. |
| `window.printessOrderLine` | page config | `{order, line, saveToken, saveUrl, approveUrl, backUrl, bookTheme, price: {price, legalNotice}, strings}` |
| `printess_v2_order_design_replaced` | action | `(WC_Order_Item $item, WC_Order $order, string $previous_token)` after a merchant edit. |

### Saved designs (step 13, 2026-10-07)

| Name | Kind | Meaning |
|---|---|---|
| `my-account/printess_saved_designs/` | WooCommerce account endpoint | **v1's address**, kept so customers' links work. Registered through `woocommerce_get_query_vars`; menu entry and page only while saving is on. |
| `?printess-resume=1` | query argument on that endpoint | The resume page for the pending design. |
| `?printess-open=<sortKey>&printess-product=<id>` | query arguments on that endpoint | Opens one saved design (ownership checked) on the resume page. |
| `printess_v2_pending_design` | WooCommerce session | `{product_id, variation_id, save_token, thumbnail_url, display_name, options (attribute_* only), page_count, form_fields, type: login\|register\|account\|resumed, sort_key}`. Survives the login (WooCommerce moves a guest session to the account). |
| `printess_v2_shop_user` | admin-ajax action (logged in and out) | `{loggedIn, shopUserId, display}` for the current visitor, uncached (P30). |
| `POST /printess/v2/saved-designs/pending` | REST, public | Stores the pending design from an anonymous Save; `{redirect}` = the account page. 400 when saving is off, the product is missing or not personalizable, or the token is not one. |
| `POST /printess/v2/saved-designs/resume` | REST, logged in | Adds the pending design to the cart (quantity 1, the editor's options); 409 with nothing pending. |
| `POST /printess/v2/saved-designs/rename` | REST, logged in | `{product_id, sort_key, display_name}` (trimmed, max 255); ownership first (P22), 404 otherwise. |
| `POST /printess/v2/saved-designs/delete` | REST, logged in | `{product_id, sort_key, quiet?}`; ownership first. `quiet` skips the notice (the resume page's update). |
| `printess_v2_rewrite_version` | option | Bumped when a rewrite endpoint is added, to flush the rules once. |
| `printessConfig.saving` | storefront config | `{shopId, userUrl, pendingUrl}` when saving is on, else `null`. Never who the shopper is. |
| `printessProducts[id].shopProduct` | storefront config | `{id, displayName, thumbnailUrl, shopUrl}` of the parent product, for `IShopData.product`. |
| `printessCartLine.saving` | resume page config | `{shopId, shopUserId, display, product, displayName, autoSave, sortKey, deleteUrl}`; printed only on that uncached, logged-in page. |

Customer (user meta): `_printess-shop-user-id`, 32 random bytes as 64 hex characters, created
lazily and then **stored**. It is never derived from a secret — deriving it would orphan every
saved design the moment that secret rotated. Guests have none.

---

## The v1 saved-designs table

v1 stored saved designs locally in `{prefix}printess_saved_designs`. V2 does not use a table at
all: designs live in Printess, reached through the `shop/*` endpoints and keyed by
`_printess-shop-user-id`.

Since 3b (W125) **v2 reads the v1 table at runtime**, but only for the current customer's own rows
whose `valid_until` lies ahead. It lists them in "Saved designs" with sort key `v1-<id>`, opens
them on the resume page, and renames or deletes rows as v1 did. It never writes new rows. A
migration into Printess was planned and **dropped** (P88): a Printess saved-design entry always
lives 30 days and `expiresOn` is ignored, while v1 rows live until their own `valid_until`. Printess
will add a lifetime setting to the account portal (merchant, 2026-11-05).

Note for anyone reading the v1 code: its cleanup query targeted the wrong table name, was
unprepared, and was passed to `dbDelta()` rather than `$wpdb->query()`, so expired rows were in
practice never removed. Expect the table to hold more rows than the shop has live designs.

### Step 08 line data

| Key | Where | Shape |
|---|---|---|
| `printess-price-breakdown` (cart) / `_printess-price-breakdown` (order) | written on every totals calculation | `{billablePageCount, pageSurcharge, ruleSurcharges: [{label, price, displayPrice}], total, displayPageSurcharge}` — per unit; `display*` in the shop's display prices |
| `_printess-show-page-count` | order line, at checkout | `"yes"` when the product showed its page count then; hidden from the raw meta list |

