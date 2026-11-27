# External APIs used by Printess Editor V2

Every network call this plugin makes to something outside the shop, what it is for, and what it
actually returns. Written so that someone integrating Printess into a different shop system can
use it without reading our PHP.

Two sources of truth sit behind this file:

- the OpenAPI spec, `dist/printess-backend-integration/resources/backend-api.json` in
  <https://github.com/PrintessEditor/printess-skills> (32 paths, "Printess Public API v1");
- observed runtime behaviour, which **wins** wherever the two disagree.

Endpoints marked ✱ are **not in the OpenAPI spec at all**. Their shapes are the ones verified
against the live API by this integration and by the Shopware reference integration.

---

## 1. Authentication

There is no OAuth, no token endpoint, no refresh and nothing to cache. Two static tokens are
pasted into the settings by the merchant, taken from their Printess account.

| Token | Where it may appear | Used for |
|---|---|---|
| **Service token** | Server only. **Never** rendered into a page, an admin screen or a JavaScript variable. | Template lists, account settings, product definitions, snippets, production, dropshipping |
| **Shop token** | The browser. It is fine in page HTML. | The editor, SlimUi, and the `shop/*` saved-design endpoints |

Every backend call is:

```http
POST https://{apiDomain}{path}
Authorization: Bearer <token>
Content-Type: application/json
```

The spec notes explicitly: send only the raw token value after `Bearer`, never a doubly-prefixed one.

`apiDomain` defaults to `api.printess.com` and is normalized before use: trimmed, trailing slash
removed, `http://` upgraded to `https://`, a scheme added when missing.

> **There is no endpoint that validates a token.** "Test connection" in the Connection tab therefore
> probes: `POST /templates/list` for the service token, and a `shop/products/load` call for the shop
> token. A transport failure, a 401 and an empty-but-valid account all look different, and the test
> reports which one it saw.

---

## 2. Back-office pickers (service token)

These are what make the settings screens data-driven rather than a wall of text boxes. Each one is
reached from the browser through an **admin-only REST proxy** in this plugin, never directly.

### `POST /templates/list`

- **Body:** `[]` — an empty JSON *array*.
- **Response:** `{ "uts": [ { "uid", "e", "ts": [ TemplateDto ] } ] }`.
  Flatten every `uts[].ts[]`. Some responses carry a top-level `ts[]` instead, so handle both.
- **`TemplateDto`:** `{ id, n (name), turl (thumbnail url), bg, w, p, d, hpv (has published
  version), hdv (has draft version), ls, lp, directoryId, tt, baseTemplate, meta }`.
  Shops always load the **published** version, so `hpv` is the flag worth filtering on.
- **No server-side search and no paging.** Fetch once, filter in the browser.
- **Powers:** product template picker, merge template rows, SlimUi merge template.

### `POST /template/details`

- **Body:** `{ "templateName": "<name or id>" }`
- **Response:** `{ images, documentInfo, documentPriceInfos, id, userId, template: TemplateDto }`.
- **Read for one field:** `template.baseTemplate` — the **base template** this template is built
  on, `null` when there is none. `template.tt` is the template type (`design`, `base`), and does
  not have to be read: only a template with a base template carries one.
- The value is the name as Printess stores it, and carries the version and where the template
  lives: `~draft`, `~published`, `~merged`, and `~gid` for a template of the **global** account.
  Strip them the way Printess does when it loads the template, and read the **published** version
  unless the name says `~draft` (W81).
- **Powers:** the base template's form fields, read along with the template's own in
  `/template/formFields/list`. Save tokens are rejected (406).

### `POST /user/settings/read` ✱

One endpoint behind three different pickers. **Each value in the response map is itself a
JSON-encoded string and has to be decoded a second time.** Decoding it once gives you a string that
looks like a list and is not one.

