# Printess backend API: endpoints the integration uses

- Base URL: `https://{apiDomain}` (default `api.printess.com`, normalized, no trailing slash).
- Every call is `POST` with a JSON body and the header `Authorization: Bearer <token>`.
- Use the **service token** everywhere except the `shop/*` rows, which use the **shop token**.
- Call service-token endpoints **only from your server**. For the back office, add your own admin endpoints that proxy them.

The OpenAPI spec is `backend-api.json` in the upstream repository; fetch it as described in [upstream-skills.md](upstream-skills.md), along with `printess-backend-integration/SKILL.md`, which explains produce, status polling and the callback with runnable examples. Several endpoints below are **not in the spec**; they are marked ✱. Their shapes are the ones verified against the live API.

## Catalog: back-office pickers

| Endpoint | Body | Response / notes | Step |
|---|---|---|---|
| `/templates/list` | `[]` (empty) | `{uts: [{uid, e, ts: [{n: name, turl: thumbnailUrl, directoryId, …}]}]}`. Flatten all `uts[].ts[]`; some responses have a top-level `ts[]` instead. Use `n` as the template name. | 01, 02 |
| `/user/settings/read` ✱ | `{"keys": ["print-settings-list"]}` | `{"print-settings-list": "[\"A\",\"B\"]"}`. **The value is a JSON string and must be decoded a second time.** | 09 |
| `/user/settings/read` ✱ | `{"keys": ["bcui-all-themes"]}` | Double-encoded JSON list of `{name, lastSaved, templateName}`: the **editor** themes, for the default-theme picker. An empty list does not mean "no themes": every account has the built-in `DEFAULT`. Not to be confused with `magicPhotobookThemes`. | 01 |
| `/user/translations/load` ✱ | `{}`. **Must be an object.** | A map keyed `translation.<identifier>`, e.g. `{"translation.en": "{}"}`. Reports the languages the merchant has **customised**; the editor ships translations for every identifier it supports, so offer both, grouped. | 01 |
| `/user/settings/read` ✱ | `{"keys": ["magicPhotobookThemes"]}` | Double-encoded JSON list of `{n: name, t: thumbnailUrl}`. | 07 |
| `/user/settings/read` ✱ | `{"keys": ["impositions"]}` | Double-encoded JSON list of `{name, svg}`. To display an SVG safely as an image, use `data:image/svg+xml;base64,…`. | 07 |
| `/productDefinitions/load` ✱ | `{}`. **Must be an object; `[]` returns 400.** | `{productDefinitions: [{id, display, dropshipperId}], dropshippers: [{id, display}]}` | 10 |
| `/snippets/tags/load` ✱ | `{"includeGlobal": true}` | List of `{tag, layout, …}`. Offer only tags with `layout > 0`. A tag starting with `printess-` is global. | 06 |
| `/layoutSnippets/load` ✱ | `{tags: [...], keywords: [...], includeGlobal: true, productType: "*"}` | List of `{id, title\|name, iurl\|thumbnailUrl, uid, igs (is global), layoutKeywords, meta}`. `meta` is a JSON string that may also contain `keywords`. | 06 |
| `/layoutSnippets/loadbyid` ✱ | `{ids: [...]}` with **bare** ids | Same item shape. Use it to resolve labels for stored snippet ids. Given a stored reference (`sid~<id>`, `sid~<id>~gid`) it answers `200 []`, no error (P64). | 06 |

## Production

| Endpoint | Body | Response / notes | Step |
|---|---|---|---|
| `/production/produce` | see below | `{jobId, orderId}`. A rejection (`402` not enough funds, `406` not accepted) returns `{c, m}`; store `m` as the error. | 09 |
| `/dropship/produce` | produce body + `dropship` block | same | 10 |
| `/dropshipData/save` ✱ | `{userId, type: "printess-shipping", json: "<JSON STRING of the address>"}` | **A bare JSON number** such as `67530`, which is the `dropshipDataId`. Also accept `{id}` or `{dropshipDataId}`. Parsing it as an object silently lost every address in an earlier version. | 10 |
| `/production/status/get` | `{jobId}` | `{jobId, isFinalStatus, isSuccess, errorDetails, enqueuedOn, processingOn, finishedOn, failedOn, templateName, result}` | 09 |
| `/savetoken/lifetime/extend` | `{saveToken, expiresOn}` | Extends a save token beyond its 30-day default. Not used by the reference integration; see step 09 Hardening. | 09 |

