# Step 06 – Merge templates and layout snippets

## Goal
When the product's template loads, the merchant can have more templates or layout snippets merged into it. For example, one shared "back side" template for many products, or a layout snippet placed onto a spread. This happens **only** when starting from the template, never when reopening an existing design.

## Prerequisites
- Step 03.
- The template picker from step 02.

## Settings and data introduced
- Product setting **merge templates**: a list of `iMergeTemplate` entries: `{templateName, mergeMode?, documentName?, spreadIndex?}`. See [../reference/editor-api.md](../reference/editor-api.md).
- Not available for SlimUi products; SlimUi has its own single `merge1` (step 14).

## Build

### Back office
- A list editor with one row per merge entry:
  - **Mode:**
    - `merge`: a plain template merge. This is the default; don't store it explicitly.
    - `layout-snippet-no-repeat`, `layout-snippet-repeat-all`, `layout-snippet-repeat-inside`.
    - Each of the three with a `-persist-stickers` suffix.
  - **Template / snippet:**
    - For `merge`, pick a template with the step 02 picker.
    - For layout-snippet modes, pick a layout snippet (see below). Store it as `sid~<id>` for a shop snippet or `sid~<id>~gid` for a global snippet.
    - Switching between the merge family and the snippet family clears the selection.
  - **Document name**: optional; a document of the **merged** template, not of the product's (P66). Offer the row's own template's documents as a picker, reload it when that template changes, and leave it free text for a layout snippet. Empty means the merged template's primary document.
  - **Spread index**: optional number, counted from 0 in the **target**. Warn when a layout snippet has none or 0: it is placed underneath the first spread's content and is not visible.
- **Layout snippet picker**, through admin-only proxies ([../reference/backend-api.md](../reference/backend-api.md)):
  1. Load tags with `/snippets/tags/load {includeGlobal: true}`. Offer only tags with `layout > 0`. A tag starting with `printess-` is global.
  2. After at least one tag is chosen, load snippets with `/layoutSnippets/load {tags, keywords, includeGlobal: true, productType: "*"}`. Show the thumbnail (`iurl`) and title.
  3. The keyword filter options are the union of `layoutKeywords` (and `meta.keywords`, where `meta` is a JSON string) of the current results. There is no keywords-per-tag endpoint.
  4. Allow pasting a snippet id manually, and turn what was pasted into the right reference by looking it up: a bare id or a global snippet without `~gid` merges nothing and reports nothing.
  5. Resolve labels of stored ids with `/layoutSnippets/loadbyid {ids}` — with **bare** ids, or it returns an empty list (P64).
  6. A snippet is global if `igs` is true. **Known quirk:** the snippet with uid `gy8z44EmLiZ0vrUKrXlWtiZY15D2` has to be treated as global even though the API doesn't flag it.
- Store only the keys that are set.
- **Variants (optional):** a variant may have its own list, replacing the product's; an empty list inherits it. If a previous integration let a variant's template be "merged instead of replacing", import it as: the variant uses the product's template, and its list is the product's followed by that template.
- **Clearing a migrated list:** where the setting falls back to a previous version's storage, deleting your own value brings the old list back. Store an explicit empty list instead.

### Storefront: product page
- Pass `mergeTemplates` in `load()` and in `loadTemplateAndFormFields()` when the list is non-empty.
- Accept legacy stored shapes:
  - a JSON array: use it as is;
  - a single object: wrap it in an array;
  - a non-JSON plain string: `[{templateName: raw}]`.
- **Guard:** if `templateName` starts with `st:`, pass no merge templates (P3).

### Everywhere else
- Cart edit, reorder, saved-design resume and back-office editor pages pass **no** merge templates at all (P3).

## Verifying a merge
The editor's form field getters do not show merged frames. Use `api.getAppliedLayouts()`: per document and spread, the merged template (`tn`) and document (`dn`), layout snippets included. Check with debug logging that `mergeTemplates` reached `load()` (P2).

## Acceptance tests
1. Configure a `merge` entry with a second template. On the product page, the editor shows the merged content.
2. Configure a layout snippet with mode `layout-snippet-no-repeat` on spread index 1. It appears on that spread.
3. A global snippet is stored with `~gid` and loads correctly.
4. A stored legacy plain-string value still works.
5. Add the design to the cart and use "Edit design" (step 05). The merged content is **not** merged a second time, and the shopper's changes are intact.

## Pitfalls
- P3: never merge onto a save token.
- P64: the snippet lookup by id wants bare ids.
- P66: the document name belongs to the merged template; verify merges with `getAppliedLayouts()`.
- P2: check with debug logging that the params really arrive (the `[Printess]` log of the load params).

## Done when
- [ ] Merge entries (all modes, document name, spread index) can be configured, with pickers for templates and layout snippets.
- [ ] The product page passes them on load and reuse; no other page does.
- [ ] Legacy stored shapes are accepted.
