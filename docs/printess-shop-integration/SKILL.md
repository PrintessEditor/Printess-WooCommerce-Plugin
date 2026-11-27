---
name: printess-shop-integration
description: Step-by-step guide for integrating the Printess web-to-print editor (full Panel UI and SlimUi) into any e-commerce system, such as WooCommerce, Magento, PrestaShop or a custom shop, so products can be personalized, added to the basket, edited, reordered, saved to the customer account, custom-priced and sent to production or dropshipping after payment. Use it when building or extending a Printess shop integration or plugin. Each step is small, independently testable and shop-agnostic.
---

# Printess shop integration

This skill describes **what** a shop integration of the Printess editor must do and **how to test it**. It does not say where to put the code. The reference implementation is a production Shopware 6 plugin, but nothing here is Shopware-specific.

Map every concept onto your shop's own mechanisms:

| Concept used here | Examples of what it maps to |
|---|---|
| back-office product settings | product meta, attributes, custom fields, product tab |
| cart line data | line-item meta, item options, quote item data |
| a payment event | an order status change, a payment webhook |
| per-language settings | only where the platform scopes custom fields by language (Shopware yes, WooCommerce no — see P37) |
| server endpoint | REST route, AJAX action, controller |
| variant option group / option | property group / option (Shopware); variation attribute / term or value, posted as `attribute_<key>` (WooCommerce, where the variant is picked in the browser — see P57) |
| non-variant product property (`property.<id>`) | property not used for variants (Shopware); product attribute not "used for variations" (WooCommerce) |
| line metadata every cart prints (P63) | order line custom fields (Shopware); `woocommerce_get_item_data` rows, printed by the classic cart, mini-cart and checkout templates and served to the Cart, Checkout and Mini-Cart blocks by the Store API (WooCommerce) |
| the shop's own add-to-cart submit (P65) | the buy button, passed as the submitter when the form is submitted from script; on WooCommerce simple products `button[name="add-to-cart"]` is the only field naming the product |
| page count option (step 07) | a variant option whose values carry page counts; on WooCommerce a variation attribute, named by its default-language name |
| order line actions in the customer's order view (step 11) | a hook printed under each line of the order details: `woocommerce_order_item_meta_end` (WooCommerce, reaching the classic My Account and order-received templates and the Order Confirmation block — but also the order emails, so skip it there) |
| a guest's proof of owning an order (step 11) | the order key in the order-received address (WooCommerce `key`, compared with `hash_equals`); a logged-in customer is matched by customer id instead |
| a dropship address id (step 10) | the delivery's address id (Shopware); none in WooCommerce, which has one shipping address per order: key by a hash of the address sent |
| the shop's native reorder (P70) | "Order again" (WooCommerce, completed orders, logged-in customers; copies lines without `add_to_cart()`) |
| a customer account page (step 13) | an account route of your own (Shopware: an account controller and menu entry); WooCommerce: an account endpoint from `woocommerce_get_query_vars` with a `woocommerce_account_menu_items` entry — flush rewrite rules once when adding it |
| the way back after a login (step 13) | Shopware: the login's redirect target; WooCommerce: `woocommerce_login_redirect`, `woocommerce_registration_redirect` and `login_redirect`, plus a check on the account page for logins that bypass them. A guest's WooCommerce session is moved onto the account at login, so a pending design kept there survives it |
| a full-page back-office view (step 12) | an admin route of its own, rendered outside the admin layout (Shopware: an administration module route, or a storefront-style controller behind admin auth); WooCommerce: a hidden admin page (`add_submenu_page( '' … )`) whose `load-` hook prints its own document and exits before the admin header |
| customer and address variables | the logged-in customer's profile and default addresses, fetched by a cookie-authenticated, uncached request — never printed into a cacheable page (P56) |
| the variant selector SlimUi replaces (step 14) | WooCommerce: `table.variations` inside `form.variations_form`, which also holds `input[name=variation_id]` — write it yourself, firing no `change` (P27); the block theme's add-to-cart form block renders the same classic form |
| the product gallery (step 14) | WooCommerce: `.woocommerce-product-gallery`, one `.woocommerce-product-gallery__image` per image (FlexSlider, `.flex-active-slide`), thumbnails built later from each slide's `data-thumb`, a `.zoomImg` added on hover, and the lightbox reading `data-large_image` and its width/height — also inside the block theme's Product Image Gallery block |
| the page's price element (step 14) | WooCommerce: `.wp-block-woocommerce-product-price` on a block theme, `.summary .price` on a classic one; the variation price under the form (`.woocommerce-variation-price`) goes stale once variations switch without events, so hide it |