### Produce body
```jsonc
{
  "templateName": "<save token>",
  "externalOrderId": "<your order id>",
  "copies": 3,                                 // line quantity
  "meta": "{\"orderId\":\"…\",\"orderLineItemId\":\"…\"}",   // a JSON *string*; echoed back in the callback
  "callbackUrl": "https://your-shop/…/printess/production/callback",
  "origin": "<shop system name> <shop base url>",
  "vdp": {
    "data": { "orderId": "…", "orderLineItemId": "…" },
    "form": { "orderId": "…", "orderLineItemId": "…" }     // late-binding form fields, e.g. to print an order id / barcode
  },
  "printSettingsTemplate": "<print setting name>"          // ONLY when non-empty
}
```
Dropship adds:
```jsonc
"dropship": { "dropshipDataId": 67530, "productDefinitionId": 123 /* or -1 */, "callbackType": 0, "data": { "shopOrderId": "1234" /* the order number the dropshipper shows, P90 */ } }
```

### Callback payload (POSTed to your `callbackUrl`)
```jsonc
{ "jobId": "…", "orderId": "…", "userId": "…", "templateName": "…", "externalOrderId": "…",
  "result": { "r": { "<document name>": "<pdf url>" }, "p": [ { "d": "<name>", "u": "<url>", "i": … } ],
              "d": {…}, "s": {…}, "meta": "…", "zip": "…", "ff": …, "ps": … },
  "isFailure": false, "failureDetails": "…" }
```
- The callback uses `isFailure` / `failureDetails`.
- `/production/status/get` uses `isSuccess` / `errorDetails` / `isFinalStatus`.
- Handle **both** with one function (step 09).

## Saved designs (shop token)

| Endpoint ✱ | Body | Response |
|---|---|---|
| `shop/products/load` | `{shopId, shopUserId}` | `{entries: [{id, displayName, thumbnailUrl, shopUrl}]}`: the products this customer has saved designs for. |
| `shop/data/load` | `{shopId, shopUserId, productId}` | `{entries: [{shopData: IShopData, displayName, saveToken, sortKey, thumbnailUrl, savedOn, expiresOn}]}` |
| `shop/data/delete` | `{sortKey}` | Success = HTTP status < 300 |
| `shop/data/rename` | `{sortKey, displayName}` | Success = HTTP status < 300 |

- `sortKey` identifies the saved entry; `saveToken` identifies the design content.
- **`delete` and `rename` carry no customer scope.** Always check ownership first by loading `shop/data/load` for the current customer and confirming the `sortKey` is in it (step 13).
- There is **no endpoint to create or overwrite** a saved design. Creating happens in the browser via the editor's own Save dialog or `api.saveTemplateToShop(...)`.

## Catalog: form fields (worth using, easy to miss)

| Endpoint | Body | Response / notes | Step |
|---|---|---|---|
| `/template/formFields/list` | `{templateName, usePublishedVersion: true}` | `{colorScheme, formFields: [FormFieldDto], documentFormFields: [{documentId, documentName, formFields}]}`. `FormFieldDto` is `{name, display, groupName, value, info, visibility, isPriceRelevant, dataType, userInterface, isMandatory, maximumCharacters, entries: [{key, label, description}]}`, where `entries[].key` is a settable value. Also powers the step 04 template check and option sync: `name`/`display` and `entries[].key`/`label` for matching, `isPriceRelevant` for whether the editor reports changes, `userInterface` for whether the field is a list (`select-list*`, `tab-list`, `image-list*`, `color-list`, `color`). A `dataType: color` field returns **no entries** although it is a list (P58). Reads **one** template: for a design template it returns neither its base template's fields nor any sign that there is a base template, so pair it with `/template/details` (P71). | 04, 06, 08 |

| `/template/details` | `{templateName}` | `{images, documentInfo, documentPriceInfos, id, userId, template: TemplateDto}`. `template.baseTemplate` is the **base template** this template is built on, `null` when there is none, and `template.tt` is the template type (`design`, `base`). Needed before any form field comparison: a design template's own fields are only half of what the shopper's template has (P71). | 04 |

This turns three back-office screens from free-text boxes into real pickers, and the reference
integration does not use it: **preselected form fields** (field name, and for list fields its allowed
values), **price rules** (offer only fields with `isPriceRelevant: true`) and **merge templates**
(`documentName` from `documentFormFields[]`). A merchant typing a form field name by hand has no way
to know they have mistyped it until the storefront quietly ignores the value.

## Other endpoints in the spec (not used, may be useful)
- `/shop/template/info`: could be used to verify price-relevant values server-side (step 08 Hardening), and to check whether a save token is still valid.
- `/order/retry` `{orderId, origin, reloadPaymentData, clearDropshipData}`.
- `/production/savetoken/create`, `/template/from/saveToken`, `/saveToken/delete`.
- `/saas/mockup/url/create` (shop token), `/saas/mockup/url/generate` (service token): mockup images.
