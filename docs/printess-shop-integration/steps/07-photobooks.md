# Step 07 – Photobooks

## Goal
For book products, the merchant configures the book in the back office, and the editor opens with those settings on the product page. There are two alternative modes:
- **Magic Photobook**: spine, bleed, page limits, cover type and so on, passed to `adjustBook()`.
- **Fixed inside page count**, passed to `setBookInsidePages()`.

A **photobook theme** can also be preselected.

## Prerequisites
- Step 03.
- Step 08 if extra pages are to be charged.

## Settings and data introduced
See [../reference/configuration.md](../reference/configuration.md), product settings 7–11:
- **Magic photobook enabled** (bool) and **Magic photobook settings**, a sparse object. Only configured keys are stored:
  - text: `spine` (a length like `"2cm"`, or an equation like `=spine.pages * 0.3mm`), `hinge`, `edgeX`, `edgeY`, `bleedX`, `bleedY`, `bookImposition`, `coverImposition`
  - int: `minPages`, `maxPages`, `initialFreestylePhotobookPages`, `debossedCoverImageCount` (0–4, only meaningful with `useDebossedCover`), `addSpreads`
  - bool: `layflat`, `lockCoverInside`, `useDebossedCover`
  - enum: `previewCoverType`: `hard` | `soft`
- **Book inside page count enabled** (bool) and **Book inside page count** (int ≥ 4; empty = leave it to the template).
- **Photobook theme** (string).

## Build

### Back office
- Two cards, "Magic Photobook" and "Book inside page count", each with an enable switch. The fields are read-only while the switch is off. The stored values are kept.
- **Mutually exclusive:** refuse to enable one while the other is on, and explain why.
- **Theme picker:**
  - Load via the admin proxy `/user/settings/read {"keys":["magicPhotobookThemes"]}`. The value is double-encoded JSON (P20): a list of `{n: name, t: thumbnailUrl}`.
  - The default is "Do not use".
- **Imposition pickers** (`bookImposition`, `coverImposition`):
  - Load via `/user/settings/read {"keys":["impositions"]}`, double-encoded, a list of `{name, svg}`.
  - Show the SVG as a `data:image/svg+xml;base64,…` image.
  - The default is "Do not use".
- Hide both cards for SlimUi products (step 14).

### Storefront: product page only
- **Theme:** if a photobook theme is set, append `{name: "PHOTOBOOK_THEME", value: <theme>}` to `formFields`, unless an option group is named that.
  - This is gated only on the value being set.
  - Also pass it on the cart edit, reorder, resume and back-office editor pages. There it is the *only* form field passed.
- **On first open, as load parameters:** `bookSettings: settings` (Magic Photobook enabled and non-empty) and `bookInsidePages: n` (inside page count enabled, has a value, **and** the book settings do not contain `initialFreestylePhotobookPages` — a second line of defence for the mutual exclusion). `initialFreestylePhotobookPages` **only** takes effect as a load parameter; `adjustBook()` ignores it (P69).
- **On reuse** (`loadTemplateAndFormFields`), there are no such parameters: after it resolves, inside `setTimeout(…, 0)`, run **in order**, each awaited: `await api.adjustBook(settings)`, then `await api.setBookInsidePages(n)` under the same condition.
- **Send `bookSettings` only to Magic Photobook products** — the ones whose Magic Photobook switch is on, even with no field filled. A plain book template given `bookSettings` loses its page count (P69).
- **A fixed inside page count is for book templates with a variable page count** (`PAGE_COUNT`). A Magic Photobook rebuilds its book when the shopper chooses to design it themselves, from its freestyle starting pages, and ignores `bookInsidePages` and `setBookInsidePages` there; its starting pages are `initialFreestylePhotobookPages`.
- Every page count lies within the template's own minimum and maximum pages, which the editor enforces silently.
- Book settings and page count are **product page only**. Designs being reopened already contain them.

### Optional: page count from a variant option
Some shops sell page counts as a variant option ("Pages: 24 / 36 / 48", each with its own price). Map that option, if the merchant names one:
- The chosen value's first number is the starting page count: `bookInsidePages`, and for a Magic Photobook product also `bookSettings.initialFreestylePhotobookPages` (it overrides one configured there).
- `priceChangeCallback`'s `pageCount` is matched back to the value with that number and recorded like any option the editor changes (step 04), so the variant and its price follow the pages. No value with that number: nothing changes.
- Values must lie within the template's page range and match the steps the editor adds pages in.
- It works when the shopper designs the book themselves. When the Magic Photobook assistant distributes the photos it decides the page count, and the option follows only when it lands on a listed value. Say so on the setting.
- Also on the cart edit page: adding pages there switches the line's option.
- It excludes the fixed inside page count, as the Magic Photobook settings do: the page count comes from one source. Refuse both on, in the UI and on save.

## Acceptance tests
1. Enable Magic Photobook with `minPages: 20`, `maxPages: 60`, `previewCoverType: soft`, `spine: "=spine.pages * 0.3mm"`. The editor enforces the page limits and shows a soft cover.
2. Try enabling the inside page count while Magic Photobook is on. It is refused with an explanation.
3. Disable Magic Photobook and enable an inside page count of 24 on a book template with a variable page count. The editor opens with 24 inside pages.
4. Disable the switch. The page count is no longer applied, but the value is still stored.
5. Select a theme. The editor opens with that theme (`PHOTOBOOK_THEME` appears in the debug log).
6. Add to cart. The cart line's `printessPageCount` equals the editor's page count (used in step 08).
7. "Edit design" in the cart (step 05) opens the book with its pages. `adjustBook` and `setBookInsidePages` are **not** called again.

## Pitfalls
- P69: load parameters on first open, API calls on reuse; `bookSettings` only for Magic Photobooks.
- P20: `/user/settings/read` values need a second JSON decode.
- P2: `adjustBook` and `setBookInsidePages` right after load need the `setTimeout(0)` and sequential awaits.

## Done when
- [ ] Both book modes can be configured, with switches, the mutual exclusion enforced in the UI and on the storefront.
- [ ] The theme and imposition pickers load from the account.
- [ ] The product page applies the book settings in the right order; reopening pages don't.
