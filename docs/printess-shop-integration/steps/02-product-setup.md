# Step 02 – Make a product personalizable (back office)

## Goal
The merchant opens a product in the back office and assigns a Printess template to it. **A product with a template name is personalizable; one without is untouched.** The storefront uses this in step 03.

## Prerequisites
- Step 01.

## Settings and data introduced
- Product setting **template name** (string).
- Global setting **per-language product settings** (bool, default off), if the shop translates product attributes.
- Placeholders for the other product settings (added by later steps), so they live in one "Printess" section or tab of the product. See [../reference/configuration.md](../reference/configuration.md).

## Build

### Back office
- A "Printess" section or tab on the product edit screen.
  - It shows the "not configured" state (step 01) if either token is missing.
  - It is limited to users allowed to edit products.
- **Template name field:** free text, plus a **template picker**.
  - The picker loads the account's templates through an admin-only server endpoint that proxies `/templates/list` ([../reference/backend-api.md](../reference/backend-api.md)).
  - Flatten `uts[].ts[]` and show the thumbnail (`turl`) and name (`n`) in a grid.
  - Search is client-side by name (debounce about 250 ms; cap the rendered results, e.g. 120).
  - Choosing a template writes its name into the field.
- Build the picker as a reusable component; steps 06 and 14 reuse it for merge templates.
- Show a short hint that storefront changes can take a few minutes because of page caches.

### Server
- **Reading product settings:** a single resolver used by every later step, with these rules.
  - **Variant → parent fallback:** if the product is a variant and its value is empty, use the parent's value. This applies to *every* Printess product setting.
  - **Language:** if per-language settings are off, always read and write the shop's **default-language** value, whatever language the admin or customer is using. If on, use the current language with a fallback to the default language.
- **"Is personalizable"** = the resolved template name, trimmed, is non-empty.

### Storefront
- Nothing is visible yet. Optionally expose "is personalizable" plus the template name on the product page for step 03.

## Acceptance tests
1. Open a product and the Printess section. The template picker lists the account's templates with thumbnails. Search narrows the list.
2. Pick a template and save. After a reload, the template name is still set.
3. On a product with variants, set the template on the parent only. Every variant resolves to the parent's template name.
4. Set a different template on one variant. That variant resolves to its own value; the others still use the parent's.
5. With per-language settings **off**, set the template while editing in a second language. The value is stored and resolved in the default language, so the storefront in every language sees it.
6. Clear the template name. The product is no longer personalizable.
7. With a token removed, the Printess section shows "not configured".

## Pitfalls
- P16: inheritance must also apply on the server (production time), not only in the UI.
- P31, P32: new product fields must be created on update too; hard-refresh the admin after rebuilding assets.
- P30: the storefront may show the old state until the page cache is purged.
- P38: when this version reads a previous plugin's keys as a fallback, the product screen must
  read them too — otherwise the field is empty on every existing product and the next save
  overwrites a working configuration.
- P39: if the template field accepts a name that is not in the list, give that an actual row in
  the dropdown. A help text describing the gesture is not an affordance.
- P40: a custom picker in a variant row must fire a native `change` from the element carrying the
  value, or the shop never marks the row as changed; and rows rendered over AJAX need the
  loader re-attached after every swap.

## Done when
- [ ] The template name can be set by typing or with the picker.
- [ ] One shared resolver implements variant → parent fallback and the per-language rule.
- [ ] "Is personalizable" works for parent, variant and plain products.
