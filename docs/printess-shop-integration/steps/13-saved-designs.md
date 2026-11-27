# Step 13 – Customer saving of designs

## Goal
Shoppers can **save** an unfinished design from inside the editor and continue later.
- Logged-in customers save straight to their account.
- Anonymous visitors are asked to log in or register; the design is then saved to their new or existing account.
- A **"My saved designs"** page in the customer account lists all saved designs, with search, rename, delete and "open / continue".
- Continuing a design and adding it to the cart optionally updates the saved design as well.

## Prerequisites
- Step 03. Step 05 is recommended, since the resume page follows the same pattern.

## Settings and data introduced
- Global setting **Allow customers to save designs to their account** (default off). When off, none of this step is active.
- Customer field `printessShopUserId`. See [../reference/glossary-and-data-model.md](../reference/glossary-and-data-model.md).
- Editor params and callbacks: `shopUserId`, `shopUserDisplay`, `isShopUserLoggedInCallback`, `getShopProjectDisplayNameCallback`, `getShopDataCallback`, `shopLoginCallback`, `getShopSavedDataCallback`, `shopDataLoadedCallback`, and `api.saveTemplateToShop`. See [../reference/editor-api.md](../reference/editor-api.md).
- Endpoints: `shop/products/load`, `shop/data/load`, `shop/data/delete`, `shop/data/rename` (shop token). See [../reference/backend-api.md](../reference/backend-api.md).

## Build

### Server: shopUserId
- Get-or-create for a logged-in, **non-guest** customer:
  - if empty, generate 32 random bytes as hex (64 characters) and store it on the customer;
  - return the stored value from then on.
- **Store it, don't derive it** (e.g. not a hash of the id with a secret). Rotating a secret would otherwise orphan every saved design.
- Guests and anonymous visitors get **none**.
- **Never derive it from the shop's customer number** (P76): the shop token is public, and it is enough to list any `shopUserId`'s designs.
- **Don't print it into a cacheable page** (P30). Fetch it from an uncached endpoint before the editor loads; a page cache would otherwise hand one customer's id to the next visitor.
- `shopId` = your storefront or store id; use the same value everywhere.

### Storefront: product page (extends step 03)
When saving is enabled, add to the load params:
- `shopUserId`, `shopUserDisplay` ("First Last"): only when a customer is logged in.
- `isShopUserLoggedInCallback: async () => !!shopUserId`. A guest counts as **not** logged in.
- `getShopProjectDisplayNameCallback: async () => productDisplayName`.
- `getShopDataCallback: async () => ({ shopId, shopUserId, product: {id: parentProductId, displayName, thumbnailUrl, shopUrl /* parent product page */}, data })`.
  - `data = { parentProductId, variantId, options, pageCount, priceRelevantFormFields }` is everything needed to rebuild a cart line later without the product page.
  - `options` = page selection + editor overrides, so a design saved without touching anything still records the current variant.
- `shopLoginCallback(type /* 'login'|'register' */, saveToken, thumbnailUrl, displayName)`: an anonymous visitor clicked Save. The editor has already auto-saved the design and hands over its token. Pass the same function as `getShopLoginCallback` too: that is the typings' name (P2), and the editor's getter returns it under that name.
  1. `POST …/printess/saved-design/pending` with `{...data, saveToken, thumbnailUrl, displayName, type}`.
  2. Navigate to the shop's login or register page, with a redirect back to the **resume page** after success.
- `getShopSavedDataCallback(shopData)`: fires on **Save**. Log only (P1).
- `shopDataLoadedCallback(savedData)`: the shopper loaded one of their saved designs from the editor's own list.
  - Read `savedData.shopData.data`.
  - Set the current variant id from `data.variantId` (authoritative).
  - Switch the storefront variant to `{...pageSelection, ...data.options}` (step 04 switch).
  - Rebuild `lastPriceInfo` from `data.pageCount` and `data.priceRelevantFormFields`, then refresh the price (step 08).

### Server: pending design and resume
- **Pending endpoint:**
  - Public, since the visitor is anonymous.
  - Returns 400 if saving is disabled or if `parentProductId`, `variantId` or `saveToken` is missing.
  - Stores `{parentProductId, variantId, saveToken, thumbnailUrl, displayName, options, pageCount, priceRelevantFormFields, type}` in the **session**.
- **Resume page** (login required):
  - With no pending design, show a flash message ("could not find…") and redirect.
  - Otherwise load the editor with `templateName = pending.saveToken`, with all save callbacks wired:
    - `isShopUserLoggedInCallback` → `true`, so `shopLoginCallback` can't fire.
    - `getShopProjectDisplayNameCallback` → the pending display name, falling back to the product name.
  - Seed `lastPriceInfo` from the pending page count and form fields.
  - **If `type` is `login` or `register`**, right after load (`setTimeout(0)`), and **only once** (P75: mark the pending record as resumed when the page is served, so a reload does not save it again):
    ```js
    api.saveTemplateToShop({ saveToken, displayName, thumbnailUrl,
      shopData: { shopId, shopUserId, product: {…}, data: {parentProductId, variantId, options, pageCount, priceRelevantFormFields} } })
    ```
    The anonymous auto-save had no user; this links the design to the account (P23).
  - `shopDataLoadedCallback` works as on the product page (update the variant, selection and price).
  - `backButtonCallback` → the product page.
  - `addToBasketCallback` → `POST` to the resume route with `{saveToken, thumbnailUrl, options, pageCount, priceRelevantFormFields}`, falling back to the pending values.
    - Server: a new cart line, quantity 1, with the resolved variant and the Printess fields.
    - Clear the pending record, then respond with `{redirectUrl: cart}`.

