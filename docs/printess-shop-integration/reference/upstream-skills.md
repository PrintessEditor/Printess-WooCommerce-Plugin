# Upstream Printess API material: fetch it, don't copy it

The authoritative Printess API documentation and typings live in a **public GitHub repository**. This skill deliberately does **not** ship copies of them, because they would go stale.

**Repository:** https://github.com/PrintessEditor/printess-skills
**Folder:** `dist/` on branch `main` — public, no authentication needed.

**Fetch the files you need at the start of the work, into a scratch directory.** Then use them as the source of truth for exact signatures and payload shapes.

## What is in `dist/`

| Skill folder | File | What it is | Read it for |
|---|---|---|---|
| `printess-editor-integration` | `SKILL.md` | Panel UI (full editor) integration overview | Steps 03, 05, 11–13 |
| | `resources/printess-editor.d.ts` | **Complete TypeScript API** of the editor: load params, callbacks, `api.*`, all payload types | Any exact signature |
| | `resources/attach-params.md` | Every load and attach parameter, explained | Steps 03–07 |
| | `resources/use-cases.md` | Recipes: spreads, uploads, dialogs, photobook settings, price refresh | Steps 07, 08 |
| | `resources/price-display.md` | `refreshPriceDisplay`, price categories, `priceInfo` examples | Step 08 |
| | `resources/mockup-api.md` | Mockup image endpoints (`/saas/mockup/url/*`) | Optional product imagery |
| `printess-slim-integration` | `SKILL.md` | SlimUi integration, markup and CSS example | Step 14 |
| | `resources/slim-ui.d.ts` | SlimUi typings: `createSlimUi`, `iSlimState`, validation errors | Step 14 |
| | `resources/printess-editor.d.ts` | Same file as above | |
| `printess-backend-integration` | `SKILL.md` | Server-side API: produce, status polling, callbacks, save tokens, `vdp` | Steps 09, 10 |
| | `resources/backend-api.json` | **OpenAPI spec** of the Printess backend API | Steps 09, 10 |
| | `resources/mockup-api.md` | Same file as above | |
| `printess-dialog-script` | `SKILL.md` | Writing custom dialogs that run **inside** the editor | Not needed for a shop integration; useful if your templates need custom dialogs |

## How to fetch

**A. Everything at once (recommended).** 13 files, about 750 KB unpacked. The skill folders sit at the root of the archive.
```bash
curl -sSL -o printess-skills.zip \
  https://raw.githubusercontent.com/PrintessEditor/printess-skills/main/dist/printess-integration-skills.zip
unzip -q printess-skills.zip -d printess-skills/
```

**B. A single file.** The raw URL pattern is
`https://raw.githubusercontent.com/PrintessEditor/printess-skills/main/dist/<skill folder>/<path>`
```bash
curl -sSL -O https://raw.githubusercontent.com/PrintessEditor/printess-skills/main/dist/printess-editor-integration/resources/printess-editor.d.ts
curl -sSL -O https://raw.githubusercontent.com/PrintessEditor/printess-skills/main/dist/printess-slim-integration/resources/slim-ui.d.ts
curl -sSL -O https://raw.githubusercontent.com/PrintessEditor/printess-skills/main/dist/printess-backend-integration/resources/backend-api.json
```

**C. Shallow clone**, if you want the whole repo and its history entry point:
```bash
git clone --depth 1 https://github.com/PrintessEditor/printess-skills.git
```

**D. No shell available.** Use your web-fetch tool on the **raw** URLs above. Don't fetch the `github.com/.../tree/...` or `/blob/...` pages: those return the rendered web UI, not the file. A `.d.ts` of a quarter of a megabyte will likely be truncated by a fetch tool, so prefer A, B or C, or fetch and grep for the symbol you need.

**List the current contents** (to see whether files were added or renamed):
```bash
curl -sS "https://api.github.com/repos/PrintessEditor/printess-skills/git/trees/main?recursive=1"
```

## Rules

- **Put the files in a scratch or temp directory, or a vendor directory that is ignored by version control.** Don't commit them into the shop or plugin repository, and don't paste large excerpts into code comments. They are reference material, not part of the integration.
- **Re-fetch** when: you start the work, a signature doesn't behave as expected, a callback doesn't fire, or the integration has not been touched for a while.
- **Precedence:**
  - For *exact shapes, names and signatures*, the upstream `.d.ts` and OpenAPI spec win over this skill's `reference/*.md`, which is a condensed summary of what the reference integration actually uses.
  - For *what the integration should do* (flows, order of steps, data contract, storage), this skill wins. Upstream describes the API, not a shop integration.
  - For both, **runtime behaviour wins over typings**. See P1 and P2 in [pitfalls.md](pitfalls.md).
- Some endpoints the reference integration relies on are **not in the OpenAPI spec at all**. They are documented in [backend-api.md](backend-api.md) and marked ✱.

## Known upstream state (checked 2026-10-09, unchanged since 2026-09-25)

Use this as a baseline to notice drift. Repository last pushed 2026-08-19.

| File | Size | Notes |
|---|---|---|
| `printess-editor.d.ts` | 235,993 bytes | **Now declares `shopDataLoadedCallback`** as `(data: ISavedShopData) => void`. Still declares the login callback only as `getShopLoginCallback`, although the working runtime name is `shopLoginCallback` (P2). |
| `slim-ui.d.ts` | 5,984 bytes | Unchanged. **Still has no `setPreview` and no `getFormFields`**, although current SlimUi builds have both, so keep feature-detecting them (P2, P77). |
| `backend-api.json` | 160,617 bytes | OpenAPI spec, "Printess Public API v1". |

If a size differs a lot from the table, the file has been updated: re-read the parts relevant to your step, and check whether the pitfalls in P2 still apply.
