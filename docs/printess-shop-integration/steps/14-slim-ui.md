# Step 14 – SlimUi

## Goal
Selected products use **SlimUi** instead of the full-screen editor. The personalization controls sit **inline on the product page**, where the variant selector was. The product's own gallery images turn into live previews of the design.

The shopper adds to cart with a normal button. Cart editing and reorder open a SlimUi page instead of the full editor.

## Prerequisites
- Steps 03, 05 and 11. Steps 04 and 08 if variants and pricing are used.
- The SlimUi plan must be booked for the Printess account.

## Settings and data introduced
- Product settings: **SlimUi enabled**, **SlimUi merge template** (one template name), **SlimUi features** (a list: `pageNavigation`, `thumbnailNavigation`). See [../reference/configuration.md](../reference/configuration.md).
- Line field `printessSlimUiItem = true`.
- API: [../reference/slim-ui-api.md](../reference/slim-ui-api.md).

## Build

### Back office
- A SlimUi switch at the top of the product's Printess section. Note that the SlimUi plan must be booked.
- While it is on:
  - show the SlimUi merge template picker (reuse the step 02 picker) and one toggle per feature key;
  - **hide** merge templates (step 06), book settings and inside page count (step 07), and the page-based pricing fields (step 08);
  - keep their stored values, but ignore them on the storefront.
- Store feature keys in a fixed order; store an empty list as "none"; accept a bare string as a one-item list.
- Define the feature keys in one shared list, so that back office and storefront agree. Adding a feature should cost a key and two labels, not a new field.

### Storefront: product page
- **Mount:**
  - Keep the variant selector in the DOM but hidden, and insert SlimUi's `uiContainer` at its place.
  - Hide the "Design now" button. Show a normal **"Add to basket"** button, **disabled until SlimUi has loaded**, and a status line for errors below it.
  - Add a hidden `printessSlimUiItem = 1` field to the add-to-cart form.
- **Swallow Enter** on inputs inside the mount point: SlimUi sits inside the add-to-cart form, and Enter would submit it without a design (P78).
- **Start on a sellable variant** (P79): if the selection resolves to no variant, select the first one the shop sells on the hidden selector (no events) before loading.
- **Load immediately** with `createSlimUi({...})`:
  - `templateName`, `shopToken`, `published: true`, and `theme`, `lang` and `formFields` (as in step 04) if set.
  - `merge1` only if a SlimUi merge template is set **and** `templateName` does not start with `st:` (P3).
  - `pageNavigation` if that feature is on.
  - Callbacks: `formFieldChangedCallback`, `renderPreviewImageCallback`, `progressStateChangedCallback`.
  - The mandatory `previewContainer`, `previewImage` and `loader` go **off-screen with a real size** (P29).
- **Loading state:** show spinner overlays over the SlimUi mount point and over each main gallery image from mount; toggle them with `progressStateChangedCallback`.
  - Retire the mount-point overlay for good once SlimUi has rendered, i.e. after the first preview callback or when `createSlimUi` resolves. Otherwise it flashes on every keystroke.
- **Variant sync:** `formFieldChangedCallback(name, value, tag, label, ffLabel)` — called only for **Price Relevant** form fields (P77), so variant option fields must be marked so in the template:
  - Use the step 04 match rule.
  - On a match, update the JS selection and mirror it onto the hidden variant inputs by setting `.checked` or `.value` **without dispatching events** (P27). Update the variant id used for add-to-cart.
  - **Never** re-render the DOM that contains SlimUi.
- **Price:** SlimUi has no price callback.
  - Collect every reported change as `priceRelevantFormFields[name] = value`; the page count is always `0`.
  - SlimUi reports only Price Relevant fields (P77). Read all of them with `getFormFields()` (feature-detected) once SlimUi has loaded, on every render callback, and before `createSaveToken()`, and update the price when a value changed.
  - Use the step 08 preview endpoint (debounced, stale responses guarded) and write the formatted price **directly into the page's price element**.
