# Full editor (Panel UI): what the integration uses

This is a condensed reference for the parts of the Printess editor API that a shop integration needs. The **complete typings are `printess-editor.d.ts` in the upstream repository**: fetch it as described in [upstream-skills.md](upstream-skills.md). `attach-params.md`, `use-cases.md` and `price-display.md` there go deeper on load parameters, API recipes and the price display.

> **Don't trust the typings alone.** `shopLoginCallback` is declared only under the name `getShopLoginCallback`, and `getShopSavedDataCallback` fires on **save**, not on load. The names below are the ones confirmed working in a production integration. When wiring any callback that is not listed here, check how it behaves at runtime (turn on debug logging and click through).

## Loading

```js
const printessLoader = await import(loaderUrl); // {editorDomain}{versionPath}/printess-editor/loader.js
const printess = await printessLoader.load(loadParams);
// printess.api.* : editor API    printess.ui.* : show/hide/price display
```

Load the editor **lazily**, on the first "Design now" click, not on page load. If an earlier editor instance's DOM nodes are still present, remove them first (`.printess-loader-container, printess-component`). Never run two editor loaders on the same page.

## Load parameters

| Param | Value | Notes |
|---|---|---|
| `token` | shop token | |
| `templateName` | template name **or save token** | Pass a save token to reopen an existing design. |
| `templateVersion` | `'published'` | Always. |
| `usePublishedVersion` | `true` | Always. |
| `basketId` | random UUID kept in `localStorage` (key e.g. `printess-basket-id`) | Created once per browser and never changed. |
| `theme` | default theme | Only if set. |
| `translationKey` | 2-letter language | **Only if the language setting is not `auto`.** |
| `basketThumbnailMaxWidth` / `basketThumbnailMaxHeight` | `"800px"` | Only if > 0; capped at 1000. |
| `formFields` | `[{name, value}]` | Only if non-empty (step 04). |
| `mergeTemplates` | `iMergeTemplate[]` | Only if non-empty, and **never when `templateName` is a save token** (step 06). |
| `addToBasketCallback` | `(saveToken, thumbnailUrl) => void` | Step 03. |
| `backButtonCallback` | `() => void` | Step 03. |
| `formFieldChangedCallback` | `(name, value, tag, label, ffLabel) => void` | Step 04. `label` is the display label of the selected list entry; `ffLabel` is the form field's own label. **Fires only for form fields marked Price Relevant** in the template (P54). |
| `priceChangeCallback` | `(priceInfo) => void` | Steps 04, 05, 08. Fires after the initial load, after every price-relevant change (most of a second after `formFieldChangedCallback`) and after a reuse via `loadTemplateAndFormFields`. The editor then shows its price as updating **until `refreshPriceDisplay` is called** — answer every call, on the next task (`setTimeout(…, 0)`), and never refresh the display at any other time (P60). Carries the full state of every price-relevant field, so it also drives the variant switch. |
| `shopUserId` | customer's `printessShopUserId` | Step 13, only when design saving is on and a customer is logged in. |
| `shopUserDisplay` | e.g. `"First Last"` | Step 13. |
| `isShopUserLoggedInCallback` | `async () => boolean` | Step 13. |
| `getShopProjectDisplayNameCallback` | `async () => string` | Step 13. |
| `getShopDataCallback` | `async () => IShopData` | Step 13. |
| `shopLoginCallback` | `(type: 'login'\|'register', saveToken, thumbnailUrl, displayName) => void` | Step 13. The typings name it `getShopLoginCallback`; the working runtime name is `shopLoginCallback`. |
| `getShopSavedDataCallback` | `(shopData) => void` | Step 13. Fires when the shopper clicks **Save**. Log it; don't treat it as "a design was loaded". |
| `shopDataLoadedCallback` | `(savedData: ISavedShopData) => void` | Step 13. Fires when the shopper **loads** a saved design from the editor's own list. Read `savedData.shopData.data`. Older typings don't declare it at all. |

## Callback payloads

**`priceChangeCallback(priceInfo)`**, the relevant fields:
```ts
{
  pageCount: number,                     // inside-page count for books, else document page count
  priceRelevantFormFields: { [name]: { value: string, tag: string } },
  // also present, not used by the reference integration:
  snippetPriceCategories, pricePerLetterFormFields, printedRecordsCount, pureRecordsCount, hasCirculationColumn
}
```
Flatten it to `{name: value}` before storing or sending (`printessPriceRelevantFormFields`).

**At runtime each field carries more than the typings say** (checked 2026-09-28, P2):
```js
DOCUMENT_SIZE: { value: "75x300", tag: "", label: "75cm x 300cm", length: 0, type: "select-list", uiLabel: "Size" },
background:    { value: "Black",  tag: "", label: "",             length: 0, type: "color",       uiLabel: "Color" }
```
The key is the form field's **name**, which need not be the product's option name (`DOCUMENT_SIZE`); `uiLabel` is its label in the editor, like `ffLabel` in `formFieldChangedCallback`; `label` is a list entry's label. Match against the option map with the same rule as `formFieldChangedCallback`: name or `uiLabel`, value or `label`. A colour field has an empty `label` and its colour's name as `value` (P58).

