# Printess WooCommerce workspace

> **This file is the workspace's Claude Code instructions.** It lives in the plugin's `docs/` so it
> is kept with the plugin and its repository; the workspace root has a one-line `CLAUDE.md` that
> imports it (`@wp-content/plugins/printess-editor/docs/CLAUDE.md`), because Claude Code only
> reads `CLAUDE.md` from the working directory. All paths below are relative to the WordPress root
> (`/var/www/html/printesswp.com`). Edit this file, not the root one.

This WordPress installation is where **Printess Editor 2.0** is being built: the existing
`printess-editor` plugin carrying two engines, version 1 frozen as the *legacy engine* and the
clean-room rewrite as *version 2*, one of them per request (phase 6 in `SESSION-STATE.md`).

| Path | What it is |
|---|---|
| `wp-content/plugins/printess-editor/` | The plugin, a git repository. All work happens here. `printess.php` is the bootstrap that picks the engine (`includes/engine/`). |
| `wp-content/plugins/printess-editor/legacy/` (+ `includes/js/`, `printess.css`, `images/`) | **The version 1 engine. Frozen: behaviour-preserving edits only**, each pinned by `tools/harness/legacy`. It must keep working for every shop until its merchant switches. Never reuse its code in version 2. |
| `wp-content/plugins/printess-editor/includes/` (except `js/`), `assets/` | The version 2 engine. |
| `wp-content/plugins/printess-editor-v2/` | The standalone v2 plugin of the beta, **inactive and frozen** as the pre-merge reference. Its bootstrap stands aside when `printess-editor` is loaded. To be removed once the merchant agrees. |
| `wp-content/plugins/printess-editor/docs/printess-shop-integration/` | The shop-agnostic integration guide (14 steps + reference), a reusable skill. This is the specification. It lives inside the plugin's `docs/` so it can be copied into its own git repository; `docs/` is in `.distignore`, so it never ships with the plugin. |
| `wp-content/plugins/plugin-check/` | Supplies the PHPCS binary and the WordPress standards. |
| `tools/harness/` | The test harnesses (PHP, jsdom, headless Chromium), with a README: version 2's suites, `engine-test.php`, `legacy/` for version 1 and `upgrade/` for updates. Kept outside the plugin for the same reason as `tools/`. In-process suites run version 2 with `PRINTESS_ENGINE` pinned (README). |
| `tools/` | Workspace tooling. Deliberately **outside** the plugin: these scripts rewrite files and have no ABSPATH guard, which is exactly what Plugin Check objects to in plugin code. It is inside the web root; `tools/.htaccess` denies web access (harmless here, W102). |
| `printess-debug/` | Debug pages for shop managers (`form-fields.php`: a template's raw form fields). Checks `manage_woocommerce`; delete when no longer needed. |

## Start every session by

1. Reading `wp-content/plugins/printess-editor/docs/SESSION-STATE.md`. It says which phase the
   rewrite is in, what the next action is, and what is unresolved.
2. Re-fetching the upstream Printess API material into the scratchpad, as described in
   `wp-content/plugins/printess-editor/docs/printess-shop-integration/reference/upstream-skills.md`,
   and comparing the file sizes against
   the baseline recorded in `SESSION-STATE.md`. If a size has moved, the typings changed and the
   pitfalls about stale typings need re-checking.

## Keep these four documents current as you work

They are deliverables, not notes. All live in `wp-content/plugins/printess-editor/docs/`.

| File | Update it when |
|---|---|
| `PROMPT-LOG.md` | **Every** user message that changes direction, scope or a decision. Quote the prompt verbatim; summarise the response down to what still matters later. |
| `PITFALLS.md` | Anything costs real debugging time, or a design choice needs justifying to someone integrating a different shop system. |
| `EXTERNAL-APIS.md` | Any external endpoint is called for the first time, or a response shape turns out to differ from the spec. |
| `SETTINGS-KEYS.md` | Any setting, product meta, cart key or order meta key is added, renamed or mapped from v1. |
| `SESSION-STATE.md` | At the end of every session and at every phase boundary. |

## Feed findings back into the skill

`wp-content/plugins/printess-editor/docs/printess-shop-integration/` is a reusable skill, not a
local document. When something learned here
would help the next integration on any shop system, update it in place:

- new traps go into `reference/pitfalls.md` under the next free number (P97 as of 2026-11-27), in the existing
  **symptom → cause → rule** format;
- corrections and additions go into `reference/backend-api.md`, `reference/editor-api.md`,
  `reference/configuration.md` and the relevant `steps/*.md`;
- WooCommerce-specific mappings belong in the concept table in `SKILL.md`.

Keep it shop-agnostic. WooCommerce specifics belong in the plugin's own `docs/`.

## House rules for the plugin

- **Coding standards**: the plugin must stay clean under
  `php wp-content/plugins/plugin-check/vendor/squizlabs/php_codesniffer/bin/phpcs` run from the
  plugin directory (it discovers `phpcs.xml` on its own)
  run from the plugin directory. Fix findings properly. A `phpcs:ignore` needs a one-line reason
  and an entry in `PITFALLS.md`; reach for one only when the sniff is genuinely wrong.
- **Licence header.** Every `.php`, `.js` and `.css` file in the plugin starts with the MIT block.
  A `PostToolUse` hook in `.claude/settings.json` adds it automatically to anything written under
  the plugin, so a new file never needs it pasted in by hand. Verify with
  `php tools/printess-license-headers.php --check` (exit 1 if any file is missing it), and add them
  with the same command without `--check`. Version 1's three public assets
  (`includes/js/printessEditor.js`, `includes/js/printessWoocommerce.js`, `printess.css`) are
  exempt: cached pages request them as they shipped, and the scripts are `js-src/build.mjs` output. That command also rewrites the plugin's `LICENSE` from
  the same lines, so the file headers and the licence file cannot drift apart. In a PHP file the
  block is the file comment and carries `@package`; the file's own description follows in a second
  doc comment. That shape is what keeps `Squiz.Commenting.FileComment` satisfied without a
  suppression.
- **No heredocs in PHP** — Plugin Check forbids them. Use partials under `includes/*/views/`
  rendered through `Support\View`, so escaping stays visible at the point of output.
- **HPOS is enabled.** Orders go through the CRUD layer. Never `get_post_meta()` on an order.
- **The service token never reaches the browser.** Admin pickers call Printess through REST proxies
  that check `manage_woocommerce` and a nonce.
- **Never disable `sslverify`**, whatever the debug setting says. v1 did, and it turned debug mode
  into a credential leak.
- **Both theming systems are first-class.** Every storefront change is tested against the block
  path and the classic path, and against all three add-to-cart transports.
- **No theme-specific code in the core.** Theme quirks go behind the documented filters in
  `Storefront\Theme_Adapter`.
- **Settings UIs are data-driven.** If Printess can supply a list, the field is a picker, not a
  text box. Dropdowns carry their search box *inside* the popup, never parked above the control.

## Testing cautions

- `wp_options` holds **live** service and shop tokens. Read and restore the real value around any
  test that writes a setting.
- Live production tests use a real template name as the save token. A fake token only proves that
  error handling works.
- Never live-test dropshipping against a real product definition.
- There is no WP-CLI installed. PHPCS runs from the Plugin Check vendor directory; for Plugin Check
  itself, fetch `wp-cli.phar` into the scratchpad or use its admin screen.
