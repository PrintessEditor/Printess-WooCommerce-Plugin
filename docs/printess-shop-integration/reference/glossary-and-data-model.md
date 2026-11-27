# Glossary and data model

These terms are used in every step. The names in `code` are the exact names the Printess editor, SlimUi and backend API use. Keep them as they are.

For names that belong to your own shop (line-item fields, settings), this document gives a **recommended** name. You can store the data however your shop system prefers: line-item meta, attributes, extension data, a side table. Keep the *meaning* and the *types* exactly as described.

## Printess concepts

| Term | Meaning |
|---|---|
| **Template** | A design built in the Printess designer. Identified by its unique **template name** within a Printess account. It has a *draft* and a *published* version; shops always load the **published** one. |
| **Save token** | A string of about 70 characters that identifies one personalized design. The editor returns it when the shopper adds to cart; SlimUi returns it from `createSaveToken()`. **It starts with `st:`**. A save token can be used anywhere a template name is accepted, so you can load it back into the editor or produce it. Default lifetime is **30 days**; it can be extended with `/savetoken/lifetime/extend`. |
| **Thumbnail URL** | A rendered preview image of a design, returned together with the save token. It is shown in the cart, orders and emails instead of the product photo. |
| **Form field** | A named value inside a template: text, list selection, number, table and so on. The shop can **preselect** form field values when loading (`formFields: [{name, value}]`). The editor reports changes via `formFieldChangedCallback` — **only for fields marked Price Relevant** in the template. Form fields marked *price relevant* in the template are also reported via `priceChangeCallback`. |
| **Shop token** | A **public** token for the browser. The full editor, SlimUi and the saved-design `shop/*` endpoints use it. It is fine for it to appear in page HTML. |
| **Service token** | A **secret** token for server-to-server calls: template lists, account settings, production, dropshipping. **It must never reach the browser.** |
| **basketId** | A random id per browser that the editor uses to associate uploads and sessions. It is generated once, kept in `localStorage`, and not tied to the shop cart. |
| **shopUserId** | A stable id per customer account that the editor uses to store **saved designs** for that customer. See step 13. |
| **Merge template** | A second template (or layout snippet) that is merged into the main template when it loads. See step 06. |
| **Layout snippet** | A reusable layout from the Printess account, referenced as `sid~<id>` (shop snippet) or `sid~<id>~gid` (global snippet). |
| **Print setting** | A named output setting in the Printess account (format, resolution and so on). It is sent as `printSettingsTemplate` when producing. |
| **Product definition** | A dropshipper's product in Printess. Its id is sent when producing via dropshipping. See step 10. |
| **Job** | A production run. `/production/produce` returns a `jobId`; the result arrives via callback or `/production/status/get`. |
| **SlimUi** | A lightweight editor embedded directly into the product page instead of the full-screen editor. See step 14. |

## Product configuration

These are the per-product settings the merchant edits in the back office. Full list, shapes and fallback rules are in [configuration.md](configuration.md).

**A product is personalizable if and only if it has a non-empty template name.** Every other Printess product setting is only read when a template name exists.

## Line-item data contract (cart → order)

Every personalized cart line carries the fields below. They must be copied **unchanged** from the cart line to the order line when the order is placed, because production, reorder, emails and the order view all read them from the order line.

| Recommended name | Type | Set when | Meaning |
|---|---|---|---|
| `printessSaveToken` | string | every add, replace or reorder | The design. **Its presence is what makes a line "personalized"**, which means editable, producible, and shown with a thumbnail. |
| `printessThumbnailUrl` | string, optional | every add, replace or reorder (only stored if non-empty) | Preview image of the design. |
| `printessPageCount` | int | every add, replace or reorder | Page count reported by the editor (`priceInfo.pageCount`). Used for page-based pricing. It is `0` for SlimUi and for non-book templates. |
| `printessPriceRelevantFormFields` | object `{name: value}` | every add, replace or reorder | Flat map of the price-relevant form field values at add-to-cart time. Used by custom pricing. **Accept both a JSON string and an object when reading** (see pitfalls). |
| `printessSlimUiItem` | bool | when added from a SlimUi product | Makes the edit and reorder pages open SlimUi instead of the full editor. |
| `printessPriceBreakdown` | object, output only | written by the server-side price calculation | `{billablePageCount, pageSurcharge, ruleSurcharges: [{label, price}], total}`. Used for display in the cart and order. |

Rules:
- **Never stack two personalized lines.** Give every personalized add its own line id or unique key, even for the same product and variant. If a shop merges two lines, one save token is silently lost. The quantity of a single line stays editable.
- **Never post the price from the browser.** The server recomputes it from the product and variant, `printessPageCount` and `printessPriceRelevantFormFields` (step 08).

## Order line production fields

These are written by the production step (step 09) onto each personalized order line; the last one by a merchant edit (step 12).

| Recommended name | Type | Values |
|---|---|---|
| `printessProductionStatus` | string or null | `null` = not handled yet (**this is the idempotency guard**), `awaiting_approval`, `in_production`, `completed`, `error` |
| `printessProductionJobId` | string | `jobId` returned by the produce call |
| `printessProductionResult` | JSON | `{"documents": result.r, "pages": result.p}`. `r` maps document name → PDF URL; `p` is a list of `{d: name, u: url, i}` for image outputs |
| `printessProductionError` | string | Last error text |
| `printessOriginalSaveToken` | string | The customer's own save token, kept when a merchant replaces the line's design (step 12). Written by the first edit only. |

On a **copied order** made to produce lines again (step 10): `printessReproductionOf`, the id of the order it copies. It is also what switches the order emails off for it.

On the **order** (not the line): `printessDropshipAddressIds` is a map from shop address id to Printess `dropshipDataId`, so that each order creates one dropship address record per distinct address (step 10).

## Customer field

| Recommended name | Type | Meaning |
|---|---|---|
| `printessShopUserId` | string (64 hex chars) | Random value (`32` random bytes as hex), created lazily the first time it is needed and then **stored**, never derived. Guests and anonymous visitors have none. Clearing or changing it detaches the customer from all their saved designs. |

## Data flow overview

```
 back office                storefront                         Printess
 ───────────                ──────────                         ────────
 product: templateName ──►  product page ── load(templateName) ──► editor / SlimUi
          formFields,       "Design now"  ◄── addToBasketCallback(saveToken, thumbnailUrl)
          priceConfig …          │           priceChangeCallback(pageCount, priceRelevantFormFields)
                                 ▼
                           cart line {saveToken, thumbnailUrl, pageCount, priceRelevantFormFields}
                                 │   server recomputes price (step 08)
                                 ▼
                           order line (same fields)
                                 │   payment captured (step 09)
                                 ▼
 order view  ◄──────────── server ── POST /production/produce (service token) ──► job
 status/results ◄────────── callbackUrl  ◄───────────────────────────────── result (PDF URLs)
```
