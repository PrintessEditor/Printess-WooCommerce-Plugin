# Step 08 – Custom pricing

## Goal
The price of a personalized product can depend on the design:
- **extra pages** beyond an included page count;
- **form field values**, e.g. "Material = Premium" costs +5, or a text longer than 10 characters costs +2.

The editor shows the live price while the shopper designs. The cart charges exactly that price, **computed on the server**, and lists the surcharges.

## Prerequisites
- Step 03.
- Step 04 is recommended, so the variant price is right.

## Settings and data introduced
- Product setting **price config**:
  ```jsonc
  {
    "includedPageCount": 20,        // pages included in the base price
    "pricePerPage": 0.5,            // per billable page
    "formFieldPrices": [
      {
        "formFields": { "name": "Material", "value": "Premium" },          // one condition, or a list = AND
        "label": "Premium material" | { "<languageId>": "…" },              // optional; per-language allowed
        "price": 5,                                                         // flat surcharge
        "pricePerPage": 0.1                                                 // extra per billable page
      }
    ],
    "pricePerUnit": [                                                       // optional: a number field counts items
      { "name": "Stickers", "label": "Sticker" | { "<languageId>": "…" }, "price": 0.5 }
    ]
  }
  // condition = { name, value, compareBy?: "value" | "length" (default value),
  //               operator?: "equals" (default) | "notEquals" | "greaterThan" | "greaterThanOrEqual" | "lessThan" | "lessThanOrEqual" }
  ```
- Line field (output): `printessPriceBreakdown` `{billablePageCount, pageSurcharge, ruleSurcharges: [{label, price}], total}`.
- Uses `printessPageCount` and `printessPriceRelevantFormFields` from step 03.

## Build

### Back office
- A pricing editor for the product:
  - included page count and price per page;
  - a list of rules, each with its conditions (field name, compare by value or length, operator, value), price, price per page, and an optional label per language;
  - optionally, prices per item: a form field whose value is a number of items (stickers, extra photos), its price per item, and an optional label.
- Hide the page-related fields for SlimUi products (page count is always 0 there).
- Remind the merchant that a form field must be marked **price relevant in the Printess template** to be reported.

### Server: one calculator
`calculate(priceConfig, pageCount, priceRelevantFormFields, language) → breakdown`:
- `billablePages = pageCount <= 0 ? 0 : max(0, pageCount - includedPageCount)`
- `pageSurcharge = billablePages * pricePerPage`
- For **every** rule whose conditions **all** match: `rulePrice = price + billablePages * rule.pricePerPage`. Add it to the total. Rules stack.
  - Add it to `ruleSurcharges` only if non-zero.
  - Label: the current language, then the default language, then the first non-empty value. If none, generate one from the conditions, e.g. `Material: Premium`, `Notes length > 10`, `X ≠ Y`.
- Condition matching:
  - The field must be present in `priceRelevantFormFields`, otherwise the condition fails — also for `notEquals`.
  - A list field's value is its entry **key**, as `priceChangeCallback` reports it, not its label (P67).
  - `compareBy: value`: exact string comparison; only `equals` and `notEquals` are meaningful, and any other operator counts as equals.
  - `compareBy: length`: character count (multibyte-safe) compared numerically with any operator.
- For every price per item: `count` = the field's **leading whole number** (`"3 pieces"` → 3, `"2.9"` → 2, `"1e3"` → 1, as JavaScript's `parseInt` reads it; a language's own integer cast may read `"1e3"` as 1000). Only a count above 0 adds `count × price`; list it as "Label × count", the field name when there is no label.
- Numbers must be real numbers; treat numeric strings or other types as `0`.
- `total = pageSurcharge + Σ rulePrice + Σ count × price`. This is a **per-unit** surcharge on top of the variant's own price.

### Server: preview endpoint
`GET …/printess/product/{productId}/price?options=<json {groupId: optionId}>&pageCount=<int>&formFieldValues=<json {name: value}>`
- Resolve the variant from the parent product and the options. If none matches, use the base product. Where the page already resolves the variant itself (step 04), it can send the variant id instead; the server then only checks that the variant belongs to the product.
- Read the form fields with exactly the same bounding and flattening the add-to-cart uses, so a rule that matches in the preview matches in the cart.
- Only call it for products that have a price configuration; for the others the variant's own price (the interim below) needs no request.
- Take the shop's own price for the current customer, currency and tax display, then add the calculator's surcharge.
- Response: `{price, basePrice, surcharge, currencyIsoCode, productId /* resolved variant */}`.

