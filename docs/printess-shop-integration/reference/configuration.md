# Configuration catalog

This file lists every setting of the reference integration.

- **Global settings** apply to the whole shop. If your shop has several storefronts, stores or websites, make them configurable per storefront.
- **Product settings** are edited per product in the back office.

The step that introduces each setting is given in brackets.

## Global settings

### Credentials [step 01]
| Setting | Type | Default | Notes |
|---|---|---|---|
| Service token | secret | — | Server-side only: templates list, account settings, production, dropshipping, status. Never render it into a page. |
| Shop token | secret-ish | — | Used in the browser (editor, SlimUi) and as bearer for the saved-design `shop/*` endpoints. |

If either token is missing, show a clear "Printess is not configured" state in the product back office and do nothing on the storefront.

### Editor [step 01]
| Setting | Type | Default | Notes |
|---|---|---|---|
| Editor domain | text | `editor.printess.com` | Normalized (see below). |
| Editor version | select `live` / `nightly` / `custom` | `live` | Picks the **editor build**, not the template version. |
| Custom version | text | — | Only used when the version is `custom`. |
| Default theme | picker (from the account) | empty | Sent as `theme` (both editors) when not empty. List it with `/user/settings/read` `{"keys":["bcui-all-themes"]}`; an empty list still means `DEFAULT` exists. |
| Editor language | `auto` or an editor language identifier | `auto` | Full editor: `translationKey`. SlimUi: `lang`. **With `auto`, do not send the parameter at all.** Validate against the editor's identifier list, **not** against `/^[a-z]{2}$/`: `pt-BR`, `pt-PT`, `zh-Hans`, `zh-Hant`, `en-GB` and `en-US` are all valid and a two-letter test throws them away (P35). Offer the merchant's own translations from `/user/translations/load` first. |
| Form fields for every product | rows, the shape of the product's preselected form fields | none | Optional. Sent to the editor for every personalizable product, whether or not its template has the field (the editor ignores an unknown name). A product's own row with the same name wins, and a product option of that name always decides the field. Variable rows that read the shopper's data are resolved like the product's: from an uncached request, never in the page (P30). Useful when the old integration pushed account data to every template. |
| Basket thumbnail max width / height | int (px) | empty | Sent to the full editor as `basketThumbnailMaxWidth` / `basketThumbnailMaxHeight` in the form `"800px"`. Not sent when ≤ 0. Capped at 1000. Not used by SlimUi. |

**Normalizing a domain:** trim it, strip trailing `/`, replace `http://` with `https://`, and prepend `https://` if there is no scheme.

**Version path:**
- `live` → `''`
- `nightly` → `/v/nightly/`
- `custom` → `/v/<value>/`: trim `/` from the value; if it already starts with `v/`, use `/<value>/`; if it is empty, use `''`.

```
full editor loader : {editorDomain}{versionPath}/printess-editor/loader.js
SlimUi loader      : {editorDomain}{versionPath}/slim-ui.js
```

**Template version:** always load the **published** template version. Full editor: `templateVersion: 'published', usePublishedVersion: true`. SlimUi: `published: true`. This is not a setting.

### API [step 01]
| Setting | Type | Default |
|---|---|---|
| API domain | text | `api.printess.com`, normalized like the editor domain |

### Production [steps 09, 10]
| Setting | Type | Default | Notes |
|---|---|---|---|
| Default print setting | picker (from the account) | empty = "no setting" | A product can override it. When the effective value is empty, **omit** `printSettingsTemplate`. |
| Default dropshipping | picker | none | JSON `{"mode":"none"\|"dropshipping"\|"template","productDefinitionId":int\|null}`. A product can override it. |
| Approve designs before production | bool | `false` | Paid lines wait in `awaiting_approval` until the merchant approves them. |

### Saved designs [step 13]
| Setting | Type | Default |
|---|---|---|
| Allow customers to save designs to their account | bool | `false` |

### Order emails [step 03]
| Setting | Type | Default |
|---|---|---|
| Show design thumbnail in order emails | bool | **`true`** |

### Product settings behaviour [step 02]
| Setting | Type | Default | Notes |
|---|---|---|---|
| Per-language product settings | bool, global | `false` | **Only add this if your shop stores custom fields per language.** Shopware does, and merchants there configured a product in one language and then reported it as unconfigured in another. WooCommerce does not: post meta is not language-scoped, and the multilingual plugins duplicate the product as a separate post, which a variant-to-parent resolver already follows. In a shop like that, adding this setting means shipping a switch that does nothing. Storefront **wording** is a separate matter and belongs in the platform's own translation system. |

### Debugging [step 01]
| Setting | Type | Default | Notes |
|---|---|---|---|
| Storefront debug logging | bool, global | `false` | Logs `[Printess]`-prefixed lines to the browser console: form fields sent, callbacks received, variant switches, price lookups, save callbacks. |

## Product settings

**Inheritance:** if your shop has parent products with variants, **every** Printess product setting must be read with variant → parent fallback. An empty value on a variant must not hide the parent's value. The reference integration once produced dropship orders without dropshipping because of exactly this.

| # | Setting | Shape | Step |
|---|---|---|---|
| 1 | Template name | string. **Non-empty = product is personalizable** | 02 |
| 2 | Preselected form fields | `[{name, value, source?: "fixed"\|"variable", variable?}]` | 04 |
| 3 | Merge templates | `[{templateName, mergeMode?, documentName?, spreadIndex?}]`. Also accept a legacy plain string or a single object | 06 |
| 4 | Print setting (override) | string | 09 |
| 5 | Dropshipping (override) | same JSON as the global setting, optionally with mode `off` (never dropshipped, also under a global default) | 10 |
| 6 | Price config | see step 08 | 08 |
| 7 | Magic photobook settings | sparse object, passed to `adjustBook()` | 07 |
| 8 | Photobook theme | string, sent as form field `PHOTOBOOK_THEME` | 07 |
| 9 | Book inside page count | int (≥ 4) | 07 |
| 10 | Book inside page count enabled | bool (the switch that actually applies #9) | 07 |
| 11 | Magic photobook enabled | bool (the switch that actually applies #7) | 07 |
| 12 | SlimUi enabled | bool | 14 |
| 13 | SlimUi merge template | string (one template name, sent as `merge1`) | 14 |
| 14 | SlimUi features | list of keys: `pageNavigation`, `thumbnailNavigation`. Store an empty list as "none" | 14 |
| 15 | Show page count on the line | bool, **off by default**. Most products' page count means nothing to the shopper; books and brochures want it. Keep the choice on the order line at checkout so a later change does not rewrite past orders | 08 |
| 16 | Page count option | the name of a variant option whose values are page counts ("24 Pages"). Optional; see step 07 | 07 |

**Why the enable switches exist (#10, #11):** without a switch, a merchant who has once stored a value can never really "unset" it. The switch keeps the value stored but stops applying it.

**Overrides:** only the print setting (#4) and dropshipping (#5) override a global default. Everything else exists at product level only.

**While SlimUi is enabled (#12):**
- hide merge templates (#3), book settings (#7) and inside page count (#9 and #10), and ignore them on the storefront;
- hide the page-based pricing fields.
