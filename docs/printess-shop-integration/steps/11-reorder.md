# Step 11 – Reorder

## Goal
In the customer's order history, every personalized line has a **"Reorder"** action. It opens **a copy** of the ordered design in the editor. The shopper can change it or leave it as it is. Adding it creates a **new cart line with a new save token**. The past order is never changed.

## Prerequisites
- Step 05, whose edit page and flow this step reuses.

## Settings and data introduced
- None new.

## Build

### Storefront: order history
- For lines with `printessSaveToken`: a **"Reorder"** action, e.g. `GET …/account/order/printess/edit/{orderId}/{lineId}`. Name it for what the customer wants: "Add to basket" or "Order again" (the WooCommerce plugin uses "Add to basket"), even though it opens the editor first, where the customer can change the design before adding it.
- Allow it for logged-in customers **and guest customers** viewing their own order (if your shop lets guests see their orders).
  - A customer's order: only that customer, logged in.
  - A guest order: the shop's own proof that a guest may see the order, usually the order key in the confirmation address. Carry it in the reorder address and check it again (constant-time) on GET and POST. A CSRF token alone proves nothing for guests: many shops issue the same one to every guest without a session.
- Put the action where every view of the order prints line data (the account order view, the order confirmation page, a block-based confirmation), but **not into emails**, which often print through the same hook. A link that needs a login or an order key does not belong in a mail.
- Offer it only where the design can still be opened: paid orders, a product that is still for sale, and a save token that has not expired. Tokens live 30 days by default (`/savetoken/lifetime/extend` lengthens one; step 09 Hardening). If you do not extend them, hide the action once the order is older than the token lifetime, and have the editor page say "this design may no longer be available" if the load fails anyway.

### Storefront: the shop's own reorder (P70)
- Many shops have a native "order again" that copies an old order into the cart **without** the add-to-cart path, so a design never reaches the line and the customer buys a blank product.
- Hide that button on orders that contain a design, and give the **plain** lines of those orders their own way back into the cart: a per-line action that adds the ordered product, variant and quantity through the normal add-to-cart path (with a CSRF token and the same ownership check). Otherwise hiding the button takes away the only way to reorder them. Show the shop's "added to the cart" message where the customer clicked; some order confirmation pages print no messages. Where it cannot be hidden, keep personalized lines out of it (refuse them in the validation it still runs) and tell the customer once where to reopen them. Plain lines still go through. Check the shop's own summary notice afterwards: it may count the left-out designs as "unavailable".

### Server: GET / POST
- Load the order **filtered by the current customer**. The line must be a product line with a save token.
  - Otherwise redirect to the order list (GET) or return 404 (POST).
- Render the same editor page as step 05, with:
  - `templateName = <ordered save token>`;
  - `backUrl` = the order history;
  - `updateUrl` = the reorder POST route;
  - the current selection taken from the ordered line's variant;
  - the SlimUi variant (step 14) if the ordered line has `printessSlimUiItem`.
- POST (same body as step 05, plus the order, the line and, for a guest, the order key):
  - Check ownership again, as on GET.
  - Refuse a save token equal to the ordered one: the editor always issues a new one.
  - Build a **new** cart line from scratch through the normal add-to-cart path: resolved variant, the ordered quantity (or 1), stackable, removable.
  - Set the Printess fields from the request: the **new** save token, thumbnail, page count and form fields. Also set `printessSlimUiItem` if the ordered line had it.
  - Copy nothing else from the order line.
  - Respond with `{redirectUrl: <cart>}`.
- **Never modify the order or its line.**

## Acceptance tests
1. On a past order, click "Reorder". The editor shows the ordered design.
2. Change the text and add to basket. The cart has a new line with a **different** save token from the order line. The order line's token and status are unchanged.
3. Reorder without changes. It still produces a new cart line with a new token.
4. Reorder a line from another customer's order via the URL. It is refused.
5. As a guest, open your own order and reorder. It works.
6. Back from the editor goes to the order history.
7. Pay the reorder. It is produced as a new job (step 09); the old order's job is untouched.

## Pitfalls
- P3: no merge templates.
- P70: the shop's native reorder copies lines without their design.
- Don't reuse the ordered save token for the new line. The editor's add-to-basket returns a fresh token; always store that one.

## Hardening
- The reference resets the quantity to 1. Consider prefilling the original ordered quantity (the WooCommerce plugin does; a stock refusal then keeps the editor open with the shop's reason, as in step 05).

## Done when
- [ ] "Reorder" exists on personalized order-history lines, including for guests.
- [ ] It opens a copy of the ordered design and creates a new cart line with a new token.
- [ ] The order is never modified.
- [ ] The shop's native reorder cannot put a personalized product into the cart without its design.
