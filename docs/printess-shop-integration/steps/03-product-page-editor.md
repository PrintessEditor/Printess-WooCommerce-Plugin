# Step 03 – Editor on the product page

## Goal
On a personalizable product, the shopper clicks **"Design now"**, personalizes the design in the Printess editor and clicks the editor's add-to-basket button. The product lands in the cart **with its design**:
- The design thumbnail replaces the product image in the cart, checkout, order history and order confirmation email.
- The design (save token) is stored on the order line.

## Prerequisites
- Step 02.

## Settings and data introduced
- The line-item data contract: `printessSaveToken`, `printessThumbnailUrl`, `printessPageCount`, `printessPriceRelevantFormFields`. See [../reference/glossary-and-data-model.md](../reference/glossary-and-data-model.md). In this step only the save token and thumbnail need real values; page count and form fields become relevant in step 08. Wire all four now anyway.
- Global setting "show design thumbnail in order emails" (default **on**).

## Build

### Storefront: product page
- **Button:** when the product is personalizable, render a **"Design now"** button (a normal button, not a submit). The shop's own add-to-cart button **stays in the page but is hidden**, so the shop's own add-to-cart logic, quantity field and other extensions keep working.
- **Hidden fields:** in the add-to-cart form, one each for save token, thumbnail URL, page count and price-relevant form fields. They start empty.
- **On the first click:**
  - Import the loader and call `load(params)`. See [../reference/editor-api.md](../reference/editor-api.md).
  - Params: `token` (shop token), `templateName`, `templateVersion: 'published'`, `usePublishedVersion: true`, `basketId`, and, only if set, `theme`, `translationKey` and the thumbnail sizes.
  - Callbacks: `addToBasketCallback`, `backButtonCallback`, and (for later steps) `formFieldChangedCallback` and `priceChangeCallback`.
  - `basketId`: read `localStorage['printess-basket-id']`, or create a UUID and store it there. Create it once per browser and never change it.
  - Remove leftover editor DOM nodes before loading (`.printess-loader-container, printess-component`).
- **`priceChangeCallback(priceInfo)`:** store it as `lastPriceInfo` immediately. Step 08 adds price display.
- **`addToBasketCallback(saveToken, thumbnailUrl)`:**
  1. Fill the hidden fields:
     - `printessSaveToken = saveToken`
     - `printessThumbnailUrl = thumbnailUrl`
     - `printessPageCount = lastPriceInfo?.pageCount ?? 0`
     - `printessPriceRelevantFormFields = JSON.stringify({name: value})`, flattened from `lastPriceInfo.priceRelevantFormFields`
  2. Call `ui.hide()`.
  3. Trigger the shop's real add-to-cart (e.g. click the hidden button, or call the shop's add-to-cart API with the same form data). The quantity comes from the shop's own quantity field. If you submit the form from script, pass the shop's button as the submitter (`form.requestSubmit( button )`): on many shops that button is what names the product, and a submit without it adds nothing (P65).
  4. **Do not post a price.**
- **`backButtonCallback()`:** clear the four hidden fields, then call `ui.hide()`. Don't destroy the editor.
- **Second and later clicks:** reuse the instance.
  - Call `api.loadTemplateAndFormFields(templateName, mergeTemplates|null, formFields|null, null, null, true, 'published')`, then `ui.show()`. The last argument is not optional in a shop: it defaults to the draft (P53).
  - The callbacks passed to `load()` outlive the click that created them. Have them read the product that is open *now*, not the one from the first load (P55).
  - The design starts fresh from the template.
  - Never create a second loader.

### Server: add to cart
- Read the four fields from the add-to-cart request and store them on the cart line (see P7).
- If the save token is empty, treat it as a normal add-to-cart.
- **Every personalized add gets its own cart line** (unique line id or key), even for the same product and variant (P6). The line's quantity stays editable.
- Copy all Printess line fields to the order line when the order is placed.

### Storefront: cart, checkout, order history
- Wherever a line item image is shown and the line has `printessThumbnailUrl`, show the **design thumbnail** instead of the product image. Keep the shop's own link and quick-view behaviour. Fall back to the product image when the thumbnail is empty.

### Server: order emails
- When rendering an order email (confirmation and others) and the setting is on, swap the line's image for `printessThumbnailUrl`, **in memory, at render time**. Don't patch the email template texts; that breaks with translations and customized templates.
- Tell merchants who customize email templates: if they reference the thumbnail directly, use a fallback to the product image, because non-personalized items have none.

### Back office: order view
- Show the thumbnail and save token on personalized order lines. Step 09 extends this.

## Acceptance tests
1. On a personalizable product, "Design now" is shown and the normal add-to-cart button is not. On a non-personalizable product, nothing changes.
2. Click "Design now". The editor opens with the template. On a second visit in the same browser, `localStorage['printess-basket-id']` is unchanged.
3. Personalize the design, set quantity 2 on the product page, then click add-to-basket in the editor.
   - The editor closes.
   - The cart has one line, quantity 2, showing the **design thumbnail**.
4. Design the same product again with different text and add it. The cart now has **two separate lines**.
5. Open the editor, click the editor's back button. The editor closes, nothing is added, and the hidden fields are empty. Click "Design now" again. The editor reopens immediately from the template, with no second loader in the DOM.
6. Place the order.
   - The order line holds the save token (starting with `st:`) and the thumbnail URL.
   - Order history and the confirmation email show the design thumbnail.
   - With the email setting off, the email shows the product image.
7. Add a non-personalized product to the same order. It shows its normal image everywhere; there are no broken images.
8. With a theme and language configured, the editor uses them. With the language set to `auto`, no `translationKey` is sent (check with debug logging).

## Pitfalls
- P4: hide the editor before anything is shown on top of it.
- P5: one loader only; reuse it.
- P6, P7: separate lines per design; explicitly persist the fields cart → order.
- P65: a form submitted from script without its submit button may name no product at all. Test a simple product as well as one with variants.
- P30: if "Design now" does not appear after configuring a product, check the page cache.
- P41: if the button appears but does nothing, check that the configuration attached to your
  script actually reached the page — not just that the script file did.
- P42: the button replaces add to cart rather than joining it, in CSS rather than script, and
  only when the current product or variant can actually be bought.
- P44: the endpoint that receives the design must establish the shopper session and cart itself;
  API requests usually have neither, and storing session data does not by itself set a cookie.

## Hardening
- Validate server-side that the submitted save token looks like a save token (starts with `st:`, sensible length) before storing it.

## Done when
- [ ] "Design now" opens the editor lazily and reuses it on later clicks.
- [ ] Add-to-basket creates a separate cart line carrying the data contract, with the shop's quantity.
- [ ] The design thumbnail replaces the product image in the cart, checkout, order history and order email, with fallbacks.
- [ ] The save token is on the order line.
