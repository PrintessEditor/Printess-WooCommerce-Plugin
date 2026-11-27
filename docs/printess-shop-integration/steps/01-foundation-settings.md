# Step 01 – Foundation: settings, credentials, API client

## Goal
The merchant can enter their Printess credentials and editor options in the shop's settings. The integration can talk to the Printess backend from the server. Nothing is visible on the storefront yet.

## Prerequisites
- A Printess account with a **service token** and a **shop token**.
- At least one **published** template in that account.

## Settings and data introduced
All settings are described in [../reference/configuration.md](../reference/configuration.md):
- Credentials: service token, shop token.
- Editor: domain, version (`live` / `nightly` / `custom`), custom version, theme, language, basket thumbnail max width and height.
- API domain.
- Debug logging.

If the shop has several storefronts, stores or websites, make these configurable per storefront. Put the later settings (production, saved designs, emails) on the same screen when you reach their steps.

## Build

### Back office
- A settings screen with the fields above, including help texts. Store tokens as secrets (password fields). Never echo them back in full.
- Show a "Printess is not configured" state wherever Printess UI would appear (e.g. the product settings of step 02) while either token is empty.

### Server
- **Settings accessor:** one place that returns every setting with its default and normalization:
  - Domains: trim, strip trailing `/`, force `https://`.
  - Language: `auto` or a 2-letter code; anything else counts as `auto`.
  - Thumbnail size: an int > 0, capped at 1000, formatted as `"<n>px"`.
- **Loader URLs** (see configuration.md):
  - full editor: `https://{editorDomain}{versionPath}/printess-editor/loader.js`
  - SlimUi: `https://{editorDomain}{versionPath}/slim-ui.js`
  - Version paths: `live` → `''`, `nightly` → `/v/nightly/`, `custom` → `/v/<value>/`.
- **Backend API client:** `POST https://{apiDomain}{path}` with a JSON body and `Authorization: Bearer <service token>`.
  - Handle transport errors and non-JSON responses without crashing the shop.
  - Return a clear error message instead.
  - It is used only from server code and admin-only endpoints.

### Storefront
- A shared, tiny logging helper: `if (debug) console.log('[Printess] ' + message, data)`. Every later storefront script uses it.
- Expose to storefront pages only what they need: loader URLs, shop token, theme, language, thumbnail sizes, debug flag. **Not the service token.**

## Acceptance tests
1. Save both tokens and reload the settings screen. The values are kept and masked.
2. Call `/templates/list` through the API client, for example via a "Test connection" button or an admin-only endpoint. The response lists the account's templates.
3. Enter a wrong service token. The API call fails with a readable error and nothing crashes.
4. Check the version paths:
   - `live` → `https://editor.printess.com/printess-editor/loader.js`
   - `nightly` → `https://editor.printess.com/v/nightly/printess-editor/loader.js`
   - `custom` + `1.2.3` → `…/v/1.2.3/…`
   - editor domain `http://editor.printess.com/` → `https://editor.printess.com`
5. Language `auto` → the helper reports "do not send". `DE` → `de`. `xyz` → `auto`.
6. View the HTML source of any storefront page and search for the service token. **Not found.**
7. Turn debug logging on. A storefront test page shows `[Printess]` console lines. Turn it off and they are gone.

## Pitfalls
- P33: when testing settings, snapshot and restore the real token values; never "reset to empty".
- P30: if a changed setting has no visible effect later, rule out the full-page cache first.
- P31: if your shop needs schema or field setup, run it on **update** as well as install.

## Done when
- [ ] All settings above can be saved, have correct defaults and are normalized.
- [ ] The server API client works with the service token and fails gracefully.
- [ ] Loader URLs are built correctly for all version modes.
- [ ] The service token appears nowhere in storefront output.
- [ ] Debug logging can be switched on and off.