## How to use this skill

1. Read [reference/glossary-and-data-model.md](reference/glossary-and-data-model.md) and [reference/pitfalls.md](reference/pitfalls.md) first.
2. **Fetch the current Printess API material** from the public upstream repository, as described in [reference/upstream-skills.md](reference/upstream-skills.md): the editor and SlimUi typings, the backend OpenAPI spec and Printess's own API skills. This skill ships no copies of them on purpose, because copies go stale. Put them in a scratch directory, not in the shop repository.
3. Implement the steps **in order, one at a time**. After each step, run its **acceptance tests** and tick its **Done when** list before starting the next one. Every step leaves the shop in a working, shippable state.
4. Look up exact parameters, payloads and endpoints in `reference/`, and the full signatures in the upstream files. Don't guess names, and don't trust the typings blindly either: they lag behind the runtime in known places (pitfalls P1 and P2).
5. Blocks marked **Hardening** describe improvements beyond the reference implementation. They are optional; they are clearly separated so you know what the reference does and what it does not do.
6. Explain each step to the merchant in their shop's terms. Say what was built and how they can test it themselves.

## Step map

| # | Step | Needs | Delivers |
|---|---|---|---|
| 01 | [Foundation: settings, credentials, API client](steps/01-foundation-settings.md) | — | Settings screen, loader URLs, server API client, debug logging |
| 02 | [Make a product personalizable](steps/02-product-setup.md) | 01 | Template name and template picker per product, setting inheritance |
| 03 | [Editor on the product page](steps/03-product-page-editor.md) | 02 | "Design now" → editor → personalized cart line with thumbnail (cart, order, email) |
| 04 | [Variants ↔ form fields, preselected values](steps/04-variants-and-form-fields.md) | 03 | Variant options prefill the editor; editor changes switch the variant; merchant-preselected values |
| 05 | [Make basket items editable](steps/05-editable-basket-items.md) | 03 (04 if variants) | "Edit design" in the cart replaces the line with the new design, variant and price following the editor |
| 06 | [Merge templates and layout snippets](steps/06-merge-templates.md) | 03 | Templates or snippets merged in on load |
| 07 | [Photobooks](steps/07-photobooks.md) | 03 | Book settings, page counts, themes, impositions |
| 08 | [Custom pricing](steps/08-custom-pricing.md) | 03 (04 recommended) | Page and form-field surcharges, live price in editor, enforced in cart |
| 09 | [Start production on order payment](steps/09-production-on-payment.md) | 03 | Paid orders produce print files; order view shows status and results; approval mode |
| 10 | [Dropshipping](steps/10-dropshipping.md) | 09 | Production via a dropshipper with the shipping address |
| 11 | [Reorder](steps/11-reorder.md) | 05 | "Reorder" in order history → edit a copy → new cart line |
| 12 | [Merchant edits an ordered design](steps/12-merchant-design-editing.md) | 09 | Back-office editor for an order line, then (re)start production |
| 13 | [Customer saving of designs](steps/13-saved-designs.md) | 03 (05 recommended) | Save in the editor, login hand-off, "My saved designs" account page |
| 14 | [SlimUi](steps/14-slim-ui.md) | 03, 05, 11 | Inline lightweight editor on the product page, with gallery previews |