- **Add to basket:**
  1. Disable the button.
  2. `const {saveToken, thumbnailUrl} = await slimApi.createSaveToken()`.
     - On rejection with `iSlimValidationErrors`, show the joined `errorMessage`s in the status line (don't swallow them) and re-enable the button.
  3. Fill the hidden fields: token, thumbnail, page count `0`, and form fields as JSON.
  4. Trigger the shop's real add-to-cart.
  5. Re-enable the button in `finally`.
- **Gallery previews** (`renderPreviewImageCallback(url)`; use `url[0]` if it is an array):
  - On init, **tag every gallery image with its media index, keyed by the original image URL**. That covers the main slider, thumbnail strip, zoom view and its thumbnails. Skip slider clones when counting, but tag them too (P25).
  - Write the preview into the images of the **currently viewed** index: set `src`, and remove `<source>`, `srcset`, `sizes`, `data-src` and `data-srcset` (P26). Update the zoom or full-image URL too, so zoom shows the design.
  - **Multi-page templates** (front/back, calendar pages) (P28):
    - Flatten `slimApi.previews[i].pageCount` into a list of `{previewIndex, pageIndex}`; no previews means one page.
    - Fetch the other pages in parallel with `getPreviewImageInfo(previewIndex, pageIndex)` and put page N onto gallery image N.
    - Guard against stale renders with a request counter.
    - `previews` can only be read after `createSlimUi` resolved. If the first render came earlier, redo it afterwards.
  - More pages than gallery images: drop the extra pages. More images than pages: keep the merchant's own photos for the extra images. Never repeat previews or add slides.
- **Feature `pageNavigation`:**
  - Pass a container (above the gallery) as `pageNavigation`; SlimUi draws page buttons there. It renders nothing for fewer than 2 pages.
  - Hide the gallery's own arrows, dots and thumbnails, and letterbox the images (`object-fit: contain`).
  - Skip the multi-page fetching.
- **Feature `thumbnailNavigation`** (only without `pageNavigation`):
  - When the shopper changes the gallery slide (arrows, thumbnails, swipe), call `slimApi.setPreview(previewIndex, pageIndex)` for the page behind that image. **Feature-detect** `setPreview` (P2).
  - Identify the slide by its media-index tag, not by the slider index.
  - Re-attach the listeners if the gallery slider rebuilds.
  - The next render callback repaints only that image.

### Storefront: cart edit and reorder pages (extends steps 05 and 11)
- If the line has `printessSlimUiItem`, render a **SlimUi variant** of the edit page:
  - a visible preview panel whose `<img>` starts with the **existing thumbnail** (no broken image while loading);
  - the SlimUi container, a price line, a status line, and "Back" and "Update basket" buttons.
- `templateName = saveToken`, **never `merge1`**. `formFields` = the current selection as `{name, value}`. No photobook theme: a SlimUi product ignores its book settings.
- Pass a page-buttons container as `pageNavigation`, so a multi-page design can be paged here; SlimUi draws nothing for one page.
- Fetch the price once on load and after every change.
- "Update basket": `createSaveToken()`, then POST to the same `updateUrl` with `pageCount: 0`. Show validation and server errors in the status line.

### Server
- Persist `printessSlimUiItem` at add-to-cart, on replace (clone) and on reorder.
- The back-office editor (step 12) may keep using the full editor for SlimUi items.

- **No gallery on the page:** show SlimUi's own preview container above its controls instead of off-screen, and write the render callback's URL into its image.

## Acceptance tests
1. Enable SlimUi on a product:
   - the controls appear inline where the variant selector was;
   - "Add to basket" is disabled until loaded;
   - the admin hides the merge, book and page-pricing sections.
2. Type text. The main gallery image updates to the design, and zoom shows the design, not the photo.
3. A product with 6 gallery images and a front/back template: images 1 and 2 show front and back; images 3–6 keep the product photos.
4. Leave a required field empty and click "Add to basket". The validation message is shown and nothing is added.
5. Change an option matching a variant. There is no page reload; the price updates, and the cart gets that variant.
6. Add to basket. The cart line has token, thumbnail and `printessSlimUiItem`.
7. "Edit design" in the cart opens the SlimUi edit page with the thumbnail visible immediately. Update the text: the line is replaced (step 05 rules).
8. Reorder a SlimUi line. The SlimUi page opens and a new line with a new token is added.
9. `pageNavigation` on: page buttons appear above the gallery and the gallery controls are hidden. `thumbnailNavigation` on: clicking gallery thumbnail 2 switches SlimUi to page 2.
10. A SlimUi merge template is applied on the product page, but not on edit or reorder.

## Pitfalls
- P3: `merge1` only for non-`st:` template names.
- P77: only Price Relevant fields are reported; read the rest with `getFormFields()`.
- P78: Enter inside SlimUi submits the add-to-cart form.
- P79: start on a sellable variant; SlimUi does not report its starting values.
- P25–P29: slide clones, srcset and data-src, native change events, one-url callback, off-screen preview elements.
- P2: `setPreview` is missing from the typings.
- P30: SlimUi settings not taking effect → check the page cache.

## Done when
- [ ] SlimUi products render inline with previews on the gallery (single and multi-page), variant sync without reload, live price and validated add-to-cart.
- [ ] Both features work.
- [ ] Cart edit and reorder open SlimUi for SlimUi lines.
