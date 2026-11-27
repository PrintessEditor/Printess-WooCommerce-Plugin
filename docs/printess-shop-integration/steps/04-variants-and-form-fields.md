# Step 04 – Variants ↔ form fields, preselected values

## Goal
- **Shop → editor:** the variant options selected on the product page (e.g. Size = "A4", Color = "Red") are passed into the editor as form field values, so the template shows the right format or color.
- **Editor → shop:** when the shopper changes a matching option *inside* the editor, the product page switches to that variant, so the right variant, price and stock end up in the cart.
- **Preselected values:** the merchant can preselect further form field values per product. These can be fixed values, or taken from the logged-in customer (name, email, address) or from a product property.

## Prerequisites
- Step 03.

## Settings and data introduced
- Product setting **preselected form fields**: `[{name, value, source?: "fixed"|"variable", variable?}]`. A missing `source` means `fixed`.
- **Option map** exposed to the product page: `[{groupId, optionId, name: <group name>, value: <option name>}]` for **all** option groups and options of the product. Names are always in the **shop's default language** (P10).

## Build

### Back office
- **Preselected form fields editor:** a list of rows with *form field name*, *source* (Fixed value / Variable), *value*, and for Variable a *variable* picker.
- Variables:
  - `customer.firstName`, `customer.lastName`, `customer.fullName`, `customer.email`, `customer.customerNumber`, `customer.company`
  - `billingAddress.street`, `billingAddress.zipcode`, `billingAddress.city`, `billingAddress.country`
  - `shippingAddress.street`, `shippingAddress.zipcode`, `shippingAddress.city`, `shippingAddress.country`
  - `property.<propertyGroupId>`: the product's own non-variant property value in that group, e.g. "Material". Offer the product's property groups as choices.
- For a variable row, `value` is the **fallback** used when the variable can't be resolved (guest, empty field, no property in that group). Explain this in the UI.
- **Collision check:** reject or flag a row whose name equals one of the product's variant option group names. Variant fields always win.
- **Template check** (optional, see *Hardening* below): next to the template picker, show per option whether the template will actually follow it.

### Server: building `formFields` for the product page
Build the list in this order and pass it only if non-empty:
1. **Current variant options:** `{name: <group name>, value: <option name>}` in the default language.
2. **Preselected form fields**, skipping any name already present from 1:
   - `fixed` → the `value`.
   - `variable` → resolve it against the current customer. Use the default billing or shipping address; country is its display name. For `property.<id>`, use the product's own option name in that group.
   - If the resolved value is missing or empty, use the row's `value` as a fallback. Return "unresolved", not an empty string, so the fallback can kick in.
3. (Step 07 adds `PHOTOBOOK_THEME`.)

Resolve customer variables per request. **Do not let the full-page cache share a page with personal data between visitors**; render the values per customer or fetch them via an uncached endpoint (P30). If you fetch them, the endpoint must recognise the shopper by the session cookie alone — a token taken from a cached page belongs to somebody else and makes the request run as a guest (P56).

**Shops that select the variant in the browser** (WooCommerce, most headless storefronts) have no page per variant to render step 1 into. Put the option map and the non-personal preselected rows into the page, and build the list in the browser when the editor opens, from the form's current option inputs (P57).

### Storefront: editor → shop variant switch
**The editor only reports changes to form fields marked Price Relevant** (P54). A template whose option fields lack it opens on the right variant and then never switches. Check `isPriceRelevant` from `/template/formFields/list` in the back office and say so per option.

`formFieldChangedCallback(name, value, tag, label, ffLabel)`:
1. Find a match in the option map:
   ```js
   optionsMap.find(e => (e.name === name || e.name === ffLabel) && (e.value === value || e.value === label))
   ```
   No match → ignore. That is normal for unrelated fields.
2. Compute the target selection = current page selection + JS-side `selection` record + `{[groupId]: optionId}`. **Store it in the JS-side record synchronously, before any await** (P11).
3. Increment a `switchRequestId`, then resolve the variant for that combination using the shop's own variant lookup.
4. Update the product page to that variant **without a page reload** (P12). How depends on your shop:
   - re-render only the buy box / add-to-cart form area from the variant page's markup, and update the URL with `history.replaceState`; or
   - update the variant id, price, stock and the hidden variant input in place.
   
   - on a shop with client-side variant selection, set the option inputs from the selection record and fire the shop's own change event once; subscribe to its "variant found" and "no match" events first (P57).

   The editor must stay open.