### Storefront + server: "My saved designs" account page
- A link in the account navigation, shown only when saving is enabled. The page is login required; guests and disabled mode redirect to the account home.
- **List:**
  1. `shop/products/load {shopId, shopUserId}` → products.
  2. For each product, in parallel: `shop/data/load {shopId, shopUserId, productId}` → designs.
  3. One card per product (thumbnail and name linked to `shopUrl`), with a grid of designs below. Each design shows:
     - its thumbnail, falling back to the product thumbnail, and no image if neither exists;
     - its name, falling back to the product name;
     - "Saved on {savedOn}" and "Available until {expiresOn}".
  4. Skip products that have no designs. When nothing is saved, show "You haven't saved any designs yet."
- **Search:** client-side, case-insensitive, over product and design names.
  - If the product name matches, show all its designs; otherwise show only the designs whose own name matches.
  - Hide empty products. When nothing matches, show "No saved designs match your search."
- **Rename:** a dialog with a text input (required, trimmed, max 255). Server: check ownership (below), then `shop/data/rename {sortKey, displayName}`. Show a flash message and return to the list.
- **Delete:** confirm ("cannot be undone"). Server: check ownership, then `shop/data/delete {sortKey}`. Show a flash message.
- **Ownership check (mandatory, P22):** before rename or delete, reload `shop/data/load` for the **current** customer and product, and verify that the `sortKey` is in it. For "open", verify the `saveToken` the same way.
- **Open / continue:** `…/saved-designs/edit?productId=&saveToken=`.
  1. Verify ownership.
  2. Build a pending record from `design.shopData.data` (fall back to `productId` for parent and variant), with `type: 'account'` and the design's `sortKey`.
  3. Render the resume page with `backUrl` = the list and **no** auto-save.
  4. On add-to-basket, when a `sortKey` is present:
     1. Hide the editor.
     2. Ask **"Update your saved design?"**, with the buttons "Yes, update my saved design" and "No, just add to basket". The dialog can't be dismissed (swallow Escape too). Ask before adding, and word it so ("will be added").
     - The question is a page of the shop's own over the hidden editor. A failure of the update afterwards is reported, but the shopper still goes to the cart: the line is already there.
     3. Always add the cart line with the **new** token.
     4. If yes: `saveTemplateToShop` with the new token and the same display name, **then** delete the old `sortKey` (P24).
     5. Go to the cart.

## Acceptance tests
1. Saving disabled: no account link, and the editor shows no save-to-account behaviour.
2. Logged in: design and click Save in the editor. The design appears under "My saved designs" with its thumbnail, name and dates.
3. Anonymous: design, click Save, choose login, and log in. You land on the resume page, and the design is now in "My saved designs". Repeat with register and a new account.
4. On the product page, load a saved design from the editor's own list. The storefront variant and price switch to that design's variant.
5. Search by product name shows all its designs; search by design name shows only the matches.
6. Rename a design: the new name shows. Delete a design: it is gone.
7. Tamper with the rename or delete form to use a `sortKey` from another customer. It is refused.
8. Open a saved design, change it, and add to basket, answering "Yes". The cart has the line; the saved design shows the new version once, not twice; the old one is gone.
9. Same as test 8 answering "No". The cart has the line; the saved design is unchanged.
10. A guest-checkout customer is treated as logged out for saving and can't reach the account page.
11. The `printessShopUserId` stays the same across logins; saved designs stay visible after logging out and in again.
12. Reload the resume page after a login: the design is still saved only once (P75).
13. The product page HTML (as served to anyone) contains no `shopUserId`.

## Pitfalls
- P1, P2: `shopDataLoadedCallback` is the load event (not in the typings); `getShopSavedDataCallback` fires on save; `shopLoginCallback` is the right name.
- P22: rename and delete are unscoped, so always check ownership.
- P23: re-save after login.
- P24: create the new saved design, then delete the old one.
- P75: re-save after login only once.
- P76: a guessable `shopUserId` exposes every customer's designs.
- P4: hide the editor before the "update saved design?" dialog.

## Hardening
- Saved designs expire (`expiresOn`, 30 days by default). Consider extending the save-token lifetime (`/savetoken/lifetime/extend`) when a customer saves, or tell customers the expiry date clearly (the list already shows "available until").

## Done when
- [ ] Saving works for logged-in customers and via login or register for anonymous visitors.
- [ ] Loaded designs re-sync the variant and price.
- [ ] "My saved designs" lists, searches, renames, deletes and opens designs, with ownership checks.
- [ ] Continuing a saved design can update it (create, then delete).
