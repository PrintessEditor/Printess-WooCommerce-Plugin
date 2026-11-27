# Step 12 – Merchant edits an ordered design

## Goal
From the order view in the back office, the merchant opens a personalized line's design in the editor. For example, to fix a typo the customer reported. Saving replaces the line's design, and the merchant decides whether to start production immediately.

## Prerequisites
- Step 09 (order view, statuses, approve).

## Settings and data introduced
- None new.

## Build

### Back office
- In the order view, the save token shown by step 09 becomes an **"Edit design"** link. It opens a **dedicated full-page editor view** for that order line: `…/order/{orderId}/printess/line/{lineId}`.
  - It must be a real page navigation, not an in-app overlay. Two editor loaders on the same page conflict (P5), and admin single-page apps keep things loaded.
  - The reference requires only permission to view orders. Consider requiring order-edit permission for saving.
- An admin endpoint returns the editor config for the line's product: loader URL, **shop** token, theme, language, thumbnail sizes, photobook theme.
- Load the editor with `templateName = <current save token>`.
  - `formFields` is only `PHOTOBOOK_THEME`, if set.
  - No merge templates (P3).
- `priceChangeCallback`: answer **every** call (P60) with the price the line was ordered at, for example with a note "As ordered, quantity N". Leaving it out of the parameters is not an option either way: an editor that is never told a price shows it as updating.
- `addToBasketCallback(saveToken, thumbnailUrl)`:
  1. Write the new save token and thumbnail to the order line. Use a write that your shop accepts for order lines, and keep the product reference intact. With no thumbnail, remove the old one rather than keep a picture of the old design.
  2. **Keep the customer's own save token** in a field of its own (`originalSaveToken`), written by the first edit only. Support needs to see what was actually ordered, and a second edit must not overwrite it with the first edit's token.
  3. Drop anything that belonged to the old token, such as a stored extension date: the new token was never extended, and a date that outlives it would offer the customer a reorder (step 11) that cannot open.
  4. Reset production: status `awaiting_approval`, and clear the job id, result and error. Do this **regardless of the approval setting**, because a merchant-edited design always needs a conscious start. Clearing the job id is also what makes a late callback of the old job harmless (P73).
     - Exception: a line of an order that is **not paid yet** and was never handled keeps its empty status, so the payment produces the edited design like any other line. Don't ask about starting production there.
  5. Ask: **"Start production now?"** Yes → the step 09 approve action. For a dropship line that has reached the dropshipper before, ask step 10's "producing again" question instead (which lines, same order number or a copy). If starting fails, say so and still return: the design is saved, and the order view offers "Approve" again.
  6. Return to the order.
  7. Write an order note (internal, not for the customer) naming the previous and the new save token.
- `backButtonCallback`: return to the order without changes.
- Price, quantity and variant are **not** recalculated after a merchant edit, even if the merchant changes a price-relevant field.
- The editor's own button still says "Add to basket" (or the theme's equivalent); there is no load parameter to relabel it. Say on the page, or in the price note, what saving does.
- Offering "Edit design" on a line that is **in production**: allowed, but ask first. Resetting does not stop the job at Printess, so whatever it produces or ships still happens; only its result is no longer recorded.
- Show the customer's original save token next to the current one once they differ.

### Optional: re-point a customer's saved design
(Only if step 13 is built and your shop lets a merchant log in as, or impersonate, a customer.) On the customer's "My saved designs" page, while impersonating, show an **"Edit save token"** tool. It points a saved design at a different save token and thumbnail:
1. Load the original design in a hidden editor.
2. Call `api.saveTemplateToShop({saveToken: <new>, displayName, thumbnailUrl: <new>, shopData: <original shopData unchanged>})`.
3. **Only then** delete the old `sortKey` (P24).
4. Reload the page.

## Acceptance tests
1. On a paid, completed line, click "Edit design". A full-page editor opens with the design.
2. Change the text and save. Back in the order:
   - the line has a new thumbnail and token;
   - the status is `awaiting_approval`;
   - the old results are cleared.
3. Answer "yes" to "start production now". A new job starts and completes with the edited design.
4. Answer "no". The line waits for "Approve".
5. Back without saving: nothing changes.
6. The order total and quantity are unchanged after the edit.
7. Post a callback for the **old** job id after the edit. It is ignored: the line still waits, with no results.
8. Edit the same line a second time. The original save token is still the customer's, not the first edit's.
9. Edit a line of an unpaid order. The design is replaced, the status stays empty, and no "start production" question appears.
10. Every price callback in the merchant's editor is answered: the price never stays "updating".

## Pitfalls
- P5: dedicated page, one loader.
- P3: no merge templates.
- P32: hard-refresh the admin after deploying admin assets.
- P60: answer every price callback, here with the ordered price.
- P73: a late callback of the replaced design's job.

## Done when
- [ ] The merchant can open, edit and save an ordered design from the order view.
- [ ] Saving resets production to awaiting approval, with an optional immediate start.