5. Discard the response if `switchRequestId` has moved on.
6. **Re-bind** all references (form, hidden Printess fields, add-to-cart button, product and variant ids) after any re-render.
7. On failure, log it and keep the editor open. The shopper can still add the currently shown variant.

### Storefront: the price callback drives the same switch
`priceChangeCallback(priceInfo)` fires after the load, after every price-relevant change and after a reuse, and carries **every** price-relevant field — the complete set of options the design stands for (P60). Handle it on the next task (`setTimeout(…, 0)`):
1. Match each entry of `priceInfo.priceRelevantFormFields` against the option map with the rule above. At runtime an entry is `{value, tag, label, length, type, uiLabel}`, keyed by the form field's name: compare the name **or `uiLabel`**, and the value **or `label`**.
2. Record the matches in the selection record (P11). Where they differ from the form's current options, switch as in steps 3–7 above. Where they don't, start nothing.
3. Answer the callback with the price of the variant those options stand for (step 08, or the interim there).

Keep `formFieldChangedCallback` as well: it arrives most of a second earlier, and an add-to-cart made in between must see a switch already under way. Both feed one record, so reporting the same change twice switches once.

There is **no** shop → editor push while the editor is open. The editor receives the current options when it opens (and when it is reused).

## Acceptance tests
0. The template's option list fields are marked **Price Relevant**. With the template check (Hardening), the back office confirms it for each option.
1. Create a template with list form fields named exactly like the product's option groups (e.g. `Size` with entries `A4`, `A5`). Select A5 on the product page and open the editor. The editor shows A5.
2. In the editor, switch Size to A4.
   - Without a page reload, the product page shows the A4 variant: URL, price, variant id.
   - Adding to cart adds the **A4** variant.
3. Quickly change two option fields in the editor, one after the other. The final page variant reflects **both** changes.
4. Switch the storefront to a second language. Steps 1 and 2 still work, because names are matched in the default language.
5. A form field that is not related to the options (e.g. "Headline") doesn't trigger any switch.
6. Preselected fixed value `Headline = "Happy Birthday"`: the editor opens with it.
7. Variable `customer.firstName` with fallback "Friend":
   - logged in as Anna → "Anna";
   - logged out → "Friend".
   - A second visitor never sees Anna's name (cache check).
8. Variable `property.<Material group>`: the product's Material property value is prefilled. For a product without that property, the fallback is used.
9. A preselected row named like an option group is rejected in the back office and ignored on the storefront.
10. Switch Size in the editor. Within a second the editor shows the new variant's price and **no** progress indicator stays behind; the price display is refreshed once per `priceChangeCallback` and never at any other time (P60).
11. With a template whose option field is named differently from the option (e.g. `DOCUMENT_SIZE`, labelled "Size", values `75x300` labelled "75cm x 300cm"), the switch and the price both still follow the editor (matched by `uiLabel` and `label`).

## Pitfalls
- P54: the option fields must be Price Relevant, or the editor never reports a change.
- P53: pass `'published'` when reusing the editor, or it opens the draft.
- P56, P57: personal values from a cookie-authenticated uncached request; client-side variant selection.
- P10: default-language names only.
- P11, P12: synchronous selection record, stale-response guard, re-bind after re-render, no reload.
- P13: collisions between unrelated fields and option names are the template author's responsibility; don't add heuristics.
- P30: personal data on cached pages.

## Hardening

### Automatic template check on the product screen

**Nice to have, and strongly recommended.** Everything in this step depends on the product's option names and values matching the template's form fields *exactly*, and nothing fails loudly when they don't: the editor simply opens on the wrong option, or never switches the variant. Merchants find out from shoppers. A check next to the template picker turns a silent mismatch into a message the merchant can act on while configuring the product.

**Inputs.** The product's variant option groups with all their values, in the default language (P10), and `/template/formFields/list` for the chosen template (see [backend-api.md](../reference/backend-api.md)). Use the fields from `formFields` and from every `documentFormFields[]`, and, where `/template/details` reports a `template.baseTemplate`, the same call for that template, appended under every name the chosen template does not define itself — a design template's own fields are only half of what the shopper's template has (P71). Show the check only when a template is chosen and the product has options.

**Matching rules**, the same ones the storefront uses:
- An option group matches a field whose **name or label** equals the group name. Templates often have a technical name and a readable label (`DOCUMENT_SIZE`, labelled `Size`).
- An option value matches a list entry whose **key or label** equals it. Templates often use short keys with readable labels (`75x125`, labelled `75cm x 125cm`), and the shop's values follow the labels.
- Compare exactly. Only for reporting, also look for matches that ignore case. The storefront must not match case-insensitively (P13: no heuristics).