**`IShopData`** is what `getShopDataCallback` returns. The same shape comes back later in saved designs:
```ts
{
  shopId: string,              // your storefront/store id
  shopUserId: string,
  product: { id: string /* parent product id */, displayName?, thumbnailUrl?, shopUrl? },
  data: {                      // free-form; the shop's own recipe to rebuild a cart line later
    parentProductId, variantId, options: { [optionGroupId]: optionId }, pageCount, priceRelevantFormFields: { [name]: value }
  }
}
```

## API calls used

| Call | When |
|---|---|
| `printess.ui.hide()` / `printess.ui.show()` | Hide in `addToBasketCallback` and `backButtonCallback`, and **before showing any shop dialog on top**. Show when reopening. |
| `printess.ui.refreshPriceDisplay({ price: "<formatted>" })` | **Only in answer to `priceChangeCallback`**, once per call, on the next task (P60). Optional fields: `oldPrice` (crossed out), `legalNotice` (under the price), `productName` (shown instead of the template's title), `infoUrl`, `priceCategoryLabels`. |
| `printess.ui.writeSetting( 'pricing', 'hide' )` | Panel UI: hides the basket panel's price block (price, product name, legal notice). Keep answering the price callback (P91). Values `show` / `hide`, not in the typings. |
| `printess.ui.openGenericDialog({ headline, message, okLabel, callback })` | The editor's own modal, for a message to the shopper while the editor covers the page, such as a save reminder. The Save button's own dialog has no API, so a reminder can only point to it. |
| `printess.api.hasUnsavedChanges()` | Whether leaving now would lose work: gate a `beforeunload` warning on it. |
| `printess.api.uploadImage( file, null, false )` | Uploads a `File` without assigning it; resolves to an image with `name` and `id`. Not in the typings (commented out), present at runtime: feature-detect (P93). |
| `printess.api.importImageFromUrl( url, false )` | Printess's backend fetches the address and adds the image without assigning it. The address must be public; `name` may be empty (P93). |
| `printess.api.loadTemplateAndFormFields(templateName, mergeTemplates\|null, formFields\|null, null, null, true, 'published')` | On the second and later "Design now" clicks: reuse the loaded editor instead of creating a new one. The design starts fresh from the template. `true` clears the exchange caches. **`'published'` is required**: this call defaults to the template's draft (P53). |
| `printess.api.adjustBook(bookSettings)` | Step 07, after load. |
| `printess.api.setBookInsidePages(n)` | Step 07, after `adjustBook`. |
| `printess.api.saveTemplateToShop({ saveToken, displayName, thumbnailUrl, shopData })` | Step 13. Stores a design under the customer (`shopData.shopUserId`). There is **no REST endpoint for creating a saved design**; this is the only way. The entry always lives 30 days: an `expiresOn` passed here is ignored (P88). |

Run the book calls and `saveTemplateToShop` shortly after load, inside `setTimeout(() => …, 0)`, **one after another** (they may depend on each other). This is the pattern Printess recommends for calls made right after load.

## Merge templates (`iMergeTemplate`)

```ts
{ templateName: string,            // template name, or layout snippet id "sid~<id>" / "sid~<id>~gid"
  templateVersion?: "draft"|"published",
  documentName?: string,           // a document of the INCOMING template (the one merged); empty = its primary document (P66)
  spreadIndex?: number,            // where in the TARGET it lands; for a layout snippet 0 or unset is underneath the first spread
  mergeMode?: "merge" | "layout-snippet-no-repeat" | "layout-snippet-repeat-all" | "layout-snippet-repeat-inside"
            | "layout-snippet-no-repeat-persist-stickers" | "layout-snippet-repeat-all-persist-stickers"
            | "layout-snippet-repeat-inside-persist-stickers" }
```

- The typings also have `mergeResources` (which resources to take over, e.g. `"form-fields"`), `useAsTemplateName`, `pos` and `ignoreExchangeIds`. A shop integration rarely needs them; the guide does not configure them.
- `api.getAppliedLayouts()` returns, per document and spread, what was merged into it: `{tn, dn, did, …}` (template name, document name, document id), layout snippets included. It is the way to verify a merge (P66).
- Several entries are merged in order. A spread the target does not have is discarded, not added.


### Record counts in `priceChangeCallback`

For templates with a table form field the price callback also reports `pureRecordsCount` (the table's rows) and `printedRecordsCount` (the records in the output PDF: rows times their "circulation" column when `hasCirculationColumn` is true). A shop that sells "one item per record" uses `pureRecordsCount` as the cart quantity and should multiply the price it shows in the editor by it. One production job already renders every record into the PDF, so sending that quantity as `copies` as well multiplies the output; decide it per shop. The renderer repeats a row only for a column named exactly `circulation`, and prints a row with 0 not at all (the editor's `printedRecordsCount` counts it as 1); to show a price for another column, read the table with `api.getFormFieldValue( name )`, which returns a table's rows as an array (P94).
