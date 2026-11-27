# Step 05 – Make basket items editable

## Goal
Every personalized cart line has an **"Edit design"** action. It opens the design in the editor. When the shopper saves ("add to basket" in the editor), **the cart line is replaced by the edited design**. The quantity and everything else about the line are kept, and the variant follows any option change made in the editor.

## Why this step comes here
It is the next thing a shopper expects once a design reaches the cart with the right variant and price (steps 03 and 04), and it reuses all of it: the loader, the option map, the price callback contract (P60). Reorder (11), saved designs (13) and SlimUi (14) all build on its edit page.

## Prerequisites
- Step 03. Step 04 if variants are used; step 08 later adds real pricing.

## Settings and data introduced
- None new. It uses the line-item data contract.

## Build

### Storefront: cart
- For lines with `printessSaveToken`: an **"Edit design"** link in the cart page, the mini or off-canvas cart and (optionally) the checkout summary. It leads to the edit page for that line, e.g. `GET …/cart?printess-edit-design={lineId}`.
- **Put the link where every cart rendering already prints line data, not into a template** (P63). Most shop systems have one line-metadata mechanism that the classic cart, the mini cart, the checkout summary, the block or headless cart and third-party themes all print. A link placed there works across themes; a link injected into one theme's markup works in that theme. Offer a filter to hide it and a way for a custom cart to ask for the URL.
- **Make it prominent with CSS, not by moving it.** Shoppers look for it; a small "Design: Edit design" text row is easy to miss. Style that same row as a compact button in the theme's button style, hide its label, and put it at the foot of the line's details. Some carts print plugin rows *above* the variant attributes (WooCommerce's block carts do), so the ordering is part of the styling. Load the stylesheet wherever a cart can appear, mini cart included.

### Server: edit page (GET)
- Find the line in the **current** cart. It must be a product line with a non-empty save token; otherwise redirect to the cart. That lookup **is** the ownership check: a line key only names a line in the caller's own cart.
- Render a **standalone** document rather than a page inside the theme: the editor covers the whole screen, and rendering outside the theme's templates means no theme, page builder or theme script can interfere. Allow a shop to opt in to the theme's head and footer (a consent tool, analytics).
- Send it uncacheable (it carries the shopper's own save token) and `noindex`. A plain query argument on the cart URL survives any permalink setup, and page caches exclude the cart already.
- The page carries:
  - the save token;
  - the thumbnail;
  - the parent product id;
  - the parent product's full option map (step 04);
  - the line's **current** variant selection `{groupId: optionId}`;
  - the photobook theme (step 07);
  - the `printessSlimUiItem` flag (step 14);
  - the product's variant data (id, options, display price, regular price, purchasable, in stock), since there is no product form to read it from;
  - the line's own display price and the shop's price formatting (P59);
  - a nonce bound to this line and this shopper's session (the page is uncached, so a nonce is fresh here, unlike on a cacheable product page);
  - `updateUrl` and `backUrl` (the page the shopper came from if it is this shop's — checkout leads back to checkout — else the cart).

### Storefront: edit page
- Load the editor **immediately**, not on a click:
  - `templateName: <save token>`, shop token, `templateVersion: 'published'`, `usePublishedVersion: true`, and theme, language and thumbnail sizes if set.
  - `formFields` contains **only** `PHOTOBOOK_THEME`, if set.
  - **No** merge templates (P3), no `basketId`, no saved-design callbacks. Saving to the account is not offered here.
- Put the line's **current options** and the product's variant data (and the option map) into the page: there is no product form here to read them from.
- `formFieldChangedCallback`: update the JS-side selection using the step 04 match rule. There is no page to re-render here.
- `priceChangeCallback`: the same contract as on the product page (P60). Store `lastPriceInfo` immediately; on the next task, lay the callback's price-relevant fields over the line's current options (step 04 match rule, name or `uiLabel`, value or `label`), record the result in the selection, resolve the variant from the variant data, and answer **every** call with that variant's price through `refreshPriceDisplay` (step 08, or its interim). The resolved selection is what `options` below carries, so the line is replaced by the variant the editor ended on — the editor may change size or colour here just as on the product page.
- `backButtonCallback`: navigate to `backUrl`.
- `addToBasketCallback(saveToken, thumbnailUrl)`: `POST updateUrl` with
  ```json
  {"saveToken": "…", "thumbnailUrl": "…", "options": {"groupId": "optionId"}, "pageCount": 0, "priceRelevantFormFields": {"name": "value"}}
  ```
  - `pageCount` and the form fields come from `lastPriceInfo`.
  - Then go to `backUrl`.
  - **On a refusal, show the reason and keep the editor open.** The usual refusal is a variant that has sold out; leaving would throw the shopper's changes away when they could choose another option, or leave with the back button themselves. Guard against a second click while the request is on its way.

### Server: replace the line (POST)
0. **Load the cart from the session before reading it** (P61). On an API request the shop may create the cart after it would normally have loaded it, and read it lazily; a line lookup then finds nothing, and an add writes a cart that holds only the new line.
1. Verify the nonce, and again that the line belongs to the current cart.
2. Resolve the variant from the parent id and `options`. If the options are empty or don't match, keep the original product.
3. **Clone** the original line: quantity, flags and **all** its data, including other extensions' data (P9). Give the clone a new id and point it at the resolved variant. Clear any cached product data, so the shop re-reads the label, price and image for the new variant.
4. Update the Printess fields:
   - `printessSaveToken` = the **new** token;
   - `printessThumbnailUrl` = the new URL, **only if one was given** (otherwise keep the old one);
   - overwrite `printessPageCount` and `printessPriceRelevantFormFields`;
   - `printessSlimUiItem` is preserved by the clone.
   - Validate the new design exactly as a new add is validated (save token shape, bounds, personalizable product).
5. **Take the original out, add the clone, and put the original back if the add is refused** (P62). Adding first makes the shop count the original against the stock and refuse the last units the shopper already holds; removing first without a way back loses the line on any refusal. Take it out without the shop's "removed — undo" behaviour, and put the clone **at the original's position**. If the clone's identity comes out equal to the original's (nothing changed), change nothing. Prices are recalculated (step 08).
6. Respond with the new line id, or with the shop's own refusal reason and a conflict status.

(Replacing is used because most shops can't change the product or variant of an existing line in place.)

## Acceptance tests
1. A personalized line with quantity 3: click "Edit design". The editor opens with the exact design from the cart.
2. Change the text and add to basket. You are back in the cart:
   - there is **one** line, quantity **3**, with the new thumbnail;
   - the old design is gone;
   - the line's save token is new.
3. In the editor, change an option that matches a variant (e.g. Size). The editor shows the new variant's price in answer to its price callback, with no progress indicator left behind (P60), and the replaced line is the new variant, with the new price.
4. Open "Edit design" and click back. You are in the cart with nothing changed.
4a. The link appears in the classic cart, the mini cart, the checkout summary and the block (or headless) cart, and on a second theme.
4b. With managed stock equal to the line's quantity, editing the design without changing the variant succeeds and keeps the quantity. Switching to a variant with less stock than the quantity is refused with the shop's reason, the editor stays open, and the original line is unchanged and in place.
4c. Over a real HTTP session (not an in-process test): a cart with another line keeps it through the replace.
5. Open the edit URL of a line from a different session or cart. You are redirected to the cart and nothing is shown.
6. Edit a design that had merge templates on the product page. Nothing is merged again (P3).
7. With pricing configured, add pages while editing. The new line price includes them.
8. Data another extension had put on the line is still present after the edit.

## Pitfalls
- P3: no merge templates on this page.
- P9: clone, don't rebuild; keep the quantity.
- P8: `priceRelevantFormFields` is an object here and a string on normal add-to-cart. Normalize or accept both.
- P60: answer every price callback, resolving the variant from the line's options plus the editor's; no product form to lean on.
- P61: load the cart from the session in API requests before reading or adding.
- P62: out, add, back on refusal; keep the position.
- P63: the link goes where every cart already prints line data.

## Done when
- [ ] "Edit design" appears on personalized lines only.
- [ ] The edit page opens the save token and supports variant and price updates.
- [ ] Updating replaces the line (new token, same quantity, other data kept).
- [ ] Ownership is checked, and the change request carries a nonce bound to the line.
- [ ] The link and the edit page work on block and classic carts, independent of the theme.
