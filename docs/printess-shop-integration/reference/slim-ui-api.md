# SlimUi: what the integration uses

SlimUi is a lightweight Printess editor that is embedded **inline** in the shop page instead of opening full-screen. It is faster but not feature-complete. In particular it has no books or multi-page page management, no merge-template list, no add-to-basket button and no price callback.

The SlimUi plan must be booked for the Printess account.

Full typings: `slim-ui.d.ts` in the upstream repository, fetched as described in [upstream-skills.md](upstream-skills.md), together with the `printess-slim-integration/SKILL.md` there, which has a markup and CSS example. `slim-ui.d.ts` imports types from `printess-editor.d.ts` by a relative path that only resolves inside Printess's own source tree; fetch that file too and look the types up there.

> **The typings are stale** (still true as of 2026-09-24).
> - `setPreview(previewIndex, pageIndex)` is missing, but it exists in current builds. Feature-detect it: `typeof slimApi.setPreview === 'function'`.
> - `renderPreviewImageCallback` is typed `string | []` but in practice delivers **one** URL. Handle both: `Array.isArray(u) ? u[0] : u`.
> - Newer builds also add `previews[].clusters/pageWidth/pageHeight`.
> - `getFormFields()` is missing, but exists: it returns `{name: value}` for **every** form field, values as the template's keys. Feature-detect it (P77).
> - (Still true as of 2026-10-09; `slim-ui.d.ts` unchanged at 5,984 bytes.)

> **SlimUi shows only the current page's form fields.** `previews[i].clusters` (runtime only) lists
> the `propertyIds` rendered while that page is shown, so a design whose fields sit on page 2 shows
> an empty panel until the shopper switches. Observed 2026-10-09: the same design loaded **from its
> save token** reported no clusters on page 0, where loading the template reported one field — an
> upstream inconsistency, reported, fix expected there. If your integration has to live with it,
> `setPreview()` to the first preview whose clusters carry properties once `createSlimUi` resolves,
> and give the shopper a way to reach the other pages (`pageNavigation`).

## Loading

```js
const slimUiLoader = await import(slimUiUrl);   // {editorDomain}{versionPath}/slim-ui.js
const slimApi = await slimUiLoader.createSlimUi(params);
```

Unlike the full editor, SlimUi is loaded **immediately on page load**.

## Parameters

| Param | Notes |
|---|---|
| `previewContainer`, `uiContainer`, `previewImage`, `loader` | **All mandatory.** `uiContainer` is where the controls render. If you show the preview on your own gallery images (step 14), still pass real `previewContainer`, `previewImage` and `loader` elements. Place them **off-screen with a real size** (e.g. `position:absolute; left:-9999px; width:800px; height:800px`), **not** `display:none`, so SlimUi can compute a sensible render resolution. |
| `templateName` | Template name or save token. |
| `shopToken` | Shop token. Note: **not** `token` as in the full editor. |
| `published` | `true`. |
| `theme` | Only if set. |
| `lang` | Only if the language is not `auto`. Note: **not** `translationKey`. |
| `formFields` | `[{name, value}]` preselected values (step 04). On the edit and reorder pages, also pass the current variant options again, in case SlimUi only reports changes for fields it was given. |
| `merge1` | One merge template name. **Only when `templateName` does not start with `st:`.** Passing it at all changes SlimUi's load path. |
| `pageNavigation` | An `HTMLElement` into which SlimUi renders its own page switcher, for templates with ≥ 2 preview pages (feature `pageNavigation`). |
| `formFieldChangedCallback` | `(name, value, tag, label, ffLabel) => void`. Same signature as the full editor, and the same rule: **only fields marked Price Relevant are reported** (P77). **SlimUi has no `priceChangeCallback`**: collect what is reported as `{name: value}`, with a page count of `0`, and read the rest with `getFormFields()`. It does not report the values SlimUi starts with (P79). |
| `renderPreviewImageCallback` | `(url) => void`. Fires on every re-render with the currently shown page's image. |
| `progressStateChangedCallback` | `(show: boolean) => void`. Busy indicator. |

Optional, not used by the reference integration: `layout`, `layoutSnippetSearchTags`, `layoutSnippetMenuId`, `initialCategory`, `initialTopic`, `includeGlobalLayoutSnippets`, `textUpdateTimeout`, `sliderUpdateTimeout`, `priceCategoryLabels`, font size and paragraph style options, `showTestBasketButton`.

## API used

| Member | Use |
|---|---|
| `await slimApi.createSaveToken()` → `{ saveToken, thumbnailUrl }` | Add to basket or update basket. **Rejects with `iSlimValidationErrors`** (`Array<{ errorMessage }>`), for example when required text or an image is missing. Join the messages and show them to the shopper; never swallow them. |
| `await slimApi.validate()` → `iSlimValidationErrors` | Optional pre-check. |
| `slimApi.previews` → `Array<{ docName, pageCount, facingPages }>` | Only readable **after** `createSlimUi` resolved. No entries means one implicit page. |
| `await slimApi.getPreviewImageInfo(previewIndex, pageIndex)` → `{ url, … }` | Fetch the image of a specific page (step 14, multi-page previews). |
| `slimApi.setPreview(previewIndex, pageIndex)` | Switch the page SlimUi shows and edits. Feature-detect it. A render callback follows with that page. |
| `slimApi.getFormFields()` → `{ name: value }` | Every form field's current value (keys). Not in the typings; feature-detect it. Read it on each render callback and before `createSaveToken()` (P77). |