Minimum viable integration: **01 → 02 → 03 → 09**. Add everything else as needed.

Cart editing comes straight after the variants step on purpose: once a design reaches the cart with the right variant and its price shown, the next thing a shopper expects is to change it there. It reuses everything steps 03 and 04 built — the editor loader, the design staging, the option map, the price callback (P60) — and every later step that opens a saved design (reorder, saved designs, SlimUi) builds on its edit page. (Before 2026-09-28 it was step 10, and steps 05–09 were numbered one lower.)

## Working rules (apply to every step)

- **The service token never reaches the browser.** The shop token may.
- **The save token is the design.** Carry it unchanged from cart line to order line to production. Never let two personalized lines stack.
- **Never trust or post a price from the browser.** Compute it on the server (step 08).
- **Never merge templates onto a save token** (anything starting with `st:`).
- **Read every Printess product setting with variant → parent fallback.**
- **Every setting is optional except the tokens and the template name.** Omit a parameter instead of sending an empty value (`theme`, `translationKey`/`lang`, `printSettingsTemplate`, `formFields`, `mergeTemplates`).
- **Debug logging:** every storefront script logs `[Printess] …` lines when the debug setting is on. This is the first tool for diagnosing field, callback and variant problems.
- **Typings are a hint, not the truth.** Where the fetched `.d.ts` and the observed runtime disagree, the runtime wins (P1, P2).
- **Caching:** after changing product settings, rule out the full-page cache before debugging code (P30).
- **Tests:** snapshot and restore real settings when test-writing them (P33). Use a real template name for live production tests (P34).

## Reference

| File | Contents |
|---|---|
| [reference/glossary-and-data-model.md](reference/glossary-and-data-model.md) | Terms, line-item data contract, order and customer fields, data flow |
| [reference/configuration.md](reference/configuration.md) | Every global and product setting, with defaults and fallback rules |
| [reference/editor-api.md](reference/editor-api.md) | Full editor load params, callbacks, API calls |
| [reference/slim-ui-api.md](reference/slim-ui-api.md) | SlimUi params and API |
| [reference/backend-api.md](reference/backend-api.md) | Every backend endpoint used, including those missing from the OpenAPI spec |
| [reference/pitfalls.md](reference/pitfalls.md) | Known pitfalls P1–P63 |
| [reference/upstream-skills.md](reference/upstream-skills.md) | **How to fetch the current typings, OpenAPI spec and Printess's own API skills** from https://github.com/PrintessEditor/printess-skills |

## Feature coverage checklist

Use this to confirm the integration is complete. Each feature points to the step that implements it.

- Settings: tokens, editor domain and version, API domain, theme, language, thumbnail size, debug (01)
- Personalizable products, template picker, per-language settings, inheritance (02)
- Product page editor, lazy load, basketId, add to cart, back, reopen (03)
- Design thumbnail in cart, checkout, order history and order emails (03)
- Variant options → form fields, form field changes → variant switch (04)
- Preselected form fields: fixed, customer and address variables, product properties (04)
- *Optional:* automatic template check of option names and values, with re-check (04, Hardening)
- *Optional:* build product options and variants from the template's list fields, with preview and keep choices (04, Hardening)
- Edit cart items, with variant and price following the editor (05)
- Merge templates, layout snippets (06)
- Magic photobook settings, inside page count, photobook theme, impositions (07)
- Page and form-field based surcharges, live price, cart breakdown (08)
- Production on payment, print settings, callback, status check, approval, restart (09)
- Dropshipping by product definition or template, address records (10)
- Reorder from order history (11)
- Merchant edits an ordered design (12)
- Save designs, login/register hand-off, account page with search, rename and delete (13)
- SlimUi with gallery preview, multi-page, page and thumbnail navigation, cart edit (14)