**Report, per option group**, with one headline and details under it:

| Situation | Headline | Why it matters |
|---|---|---|
| No field with that name or label, even ignoring case | warning: not in the template | the option is never passed to the editor |
| Matches only when case is ignored | warning, naming the template's spelling | nothing is passed or switched |
| Field is not **Price Relevant** | warning | the editor opens on the right option but never reports a change (P54) |
| Field matches, but its values don't | warning: not all values match | some options open wrong or never switch |
| Everything matches | ok: passed to the editor and followed | |

Details, for list fields only:
- values that differ only in case, as pairs (`"Black" / "black"`);
- a **different number of values** than the field has entries (`The product has 5 values for "Size", the template field has 4.`);
- the values **missing on either side** (`Not in the template: …`, `Only in the template: …`). Report these also when the counts agree, because equal counts can still hide different values.

A field without list entries (a colour or text field) gets a neutral note that its values are not compared. That is not an error.

**Check again.** Offer a button that re-reads **both** sides without reloading the screen:
- the template **past every cache** (browser and server). The merchant has just edited it in Printess, and a cached answer would repeat the old problem;
- the product's options **from what is saved**, not from the page. Many shop back offices save attributes or variants in place (WooCommerce saves its Attributes tab over AJAX), so the page's copy goes stale.

Show when it last ran, keep the button usable after a failure, and say so when the check itself fails.

**Acceptance tests (template check)**
1. A product whose options match the template reports every option as followed.
2. Rename an option to lower case (`size`). The check names the template's spelling (`Size`).
3. Change one value's case, add a value the template lacks, and remove one it has. All three appear, with the values named.
4. Clear Price Relevant on the field in Printess, then click **Check again** without reloading. The warning appears.
5. Fix the attribute in the shop's back office, save only the attributes, then click **Check again**. The warning goes away.

### Build product options and variants from the template

**Nice to have, and the natural completion of the check:** instead of making the merchant fix every mismatch by hand, offer to make the product match the template.

**Flow.** A dialog lists the template's list fields (see P58 for what counts as a list). Preselect the ones that already match a product option. Every change to the selection, or to what to keep, asks the server for a new **preview**; **apply** sends the same choices, and the server recomputes the plan from them. The browser never sends a list of changes, so nothing can be applied that was not shown.

**Plan rules**
- A chosen field becomes a variant option group. Match an existing group by name or label, as the storefront does.
- **Prefer labels.** The group takes the field's label and its values the entries' labels, whatever they matched by (name, key, or only ignoring case), without asking. Labels are what the shopper sees in the editor, and some field names are reserved (`DOCUMENT_SIZE`) and cannot be changed in the template, so the label is the only wording the merchant controls. Fall back to the name or key only where no label is set.
- Its values become the field's entries, in the template's order. Values the product has and the template doesn't are **removal candidates**. A list field without entries (a colour field) keeps the product's own values untouched.
- Option groups no chosen field matches are removal candidates. Non-variant properties are left alone.
- **Before anything is deleted, the merchant chooses what to keep:** each removable group, each removable value and each variant that would be deleted. Keeping a variant keeps its values and groups, otherwise it points at nothing.
- Variants:
  - update existing variants in place wherever they still fit, because their price, stock and SKU are the merchant's work;
  - a newly added group gives every existing variant its first value;
  - removing a group makes variants collide: keep the oldest per combination, list the others as merged;
  - delete variants pointing at a removed value, unless kept;
  - create the missing combinations, copying price and settings from the variant sharing the most values — never a SKU or a stock quantity.
- Shared (global) option values are never renamed or deleted by a per-product sync; add missing ones, and report a case difference instead.
- Cap the number of variants one run creates, and say how many remain.
- If the product type cannot have variants (a simple product), say so and ask before converting it; its price seeds the new variants.

**Acceptance tests (option sync)**
1. On a product that already matches, the preview says nothing changes.
2. Untick a matched field: its group is offered for removal, and the variants that would collide are listed as merged. Keep the group and the merge disappears.
3. Add a new list field: every combination is created. Existing variants keep their prices and SKUs, and the new ones copy the closest price.
4. Keep one variant of a removed value: it survives, and so does its value.
5. Apply, then run the preview again: nothing left to change.

## Done when
- [ ] Variant options prefill the editor; preselected values work for fixed, customer, address and property sources, with fallbacks.
- [ ] Editor changes switch the storefront variant without a reload, robust against quick successive changes.
- [ ] The cart receives the variant the editor ended on.
