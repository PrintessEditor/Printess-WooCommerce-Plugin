# Session state

**Read this first when resuming work.** It says where the rewrite stands, what is next, and what
is still unresolved. Update it at the end of every working session and at every phase boundary.

Last updated: Thursday 2026-11-26 (phase 6: phases 2, 3a and 3c built, 3b in progress — v1's
storefront options done; all uncommitted on `main`; this shop stores `legacy`).

---

## Resume here

### Start here next session

**2026-11-27 (prompt 182): 2.0.0-beta.1 is released on wordpress.org.** SVN r3829182 (trunk, built
from git `70aa72a` with `.distignore` applied) and r3829183 (`tags/2.0.0-beta.1`, copied from trunk).
Stable tag 2.0.0-beta.1, so every shop on PHP 8.1+ is offered the update; v1 shops keep the legacy
engine. Rollback: `tags/1.6.98` (identical to the previous trunk apart from line endings). The
`.pot` was still hand-edited, not regenerated. `composer.json`/`composer.lock` (dev-only) ship
because `.distignore` does not exclude them. Release routine: back up old trunk as a tag, commit
trunk, tag the new version right away.

**2026-11-26 (prompts 168–169):** in legacy mode the Printess menu's first entry is now "Settings"
(it repeated "Printess"; added from `Engine_Page`, v1 untouched). **W140:** "Build product options
from the template…" no longer opens while the product has unsaved changes; it says to save first
(`sync-unsaved.mjs` 7/7, P95 in the skill). **This shop now stores `v2`** (the merchant switched); the
harness note about restoring `legacy` after runs no longer applies until they switch back. Two hand
edits to the `.pot` ("Settings", the W140 warning): regenerate it with WP-CLI before a release, the
line references after `panel.php:131` are off by three.
**Prompts 170–173 (11-27):** the save-first notice is a red error above the button; a colour field
without a matching product option now explains in a yellow box why it cannot be ticked and what to
add (merchant's product 9649 lacks "Color"). The `.pot` got these strings by hand as well.
**Prompt 175 (11-27):** circulation has no column setting any more; the column is always
`circulation` (`_printess_v2_circulation_column` removed, never stored). Suites green (53/16/204/61).
**Prompts 176–179 (11-27):** v2 menu shows the Printess logo (`assets/admin/menu-icon.png`); "Page
after add to cart" empty choice reads "WooCommerce default"; W142: variations built from the template
take a base price and the preview warns when they would have none (merchant's 9649 still needs prices).

**2026-11-26 (prompt 167): the plugin is 2.0.0-beta.1.** Header, `PRINTESS_EDITOR_VERSION` and
`PRINTESS_V2_VERSION` (merchant's choice; 1.7.0's changelog entry stays separate, 1.7.0 is still
unreleased). `readme.txt` now describes both engines, version 2's features, External services,
Installation and engine FAQs; `WC tested up to` 11.2.2. `Stable tag` is 2.0.0-beta.1 too: if the
plugin goes to wordpress.org before the pilot is over, decide whether the stable tag should stay on
1.7.0 there. When 2.0.0 ships, set all three version strings and the `.pot` header together.

**2026-11-26 (prompts 163–166, W139): circulation is built, not yet tried with a real template.**
A table form field whose rows say how often each is printed (Printess's renderer repeats each row
`circulation` times in the one PDF). Product screen, Pricing card, box "Circulation": table form
field + column, both free text with pickers (the template's tables; the table's columns from its
default rows, since Printess's form field list has none). The line carries the prints
(`printess-circulation`), read **on the server** from the saved design (`/template/formFields` with
the save token, service token; the page's count only as a logged fallback). Price = (product price +
surcharges) × prints; the quantity stays the shopper's sets; production `copies` = quantity; cart,
order and emails show "Prints: N per item". Circulation beats "record count is quantity". **Next:**
the merchant is making a test template; then try it live (product page, cart, cart edit, an order to
production) and write an e2e like `image-import-e2e.mjs`. Questions for the merchant in W139: rows
with 0 are not counted (the renderer's rule, the editor counts them as 1); a column other than
`circulation` changes the price only, not the PDF. **Fixed on the way (W126):** "The record count is
the quantity" always showed unticked on the product screen, so saving switched it off, and over v1's
`yes` it could not be switched off. Gates: `circulation-test.php` 53, `circulation-admin.mjs` 18,
`step04-editor.mjs` 204, `step05-cart-edit.mjs` 61, every other PHP suite green (engine-test 55
without the prepend, step04-test 74 with the engine on v2 for its HTTP calls, restored to `legacy`),
`global-form-fields.mjs` 10, legacy snapshots 35/35, PHPCS clean. **To dos written down** under "Open
questions": the multi-variant table split (Shopify's other table feature) for WooCommerce, and a check
of what Shopware would need for both.

**2026-11-26 (prompts 155–158, W133–W137): v1's remaining storefront options are in v2**, as admin
fields that feed the `printess_v2_*` filters (the merchant's choice: fields, not filters only).
Storefront tab: "Adding to the cart" (button on shop pages; add to cart when the editor closes —
off, the design waits in the form and the shop's own button comes back), "Design button" (extra
classes, id, without WooCommerce's classes), "While the editor is open" (ids and classes hidden),
the save reminder in "Saved designs". Editor tab: "Price and product" (price, product name, legal
notice), "Leaving the editor" (warning with unsaved changes). The pre-flight no longer warns about
any of them. **Found on the way (W133):** v2 stored `false` as `''`, which read back as unset, so a
default-on box (e.g. "Show the design … in order emails") could not be switched off — booleans are
now `1`/`0`; and v1's unchecked boxes (`''`) were read as unset by the import and the pre-flight.
The save reminder cannot save by itself (the editor's save dialog has no API); it asks the shopper
to press Save in the editor's own dialog.

**Gates 2026-11-26, all green:** `storefront-options-test.php` 77; `step04-editor.mjs` 182 (34
new); `step05-cart-edit.mjs` 58; `storefront-options-e2e.mjs` 16 + 4 on Twenty Twenty-Five and on
Storefront, with the real editor (the price block really hides via `writeSetting`); `engine-test.php`
55 (one check made state-aware, README); `legacy-compat` 59, `payload-parity` 29, `tracking` 12,
`global-form-fields` 35, `item-usage` 26, `cart-redirect` 29, `editor-theme` 18, `record-quantity`
17, `step05-test` 51, `step13-test` 33, **`step10-test` 63/0** (the six `approve-all` 404s of 11-11
no longer happen); legacy smoke 24/24; PHPCS clean; licence headers present.
**Older WordPress and WooCommerce (prompts 159–160, same day):** WordPress auto-updated to
**7.2-RC3 at 18:10 on 2026-11-26** (wordpress-beta-tester). The legacy snapshots now compare with
core-version noise folded on both sides (`lh_fold_core()`, legacy README), so the 7.1.4 goldens hold
on 7.1 and 7.2: **35/35, not re-recorded**. The upgrade test takes core and WooCommerce from
unpacked wordpress.org releases and `upgrade-matrix.sh` runs it per stack (upgrade README). **All
paths passed** (1.6.98-baseline → working tree, every update path and the rollback, plus a fresh
install) on WordPress 6.4.15 + WooCommerce 8.9.5 (below v2's minimums: a fresh shop starts on
`legacy`, the Engine screen says why), 6.5.15 + 9.0.4 (v2's minimums), 6.8.13 + 10.0.6 and 7.2-RC3 +
11.2.2. v1 shops stay on `legacy` after the update; on a fresh v2 shop the product page, shop page,
cart, both new settings tabs and the product screen render without a PHP message. Found on the way:
WooCommerce 11.2 installed from the command line starts with HPOS off, so the harness switches it on
before seeding (`lib/hpos.php`). All on PHP 8.4 (the only PHP on this box; `readme.txt` says 8.1).
**`.pot` regenerated (prompt 162, same day):** with the merchant's go, WP-CLI 2.12.0 (the version
that made the file) from the scratchpad: `php wp-cli.phar i18n make-pot . languages/printess-editor.pot
--slug=printess-editor --domain=printess-editor --exclude=docs,js-src,assets,includes/js,languages,node_modules,vendor
--skip-js --skip-block-json --skip-theme-json --skip-audit`, run from the plugin directory. Same scope
as before (PHP in `includes/`, `legacy/`, `printess.php`); 847 → 887 strings: the 50 of W133–W138
added, the 10 pre-flight warnings W133 removed taken out, nothing else changed.
The harness's Node modules folder is gone; see the README for `NODE_PATH`.

0. **2026-11-11 (prompts 153–154, W132):** v2 dropship requests now carry `data.shopOrderId` (the
   order number). `step10-test.php`: 57 passed, 6 failed. The 6 failures are `POST
   /production/approve-all` answering 404 `rest_no_route`; they are older than this change and
   still open. The Printess backend fix for the email dropshipper's `0` (`SendgridClient.cs`) is
   not deployed yet.
1. **Done 2026-11-26:** the plan's other 3b storefront options (see above, W133–W137).
2. **Done 2026-11-26 (prompt 161, W138):** v1's image URL import for preset form fields —
   "Import image URLs from preset form fields" on the Editor tab (v1's inverted box taken over);
   browser download + `uploadImage`, fallback `importImageFromUrl`; only when starting from the
   template; ACF image/file fields as URLs. `image-import-test.php` 22, `step04-editor.mjs` 193,
   `image-import-e2e.mjs` 5 with the real editor; all v2 suites, `engine-test` 55, legacy snapshots
   35/35 still green; the upgrade matrix passed again on all four stacks (6.4/8.9, 6.5/9.0,
   6.8/10.0, 7.2-RC3/11.2). **Next:** the open points below (circulation and
   `callbackType` with the merchant; then the classic-theme pass, pilot, 2.0.0).
   Earlier wording of this item, kept for the record: v1's image URL import
   (`autoImportImageUrlsInFormFields`, `printess_image_autoupload_disabled`) for preset form field
   values from the account and ACF; ACF image and file fields are left out until then.
3. **Dev box:** Advanced Custom Fields 6.8.11 is installed and active since 2026-11-07, with the
   stored field group "Printess test: customer profile" on user profiles (prompt 150). Remove both when
   no longer needed. v1's recordings still match with it active.
4. **Done 2026-11-07:** user and ACF fields as preset form field variables, plus "Form fields for
   every product" on the Editor tab, which reads v1's settings (W131, prompt 149;
   `global-form-fields-test.php` 33, `global-form-fields.mjs` 10). Tracking events, ahead of the order at the merchant's request (W130, prompt
   148; `tracking-test.php`, 12 checks; events in `step04-editor.mjs` and `step05-cart-edit.mjs`).
   The per-product editor theme (W129, prompt 147; `editor-theme-test.php`, 18
   checks; `Product_Settings::NO_VALUE` for every v1 fallback). The page after add to cart (W128, prompt 146; `cart-redirect-test.php`, 29
   checks). Item-usage pricing (W127, prompt 145). v1's `printess_item_usage` is
   `_printess_v2_price_config[pricePerUnit]`, with v1's value as fallback, "Prices per item" in the
   Pricing card, v1 lines and pages, and the reverse import; `item-usage-test.php`, 26 checks.
5. **Settled 2026-11-06:**
   - record count as quantity is ported (W126, prompts 141–142);
   - production `copies` for those lines = the record count, as in v1: "v1 holds the truth"
     (prompt 143, pinned by `record-quantity-test.php`, 17 checks);
   - the Engine screen's warning "How long designs are kept" names v1's two lifetime settings and
     points to the Printess account portal.
6. **Still open for the merchant:**
   - create branch `2.x` and commit; everything since phase 2 is uncommitted on `main`. Never do
     git write actions unasked;
   - release 1.7.0;
   - v2 dropship `callbackType` 0 vs v1's 3 (tracking, W121): **discuss at the end** of the
     remaining work (merchant, prompt 147);
   - circulation: **built 2026-11-26 (W139)**, waiting for the merchant's test template;
   - removing the standalone `printess-editor-v2` and the mu-plugin.
7. **Once Printess has the saved-design lifetime in the account portal:** re-check `expiresOn`
   after a save, then update P88 and W125.
8. **Before running suites:** HTTP and browser suites need `printess_engine` set to `v2` for the
   run and back to `legacy` afterwards. Write test output to a file; `| grep` block-buffers.

### Background

**Phase 6 (from 2026-11-04, prompt 107): one plugin, two engines.** The merchant cannot replace v1
in place and v2 is not yet a drop-in replacement, so `printess-editor` 2.0 is to carry v1 frozen as
the *legacy engine* and v2 as the *new engine*, one per request, chosen per shop: legacy for shops
with v1 data until the merchant switches, v2 for fresh installs. The full plan is in
`~/.claude/plans/i-have-a-huge-sunny-pearl.md`; the phase-6 section below tracks it. A readable summary
of the first day, with the decisions waiting for the merchant, is in `BRIEFING-2026-11-04.md`.

**Next (2026-11-05, end of day):** **Phases 2 and 3a are built in the working tree of
`printess-editor`, on `main`, uncommitted** (prompts 134–135). The merchant creates `2.x` before
committing; the auto-mode permission check refused `git switch -c 2.x`. Phase 2 (W118): v2 copied in,
text domain `printess-editor`, `printess.php` runs one engine per request from `printess_engine`
(`PRINTESS_ENGINE` overrides), Printess → Engine in both modes, docs moved here. Phase 3a:
- **orders in flight** (W120): v1's four routes answered by v2, v1 lines never sent wait for Approve,
  v2 writes `_printess-result` and `_printess-dropshipping` in v1's shapes, the legacy-mode bridge
  answers v2's callback, old orders show design name, tracking, shipping status, design id and form
  fields;
- **payload parity** (W121): v1's late form fields, `orderMetaData`, output settings and output
  files, matching the 1.6.98 goldens field for field;
- **settings at the switch** (W122): v1 → v2 diff with take over / keep, v2 → v1 reverse import of
  shop options and product settings with copy / leave and a backup;
- **old links and cached pages, SKU rule** (W123).
**This shop stores `legacy`** and runs version 1 as before; v1's dropshipping override is -1 (W116).
The standalone `printess-editor-v2` (no `docs/`) is inactive, frozen, and waits for the merchant
before removal. **Open for the merchant:** v2 dropship `callbackType` 0 vs v1's 3 (tracking for v2
dropship lines, W121). **Gates, all green:** legacy 35/35 and smoke 24/24; every v2 suite from the
new location (`tools/harness/engine-v2.php` prepend); `engine-test.php` 53, `legacy-compat-test.php`
47, `payload-parity-test.php` 29, `step04-editor.mjs` 118; upgrade test 7/7 paths; PHPCS clean;
Plugin Check 0 errors / 16 warnings (15 of 1.6.98 + `.distignore`). **Phase 3c built** (prompt 136, W124): the pre-flight check on
the Engine screen, blockers need "Switch anyway". **Phase 3b, in the listed order (prompt 137):** 1. v1 saved designs **done** (W125): listed in v2
until their own expiry instead of migrated (P88: Printess entries live 30 days; Printess will add a
lifetime setting to the account portal, then re-check). The pre-flight warns how long saved designs
are kept. 3. record count as quantity **done** (W126; production `copies` = record count, as in v1, merchant's decision).
2. item-usage pricing **done** (W127). 4. cart redirect page **done** (W128). 5. per-product editor theme **done** (W129). 7. tracking events **done** (W130). 6. user and ACF fields **done** (W131). The remaining v1 storefront options **done** (W133–W137, 2026-11-26). The image URL import **done** (W138, 2026-11-26).
**To do, not ported yet: v1's circulation column** (prompt 141). When the editor reports
`hasCirculationColumn: true` with `printedRecordsCount > 0` in `priceChangeCallback`, v1's
`printessEditor.ts` passes `printedRecordsCount` to the shop as the property `circulationRecordCount`
(`propertyChanged`). It is separate from "record count is quantity": `pureRecordsCount` is the table's
rows, `printedRecordsCount` the rows times their circulation. **v1's WooCommerce plugin never used it:**
`printessWoocommerce.ts` does not set `propertyChanged`, so the shared editor code's call went
nowhere (other shop integrations of the same base did use it). So it is a new feature for
WooCommerce, not a port: decide with the merchant what the circulation count should do (quantity,
price, production copies). 1.7.0 (`main` at `d9cbf53`)
is still ready to release on its own. No git write actions unless the merchant asks. The mu-plugin
`printess-harness.php` stays until the merchant asks for its removal (prompt 113).

**Step 14 built on 2026-10-09** — see "Phase 4, step 14" below. A product with SlimUi switched on
shows SlimUi's controls where its options were, the design on its own gallery images, and a
normal "Add to cart"; SlimUi lines open SlimUi's own edit and reorder page. **Not yet tried by the
merchant.** No real product has SlimUi on; the scratch products of the live test are deleted.
SlimUi works on this account (the plan is booked); `FramedCanvas-SlimUi` and `Greeting Card
SlimUi` are good templates to try it with.

**Step 13 built on 2026-10-07** — see "Phase 4, step 13" below. Save and Load in the editor,
"Saved designs" in My Account (v1's address), anonymous Save → login → saved under the account,
"Continue designing" with "Update your saved design?". **Not yet tried by the merchant.** Saving
is switched on for this shop (from v1's setting), so it is live on the product page already.

**Step 12 built on 2026-10-07** — see its section below. "Edit design" on every personalized order
line opens the full-page editor; saving replaces the line's design, resets production to "waiting
for approval" and asks "Start production now?". **Confirmed by the merchant on 2026-10-07**
(prompt 97). The same day:
the order panel had always drawn its `hidden` buttons ("Approve all 1 lines", "Approve" after
approving) — fixed in `order.css` (W92); a hard refresh of the order screen is needed (P32).

**"Produce again" (2026-10-07, after step 12)** — see its section below. Restart on any dropship
line, and Approve on one already sent to the dropshipper, open a dialog (corrected after the
merchant's test on order 2415, prompt 93): this line item, all dropship line items or all
personalized line items (prompts 94–95: the question is always asked, the clicked item named); same
order number or a free copy (new number for dropshippers like SiteFlow), with only the reproduced
lines or all lines and an editable customer notice. **Confirmed by the merchant on 2026-10-07**
(prompt 96). The restart
confirmation no longer claims that produced files are replaced (prompt 90).

**Earlier (2026-10-07, v1 maintenance, not v2):** v1 1.6.97 and 1.6.98 released (prompts 86–88).

**Before that (2026-10-06).** Phase 2 is confirmed in full, and so is step 07 (photobooks) and the simple
product add to cart (W69), both confirmed by the merchant on 2026-10-06. **Step 11 — reorder — is
built and verified** (see its section below): every personalized line of a paid order gets an
**"Add to basket"** button that opens a copy of the design; "add to basket" adds a new cart line
with the editor's new token and the ordered quantity; the order is never written. WooCommerce's
"Order again" is hidden on orders with designs, and where it is forced anyway personalized lines
are left out with a notice. Confirmed by the merchant the same day.

**Base templates (2026-10-06, after step 11).** `Catalog::template_form_fields()` now reads the
template's **base template** as well, where `/template/details` reports one — a design template's
own form fields are only half of what the shopper's template has (W81, P71). Every screen that goes
through that method sees them. Live check: `DesignTemplate` → `BaseTemplate`. Not yet seen in a
browser, and the two example templates both define `color` themselves, so a merchant-visible
difference needs a form field that exists **only** on the base template.

**Since then (2026-10-06):** the merchant confirmed cart editing with the new "Edit design" button
and both "Add to basket" kinds on the order view. New: **"Show the newest items first in the
cart"** (Storefront tab, off by default; `Cart\Cart_Sorter`, W85), confirmed by the merchant.

**Step 10 (dropshipping) built on 2026-10-06** — see its section; confirmed by the merchant with a
real dropshipper on 2026-10-07 (prompt 98; e.g. order 2415, definition 1420).

**Do first next session**
1. Session start as usual (`CLAUDE.md`).
1b. (Done 2026-10-07: "Produce again" confirmed by the merchant.)
1a. (Done 2026-10-07: step 12 confirmed by the merchant.)
2. (Done 2026-10-06: step 11 and newest-first confirmed.) Earlier note, kept for the record:
   try step 11 on one of their own paid orders (My Account → Orders → View):
   "Add to basket" on a design line (editor, change something, add to basket) and on a plain line
   (straight to the cart); and that "Order again" is gone on that order. Product 2141 is a plain
   test product made for this.
   Tokens are **not** extended (merchant's choice), so only orders up to 30 days old show it (W79).
3. Ask whether product 71's change on 2026-10-01 was intended (W73) — still unanswered.
4. (Done: steps 10, 12 and 14 built since.)

**Left open in step 04** (none blocks step 08): `customer.firstName` logged in and out; one pass on
a classic theme and with each of the three add-to-cart methods; the
`woocommerce/add-to-cart-with-options` block, never seen in a browser.

**State of the shop to know about**
- The shop is in **WooCommerce coming-soon mode** and its currency is **JPY with no decimals**.
  An anonymous page fetch gets the coming-soon placeholder; fetch as admin (W62). Version 1 is
  installed but **not active**; only version 2 is.
- **Wallpaper (352)** is the test product: template `Wallpaper (Size & Color)`, options Color (6)
  and Size (4), 24 variations, priced 39–81 by size plus a colour surcharge (set 2026-09-25). The
  merchant ran the sync on it for real during the day (repeat added, then removed); its value
  "Gray green" was renamed to the template's "Grey green" (W61).
- **Greeting Card (SlimUi test) (3677)**, ¥500, simple, published and visible: created on
  2026-10-09 at the merchant's request, on `Greeting Card SlimUi` with SlimUi on and four plain
  grey gallery images (attachments 3673–3676) for the card's four pages. No size option: the
  template's `size` is not Price Relevant, so SlimUi would not switch it (W97). The merchant's to
  keep or delete; no harness uses it.
- `tools/.htaccess` denies web access to `tools/` since 2026-10-09 (W102; a local dev machine, so not a concern). Debug page
  `printess-debug/form-fields.php?template=…` (shop managers only) shows a template's raw form
  fields, published and draft.
- **`Greeting Card SlimUi` disappeared from the Printess account on 2026-10-09** while we were
  looking at its `size` field; product 3677 still names it, so its SlimUi no longer loads. Waiting
  for the merchant to say whether it was renamed.
- **Test product (not personalized) (2141)**, ¥500, simple, published and visible: created on
  2026-10-06 at the merchant's request, to test orders mixing designs and plain items (step 11). It
  is the merchant's to keep or delete; no harness uses it.
- The template itself changes: its `image` field has gone since the morning. Tests must not assert
  its exact field list.
- The skill moved to `docs/printess-shop-integration/`, and the workspace instructions to
  `docs/CLAUDE.md` (the root `CLAUDE.md` imports it). The harnesses moved from the session
  scratchpad to `tools/harness/` with a README (see "Test harnesses").

---

## Where we are

**Phase 0 — scaffolding — done. Phase 1 — MVP — done. Phase 2 — steps 04, 05, 06 and 08 done (all confirmed by the merchant). Phase 3 — 07, 10, 11 and 12 done and confirmed by the merchant. Phase 4 — steps 13 and 14 built, not yet tried by the merchant.**

| Phase | Steps from the integration guide | Status |
|---|---|---|
| 0 | Plugin skeleton, docs, shared UI component | **done** |
| 1 | 01 foundation · 02 product setup · 03 product page editor · 09 production on payment | **done** |
| 2 | 04 variants and form fields · 05 cart editing · 06 merge templates · 08 custom pricing | 04 **done** (three minor checks open) · interim editor price **done** · 05 **done**, confirmed by the merchant · 06 **done**, confirmed by the merchant · 08 **done**, confirmed by the merchant |
| 3 | 07 photobooks · 10 dropshipping · 11 reorder · 12 merchant editing | 07 **done**, confirmed by the merchant · 10 **done**, confirmed by the merchant with a real dropshipper (2026-10-07) · 11 **done**, confirmed by the merchant · 12 **done**, confirmed by the merchant |

Step numbers follow the skill as renumbered on 2026-09-28 (cart editing moved from 10 to 05, old
05–09 became 06–10). `PROMPT-LOG.md` entries before that date use the old numbers.
| 4 | 13 saved designs · 14 SlimUi · saved-design migration tool | 13 **done** (not yet tried by the merchant) · 14 **done** (not yet tried by the merchant) · the migration tool not started |
| 5 | Legacy "third-party & misc" features, audited then rebuilt | not started |
| 6 | Ship v2 under the v1 slug: characterization harness · 1.7.0 restructure and cleanup of v1 · merge v2 into the v1 repo · engine switch, compatibility gaps, pre-flight · 2.0.0 | harness **done** · restructure, fixes, formatting **committed locally** · rest of the PHPCS findings, then the rest not started |

### Phase 1 progress

Done and verified against the live shop and the live Printess account:

- [x] `Api\Client` — bearer auth, JSON, tolerant decoding (a bare number is a valid reply from
      `/dropshipData/save`), error extraction from `{c, m}` rejections, `sslverify` always on.
- [x] `Api\Catalog` — templates, print settings, photobook themes, impositions, dropship product
      definitions, snippet tags, snippets, and **template form fields**. Short transient cache keyed
      to a hash of the account so changing a token invalidates everything.
      **Verified live:** 76 templates, 2 print settings, 1 photobook theme, 1 imposition,
      12 product definitions grouped by dropshipper, 80 snippet tags.
      `/template/formFields/list` on `3DMug` returns `color` with `isPriceRelevant: true` and its
      three allowed values, plus four document names — so the preselected-form-field, price-rule and
      merge-template screens can all be real pickers.
      Also **editor themes** (`/user/settings/read` `bcui-all-themes`, falling back to `DEFAULT`) and
      **editor languages** (`/user/translations/load`, grouped above the bundled identifier list).
      Verified live: 1 theme, 38 languages with `en` under the merchant's own translations.
- [x] `Rest\Admin_Controller` — one proxy per list plus a refresh and a connection test, all behind
      `manage_woocommerce`. The service token never reaches the browser.
- [x] `Settings\Settings_Page` with Connection, Editor, Production and Storefront tabs, each a real
      submenu page so no screen reads an unauthenticated query parameter.
- [x] `Settings\Fields` including a credential control that never renders the stored token, shows
      `Stored and in use (n characters)`, and treats an empty submission as "keep"; plus a general
      `visible_when` argument (the pinned version field only appears for the custom build).
- [x] `Compat\Installer` — version-gated install and upgrade routine, run on activation **and** from
      the boot path whenever `printess_v2_db_version` does not match the running version. That second
      path is what covers plugin updates, which never fire an activation hook. Rewrite-rule flushing
      is deferred to `wp_loaded` so it happens after the endpoints exist.
      **Verified live:** fresh activation imports; a stale version option triggers the import with no
      activation at all; an up-to-date site is a no-op; the deferred flush runs exactly once; and a
      value the merchant already set in version 2 is never overwritten.
- [x] `Settings\V1_Importer` — **automatic**, filling only settings version 2 has no value for,
      reported as a dismissible notice.
      **Verified live:** imports 5 settings on this shop, converts `printess_approval: manual` to a
      boolean and the bare dropshipping id to `{mode, productDefinitionId}`, is a no-op on the second
      run, and never touches version 1's options.
- [x] `Support\Languages` — the editor's 38 translation identifiers, from `language-identifiers.ts`.
      **Verified:** `pt-BR`, `pt_BR`, `zh-Hans`, `en-GB` all survive validation; garbage becomes `auto`.
- [x] `Product\Meta_Keys` and `Product\Product_Settings`. **Verified live:** all six
      variation-to-parent cases pass, including an empty value on the variation not hiding the
      parent, and version 1 meta on the parent being inherited.

- [x] `Product\Product_Tab` — the Printess tab on the product screen, with the template picker
      (thumbnail grid, searchable, accepts a name not yet in the list) and a per-variation override.
      **Every entry point is wrapped**: panel render, variation render and both save handlers
      degrade to a logged message rather than breaking the product editor, and the API boundary
      (Catalog reshapers, the HTTP client, the admin endpoints) turns a surprise into a reported
      error rather than an exception. **Verified live:** the picker shows the account's templates,
      a v1 template is inherited and surfaced, save trims and clearing deletes the row, a bad nonce
      writes nothing, a throwing third-party filter degrades to a message with no fatal, and an
      unreachable API returns a readable message.
- [x] `<printess-select>` progressively enhances a real text input, so the field stays usable if the
      script never runs.

The rest of phase 1 is recorded in the step 03 and step 09 sections below. The Migration tab moved
to phase 4, for the saved-design migration only: the settings import needs no screen, but each
saved design does, because it has to be re-registered with Printess.

### Phase 0 checklist

- [x] Upstream typings and OpenAPI spec fetched to the scratchpad and checked against the skill's
      recorded baseline — sizes match exactly (`printess-editor.d.ts` 235 993, `slim-ui.d.ts` 5 984,
      `backend-api.json` 160 617), so pitfalls P1 and P2 still apply as written.
- [x] Directory layout, plugin header, constants, autoloader
- [x] `Plugin` bootstrap, WooCommerce version guard, feature declarations, activation hooks
- [x] `Settings`, `Defaults`, `Sanitizer`, `Logger`, `View`
- [x] `phpcs.xml.dist`, clean baseline (0 errors, 0 warnings)
- [x] `docs/PROMPT-LOG.md`, `docs/SESSION-STATE.md`
- [x] `docs/EXTERNAL-APIS.md`, `docs/SETTINGS-KEYS.md`, `docs/PITFALLS.md`
- [x] Root `CLAUDE.md`
- [x] `<printess-select>` component and `admin.css`
- [x] `readme.txt`, `.distignore`, `uninstall.php`
- [x] Smoke-tested against the live WordPress install: everything autoloads and the v1
      settings fallback resolves (this shop's v1 tokens are inherited correctly)

- [x] `Product\Legacy_Product_Meta` — the one place that says what version 1 called each product
      setting and how it shaped the value. Declares **every** key, including those with nothing to
      inherit, so a new setting cannot quietly lose its history; a test asserts it stays in step
      with `Meta_Keys`. Handles the three shapes that are not plain aliases: the array-shaped
      template value version 1 sometimes wrote, three numbered merge-template fields collapsing
      into one list, and the dropshipping sentinel ids — that last one shared with `V1_Importer`
      so the global default and a per-product override cannot read `-1` differently.
      **Verified live:** products 64 and 95 resolve their version 1 templates; 12/12 including
      scratch products for the shapes that do not exist on this shop.
- [x] `Product_Settings::get_own()` — the per-level reader edit screens use. Same legacy fallback,
      no parent walk, no `printess_v2_product_setting` filter. The product screen and the variation
      rows now show a version 1 product's real template instead of an empty field, and the
      "Personalizable with …" badge is gone: the value sits in the control the merchant edits.
- [x] `<printess-select allow-custom>` — the typed term is now a real row (*Use "Name"*) at the top
      of the list, clickable and arrow-key reachable, carrying the raw casing; the clear row steps
      aside while a term is being typed so it cannot catch the Enter. **Verified:** 16/16 in jsdom
      against the real component.

- [x] Variation template field — the same searchable picker as the product screen, not a text box.
      The comment that justified the text box was wrong: WooCommerce does not clone variation rows,
      it renders them on the server and injects them, which upgrades a custom element normally.
      `assets/admin/product-variations.js` re-attaches the loader on the metabox's own AJAX events,
      and the control now fires a native `change` from its hidden input so WooCommerce enables its
      Save button. **Verified:** 14/14 in PHP and 22/22 in jsdom against the real scripts.

### Phase 1, step 03 — done

- [x] `Cart\Design_Session` — a finished design is posted once, validated against the product,
      and held in the shopper's session behind a 128-bit reference. Only the reference travels
      after that. Rejects a save token that is not one, a non-http thumbnail, a product that is
      not personalizable, and bounds page count, field count and field length. Entries expire on
      time (6 h) and on count (25); a reference is **not** consumed on read, so a double-submitted
      form personalizes both lines instead of silently dropping one.
- [x] `Cart\Cart_Item_Data` — the single `woocommerce_add_cart_item_data` path all three
      transports end in, plus the session restore WooCommerce needs to keep the data on the line.
      A design staged for one product cannot be added to another.
- [x] `Cart\Cart_Bridge` — the server-side add for the Store API and direct transports, taking
      WooCommerce's own refusal notice so the shopper is told why rather than shown a generic error.
- [x] `Rest\Storefront_Controller` — `POST /printess/v2/design` and `POST /printess/v2/cart/add`,
      public by necessity and safe without an identity. No nonce, deliberately and documented.
- [x] `Order\Order_Line_Data` — cart line to order line at checkout, reusing version 1's keys.
      **Verified live:** 29/29 including two designs of one product staying two lines, the same
      design merging into one line with a growing quantity, an unpersonalized add staying clean,
      and the meta reading back through the HPOS CRUD layer.

- [x] `Storefront\Theme_Adapter` — every theme assumption in one place, all filterable: the hook
      the button renders on, the form selectors, the transport, the labels, whether the shop's own
      button is hidden. No theme-specific code anywhere else.
- [x] `Storefront\Product_Page` + `views/design-button.php` — the button, the hidden design
      reference, and a `<noscript>` that says why nothing works without JavaScript. Both entry
      points wrapped: a product page must render even if Printess is broken.
- [x] `Storefront\Assets` — lazily enqueued, per-product config, **the service token is never in
      the page** (asserted in a test against the live token).
- [x] `assets/storefront/editor.js` — one loader per page, reused on later clicks; the design is
      staged server-side before the cart is touched; all three transports with runtime detection.
- [x] `Storefront\Cart` — the design replaces the product photo in the classic cart, mini-cart,
      checkout, order history and emails, keeping the theme's own markup and dropping `srcset`
      and `sizes` so the browser cannot pick the product photo back at some widths.
- [x] `Storefront\Blocks` — Store API images, endpoint data and the update callback. Entirely
      server-side, feature-detected, no build step and no DOM scraping.
- [x] `Order\Emails` — the email thumbnail switch, applied in memory at render time; no email
      template is patched.

**Verified:** 29/29 cart and order, 36/36 storefront, 40/40 editor lifecycle in jsdom against the
real file — including that the block's own `has_form_elements()` sees our markup, that no price is
ever posted, and that all three transports are chosen and used correctly.

Both items once open here are closed: the theme panel became the theme diagnostics below, and the
merchant confirmed the browser round trip and live production when phase 1 closed.

### Phase 1, step 09 — production on payment

- [x] `Order\Production_Service` — produces on payment and only on payment, once per line. The
      guard is the line's own status, claimed before the API call so a repeated webhook cannot
      bill twice. Listens to `woocommerce_payment_complete` **and** the paid statuses, because
      offline gateways never fire the former. Print settings resolve at production time through
      the product resolver, so a restart uses current settings and a variation falls back to its
      parent on the server as well.
- [x] `Order\Production_Callback_Url` + `Rest\Production_Callback` — the public results endpoint
      with three independent guards: an HMAC over order and line in the URL, the line named in
      `meta` matching, and the job id being the one the line is currently running. Always answers
      `200 {"status":"ok"}` so a rejected payload cannot start a retry loop.
- [x] `Order\Admin_Order_UI` + views — design, status, print files and the approve, check and
      restart actions, on both the classic and HPOS order screens. Result links come back from the
      same partial that rendered the page. Raw Printess meta is hidden from WooCommerce's list.
- [x] Product-level **print setting**, falling back to the shop default.

**Verified:** 35/35 production and 11/11 callback, with the HTTP layer intercepted at
`pre_http_request` so nothing was billed and the real `Api\Client` stayed under test.

### Phase 1 — theme diagnostics

- [x] `Storefront\Theme_Report` + `GET /printess/v2/diagnostics/theme`, rendered into the
      Storefront tab beside the **Add to cart method** override, which was already a global
      setting. Reports the theme and whether it is a block theme, whether anything on the site has
      hooked WooCommerce's compatibility layer (via `has_filter`, so no other listener's callback
      is fired for a read-only report), the button hook and priority, the form selectors, the
      configured method, and the personalizable products with whether each can show a button.
      It deliberately does **not** claim which transport a page will use: that is decided in the
      browser and on a variable product not until a variation is picked.
      **Verified:** 13/13, including discovery of a product configured only under version 1.

**Phase 1 closed 2026-09-25.** The merchant confirmed live production and the browser add-to-cart
round trip both work against the real account.

### Phase 2, step 04 — variants ↔ form fields, preselected values

- [x] `Compat\Multilingual` — default-language product and term via WPML (`$sitepress`,
      `wpml_object_id_filter()`) or Polylang (`pll_get_post`, `pll_get_term`), plus the filters
      `printess_v2_default_language_product_id` / `_term_id`. Identity on a single-language shop.
- [x] `Product\Option_Map` — `{groupId, optionId, name, value}` for every variation attribute:
      input name and slug from the page's product, names from the default-language twin. Local
      attributes pair with the twin by position. Also property groups and values for `property.*`.
- [x] `Product\Preselected_Fields` — sanitizing, collision split, `public_rows()` (fixed and
      property resolved, customer rows left for the browser), `resolve_customer()`.
- [x] `Storefront\Customer_Fields` — admin-ajax `printess_v2_customer_fields`, no input, no-store,
      the logged-in user's own values or `{}` (W52).
- [x] `Storefront\Assets` — `optionMap`, `groupNames`, `preselected`, `hasCustomerFields`, and the
      customer URL. Nothing personal in the page.
- [x] `editor.js` — `formFields` on load and on reuse; `formFieldChangedCallback` → selection record
      → WooCommerce's own variation form, per-request listeners, stale answers dropped, URL
      updated, an add waits for a pending switch; the `printess:variation-switched` event.
      Also fixed: reuse loaded the **draft** (W49), callbacks bound to the first product (W51),
      cloned containers looked bound (W54).
- [x] Product screen — **Form fields** card: rows (form field picker from the template, source,
      variable picker, value or list-entry picker, fallback wording), collision refused on save
      with a notice, and a per-option **template check**: followed / not Price Relevant / not in the
      template / name differs in case, and for list fields values differing in case, a value count
      that differs, and the values missing on either side. **Check again** re-reads the template
      (`refresh=1`, past the transient) and the saved options (`GET /product/options`). Checked
      against Wallpaper (352), which reports both options as followed. Colour fields
      (`dataType: color`, no entries from the API) are lists and get no note (W58).
- [x] **Build product options from the template…** — `Product\Variant_Sync` + `POST /product/sync`
      + `variant-sync.js` dialog: choose the template's list fields, live preview, untick what to
      keep (options, values, variations), apply and reload. Simple products are offered
      conversion. Rules in W59. Verified 50/50 PHP on scratch products (local, global and colour
      attributes, conversion, idempotent second run) and 22/22 in jsdom with every preview
      computed by the real planner on Wallpaper, which was left untouched.
- [x] Product screen layout, verified in headless Chromium: labels no longer hidden under their
      controls, rows follow the panel width, the dropdown opens upwards instead of being clipped
      by WooCommerce's `overflow: hidden` (W57).

**Verified:** 69/69 PHP (`step04-test.php`, real HTTP for the customer endpoint, scratch data
removed afterwards), 35/35 storefront (`step04-editor.mjs`, the real `add-to-cart-variation.js`
and jQuery against product 71's rendered form, local and AJAX lookup), 26/26 product screen
(`step04-admin.mjs`), live render of products 64, 71, 95 and their edit screens over HTTP.

**Confirmed by the merchant in the browser (2026-09-25):** on Wallpaper, the chosen options open
the editor on the right size and colour, and changing them in the editor switches the product page
— after "Gray green" was renamed to the template's "Grey green" (W61). So the editor accepts an
entry's label as a `formFields` value; the question below is answered. Preselected form field
values confirmed working in the editor as well, and the cart receives the variation the editor
ended on.

Later on 2026-09-25, all confirmed or verified in Chromium: refused rows shown back in place above
the rows instead of WooCommerce's page-top notice (W60); a **Refresh** button beside "Preselected
form field values" re-reads the template's fields; controls sized like WordPress 7's native ones
(40px); labels preferred when the sync builds options and values (a reserved `DOCUMENT_SIZE`
becomes "Size", keys become labels, the attribute is re-keyed and variations follow); removal hints
sit above their own checkboxes; `editor.js` logs in debug mode when the editor picks a value the
product lacks for a known option (W61).

**Still open in step 04** (minor; none blocks step 06):
- `customer.firstName` with a fallback, logged in and out.
- One pass on a classic theme, and with the add-to-cart method forced to each of the three values.
- The `woocommerce/add-to-cart-with-options` iAPI block: attribute inputs are set and a native
  `change` is dispatched, but nothing waits for it and it has not been seen in a browser. This
  shop's template uses `woocommerce/add-to-cart-form`, which renders the classic form.

### Phase 2 — interim variation price in the editor (2026-09-28)

The shop's own price for the chosen variation, beside the editor's basket button, until step 08
computes real prices. Display only: nothing is posted back, and the cart still prices every line
itself.

- [x] `Storefront\Assets` — `printessConfig.currency` (WooCommerce's symbol, format, decimals,
      separators, and whether zeros are trimmed, read from `wc_price( 1 )` rather than by invoking
      WooCommerce's filter) and `printessProducts[id].price` (`wc_get_price_to_display()`, regular
      price, and the tax suffix only when it has no `{price_…}` placeholder). Class comment
      updated: "a price the browser may show, never one it may charge".
- [x] `editor.js` — `ui.refreshPriceDisplay` **only in answer to `priceChangeCallback`**, on the
      next task, every call (W63). The price is `resolveVariation()` over the form's options with
      the editor's laid over them (local variation data; AJAX products wait for the switch;
      overtaken answers dropped). The same callback records the options and switches the form;
      `formFieldChangedCallback` remains the early trigger. `oldPrice` on sale, the suffix as
      `legalNotice`. Rounds like PHP's `number_format()`. Feature-detected; failures only logged.
      The first version sent the price on open, reuse and `found_variation`; the merchant found
      it left the editor's progress display up.
- [x] Skill: P59 (format with the shop's rules), P60 (answer the callback; it drives the variant
      too), editor-api.md (runtime payload shape and timing), steps 04, 05 and 08 with acceptance
      tests.

**Verified:** 75/75 in `step04-editor.mjs` (40 price tests; the fake editor now raises the price
callback like the real one, and the 35 step 04 tests pass against it and against the fixture's
real single container), PHPCS 0/0, licence headers, live render of 352, 95, 71 and 64 as admin
with the new config and without the service token, and **the real editor** via `price-probe.mjs`:
`refreshPriceDisplay` exists at runtime, `¥75` on open, and after `setFormFieldValue('Size', …)`
inside the editor the page switched to variation 355, 2 callbacks got 2 answers, `¥39` shown.

**Open from this** (none blocks step 06):
- With two `.printess-design` containers in one form, `bindVariations()`'s `$form.off('.printess')`
  lets only the last one run `applyState()`, so the other's button never activates. Pre-existing;
  found while fixing W62. Fix by namespacing per container.
- Confirmed by the merchant in the browser; not tried on a classic theme or with the
  add-to-cart-with-options block (same gaps as step 04).
- Price is per unit and ignores quantity, which matches the product page.
- **Done in step 05, same day:** step 05 (cart item editing) follows the same contract (merchant, 2026-09-28): answer
  every price callback, resolve the line's variant from its options plus the editor's with the
  pure `resolveVariation()`, and replace the line with that variant. Written into the skill's
  step 05.

### Phase 2, step 05 — cart line editing (2026-09-28)

- [x] **Link**: `Storefront\Cart_Edit::add_edit_link()` on `woocommerce_get_item_data` — one row,
      "Design: Edit design", on personalized lines only. Reaches the classic cart, mini-cart
      widget and checkout review (via `wc_get_formatted_cart_item_data()`), and the Cart,
      Checkout and Mini-Cart blocks (Store API; `<a href class>` survives its sanitizer). Also
      `editUrl` in the Store API extension data. Filters in `Theme_Adapter` (show, label, URL)
      plus `printess_v2_edit_design_url` for custom carts.
- [x] **Edit page**: `?printess-edit-design=<key>` on the cart URL (a registered query var),
      answered at `template_redirect` with the standalone `views/cart-edit-page.php` — no theme
      template, only the plugin's assets unless `printess_v2_cart_edit_theme_head`; no-cache,
      noindex; unknown or foreign key → redirect to the cart. `window.printessCartLine` carries
      the save token, options, option map, reduced variations, own price, nonce, back URL (the
      referring page if it is this shop's).
- [x] **Replace**: `Cart\Cart_Line_Editor` + `POST /printess/v2/cart/replace` (nonce per line).
      Validates through `Design_Session::validate()` (now public), resolves the variation with
      WooCommerce's data store (editor's options over the line's; none → keep), clones all item
      data, takes the original out with `set_cart_contents()`, adds, restores on refusal with
      WooCommerce's reason, keeps the position; unchanged line id → no-op (W65).
- [x] **Browser**: `core.js` (shared with `editor.js`) and `cart-edit.js` — loads at once with the
      save token, no basket id/form fields/merge templates; price only in answer to the callback
      (P60); the early form field callback and the price callback feed one selection; save posts
      it; a refusal alerts and keeps the editor open.
- [x] **Fixed on the way (W64)**: REST carts were not loaded from the session, so the direct
      transport's `/cart/add` replaced the shopper's cart with the one new line. Phase 1 code;
      never hit because the browser round trips used the form transport.

**Verified:** `step05-test.php` 50/50 (including WooCommerce's classic cart, mini-cart and checkout
review templates rendered), `http-cart-check.php` 11/11 over real HTTP as a guest,
`step05-cart-edit.mjs` 32/32, `step05-e2e.mjs` 14/14 in the real Cart block with the real editor
(Wallpaper 75×125 → quantity 2 → edit → 75×300 in the editor, ¥39 → ¥75 → saved; line replaced,
quantity 2, the merchant's own line untouched; admin cart restored exactly), and every earlier
suite unchanged (75, 74, 59, 32, 25, 10). PHPCS 0/0, no new `phpcs:ignore`.

**Open from this:**
- Confirmed by the merchant on 2026-10-01, with custom pricing on the edited line. Not tried on a classic theme in a browser (the classic templates are
  covered by rendering them in PHP).
- Photobook theme (`PHOTOBOOK_THEME`, step 07) and SlimUi lines (step 14) are not yet passed to
  the edit page; both steps add them.
- The edit page prints the parent's variations whole; fine for hundreds, untested for thousands.

### Phase 2, step 06 — merge templates and layout snippets (2026-10-01)

- [x] **Row model**: `Product\Merge_Templates` — `normalize()` reads every stored shape (rows, a
      single row, version 1's string list, JSON, HTML-encoded JSON, a plain string), keeps only keys
      that are set, drops `merge` as the default mode, validates modes against the typings' seven,
      `spreadIndex` int ≥ 0, at most 20 rows; `rows()` with variation → parent, `own_rows()` for edit
      screens, `for_editor()` returns nothing for a save token (P3).
- [x] **Version 1** (`Legacy_Product_Meta`): a variation ticked "Is merge template" keeps the parent's
      template and merges the parent's list plus its own (W67, the merchant's decision); version 1's
      HTML-encoded names decoded. No product on this shop used either; covered on scratch products.
- [x] **Product screen**: a "Merge templates and layout snippets" card on the product and one per
      variation (`views/merge-templates-editor.php`, `merge-template-row.php`). Per row: mode
      (template or six snippet modes), template or snippet picker, document picker (documents of the
      **merged** template, P66), spread. Snippet rows get tag and keyword filters that are never
      posted. Stored snippets are shown by title and thumbnail (one `loadbyid` per screen); a pasted
      id is looked up and rewritten to `sid~<id>[~gid]`. Notes for a template name in a snippet mode,
      a snippet in template mode, a snippet on spread 0. Markers per card; emptying a list version 1
      still holds stores `[]` (W68). Variation rows announce add/remove so WooCommerce enables Save.
- [x] **Storefront**: `mergeTemplates` and `variationMerge` (only variations whose list differs) in
      `printessProducts`; `editor.js` passes the list on `load()` and as the second argument of
      `loadTemplateAndFormFields()`, a variation's empty list opts out, a save token gets none; debug
      log shows the merge list and the load parameters (P2). Cart edit page unchanged (no merge).
- [x] **Fixed on the way (W69)**: the form transport submitted without a submitter, so a **simple**
      product was never added (the page reloaded, no notice). Now `requestSubmit( button )`.
- [x] `Catalog::layout_snippets_by_id()` strips the reference before calling (skill P64, verified live).
- [x] Skill: P64, P65, P66; steps 03 and 06; editor-api.md (`documentName`, `getAppliedLayouts()`);
      backend-api.md (`loadbyid`); SKILL.md concept row for the submit button.

**Verified:** `step06-test.php` 54/54, `step06-admin.mjs` 48/48 (real `printess-select`, `admin.js`
and the new script on the rendered panel and variation), `step04-editor.mjs` 87/87 (11 merge tests,
the submitter assertion), and `step06-e2e.mjs` 15/15 in headless Chromium with the real editor on
`card_Master`: both rows reach `load()`, `getAppliedLayouts()` reports card_Cookies' Front on spread 0
and the global snippet "Document7" on spread 1 and nothing else, spread 0 differs from the bare
template by 36.9 (mean pixel difference), the version 1 string merges identically, a simple product
reaches the cart, and its "Edit design" loads the save token with no `mergeTemplates`, looking as
saved with the snippet applied once. Real admin screenshots (`step06-shot.mjs`): labels above
controls, snippet list with thumbnails, variation Save enabled after adding a row, no script errors.
Every older suite green: 74, 59, 10, 50, 11, 32, 25, 32, 22 (one stale assertion on the live
template's field list relaxed in `step04-sync.mjs`). PHPCS 0/0, no new `phpcs:ignore`.

**Confirmed by the merchant in the browser (2026-10-01):** "the merge works".

**Open from this:**
- Not tried on a classic theme in a browser.
- Shopper text surviving "Edit design" is shown by the save token loading as saved; a test that
  changes merged text needs a template whose merged text is a form field (`mergeResources`), which
  the guide does not configure.
- Choosing another variation **inside** an open editor does not reload the template, so its merge
  list applies at the next "Design now". Templates behave the same way.
- Clearing a **template** that version 1 still holds brings version 1's back (W68 fixed it for merge
  lists only).

### Phase 2, step 08 — custom pricing, and the page count switch (2026-10-01)

- [x] `Pricing\Price_Config` (canonical shape, localized decimals, defaults not stored) and
      `Pricing\Price_Calculator` (pure; the guide's formula; value comparison exact, `notEquals`
      never matches a missing field, length multibyte-safe; labels: language → default → any →
      generated "Material: Premium" / "Notes length > 10" / "X ≠ Y").
- [x] `Pricing\Cart_Pricing` on `woocommerce_before_calculate_totals` (20): surcharge per unit on the
      line product's price, before coupons; idempotent without a stale base (W70, skill P68);
      breakdown with display amounts on the line.
- [x] `GET /printess/v2/price` (`Rest\Price_Controller`): public, read-only, `no-store`; the same
      calculator and field reading as the cart; variation checked against the product.
- [x] Editor price: `customPricing` in `printessProducts` and the edit page's line; `core.pricePreview()`
      (one request per distinct question per page), answered only in reply to the callback, overtaken
      answers dropped, a failure answered with the local price. Without custom pricing nothing changes.
- [x] Rows: `Pricing\Line_Details` — "Pages: n" (only with the product switch), "n additional pages",
      one per rule; cart (classic and Store API) and order (`Order\Order_Item_Display`: received page,
      My Account, emails, admin). The switch is kept on the order line at checkout.
- [x] Product screen: "Pricing and page count" card (`views/pricing-card.php`, `price-rule-row.php`,
      `price-condition-row.php`, `assets/admin/pricing-editor.js`): pages included, price per page, the
      page count switch, rules with AND-conditions (form field picker from the template, compare by
      value or length, only meaningful operators, entries picker writing keys, notes for fields that
      are not Price Relevant or not in the template), surcharge, per-page surcharge, label (one per
      language with WPML/Polylang). `Compat\Multilingual` gained `current_language()`,
      `default_language()`, `languages()`.
- [x] Skill: P67 (keys, not labels), P68 (idempotent surcharge), step 08 and configuration #15.

**Verified:** `step08-test.php` 78/78 (calculator, sanitizer, save, real WooCommerce cart with four
lines, three recalculations, a design change, a 10 % coupon taking 300 off 3000, rows, order line and
its formatted meta, preview endpoint including sale and 404s), `step08-admin.mjs` 26/26,
`step04-editor.mjs` 96/96 (7 preview tests: request shape, reuse, overtaken answer, failure, off),
`step05-cart-edit.mjs` 36/36, and `step08-e2e.mjs` 9/9 live: the real editor showed ¥1,100 then ¥1,600
from the preview as the size changed, the Cart block charged ¥1,600 with "Pages: 1 / 1 additional
page: +¥100 / Extra long: +¥500", the edit page showed ¥1,600, changed to ¥1,100 and the replaced
line was charged ¥1,100 without the rule. Admin screenshots (`step08-shot.mjs`): labels above
controls, notes shown, no script errors. Every older suite green. PHPCS 0/0, no new `phpcs:ignore`.

**Confirmed by the merchant in the browser (2026-10-01):** "custom pricing works. Also in the cart."
An earlier report that added pages did not change the price was the book starting below the
included pages (W74).

**Open from this:**
- Not on a classic theme in a browser; no live checkout (the order side
  is tested in PHP).
- Hardening from the guide not done: page count and form fields are still browser-supplied; verify
  them against the save token before production.
- SlimUi products should hide the page fields (step 14 does not exist yet).
- A variation cannot have its own price configuration (none of the guide's cases needs one).

### Phase 3, step 07 — photobooks (2026-10-01)

- [x] `Product\Book_Settings`: typed sparse `iExternalBookSettings`, the inside page count (≥ 4,
      stepping aside for a freestyle start in the settings), theme, page count option (v1 alias),
      `storefront()` config with `settings`, `magic`, `insidePages`, `theme`, `pageCountGroup`.
- [x] Product screen "Photobook" card (`views/book-card.php`, `assets/admin/book-editor.js`): theme
      and imposition pickers from the account, page count option (product attributes) with the
      assistant warning, Magic Photobook and fixed count each behind a switch, read-only while off,
      mutually exclusive in the UI and on save (refusal shown in the card). Reworked on the
      merchant's request: theme on its own line, "Use a product option for the page count" beside
      "Fixed inside page count", and those two exclude each other as well.
      The Magic box says it is only needed when products sharing one template need different
      book settings; otherwise configure the book in the template.
- [x] Product screen layout (merchant request): shared gray boxes (`printess-box`,
      `printess-box-pair`, `printess-box-grid`, `printess-box-field`, `printess-box--narrow` in
      `assets/admin/admin.css`) for the Photobook modes, the Pricing card ("Additional pages" box
      and the page count display switch) and the Production card (now full width, print setting
      boxed). WooCommerce's paragraph indent is cancelled inside the boxes. Screenshots checked.
- [x] Storefront: first open sends `bookSettings` / `bookInsidePages` as load parameters (for a
      Magic Photobook product the page count also as `initialFreestylePhotobookPages`); reuse runs
      `adjustBook()` then `setBookInsidePages()` after the template; `PHOTOBOOK_THEME` as a form field
      unless an option is named so; the editor's `pageCount` switches the page count option (product
      page and cart edit page). The edit page sends the theme only.
- [x] Skill: step 07 corrected (load parameters, which template takes what), P69, optional page
      count option section, configuration #16, concept row.

**Verified:** `step07-test.php` 39/39, `step07-admin.mjs` 14/14, `step04-editor.mjs` 112/112 (16 book
tests), `step05-cart-edit.mjs` 40/40, and `step07-e2e.mjs` 13/13 live: Magic settings and theme
reached the editor and freestyle started at 32 pages; the BookTemplate opened with the fixed 24;
"48 Pages" opened a 48-page freestyle book, adding pages to 52 switched the product to "52 Pages"
and the editor to ¥30, the cart line was that variation, and "Edit design" opened it with 52 pages
and no book parameters. Admin screenshot clean. Every older suite green; PHPCS 0/0.

**Open from this:**
- Reuse cannot set a Magic Photobook's freestyle start (`initialFreestylePhotobookPages` is load-only):
  a second "Design now" on the same page starts from the template's own count.
- Spine formulas that depend on form fields would need `adjustBook()` on each change (upstream
  note); not done, no template here uses one.
- SlimUi should hide the card (step 14).

### Phase 3, step 11 — reorder (2026-10-06)

- [x] Merchant decisions: tokens **not** extended (W79); WooCommerce's "Order again" hidden on
      orders with a design, and where it cannot be hidden a notice instead (W77); the ordered
      quantity; the button says **"Add to basket"**.
- [x] Shared with step 05, no behaviour change: `Cart\Variation_Resolver` (from `Cart_Line_Editor`)
      and `Storefront\Design_Page` (product half of the page config, the standalone render).
      `cart-edit.js` is mode-neutral: `request`, `saveUrl` (old `replaceUrl` still read),
      `afterSaveUrl`, per-page `strings`.
- [x] `Storefront\Reorder`: button on `woocommerce_order_item_meta_end` (classic My Account and
      order-received, Order Confirmation block; never in mails, W78) for paid orders, purchasable
      products, within the token lifetime (v1 `_printess-valid-until` honoured); ownership by
      customer id, or by order key for guests (W80); the reopen page at
      `?printess-reorder=&printess-order=[&printess-key=]`; `POST /printess/v2/cart/reorder`
      stages and adds through the normal path; the ordered token is refused.
- [x] "Order again": hidden per order (and put back for the next); forced, personalized lines are
      refused in validation with one notice linking to the order; WooCommerce's "N items
      unavailable" error corrected so the designs are not counted (W77).
- [x] Skill: P70, step 11 (naming, guests, emails, lifetime, native reorder, ordered quantity),
      three concept rows. Next free P is P71.
- [x] Same day, merchant follow-ups: the label is **"Add to basket"** (it still opens the editor);
      the button no longer hangs over the row border (stylesheet now on order pages, W81); plain
      lines of orders whose "Order again" is hidden get "Add to basket" too, straight to the cart
      (W83), with the notice shown on the block confirmation page as well (W82). Test product
      2141 created for the merchant. Cart: "Edit design" is now a compact theme-style button at
      the foot of each personalized line's details, label hidden, in the Cart, Checkout and
      Mini-Cart blocks and the classic templates (W84; `step05-shot.mjs` 4/4, `step05-e2e.mjs`
      14/14, `step05-test.php` 51/51).

**Verified (after the follow-ups):** `step11-test.php` 68/68, `step11-e2e.mjs` 26/26.
**Verified first:** `step11-test.php` 56/56 (scratch orders, production unhooked, no mail, no HTTP),
`step05-cart-edit.mjs` 51/51 (11 new reorder tests), `step11-e2e.mjs` 22/22 live: real design →
scratch completed order → "Add to basket" in My Account and on the order confirmation page,
"Order again" absent, forced "Order again" adding only the plain line with our notice and no
"unavailable" error, the editor opening the ordered design at ¥39, a size change to ¥75, the new
line in 75cm x 300cm ×2 with a new token, an unchanged reorder making another new line, back to the
order, the order byte-identical throughout. Every older suite green; PHPCS 0/0 (80 files).

**Open from this:**
- Guests were tested in-process only: coming-soon mode hides the storefront from anonymous
  visitors (W62, W80).
- Reordering a SlimUi line carries the flag, but the page opens the full editor until step 14.

### Phase 3, step 10 — dropshipping (2026-10-06)

- [x] Merchant decisions: shop default + product opt-out (`off`, W86); dropship lines produced
      together are one linked shipment with an id new for every run (W87); an address Printess does
      not take makes the line an error (W89).
- [x] `Order\Dropshipping`: sanitize, resolve (variation → parent → shop default, P16), address JSON
      (shipping address or billing; ISO-2 country, state code, billing email, shipping phone or
      billing phone, shipping method name, customer note), one `/dropshipData/save` per distinct
      address per order (bare number, `{id}`, `{dropshipDataId}`), summary for labels.
- [x] `Production_Service`: `/dropship/produce` with the `dropship` block for dropship lines, the
      normal produce body otherwise; the record written to `_printess-dropshipping`; the line state
      carries it and the order screen shows "product definition N · one shipment of K lines".
- [x] UI: `views/dropshipping-field.php` (mode select, grouped definition picker shown only for a
      definition, template warning) on the Production tab and the product's Production card; the
      stored definition shows its name (`Catalog::product_definition_label()`, admin.js seeding).
- [x] v1: product -1 → off; 0 → shop default if v1's override was set, else template.

**Verified:** `step10-test.php` 52/52 (every request intercepted: bodies, linking, reuse, new id per
run, billing fallback, corrected address, failure and restart, approval, v1 values, product save,
rendering), `step10-admin.mjs` 13/13, live read-only: 12 definitions from 8 dropshippers in the
grouped picker (`step10-shot.mjs`). Every older suite green; PHPCS 0/0 (83 files).
**Incident:** the first run of `step10-test.php` left the shop's approval setting off; restored to
`'1'` at once (W88).

**Open from this:**
- (Done 2026-10-07: produced with a real dropshipper by the merchant, prompt 98.)
- In approval mode a line approved on its own ships on its own; "Approve all N lines" (added the
  same day at the merchant's request) approves them as one shipment, and waiting dropship lines say
  so. `step10-test.php` 61/61, `step10-order.mjs` 13/13.

### Phase 3, step 12 — merchant edits an ordered design (2026-10-07)

- [x] `Order\Design_Editor`: hidden admin page `printess-v2-order-design` (per-line nonce,
      `edit_shop_orders`), printed from its `load-` hook as a document of its own through the shared
      design page view; `window.printessOrderLine`; `assets/admin/order-design.js` (save token as
      template, photobook theme only, every price callback answered with the ordered price).
- [x] `POST /printess/v2/production/design` → `Production_Service::replace_design()`: token and
      thumbnail replaced, `_printess-original-save-token` written once, `_printess-valid-until`
      dropped, production reset to `awaiting_approval` (job id, result, error cleared) whatever the
      approval setting — except an unpaid order's unhandled line; internal order note;
      `printess_v2_order_design_replaced`. Price, quantity, variation untouched.
- [x] "Start production now?" on the page → the existing `/production/approve`; a failure to start
      is reported and the page still returns.
- [x] Panel: "Edit design" button, "Customer's original design" once it differs; `order.js` asks
      before opening a line in production. `Design_Session::accept_save_token()` and
      `accept_thumbnail_url()` are public now (same checks for every design from an editor).
- [x] `order.css`: `.printess-order-line [hidden] { display: none !important }` (W92).

**Verified:** `step12-test.php` 43/43 (every request intercepted), `step12-e2e.mjs` 20/20 against
the live shop and the real editor ("no" path; "yes" is the approve action, covered in-process), no
PHP notices on the order screen or the editor page under `WP_DEBUG`, every older suite green
(05 51, 10 61, 11 68, 04 74, 06 54, 07 39, 08 78, cart order 16, sync 59, recheck 10;
jsdom 10-order 13, 10-admin 13, 05-cart-edit 51), Printess options byte-identical before and
after, PHPCS 0/0 (84 files).

**Open from this:**
- (Done 2026-10-07: confirmed by the merchant.)
- The editor's button still says "Add to basket" (no load parameter changes it); the price note
  says what saving does.
- The optional "re-point a customer's saved design" part of step 12 waits for step 13.

### Producing dropship lines again, and the free copy (2026-10-07)

- [x] `Order\Reproduction`: `POST /production/reproduce`; the dialog partial
      `views/reproduce-dialog.php`, once per order; the email guard for copies; `copy()`.
- [x] `Production_Service`: `reproduce()` (one linked run), `dropship_lines()`,
      `sent_to_dropshipper()`, `hold_for_approval()`.
- [x] `order.js`: the dialog (moved to `<body>`, scope hidden with one dropship line, copy fields on
      demand, refusals shown in it, the copy opens afterwards), `printess_reproduce=` on load.
- [x] Step 12: `reproduceUrl` in the save answer; the editor page goes there instead of asking.
- [x] Setting `reproduction_notice` (Production → Reproduction), new field type `textarea`.
- [x] Restart confirmation: "Start production again for this line?" (prompt 90).

**Verified:** `reproduce-test.php` 50/50, `reproduce-e2e.mjs` 21/21, step 12 suites again (43, 20),
every older suite green, Printess options unchanged, PHPCS 0/0. **Never run against a real
dropshipper**; the copy's produce bodies were checked with every request intercepted.

**Open from this:**
- (Done 2026-10-07: confirmed by the merchant.)
- WooCommerce's "Recalculate" on a copy recomputes the discount line's tax from the shop's rates
  (W95). Not a problem on this shop (no taxes); worth knowing on one with taxes.

### Phase 4, step 13 — saved designs (2026-10-07)

- [x] `Designs\Shop_User` (random stored `shopUserId`, uncached admin-ajax), `Designs\Saved_Designs`
      (`shop/*` with ownership), `Designs\Pending_Design` (WooCommerce session),
      `Designs\Shop_Product` (`IShopData.product`), `Designs\Resume_Page`, `Designs\Account_Page`.
- [x] Product page: all save callbacks (`core.savingParams`), load switches the form, logged-out
      Save → pending → account page.
- [x] Resume page (`cart-edit.js` mode `resume`): one re-save after login, update question for a
      design opened from the list, add to cart (quantity 1).
- [x] "Saved designs" list: per product, dates, search, rename, delete, notices; theme buttons.
- [x] Setting moved to Storefront → Saved designs; `Admin_Controller` uses `Shop_User::shop_id()`.

**Verified:** `step13-test.php` 33/33, `step13-e2e.mjs` 23/23 (live editor and endpoints, scratch
customer; logged in, and anonymous then login), older suites green, PHPCS 0/0.

**Open from this:**
- The merchant has not tried it. Worth trying with a real customer account and with the editor's
  own Save and Load buttons (the test calls the same callbacks through the editor API).
- Registration is off on this shop, so "register" in the editor's save dialog leads to the login
  form; with registration on, WooCommerce's register form is on the same page.
- Saved designs expire after 30 days (Printess default); the list says until when. Extending the
  lifetime (`/savetoken/lifetime/extend`) was not added — the merchant chose not to extend tokens for
  reorders (W79); ask whether saved designs should differ.
- The optional step 12 part (re-point a customer's saved design while impersonating) is not built.
- v1 customers' uploaded images are keyed by their old numeric `shopUserId` and are not offered in
  v2's editor (W96).

### Phase 4, step 14 — SlimUi (2026-10-09)

- [x] `Product\Slim_Ui`: the one feature list (`pageNavigation`, `thumbnailNavigation`; labels and
      help), `sanitize_features()` (order fixed, unknown dropped, bare string, `none`, JSON),
      `is_enabled()`, `merge_template()`, `enabled_features()` (page buttons drop gallery
      navigation), `storefront()` (no `merge1` for a save token, P3).
- [x] Product screen: the SlimUi card under the template card (`views/slim-ui-card.php`,
      `assets/admin/slim-ui-editor.js`), marker `_printess_v2_slim_ui_present`. While on, the merge
      template cards (product and variations), the Photobook card and the "Additional pages" pair
      are hidden by a body class (`admin_body_class` and the switch); their values are still posted
      and kept. The merge template and the features are kept while SlimUi is off.
- [x] Product page: `Product_Page` renders `views/slim-ui.php` for a SlimUi product;
      `Assets::enqueue_slim_ui()` with `slimUi` in the product config (features, merge template,
      reduced variations — `Assets::variation_rows()`, now shared with `Design_Page`) and no merge,
      book or variation-merge data; `printessConfig.slimUi` (loader, selectors).
      `Theme_Adapter::slim_ui_selectors()` / `printess_v2_slim_ui_selectors` and
      `slim_ui_button_label()` (the product's own add-to-cart text).
- [x] `assets/storefront/slim-ui.js`: mounts in place of the hidden `table.variations`; Enter
      swallowed (W99); a page with no variation starts on the first one sold (W100); variation
      resolved in the browser and mirrored without events (P27); the price written into the page
      (variation price, or the step 08 preview); gallery tagged by URL with a `MutationObserver`
      (P25), the design painted with `srcset`/`data-src`/`<source>` removed and the lightbox URL and
      size updated (P26); one page on the viewed image, several pages on their own images (P28);
      page buttons above the gallery with its controls hidden; gallery navigation via `setPreview`
      (feature-detected); spinner overlays; validation messages in the status line; every field
      re-read with `getFormFields()` on render and before saving (W97).
- [x] Cart edit and reorder: `slimUi` in the line config (from the cart line's or the ordered
      line's flag); `Design_Page::render()` picks `views/slim-ui-edit-page.php` (preview starting as
      the thumbnail, page buttons, SlimUi, price, status, Back and "Update basket" / "Add to
      basket"); `cart-edit.js` slim mode posts to the same routes with `page_count: 0`.
- [x] Shared: the cart transports, form readers, customer values and preset fields moved from
      `editor.js` to `core.js` (`core.cart()`, `core.presetFields()`).
- [x] Skill: P77–P79, step 14 corrected, `slim-ui-api.md` (runtime `getFormFields`, Price Relevant
      only), three concept rows (variant selector, gallery, price element). Next free P is P80.

**Verified:** `step14-test.php` 40/40; `step14-e2e.mjs` 46/46 live with the real SlimUi on two
scratch products with gallery images (every acceptance test of the guide, a real admin save, a
photo uploaded through SlimUi); every older suite green — PHP (04 74, sync 59, recheck 10, 05 51,
HTTP cart 11, 06 54, 07 39, 08 78, 10 61, 11 68, 12 43, 13 33, cart order 16, reproduce 50), jsdom
(04-editor 112, 04-admin 32, 04-check 25, 04-sync 22, 05-cart-edit 51, 06-admin 48, 07-admin 14,
08-admin 26, 10-admin 13, 10-order 13) and live with the full editor (05 14, 06 15, 13 23). Admin
cart restored exactly. A flaky step 13 check (a random id "containing" the user id) fixed.

**Open from this:**
- The merchant has not tried it. Worth trying on a product with real gallery photos, on a phone,
  and with a template whose option fields are Price Relevant (variant sync needs it, W97).
- Not on a classic theme (the selectors are WooCommerce's own gallery and form, so it should hold;
  part of the classic-theme pass), nor with WooCommerce's newer iAPI Product Gallery block, whose
  markup differs — `printess_v2_slim_ui_selectors` is the seam.
- A variation with a template of its own is not loaded by SlimUi (one template per page).
- SlimUi's spinner and status colours are plain; the theme may want its own.
- **Open upstream (W103):** on the edit and reorder page SlimUi starts on page 0, which for a save
  token can carry no form fields, so the controls panel looks empty while the preview and the page
  buttons are fine. The merchant takes this as a SlimUi/backend bug; nothing to change here. The
  shopper clicks the second page meanwhile.

### Phase 6 — shipping v2 under the v1 slug (2026-11-04)

Decided with the merchant (prompt 107): dual engine; legacy until opt-in, v2 automatically on fresh
installs (no v1 footprint); v2's code moves into the v1 repo; v1 is cleaned up and moved into
`legacy/` first. Why not a piecemeal port: the audit found v2 has no `printess/v1/*` callbacks, a
different production payload, produces v1 lines again on `completed`, ignores item-usage pricing,
does not migrate saved designs, and writes order meta v1 cannot read after a rollback.

- [x] **0. Characterization harness** (`tools/harness/legacy/`, README there): 31 snapshot cases
      (production bodies for auto, dropship, options, manual, failures; checkout line meta; the four
      REST callbacks; admin `?action=` handlers over HTTP with a real admin session; product and
      variation save over real POST; settings page; product screens; order panel; customer table;
      saved designs; cart functions and sorting; product pages and add to cart over HTTP) plus a
      Chromium smoke test on Twenty Twenty-Five and Storefront (24 checks). Deterministic alone and
      in a full run. Goldens from tag `1.6.98-baseline`. Findings in W106/W107.
- [x] **1a. Restructure** (branch `legacy-restructure`, uncommitted): `printess.php` is a bootstrap
      with the unchanged header (W104) defining `PRINTESS_EDITOR_FILE`, `PRINTESS_EDITOR_VERSION`,
      `PRINTESS_LEGACY_URL`; v1's PHP is in `legacy/printess-legacy.php` and `legacy/includes/`;
      public assets stay at their URLs (W105). Snapshots identical; WordPress still discovers the
      plugin as `printess-editor/printess.php`; HPOS declaration still on the main file.
- [x] **1b. Asset version** `1` → `PRINTESS_EDITOR_VERSION` (the one intended diff, re-recorded).
- [x] 1c. Bug fixes, each its own commit: `sslverify` always on (`6f5735b`); menu icon from
      `images/icon.png` (`f192c46`). `cleanup_db()` removed (`6142b2c`), then, at the merchant's
      request, replaced by a working weekly Action Scheduler cleanup (W110).
- [x] 1d. Dead code removed (`6142b2c`); phpcbf formatting with a new `phpcs.xml` (`3207713`):
      7984/931 → 376 errors/132 warnings, proven equivalent by `check-equivalent.sh` (W109: the
      fixers had rewritten 149 inline-HTML pieces, restored; those sniffs and StrictComparisons off
      for `legacy/`).
- [x] 1d'. (Done 2026-11-04, W111: A and B fixed, C excluded with reasons; PHPCS clean.) The 508 findings phpcbf cannot fix, by risk: **A** 198 comments/docs/method scope
      (neutral); **B** 201 renames, Yoda, file names, loop shapes (neutral, careful: renames need a
      rename-aware equivalence check); **C** 109 that change behaviour if fixed (`in_array` strict 76,
      `wp_json_encode` 16, nonce verification 13, base64, slow meta queries) — to be excluded for
      `legacy/` with reasons rather than fixed. Waiting for the merchant's go-ahead on A/B.
- [ ] 1e. Release 1.7.0 (merchant), soak about two weeks.
- [x] 2. Merge v2 into the repo (built 2026-11-05, W118; **uncommitted on `main`**, `2.x` still to
      be created by the merchant); text domain `printess-editor`; `printess_engine`; both
      callback route sets in both modes.
- [ ] 3. Compatibility gaps: 3a **done** (W120–W123), 3c `Compat\Preflight` and the Engine screen
      **done** (W124); 3b per shop **in progress** (W125–W131, W133–W137 done; image URL import
      and circulation open).
- [ ] 4. Pilot, then 2.0.0.

**Dev box state added in phase 6:** `wp-content/mu-plugins/printess-harness.php` (inert without the
secret; delete with `tools/harness/legacy`); the Storefront theme in `wp-content/themes/storefront`
(never activated, used per request by the smoke test); in the v1 repo the local tag
`1.6.98-baseline` and the branch `legacy-restructure`.

## Next action

1. Merchant tries step 13 and step 14 (see their "Open from this").
2. Phase 4 ends with the **saved-design migration tool** (v1's table holds 2 rows on this shop).
3. The classic-theme browser pass (before the rewrite is called finished) — now including SlimUi.
4. Still unanswered: was product 71's change on 2026-10-01 intended (W73)?

## Standards status

Both tools are clean as of this session:

- **PHPCS** (`WordPress`, `WordPress-Extra`, `WordPress-Docs`, `PluginCheck`, plus the WooCommerce
  capabilities declared in `phpcs.xml`): 97 PHP files, **0 errors, 0 warnings**, and
  **three `phpcs:ignore` lines, each justified in PITFALLS (W35, W43)**. Run it from the plugin directory with
  `php ../plugin-check/vendor/squizlabs/php_codesniffer/bin/phpcs` — it finds `phpcs.xml` itself.
- **Plugin Check** (`php wp-cli.phar plugin check printess-editor-v2`): **0 errors, 1 warning**.
  The warning is `.distignore` being a hidden file; Plugin Check's own `File_Type_Check` lists it
  under `allowed_dev_files` and deliberately reports it as a warning rather than an error, and the
  file is excluded from the distributed plugin anyway. Note that the ruleset is named `phpcs.xml`
  and not `phpcs.xml.dist`, because `.dist` is on Plugin Check's application-file blocklist.

- **Plugin Check on v1 1.7.0** (2026-11-05, prompt 133; `git archive` of `main` at `d9cbf53` checked as
  `--slug=printess-editor`): **0 errors, 15 warnings**, against 1 error and 17 warnings on
  `1.6.98-baseline`. The warnings are the same as 1.6.98's: 13 × `NonceVerification.Recommended` and 1 ×
  `post__not_in` in `legacy/printess-legacy.php`, plus `.gitignore` as a hidden file, which stays out of the SVN copy.
  The 1.6.98 error was "Tested up to 7.0"; the two `SlowDBQuery` warnings went with the empty
  `meta_key`/`meta_value` arguments to `get_pages()`, which are its defaults. `js-src/` (`.ts`,
  `.mjs`, `tsconfig.json`) draws no findings.

## Licensing

The plugin is **MIT**, and the full licence block heads every `.php`, `.js` and `.css` file. The
plugin header and `readme.txt` declare `MIT` / `https://opensource.org/licenses/MIT`, which replaces
the GPL-2.0-or-later they were scaffolded with. `LICENSE` is generated from the same lines as the
file headers, so the two cannot drift.

`tools/printess-license-headers.php` (in the workspace, deliberately **not** in the plugin) adds the
header and rewrites `LICENSE`; `--check` reports anything missing and exits 1. A `PostToolUse` hook
in `.claude/settings.json` runs it whenever a file is written under the plugin, so new files get the
header without anyone remembering to add it. Verified live: writing a fresh PHP file through the
editor produced the header, the relocated `@package` tag and a clean PHPCS run.

## Test harnesses

**In `tools/harness/`** (workspace, deliberately outside the plugin — they load `wp-load.php`
without an ABSPATH guard, which Plugin Check rejects in plugin code). `tools/harness/README.md`
lists every script, what it covers, what it needs first and what it writes. In short:

- **PHP:** `step04-test.php` (74), `sync-test.php` (59), `recheck-test.php` (10), plus fixture
  builders (`fixture.php`, `sync-fixture.php`) and HTTP render checks.
- **PHP, step 05:** `step05-test.php` (50), `http-cart-check.php` (11, real HTTP),
  `cart-snapshot.php` (save/restore the admin cart around browser tests).
- **PHP, step 06:** `step06-test.php` (54), `step06-fixture.php` (scratch products for the browser).
- **jsdom, step 06:** `step06-admin.mjs` (48); `step04-editor.mjs` now 87 with the merge tests.
- **Chromium, step 06:** `step06-e2e.mjs` (15, real editor), `step06-shot.mjs` (admin screenshots).
- **Step 07:** `step07-test.php` (39), `step07-fixture.php`, `step07-admin.mjs` (14),
  `step07-e2e.mjs` (13, real editor and Cart block), `step07-shot.mjs`.
- **Step 08:** `step08-test.php` (78), `step08-fixture.php`, `step08-admin.mjs` (26),
  `step08-e2e.mjs` (9, real editor and Cart block), `step08-shot.mjs`.
- **Step 10:** `step10-test.php` (61, every request intercepted), `step10-admin.mjs` (13),
  `step10-order.mjs` (13, approve all and the shipment note on the order screen),
  `step10-shot.mjs` (live definitions, never saves).
- **Cart order:** `cart-order-test.php` (16), `cart-order-e2e.mjs` (4, Cart block, Mini-Cart,
  Checkout; switches the setting and restores it).
- **Step 11:** `step11-test.php` (68, scratch orders; no production, mail or HTTP),
  `step11-fixture.php` (scratch completed orders for the browser), `step11-shot.mjs` (button
  layout probe), `step11-e2e.mjs` (26, real
  editor, My Account, order confirmation, "Order again"); reorder mode in `step05-cart-edit.mjs`.
- **Step 13:** `step13-test.php` (33, in-process; Printess played from memory), `step13-fixture.php`
  (scratch customer, their saved designs, the coming-soon private link on/off), `step13-e2e.mjs`
  (23, live editor and saved-design endpoints; restores the private link).
- **Step 14:** `step14-test.php` (40, in-process), `step14-fixture.php` (two SlimUi products with
  generated gallery images, a photo, the admin's cart lines, a SlimUi order), `step14-e2e.mjs` (46,
  the real SlimUi wrapped to see its parameters), `step14-probe.mjs` (one page, a screenshot).
- **Produce again:** `reproduce-test.php` (50, scratch orders; requests intercepted, mails
  recorded), `reproduce-fixture.php`, `reproduce-e2e.mjs` (21, the dialog on the real order screen;
  requests answered by the test).
- **Step 12:** `step12-test.php` (43, scratch orders; every request intercepted),
  `step12-fixture.php` (one completed "produced" order), `step12-e2e.mjs` (20, real editor, order
  screen, both ways back; produces nothing).
- `fixture.php` and `step04-test.php` build their own Size × Color product now (W73).
- **jsdom:** `step05-cart-edit.mjs` (51), `step04-editor.mjs` (112, against WooCommerce's real variation script, including the
  interim editor price),
  `step04-admin.mjs` (32), `step04-check.mjs` (25), `step04-sync.mjs` (22, previews from the real
  planner via `plan-bridge.php`).
- **Headless Chromium** (Playwright): run `php make-cookies.php` first, delete `cookies.json`
  after. Layout checks, `editor-probe.mjs`, which opens the real Printess editor over **https**,
  `price-probe.mjs`, which checks the editor price in the real editor, and `step05-e2e.mjs`, the
  whole cart editing flow.
- jsdom and Playwright load from `/home/printess/.hermes/hermes-agent/node_modules`.
- Every script restores what it writes. `.gitignore` there keeps cookies and generated fixtures
  out of any repository.

The phase 1 harnesses from earlier sessions were never kept; only the step 04 set survives.

## Resolved along the way

- **Does `api.saveTemplateToShop` need the design loaded in the editor first?**
  No, at least not according to the current typings: it takes
  `ISavedShopData { shopData, saveToken, displayName, thumbnailUrl }`, so the save token is passed
  explicitly. The phase 4 migration tool can therefore load one editor instance and loop over every
  legacy row instead of loading each design in turn. **Still to be confirmed at runtime** — the
  typings lag behind the runtime in known places (pitfall P2).

## Open questions

- **To do (merchant, 2026-11-27, prompt 174): build options from a colour field's buyer colours, here,
  in Shopware and in Shopify.** A form field with `dataType: color` (Wallpaper's `background`, label
  Color) offers the template's named colours in its colour groups (`cogr`, here `["Buyer Colors"]`;
  without groups the group "Buyer Colors"; editor `getColorsByBoxOrFF()` in `shared/externalApi.ts`).
  `/template/formFields/list` returns **no entries** for it: the backend's `FormFieldsDto.FromJson`
  (`net/api/Code/Dtos/TemplateDtos.cs`) reads only `lst`, not the template's `colors`. So today the
  option has to exist on the product (W141's message says so). **The clean fix is in the backend:**
  fill `entries` for colour fields from the template's `colors` in the field's groups (key = colour
  name, label = name, the hex in a meta field), then every shop integration gets the list through the
  call it already makes, and here the field simply stops being "open" (`Variant_Sync::choices()`,
  `Catalog::is_list_interface()`), and the form field check can compare the values too. Not taken:
  the internal `/template/load` (369 KB for Wallpaper, 1.3 s, not in the public spec), which does
  carry `colors` and the field's `cogr`. **Shopware and Shopify** need the same once the backend
  returns the colours: their option builders treat a colour field like this plugin does.
- **To do (merchant, 2026-11-26, prompt 164): multi-variant table products, as Shopify has them.**
  Shopify's base integration (`shopIntegrations/baseintegration/printessShopify.ts`, commits
  9f3f959e4 and 70a14fbd2, October 2024; product metafield `tableQuantityFormField` =
  `tableName.quantityColumn`, used by the Surprisa and Scribbler themes): every row of a table form
  field holds product option values (size, colour …) plus a quantity. One design is ordered across
  several variants, e.g. team T-shirts S×3, M×5, L×2. The editor price is the sum of each row's
  variant price × its quantity. On add to cart the browser calls `shop/savetoken/split` (one save
  token per row, only that row left in the table, its own thumbnail; rows with quantity ≤ 0 dropped
  via `zeroCheckFieldName`) and adds one cart line per row: the variant from the row's values, the
  row's quantity as the line quantity. **Shopify's quirks, to do right here:** the original token is
  gone after the split, so editing a line opens a one-row design and rows cannot be merged back; a
  failed split adds nothing and still goes to `/cart`; and the API restricted `shop/savetoken/split`
  to `user` tokens on 2026-11-18 (uncommitted in the API repo, `net/api/shop-token-routes.md`), so the
  call has to run on the server with the service token here. Not started; decide the design with the
  merchant first.
- **To do (merchant, 2026-11-26, prompt 166): check what Shopware would need for both table
  features** (circulation, built here as W139, and the multi-variant split above). Shopware's
  integration: `/home/printess/code/Printess/shopIntegrations/shopware` and
  `baseintegration/printessShopware.ts`; test shop `/var/www/html/printessshopware.com`. Only a
  check, nothing built.

- **Idea, not scheduled (2026-11-05, prompt 122):** a template from v1 with its own Save/Load
  buttons shows two sets under v2, its own plus the editor's shop-saving buttons (skill P85). Kept
  that way for now. Possible later: v2 also registers the template buttons' save/load callbacks and,
  when one fires, shows a message that the template's Save and Load buttons should be switched off.
  Worth a pre-flight warning too.

- **Before the rewrite is called finished: a full browser pass on old classic (non-block)
  themes** (merchant, 2026-09-28), e.g. Storefront and Twenty Twenty-One: product page and
  editor, all three add-to-cart transports, classic cart, mini-cart and checkout (thumbnail and
  "Edit design"), the edit page, order history and emails. So far only this block theme has been
  tried in a browser.

- Whether this shop wants the Storefront theme installed for a true classic-theme test pass, or
  whether testing the `woocommerce/legacy-template` block plus shortcode cart and checkout pages
  is considered enough coverage.

## Standing constraints

- This installation has **live service and shop tokens** in `wp_options`. Any test that writes a
  setting must read the real current value first and restore **that**, not an empty string.
- Never live-test dropshipping against a real product definition.
- HPOS is enabled: all order reads and writes go through the CRUD layer, never `get_post_meta()`.
- Version 1 is still installed. It must keep working until the merchant switches, so
  `_printess-*` order-item meta keys are reused verbatim.