| Body | Decoded value | Powers |
|---|---|---|
| `{"keys":["print-settings-list"]}` | `["Setting A","Setting B"]` | Default print setting, per-product override |
| `{"keys":["bcui-all-themes"]}` | `[{ "name", "lastSaved", "templateName" }]` | **Editor theme picker** |
| `{"keys":["magicPhotobookThemes"]}` | `[{ "n": name, "t": thumbnailUrl }]` | Photobook theme picker |
| `{"keys":["impositions"]}` | `[{ "name", "svg" }]` | Book and cover imposition pickers |

`bcui-all-themes` lists the **editor** themes, which style the buyer-side interface. Do not confuse
them with `magicPhotobookThemes`, which are photobook layouts. An account that has never had a theme
built still has the built-in `DEFAULT` theme and the endpoint returns an empty list for it, so treat
an empty result as `["DEFAULT"]` rather than as "no themes available".

`svg` is **raw inline SVG markup**, not a URL. Render it as
`data:image/svg+xml;base64,…` inside an `<img>`, so any script embedded in the markup cannot run.

### `POST /productDefinitions/load` ✱

- **Body:** `{}` — it **must be a JSON object**. An empty array returns 400. In PHP,
  `wp_json_encode( array() )` produces `[]`, so cast to an object or use `new \stdClass()`.
- **Response:** `{ productDefinitions: [ { id, display, dropshipperId } ], dropshippers: [ { id, display } ] }`.
- The same call returns the dropshipper list, so there is no need for a second request.
- **Powers:** the dropshipping picker, grouped by dropshipper.

### `POST /snippets/tags/load` ✱

- **Body:** `{"includeGlobal": true}`
- **Response:** a bare JSON array of `{ tag, layout, group }`.
- Offer only tags with `layout > 0`; a tag with `layout: 0` can never produce a snippet result.
  A tag whose name starts with `printess-` is a global tag.

### `POST /layoutSnippets/load` ✱

- **Body:** `{ tags: [...], keywords: [...], includeGlobal: true, productType: "*" }`.
  With no tags, do not call it at all.
- **Response:** a bare array of `{ id, title|name, iurl|thumbnailUrl, uid, igs (is global),
  layoutKeywords: [], meta }`. `meta` is a JSON **string** that may itself contain `keywords`.
- There is **no "keywords for these tags" endpoint.** Build the keyword filter from the union of
  `layoutKeywords` and `meta.keywords` across the current result set.
- Known data quirk: the account `uid` `gy8z44EmLiZ0vrUKrXlWtiZY15D2` is global even though the API
  does not set `igs` for it. Without special-casing it, its snippets get stored without the `~gid`
  suffix and then fail to merge.

### `POST /layoutSnippets/loadbyid` ✱

- **Body:** `{"ids": [...]}` with **bare** ids. Empty list: do not call.
- Same item shape. Used to resolve labels and thumbnails for snippet ids already stored on a product.
- **Verified live 2026-10-01:** given the stored reference (`sid~<id>` or `sid~<id>~gid`) it answers
  `200 []`, no error; given the bare `<id>` it returns the snippet, global ones included.
  `Catalog::layout_snippets_by_id()` strips the reference before calling.

Snippets are referenced in a merge template's `templateName` as `sid~<id>` for a shop snippet and
`sid~<id>~gid` for a global one.

### `POST /user/translations/load` ✱

- **Body:** `{}` — an object, like `/productDefinitions/load`.
- **Response:** a map keyed `translation.<identifier>`, for example `{"translation.en": "{}"}`.
  The identifier after the dot is the translation key; the value is that translation's own payload
  and is not needed to build a picker.
- **Powers:** the editor language picker. This reports only the languages the merchant has
  **customised** — the editor ships translations for every identifier in its own list, so a complete
  picker offers both, grouped.

### `POST /template/formFields/list`

**In the spec, and unused by the Shopware reference integration.** It is what lets this plugin
replace three free-text screens with real pickers.

- **Body:** `{ "templateName": "<name or id>", "usePublishedVersion": true }`
- **Response:**
  ```jsonc
  {
    "colorScheme": "…",
    "formFields": [ FormFieldDto ],
    "documentFormFields": [ { "documentId", "documentName", "formFields": [ FormFieldDto ] } ]
  }
  ```