### Server: cart price (enforcement)
- On every cart price calculation, for lines with `printessPageCount > 0` or non-empty `printessPriceRelevantFormFields`, run the **same calculator**:
  - Store `printessPriceBreakdown` on the line.
  - Add `total × quantity` to the line price.
- Treat `"0"` and `"{}"` as nothing to price.
- Apply the surcharge **after** the base product price and **before** discounts and promotions, so percentage discounts include it.
- Totals are calculated several times per request: never add the surcharge to a price that already holds it, and never restore a stale base over another extension's price (P68).
- Show surcharges in the shop's **display** prices (with or without tax, as the shop shows prices), and store those display amounts in the breakdown, so the order shows what the shopper saw.
- Tax follows the line's own tax rules, and rounding follows the shop's rounding. Don't round by hand.

### Storefront: live price in the editor
- `refreshPriceDisplay` is called **only in answer to `priceChangeCallback`**, once per call. The editor shows its price as updating from the callback until it is answered, so an unanswered call, or a refresh sent at another moment, leaves the progress display up (P60).
- `priceChangeCallback(priceInfo)`:
  1. Store `lastPriceInfo = priceInfo` **immediately** (step 03 uses it at add-to-cart).
  2. Handle the rest on the next task (`setTimeout(…, 0)`) at the earliest; debouncing by up to 300 ms is fine as long as the **last** call is always answered.
- Refresh:
  1. Selection = page selection + JS-side record (step 04). Overlay any price-relevant field whose name **and** value exactly match an option.
  2. Build a cache key from `{selection, pageCount, formFieldValues}`. If it is unchanged, reuse the last price.
  3. Otherwise increment `priceRequestId`, call the preview endpoint, and drop stale responses.
  4. Format with the **shop's own** price formatting (symbol, position, separators, decimals), sent to the page as configuration. Use `Intl.NumberFormat(pageLanguage, {style: 'currency', currency: currencyIsoCode})` only where the shop exposes none (P59).
  5. Call `ui.refreshPriceDisplay({ price: formatted })`, adding `oldPrice` when the variant is on sale. If nothing changed, answer with the last price anyway.
- The "selection" in step 1 is the form's current options with the callback's own price-relevant fields laid over them; the same callback also switches the product page's variant (step 04).

### Before this step: the variant's own price
If step 08 comes later, a cheap interim is worth having once step 04 switches variants from the editor: without it, changing size inside the editor changes the price with no visible sign. Answer each `priceChangeCallback` with the shop's price for the variant it stands for — resolved locally from the shop's own client-side variant data (the form's options with the editor's laid over them), formatted by the shop's rules (P59), display only and never posted (P60). Step 08 later replaces only the source of the number.

### Storefront: cart and order
- Under each personalized line, list the breakdown: "+N additional pages: X" and one line per rule `label: price`.
- The page count itself ("Pages: 24") only where the product asks for it (configuration #15). Keep that choice on the order line at checkout.

## Acceptance tests
1. Config `includedPageCount: 20, pricePerPage: 0.5`, book at 24 pages. The editor shows base + 2.00, the cart charges the same, and the breakdown shows "4 additional pages".
2. Rule `Material = Premium, price 5`. Choosing Premium in the editor updates the price within about 300 ms. Other values add nothing.
3. Rule `Notes length > 10, price 2`. A text of 11 characters adds 2; 10 characters doesn't.
4. Two matching rules stack.
5. Quantity 3: the line total includes the surcharge × 3.
6. A 10 % cart discount also discounts the surcharge.
7. Tamper with the add-to-cart request by changing the price or the total. There is no effect, because the price is recomputed from the rules. (Page count and form fields are still client-supplied; see Hardening.)
8. Changes made quickly show the latest price, never an older one.
9. Price per item `Stickers, 0.5`: the value "4" adds 2.00 and is listed as "Stickers × 4"; "0", "", "none" and "-2" add nothing.
10. Show the cart in another language. Rule labels use that language's text, with a fallback.

## Pitfalls
- P14: one calculator for preview and cart; never trust a posted price.
- P15: `lastPriceInfo` immediately, display debounced, stale responses dropped.
- P8: `priceRelevantFormFields` may arrive as a string or an object.
- P59: format with the shop's rules, not `Intl`.
- P60: answer every price callback on the next task, and never refresh the display at another time.

## Hardening
- `pageCount` and the form field values come from the browser and are not verified. For stronger integrity, verify them on the server against the save token at add-to-cart or before production. Use `/template/formFields/list` or `/shop/template/info` (see backend-api.md), and replace the client values with the verified ones.

## Done when
- [ ] The price config can be edited per product.
- [ ] One server-side calculator drives both the preview endpoint and the cart price, with a breakdown.
- [ ] The editor shows the live price; the cart charges the same.