- **`FormFieldDto`:** `{ name, display, groupName, value, info, visibility, isPriceRelevant,
  dataType, userInterface, isMandatory, maximumCharacters, entries: [ { key, label, description } ] }`.
  `entries[].key` is the value you may set for the field.
- **`userInterface`** names the editor control. Seen across 78 templates: `select-list` (161),
  `select-list+info` (7), `image-list` (20), `image-list+caption` (8), `color-list` (22),
  `textbox` (157), `text-area` (20), `checkbox` (5), `image-id` (10); the typings'
  `iExternalFFUiType` adds `color`, `tab-list`, `font`, `label`, `number`, `table`. The list
  controls are `select-list*`, `tab-list`, `image-list*`, `color-list` and `color`.
  - A `color-list` entry is `{ key: "#000000", label: "Svart" }`; an `image-list` entry often has
    `label: null`.
  - **A `dataType: color` field with a `textbox` control returns no entries**, although it is a
    list in the editor (the template's colours) and reads and writes like one (W58).
  - The catalog passes `userInterface` through and adds `isList`.
- **Reads one template.** For a design template it returns neither its base template's fields nor a
  sign that there is a base template, so it is paired with `/template/details` and both answers are
  compared against (W81).
- **Powers:**
  - preselected form fields — field name and, for list fields, its allowed values (built, step 04);
  - the per-option sync report on the product screen — `isPriceRelevant` decides whether the editor
    will report a change to that option at all, because `formFieldChangedCallback` fires only for
    Price Relevant fields (W50). The report matches an option against a field's `name` or its label;
  - price rules — offer only fields with `isPriceRelevant: true`, and their real values;
  - merge templates — `documentName` from `documentFormFields[]`;
  - building product options and variations from the template's list fields (W59).

- **Table form fields:** `dataType: table`; `value` is the default rows as a JSON string. The
  **column definitions are not returned** (the template keeps them as `tcs`; `FormFieldsDto` leaves
  them out), so the circulation column picker reads the columns from the default rows'
  keys (`Catalog::table_columns()`, W139).

### `POST /template/formFields` with a save token (W139)

**Internal group in the spec, `user` policy; the service token passes.** With a save token as
`templateName` it reads the **saved design's** form fields, current values included, in the shape of
`/template/formFields/list`. Circulation counts a design's prints from it on add to cart, cart edit,
reorder and saved designs (one call per save token, cached a day: a save token never changes).
- **Body:** `{ "templateName": "st:…" }` (`sourceUserId` defaults to the token's own account).
- **An expired save token:** 406 `{"c":202,"m":"SaveToken is already expired."}`; the plugin then
  uses the editor page's count and logs it.
- Checked live on 2026-11-26 with this shop's service token and two ordered designs.

---

## 3. Production (service token)

### `POST /production/produce`

```jsonc
{
  "templateName": "<save token>",
  "externalOrderId": "<shop order id>",
  "copies": 3,
  "meta": "{\"orderId\":\"…\",\"orderLineItemId\":\"…\"}",
  "callbackUrl": "https://your-shop/…/printess/production/callback",
  "origin": "<shop system> <shop base url>",
  "vdp": {
    "data": { "orderId": "…", "orderLineItemId": "…" },
    "form": { "orderId": "…", "orderLineItemId": "…" }
  },
  "printSettingsTemplate": "<print setting name>"
}
```

- `meta` is a JSON **string**, not an object. It comes back unchanged in the callback and is how a
  result is matched to an order line.
- `printSettingsTemplate` is included **only when non-empty**. An empty or unknown value gets the
  job rejected.
- **Response:** `{ jobId, orderId }`.
- **Rejections** return `{ c, m }` with HTTP 402 (not enough funds) or 406 (not accepted). Store `m`
  as the error; there is no `jobId` in that case.

### `POST /dropship/produce`

Same body plus:

```jsonc
"dropship": { "dropshipDataId": 67530, "productDefinitionId": 123, "callbackType": 0, "data": { "shopOrderId": "1234" } }
```

`data.shopOrderId` is the order number the dropshipper shows: the email dropshipper prints it,
Siteflow stores it as `sourceOrderId` (backend source, checked 2026-11-11). Without it the
dropshipper gets no shop order number (W132). For **type 3** the email dropshipper prefers the
callback payload's numeric `orderId`; before the backend fix of 2026-11-11 a missing one printed `0`.

`productDefinitionId: -1` means "use the dropshipping configured on the Printess template".

From the OpenAPI spec (`DropshipProduceDataDto`, checked 2026-10-06): `callbackType` is 0 none,
1 URL, 2 Shopify (results still arrive through the produce body's own `callbackUrl`, so this plugin
sends 0); `linkedOrderLineItems` is "the amount of line items linked together" and
`linkedOrderLineItemsId` their shared id; `shippingCode` and `shippingTitle` also exist (not sent:
the address record carries the shipping method name). Version 1 sent `callbackType: 3` with its own
callback payload, which the spec does not list.

**Linked id reuse** (merchant, from the Shopify integration): the backend matches linked lines by
`linkedOrderLineItemsId`; an id seen before attaches new lines to the old shipment and fails on the
count. This plugin makes it `<shop host>-<order id>-<UTC YmdHis + ms>`, new for every production run.

**Not live-tested here** (P34): `/dropshipData/save` and `/dropship/produce` against this account's
real product definitions. Their request bodies are checked with every request intercepted
(`step10-test.php`). `/productDefinitions/load` was read live: 12 definitions from 8 dropshippers.

### `POST /dropshipData/save` ✱

- **Body:** `{ "userId": "<customer id or ''>", "type": "printess-shipping", "json": "<JSON STRING of the address>" }`
  where the inner string encodes `{ companyName, firstName, lastName, address1, address2, city, zip,
  country (ISO-2), countryState (short code), phone, email, shipping, dispatchNotice }`.
- **Response: a bare JSON number**, for example `67530`, which is the `dropshipDataId`.
  Also accept `{id}` and `{dropshipDataId}`. Parsing this as an object is how an earlier
  integration silently lost every dropship address.

### `POST /production/status/get`

- **Body:** `{"jobId": "…"}`
- **Response:** `{ jobId, isFinalStatus, isSuccess, errorDetails, enqueuedOn, processingOn,
  finishedOn, failedOn, templateName, result }`.

### The production callback (Printess calls your shop)

```jsonc
{ "jobId": "…", "orderId": "…", "userId": "…", "templateName": "…", "externalOrderId": "…",
  "result": { "r": { "<document name>": "<pdf url>" },
              "p": [ { "d": "<name>", "u": "<url>", "i": … } ],
              "d": {…}, "s": {…}, "meta": "…", "zip": "…", "ff": …, "ps": … },
  "isFailure": false, "failureDetails": "…" }
```

**The two payloads disagree on names.** The callback uses `isFailure` / `failureDetails`;
`/production/status/get` uses `isSuccess` / `errorDetails` / `isFinalStatus`. Handle both in one
function, and treat `isFinalStatus: false` as "still running", not as a failure — `isSuccess` is
also false while a job is pending.

### `POST /savetoken/lifetime/extend`

`{ saveToken, expiresOn }`. **Deliberately not used by this plugin.** It extends the life of the
save token, not the life of the saved design entry, so it does not do what it looks like it does.

---

## 4. Saved designs (shop token, not the service token)

All ✱ — none of these are in the OpenAPI spec.

| Endpoint | Body | Response |
|---|---|---|
| `POST shop/products/load` | `{ shopId, shopUserId }` | `{ entries: [ { id, displayName, thumbnailUrl, shopUrl } ] }` |
| `POST shop/data/load` | `{ shopId, shopUserId, productId }` | `{ entries: [ { shopData, displayName, saveToken, sortKey, thumbnailUrl, savedOn, expiresOn } ] }` |
| `POST shop/data/delete` | `{ sortKey }` | Success is any HTTP status below 300 |
| `POST shop/data/rename` | `{ sortKey, displayName }` | Success is any HTTP status below 300 |

- `sortKey` identifies the saved entry. `saveToken` identifies the design content.
- **`delete` and `rename` carry no customer scope.** Anyone who knows a `sortKey` can rename or
  delete that entry. Always load `shop/data/load` for the current customer first and confirm the
  `sortKey` is in the result before acting.
- **There is no endpoint that creates or overwrites a saved design.** Creation only happens in the
  browser, through the editor's own Save dialog or `api.saveTemplateToShop(...)`.
- Consequently there is no server-side overwrite either: to replace one, create the new entry
  first and delete the old `sortKey` afterwards, in that order, so nothing is lost halfway.

**Called live for the first time on 2026-10-07 (step 13)**, all four, under a scratch customer's
random `shopUserId`, against the real account:

- An unknown `shopUserId` answers `{ entries: [] }` on both loads, not an error (also what the
  connection test relies on).
- `savedOn` and `expiresOn` come back as date strings that `strtotime()` reads; a design saved
  on 2026-10-07 showed "Available until November 6, 2026" — 30 days, the default lifetime.
- `shopData` comes back exactly as `getShopDataCallback` returned it (our `data` with
  `parentProductId`, `variantId`, `options`, `pageCount`, `priceRelevantFormFields`), so the
  resume page rebuilds the line from it.
- `rename` and `delete` answer 2xx with an empty body; the next `shop/data/load` reflects them at
  once.
- The editor side: `api.saveTemplateToShop({saveToken, displayName, thumbnailUrl, shopData})`
  resolves once the entry exists (the next `shop/data/load` lists it). With every save callback
  present the editor shows its own Save and Load buttons ("Speichern"/"Laden" in German).

---

## 5. The editor bundles (browser, not an API)

Loaded as ES modules from the editor domain, which defaults to `editor.printess.com` and is
normalized the same way as the API domain.

```
full editor  {editorDomain}{versionPath}printess-editor/loader.js
SlimUi       {editorDomain}{versionPath}slim-ui.js
```

`versionPath` is `/` for the live build, `/v/nightly/` for nightly, and `/v/<value>/` for a pinned
version, tolerating a value that already starts with `v/`. This selects the **editor build**, not
the template version; templates are always loaded published.

`api.saveTemplateToShop( { shopData, saveToken, displayName, thumbnailUrl } )` takes the save token
explicitly, so it does not require that design to be the one currently open in the editor, and the
owner comes from `shopData.shopUserId`, so one editor instance can register designs for any customer.

**The entry always lives 30 days; `expiresOn` is ignored** (live, 2026-11-05). `ISavedShopData`
(the parameter's type) carries an optional `expiresOn`, but it is only what `shop/data/load`
returns: saved with `expiresOn` one year ahead under a scratch `shopUserId`, the entry came back
with `savedOn` 2026-11-05T14:40:03 and `expiresOn` 2026-12-05T14:40:03, then was deleted.
`/savetoken/lifetime/extend` lengthens the token, not the entry. So a migration of version 1's
saved designs (which lived until their own `valid_until`, up to a year) would cut each to 30 days.
Printess will add a saved-design lifetime setting to the account portal before this plugin
version is released (merchant, 2026-11-05). Re-check `expiresOn` after a save once it is there,
and update P88 and W125; the pre-flight text already points at that setting.

### SlimUi at runtime (step 14, first used 2026-10-09)

`createSlimUi( params )` from `slim-ui.js`, loaded with the page. Checked live against this
account (the SlimUi plan is booked) with `FramedCanvas-SlimUi` and `Greeting Card SlimUi`; it
resolves in 2–5 s. What differs from `slim-ui.d.ts` (unchanged at 5,984 bytes):

| Member | Typings | Runtime |
|---|---|---|
| `setPreview( previewIndex, pageIndex )` | missing | present; switches the page SlimUi shows and edits, then a render callback follows |
| `getFormFields()` | missing | present; returns `{ name: value }` for **every** form field, values as the template's keys (`"20.5x29"`, not the entry label) |
| `formFieldChangedCallback` | "for every form field set to Impact-Price" | exactly that: a field not marked Price Relevant is **never reported**. Arguments `(name, value, tag, label, ffLabel)`; `label` is the list entry's label |
| `renderPreviewImageCallback` | `string \| []` | one URL string, on every change (text included) |
| `previews` | `{docName, pageCount, facingPages}` | also `pageWidth`, `pageHeight`, `clusters`; `[]` for a one-page template; `Greeting Card SlimUi` has 4 entries of 1 page |
| `createSaveToken()` | rejects with `iSlimValidationErrors` | so it does: `[{ errorMessage }]`, in the template's language ("Bitte fügen Sie ein Foto hinzu…") |

SlimUi does not report the values it starts with, and its dropdowns are custom elements
(`.bc-combo`, `[role=option]`), not `<select>`s — which matters only to tests.

---

## 6. Known gaps

Things a shop integration wants and the API does not offer. Do not go looking for these.

| Wanted | Reality |
|---|---|
| **Validate a token** | No endpoint. Probe `/templates/list` for the service token and `shop/products/load` for the shop token, and infer from the status code. |
| **Create or overwrite a saved design** server-side | No endpoint. Only `api.saveTemplateToShop` in the browser. |
| **Choose how long a saved design lives** | No way. Every entry expires 30 days after it was saved; `expiresOn` on `saveTemplateToShop` is ignored (live, 2026-11-05). |
| Get **keywords for a set of snippet tags** | No endpoint. Derive them from the current result set. |
| A **merge template** list | No endpoint of its own. Merge templates reuse `/templates/list`; layout snippets use the snippets pair. |

Two gaps that earlier write-ups of this integration record as unsolvable are **not** gaps:

- **Editor themes** are listed by `/user/settings/read` with the key `bcui-all-themes`.
- **Editor languages** come from `/user/translations/load` for the merchant's own translations, plus
  the editor's bundled identifier list for everything else. That list is a property of the editor
  build rather than of the account, and its canonical source is `language-identifiers.ts` in the
  Printess admin UI. It currently holds 38 identifiers. **Several are not two-letter codes** —
  `pt-BR`, `pt-PT`, `zh-Hans`, `zh-Hant`, `en-GB`, `en-US` — so a translation key must be validated
  against the list, never against a two-letter pattern.

---

### `POST /template/load` — looked at once, not used (2026-11-27)

Internal (not in the public spec), what the editor calls to load a template. Body `{ "id": <template
name>, "p": true }` (published), service token; no `shopInfo`, so no editor session is recorded. 200
with the whole template (Wallpaper: 369 KB, 1.3 s): `template`, `colors`, `fonts`, `images`,
`documents`, `formFields` (`data.na`, `data.t`, `data.cogr` colour groups), … Called once to see
where a colour field's colours live (W141). The plugin does **not** call it: the colours should come
from `/template/formFields/list` once the backend fills them in (SESSION-STATE, open questions).

## 7. Endpoints in the spec that this plugin does not call

Listed so nobody re-derives them: `/shop/template/info` (used only by the saved-design migration,
to check whether a legacy save token is still valid), `/template/exists`,
`/directories/load`, `/templates/user/load`, `/templates/user/recent/load`,
`/templates/user/shared/load`, `/production/savetoken/create`,
`/production/savetoken/create/with/formfields`, `/template/from/saveToken`, `/saveToken/delete`,
`/orders/list`, `/dropship/orders/list`, `/order/retry`, `/production/shop/proof`,
`/production/status/pdf/get`, `/production/external`, `/production/v2/external`,
`/production/produce/simple`, `/orders/origins/unique`, `/orders/templates/unique`,
`/saas/mockup/url/create`, `/saas/mockup/url/generate`, `/ai/auth/create`, `/shopintegration/list`,
`/submission/errors/list`.
