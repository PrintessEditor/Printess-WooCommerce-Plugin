# Pitfalls

These are lessons from building the reference integration. Each one cost real debugging time or caused a real bug. Read this file once before starting, and again before each step's acceptance tests. Each step lists the pitfalls that apply to it.

Format: **symptom** → cause → rule.

## Editor API and typings

**P1. "Loading a saved design in the editor doesn't update the variant or price."**
- Cause: the handler was wired to `getShopSavedDataCallback`. Despite its name, that callback fires when the shopper clicks **Save**. The real load event is `shopDataLoadedCallback`, which is **not declared** in the typings.
- Rule: react to loaded designs in `shopDataLoadedCallback` (payload `savedData.shopData.data`). Keep `getShopSavedDataCallback` as a log-only no-op.

**P2. "A callback never fires" or "this method doesn't exist, according to the typings."**
- Cause: the published typings lag behind the runtime. As of 2026-09-24:
  - the login callback is declared as `getShopLoginCallback`, but the working runtime name is `shopLoginCallback`;
  - SlimUi's `setPreview` is still missing from `slim-ui.d.ts`, although current builds have it;
  - `shopDataLoadedCallback` used to be missing entirely and is now declared, which shows this drift changes over time.
- Rule: fetch the **current** typings ([upstream-skills.md](upstream-skills.md)) rather than relying on a copy. Use the names in [editor-api.md](editor-api.md) and [slim-ui-api.md](slim-ui-api.md). For anything else, turn on debug logging and check how it behaves at runtime. Feature-detect optional methods instead of assuming they exist or don't.

**P3. "The shopper's personalization was replaced by template defaults when reopening a design."**
- Cause: merge templates (`mergeTemplates`, or SlimUi's `merge1`) were passed while loading a **save token**. A merge overwrites exactly the parts the shopper personalized. The save token already contains the merged content.
- Rule: **never pass merge templates when `templateName` starts with `st:`**. Edit, reorder and resume pages pass none, as a structural rule. The product page also checks for the `st:` prefix as a safety net.

**P4. "Shop dialog is hidden behind the editor" / "editor stays on top after add to cart."**
- Rule: call `ui.hide()` in `addToBasketCallback` and `backButtonCallback`, and **before** showing any shop dialog. Show it again with `ui.show()`.

**P5. "Two editors fight each other" / "second loader breaks the first."**
- Rule: only one editor loader per page. Reuse the instance (`loadTemplateAndFormFields`) instead of loading again. In single-page-app back offices, do a full page navigation to a dedicated editor page.

**P53. "The second 'Design now' on a page opens the template's draft."**
- Cause: `api.loadTemplateAndFormFields()` and `api.loadTemplate()` take `templateVersion` as their **last** argument, and it **defaults to `"draft"`** for backward compatibility. `load()` gets `templateVersion: 'published'` in its parameters, so the first open is right and every reuse (P5) quietly loads whatever the designer is working on.
- Rule: always pass `'published'` as that argument in a shop: `loadTemplateAndFormFields(name, merge|null, formFields|null, null, null, true, 'published')`. Nothing fails, so no test catches it unless it checks the arguments.

**P55. "Add to cart after reopening the editor used the first product, or a form that is gone."**
- Cause: the callbacks passed to `load()` live as long as the page. A closure over the first click's product, form or container is still what they see after the instance is reused for another product, or after the product markup was replaced.
- Rule: have the callbacks read a mutable "current product" that every open updates, and re-find the form and hidden fields from it before use (P12).

## Cart and line items

**P6. "Two different designs of the same product became one cart line and one design was lost."**
- Cause: the shop stacks identical product lines.
- Rule: give every personalized add its own line id or unique key. Keep quantity editable within one line.

**P7. "Custom data submitted with add-to-cart is not on the cart line."**
- Cause: most shops drop unknown form fields.
- Rule: explicitly copy the Printess fields into the line's own data at add-to-cart, and from cart line to order line at checkout. Test that they survive both steps.

**P8. "`priceRelevantFormFields` sometimes is a string, sometimes an object."**
- Cause: add-to-cart posts it as a JSON string from a hidden form field; server-side replace, reorder and resume write an object.
- Rule: the reader accepts both. Better: normalize to one type when writing.

**P9. "Editing a cart item lost data other extensions had put on the line" / "quantity reset."**
- Rule: to edit, **clone** the original line, keeping quantity and all other data. Then change the Printess fields and the variant, add the clone, and remove the original. Don't build a fresh line.

**P65. "Add to basket closed the editor, the page reloaded, and the cart is unchanged" — on simple products only.**
- Cause: the shop's form was submitted from script without a submitter (`form.requestSubmit()`, `form.submit()`). A submit only posts the name and value of the button that submitted it, and on many shops that button is the only thing naming the product: WooCommerce's simple product form has `<button type="submit" name="add-to-cart" value="<id>">`. Products with variants usually carry a hidden field instead, so a test on a variant product passes. The shop shows no error because, as far as it can tell, nobody asked to add anything.
- Rule: submit with the shop's own button as the submitter, `form.requestSubmit( button )`, or click it. Test add to basket on a product without variants as well as one with.

## Variants and form fields

**P10. "Variant sync works in English but not in German."**
- Cause: option names were taken in the visitor's language. Templates are built against the shop's **untranslated** (default-language) option names.
- Rule: build the option ↔ form-field map from default-language group and option names, whatever the visitor's language.

**P11. "Changing two options quickly in the editor ends up with only the second change."**
- Cause: the variant switch is async (look up the variant, then fetch its page). The second change read a DOM that the first switch had not updated yet.
- Rule: keep a JS-side record of the selection, and update it **synchronously before any await**. Guard every async response with a request counter and drop stale ones.

**P12. "After a variant switch, add to cart throws or writes nothing."**
- Cause: the product form was partly re-rendered, and the code still held references to detached DOM nodes.
- Rule: after any re-render, re-find the form, the hidden fields, the add-to-cart button and the product ids. **Never reload the page while the editor is open**, because the reload destroys it.

**P13. Collisions between an unrelated form field and a real option name.**
- These are **not guarded against, by design**. The template author must not name a form field and value like a real option unless a variant switch is intended. Don't add heuristics for it.

**P54. "The editor opens on the right variant, but changing it in the editor never switches the product."**
- Cause: `formFieldChangedCallback` only fires for form fields marked **Price Relevant** in the template. (The typings' doc comment calls the switch "Impact-Price"; in the Printess editor it is labelled **Price Relevant**, and `/template/formFields/list` reports it as `isPriceRelevant`.) `formFields` fills any field, so the shop → editor direction works and hides the problem.
- Rule: the template's option fields must be Price Relevant. `/template/formFields/list` returns `isPriceRelevant` per field: use it on the product screen to tell the merchant, per option, whether the editor will follow it, will not report changes, or has no such field at all.

**P56. "Preset customer values are always the guest fallback" — or worse, another visitor's.**
- Cause, the leak: resolving `customer.*` variables into the product page, which a full-page cache then serves to the next visitor (P30).
- Cause, the silent fallback: moving them to an API endpoint that authenticates with a token taken from the page. On a cached page that token belongs to somebody else, so the request runs as a guest.
- Rule: resolve personal values in a request the browser makes itself, authenticated by the session cookie alone, answered with `no-store`, taking no input and returning only the caller's own data (the same-origin policy keeps other sites from reading it). Put only a "needs customer data" flag in the page, and never let a slow or failing answer stop the editor opening — fall back to the row's fallback value.

**P58. "The colour field has no values, so the check says it is not a list — and a sync would delete the product's colours."**
- Cause: `/template/formFields/list` returns no `entries` for a field with `dataType: color` (a `textbox` control), although the editor offers the template's colours for it and the field reads, writes and reports changes (when Price Relevant) like any list.
- The colours are stored in the template (its named colours; the field's colour groups `cogr`, without groups the group "Buyer Colors"), but the public API does not return them: `/template/formFields/list` builds `entries` only from a field's own list, and only the internal `/template/load` carries the template's colours, which an integration should not depend on. In the browser they are in the running editor (its colour properties, `getAllProperties()` with kind `color`, ids `CO_<name>`), and a colour field reports the colour's **name** as its value with an empty label. So a product value spelled differently from the template's colour ("Gray green" vs "Grey green") silently never switches, and no back-office check can see it. Spell them identically, and log on the storefront when the editor reports a value for a known option that the product doesn't have.
- Rule: decide "is this a list" from `userInterface` and `dataType`, not from whether entries came back. List controls: `select-list`, `select-list+info`, `tab-list`, `image-list`, `image-list+caption`, `color-list`, `color`. For a list without entries, don't compare or warn about values, and when generating options from the template keep the product's own values rather than treating them as extras.

**P71. "The template check reports form fields as missing that the product page plainly has."**
- Cause: Printess has two template types that belong together. A **design** template names a **base** template, and the editor opens the *base* template with the design merged into it. Form fields meant for every product are put on the base template once, and every design template gets them through that merge. `/template/formFields/list` reads **one** template and resolves nothing: asked for the design template, it returns neither the base template's fields nor any hint that there is a base template.
- Rule: before comparing, ask `/template/details` for the template (`{templateName}`) and read `template.baseTemplate` from the answer — `null` when there is none. Read that template's form fields too and compare against both lists, the design template's own field winning where both define a name. Do the same wherever a form field name is offered to the merchant (preselected values, price rules), or the base template's fields are missing from those pickers as well.
- The stored name carries the version and where the template lives, and has to be stripped the way Printess strips it when it loads the template: remove `~draft`, `~published` and `~merged`, then a trailing `~gid`. Read the **published** version unless the name says `~draft`, because that is the version a shop opens. A `~gid` base template belongs to the global account, and `/template/formFields/list` resolves names in the account the token belongs to — it cannot read that one, so report it and keep the rest of the check rather than failing it.
- `template.tt` says which type a template is (`design`, `base`), but it does not have to be read: `baseTemplate` is only set on templates that have one.

**P57. Variant switching on a shop whose variant selection is client-side.**
- Some shops (WooCommerce, most headless storefronts) have no server-rendered page per variant: the product form holds every variant and a script picks one as options change.
- Build `formFields` in the browser when the editor opens: read the form's current option inputs and translate them through the option map. Server-rendered variant options would be stale the moment the shopper touches a select.
- Switch by setting the option inputs from the selection record (P11) and firing the shop's own change event once; let the shop's script resolve the variant, price and stock. Subscribe to its "variant found" and "no match" events **before** firing — many resolve synchronously inside the event.
- Give each switch its own listener. When the shop aborts its own previous lookup, two quick switches get a single answer; a shared listener lets one request tear down the other's.
- If the shopper finishes the design while a lookup is still running, wait for it before reading the variant id.

## Pricing

**P67. "A price rule never matches although the shopper chose that option."**
- Cause: the condition holds the entry's **label** ("75cm x 300cm"). `priceChangeCallback` reports a list field's **key** as its `value` (`DOCUMENT_SIZE: {value: "75x300", label: "75cm x 300cm"}`), and the stored line data is flattened from that same `value`.
- Rule: a condition on a list field compares against the entry **key**. Offer the template's entries as a picker that shows the label and stores the key.

**P68. "The surcharge was added twice", or "a quantity discount from another extension stopped working once a design was in the cart".**
- Cause: the shop calculates totals several times per request on the same product objects, and the surcharge was added to whatever price the object held — or, the fix for that, a price remembered at the first calculation was restored on every later one, overwriting a price another extension set in between (a quantity tier, say).
- Rule: remember what *you* last set on each object, and the surcharge in it. If the price is still exactly that, take the surcharge off before adding the new one; if it is anything else, someone else has priced the line since, and that price is the new base. Run after the common pricing extensions, before discounts.

**P14. "Price in cart differs from the price shown in the editor."**
- Rule: one calculator on the server, used by both the preview endpoint and the cart price. Never scrape a price from page text and never post a price from the browser.

**P15. "The price shown is outdated."**
- Rule: keep the latest `priceInfo` **immediately**, not debounced, so a quick add-to-cart has current values. Debounce only the display refresh (300 ms). Drop stale price responses using a request counter.

**P59. "The editor's price looks different from the product page's."**
- Cause 1: the amount was formatted with `Intl.NumberFormat( pageLanguage, { style: 'currency' } )`. Most shop systems make the price format a **setting** — symbol, its position, separators, number of decimals — and it need not match what the page language would write. Intl gives "€24.50" where the shop shows "24,50 €".
- Cause 2: formatting by hand with `toFixed`, which rounds the binary value: 1.005 becomes "1.00" where a server-side `number_format`-style formatter says "1.01". Prices with tax added land on such values.
- Rule: send the shop's own formatting rules to the page and format with those; `Intl` only as a fallback where the shop exposes none. Round by shifting the exponent (`Math.round( Number( x + 'e' + d ) )`), not by `toFixed` alone.
- `ui.refreshPriceDisplay` takes a finished string (`price`), optionally `oldPrice` (drawn crossed out) and `legalNotice` (drawn under the price) — a good home for a plain tax note, but not for one that embeds an amount, which goes stale on the next switch. Feature-detect it (P2). Present in the running editor as of 2026-09-28. **When** to call it is P60.

**P60. "The editor keeps showing its price as updating", or the price shown belongs to the previous variant.**
- Cause: `refreshPriceDisplay` was called on the shop's own schedule — when the editor opened, when it was reused, when the shop's variant lookup finished. The editor raises `priceChangeCallback` after the initial load, after every price-relevant change (most of a second after `formFieldChangedCallback`) and after a reuse, and from then on shows its price as updating **until it is answered**. A price sent at any other moment lands in the middle of that update and is replaced by the progress display; a price sent in reply to a *variant* event may answer for the wrong state.
- Rule: answer **every** `priceChangeCallback`, and refresh the display at no other time. Answer on the next task (`setTimeout( …, 0 )`), not inside the callback: the editor is still finishing the update that raised it. Answer even when nothing changed or no variant matches — silence leaves the progress display up. Keep `lastPriceInfo` synchronously as before (P15). The first callback can arrive before `load()` has returned the instance; wait for it.
- Rule: the callback carries **every** price-relevant field — it is the complete statement of the options the design stands for. Use it for the variant, and use it twice:
  1. **Price:** take the product form's current options, lay the editor's over them (matched through the option map with the step 04 rule: name or `uiLabel`, value or `label`), and resolve the variant from the shop's own variant data **locally** — ahead of the page, which may still be switching. Where the variant can only be resolved by a server round trip, wait for that switch and answer then; drop the answer if a newer callback has arrived.
  2. **Switch:** record those options (P11) and, where they differ from the form, switch the product page's variant controls to them (step 04). This catches changes `formFieldChangedCallback` never reports on its own, such as a reuse or a script-driven field.
- Keep `formFieldChangedCallback` as the **early** trigger of the same switch. The price callback arrives most of a second later, and a shopper who finishes the design inside that second must get the variant they chose; the add waits only for a switch that has been started. Recording an option the form already has must start nothing, so both callbacks can report the same change.
- The runtime field shape is `{ value, tag, label, length, type, uiLabel }`, keyed by the form field's name, which need not be the product's option name (`DOCUMENT_SIZE` with `uiLabel: "Size"`). See editor-api.md.
- Remember the resolved variant against the shop's **product form**, which owns it, not against your own button markup, of which a page can hold two.
- The same applies wherever the editor runs, including the cart line editor (step 05), where there is no product form: resolve the line's variant from its current options plus the editor's, with the same pure function.
- It also applies where nothing is priced at all, such as the merchant's editor on an order line (step 12): answer every callback with a fixed price (the one ordered), rather than leaving the callback out or unanswered.

## Cart editing

**P61. "Adding a design emptied the rest of my cart" — on an API request.**
- Cause: the shop created the cart during the API request, after the point at which it normally loads a cart's lines from the session, and from then on loads them lazily when asked. An add that did not happen to ask (WooCommerce's `add_to_cart()` asks only for products with managed stock) worked on an empty cart and saved it: the cart now held only the new line. A line lookup on the same unloaded cart finds nothing ("this design is no longer in your cart").
- Invisible to in-process tests, which build the cart in memory. It shows only over real HTTP with a real session cookie and a cart that already holds another line.
- Rule: in every API endpoint that touches the cart, make sure its lines are loaded from the session before reading or writing (WooCommerce: call `WC()->cart->get_cart()` after `wc_load_cart()`). Test the endpoint over HTTP with a pre-filled cart.

**P62. "Editing the design removed the line" or "…was refused although nothing changed".**
- Cause 1: the clone was added before the original was removed. With managed stock the shop counts the original against the stock, so a line holding the last units cannot be re-added.
- Cause 2: the original was removed first, the add was then refused (out of stock, a limit), and nothing put it back.
- Rule: take the original out, add the clone, and restore the snapshot if the add is refused, returning the shop's own reason. Take it out without the shop's user-facing removal (no "undo" notice, no removal events for other extensions), and put the clone at the original's position. If the clone's line id equals the original's, nothing changed: do nothing.

**P63. "The Edit design link works in our theme and nowhere else."**
- Cause: the link was injected into one theme's cart markup, or into a block's DOM by scraping and polling it.
- Rule: put it into the line's own metadata, which every rendering of a cart line prints: the classic cart, mini cart and checkout templates, themes and page builders that override them, and block or headless carts through the shop's API. Check what HTML that API allows (WooCommerce's Cart block keeps `a` with `href`, `class`, `title`, `target`, `rel`). Serve the edit page as a document of its own, not inside the theme.

## Merge templates and layout snippets

**P64. "Stored layout snippets show as unknown ids" — the label lookup returns nothing, without an error.**
- Cause: the stored reference (`sid~<id>` or `sid~<id>~gid`) was sent to `/layoutSnippets/loadbyid`. The endpoint wants the **bare** id and answers `200 []` to anything else.
- Rule: strip `sid~` and `~gid` before the lookup, and match the answers back by bare id, since a stored reference may lack a `~gid` the API now reports. The same lookup turns a pasted id into the right reference: ask it whether the snippet is global rather than asking the merchant.

**P66. "The merge picked the wrong document" or "the document picker offers names the merge cannot use".**
- Cause: `documentName` in a merge entry was taken to name a document of the product's template, the target. It names a document of the **incoming** template, the one being merged; empty means that template's primary document. `spreadIndex` is the one that refers to the target.
- Rule: fill the document picker from the row's own template, and reload it when that template changes. A layout snippet has no documents to choose from.
- To check that a merge happened, call `api.getAppliedLayouts()`: per document and spread it lists what was merged (`tn` template name, `dn` document name), layout snippets included. Merged frames are not form fields, so the form field getters show nothing.

## Photobooks

**P69. "The book ignores the page count we send" or "a book template opens with a handful of pages".**
- Cause 1: `initialFreestylePhotobookPages` sent through `adjustBook()`. It only takes effect as the `bookSettings` load parameter.
- Cause 2: a page count sent to a **Magic Photobook** as `bookInsidePages` / `setBookInsidePages()`. When the shopper chooses to design the book themselves, the Magic Photobook rebuilds it from its freestyle starting pages and ignores both; the price callback keeps reporting the rebuilt count.
- Cause 3: `bookSettings` sent to a **plain book template** (one with a variable `PAGE_COUNT`). Even `{initialFreestylePhotobookPages: 24}` alone made one open with 6 pages instead of the 24 from `bookInsidePages`.
- Cause 4: a count outside the template's minimum and maximum pages, which the editor clamps without a word.
- Rule: on first open, `bookSettings` (only for products declared Magic Photobooks) and `bookInsidePages` as load parameters; for a Magic Photobook, a starting count goes in as `initialFreestylePhotobookPages`. On reuse, `adjustBook()` then `setBookInsidePages()` after the template has loaded. Test both kinds of template, through the "design it yourself" path.

## Reorder

**P70. "The customer reordered and received a blank product."**
- Symptom: the shop's own "order again" / "buy again" puts a personalized product into the cart without its design. Nothing fails; the order is paid and produced (or not produced) as an ordinary product.
- Cause: shops rebuild the cart from an old order with their own code, which usually writes the lines directly instead of going through the add-to-cart path where the integration attaches the design (WooCommerce's "Order again" does exactly this). The hooks it does offer would let you copy the ordered save token onto the new line, which a new line must never reuse (step 11).
- Rule: keep personalized lines out of the shop's native reorder. Hide its button on orders that contain a design where you can, and then offer the plain lines of those orders a reorder action of their own; where you cannot (a theme's own button, a hand-typed address), refuse those lines in whatever validation the native reorder still runs, and tell the customer once where to reopen the design instead ("Reorder" / "Add to basket" on the order line). Let the plain lines through, and check the shop's own summary afterwards: it may now count the left-out designs as "unavailable".

## Cart

**P71. "Adding the same product twice gives two cart lines" after adding a timestamp to them.**
- Symptom: a feature that needs to know when each line was added (newest items first, say) stores the time on the line, and from then on identical products no longer merge into one line with a higher quantity.
- Cause: many shops derive a line's identity from its product, options **and the custom data attached when it is added**. A timestamp in that data makes every add unique.
- Rule: attach data that must not affect identity **after** the line's identity is computed (WooCommerce: `woocommerce_add_cart_item`, not `woocommerce_add_cart_item_data`), and make sure the shop's session keeps it. To order the cart, sort the shop's stored cart rather than one rendering of it, so every cart view, the checkout and the order agree; give lines added on one request the same time so linked lines (bundles) stay together; and let lines that are only changed (quantity, an edited design) keep theirs.

## Production and dropshipping

**P16. "Dropship product was produced without dropshipping."**
- Cause: variant products had an empty dropship setting that hid the parent's value.
- Rule: read **every** Printess product setting with variant → parent fallback, also on the server at production time.

**P17. "Production job rejected."**
- Cause: an empty or unknown `printSettingsTemplate` was sent.
- Rule: include it only when non-empty.

**P18. "All dropship addresses were lost."**
- Cause: `/dropshipData/save` returns a **bare number**, not an object.
- Rule: accept a number, `{id}` or `{dropshipDataId}`.

**P72. "The linked dropship order failed: the line count does not match", after a restart or a reorder.**
- Cause: linked dropship lines are grouped by `linkedOrderLineItemsId`. An id derived from the order alone is the same on every production of that order, so new lines join an old shipment whose `linkedOrderLineItems` count no longer fits.
- Rule: make the id unique per production run (shop, order, and the run's time), shared only by the lines produced together in that run.

**P73. "After the merchant edited the design, the order line shows print files of the old design", or a finished status for a line that should wait.**
- Cause: a merchant edit (step 12) resets the line, but the job started for the previous design is still running at Printess. Its callback arrives later and is applied to the line, which now holds a different design.
- Rule: clear the job id when the design is replaced, and apply a callback only when its `jobId` is the one stored on the line (step 09, acceptance test 8). Resetting does not stop the old job: anything it produces or ships still happens, so ask before editing a line that is in production.

**P74. "The dropshipper rejected the reproduction", or never shipped it, after "Restart production".**
- Cause: a restart sends the same `externalOrderId` (the shop's order number) again. Some dropshippers (SiteFlow is one) treat an order number they have already received as a duplicate and refuse it, or silently drop it.
- Rule: before producing a line that has reached a dropshipper again, offer a free **copy** of the order with a new number and produce the lines there (step 10, "Producing a dropship line again"). A copy keeps the number the dropshipper receives a real order in the shop, which customer service can find when the dropshipper asks about it; a made-up suffix on the same order would be a number the shop does not know.

**P19. "Dropship product definitions don't load (400)."**
- Rule: `/productDefinitions/load` needs the body `{}`, not `[]`.

**P20. "Print settings, themes or impositions list shows garbage."**
- Rule: `/user/settings/read` values are JSON **strings** and must be decoded a second time.

**P21. "The same order was produced twice."**
- Rule: set the status on the first handling. Only produce lines whose status is still empty. Payment events can fire more than once.

## Saved designs

**P22. Deleting or renaming someone else's design.**
- Cause: `shop/data/delete` and `shop/data/rename` only take a `sortKey`.
- Rule: first load the current customer's designs and verify the `sortKey` (or `saveToken`) is among them.

**P23. "Design saved before login doesn't show up in the account."**
- Cause: the editor auto-saved it anonymously, without a `shopUserId`.
- Rule: keep a pending record server-side, then after login re-save it with `saveTemplateToShop` (step 13).

**P24. "Update saved design" overwrote nothing.**
- Cause: there is no overwrite API.
- Rule: create the new saved design first, **then** delete the old `sortKey`. In this order, the design can't be lost halfway.

**P75. "The design is in the customer's saved designs twice" after logging in to save.**
- Cause: the resume page re-saves the pending design under the account (P23) every time it loads, and a reload or a back-and-forward loads it again.
- Rule: mark the pending record as resumed when the page that re-saves it is served, and re-save only a record that is not marked yet. The editor stays open, so a re-save that failed can still be done with the editor's own Save.

**P76. "A customer saw another customer's saved designs."**
- Cause: `shopUserId` was guessable (the shop's own customer number), and the shop token every product page carries is enough to call `shop/products/load` and `shop/data/load` for any `shopUserId`.
- Rule: random, stored, never derived (step 13). And never print it into a page a full-page cache can hand to someone else: fetch it from an uncached endpoint when the editor opens (P30).

## SlimUi

**P25. "Preview replaced the wrong gallery image."**
- Cause: carousel sliders **clone** slides, so the nth DOM node is not product image n.
- Rule: tag every gallery image with its index, keyed by the original media URL. Include thumbnails, zoom views and future clones. Look images up by that tag, never by position.

**P26. "Preview flips back to the product photo when zooming."**
- Cause: responsive `srcset`, `<source>`, `data-src` and `data-srcset` still point at the original image, and lazy or zoom loaders copy them back.
- Rule: remove them when you set the preview `src`.

**P27. "Changing an option in SlimUi reloads the page and destroys SlimUi."**
- Cause: a native `change` event on the hidden variant selector triggered the shop's own variant navigation.
- Rule: mirror the selection onto the hidden inputs by setting `.checked` or `.value` **without dispatching events**. Don't re-render the DOM that contains SlimUi.

**P28. "Only the first page of a front/back product shows a preview."**
- Cause: `renderPreviewImageCallback` only delivers the current page.
- Rule: fetch the other pages with `getPreviewImageInfo(previewIndex, pageIndex)`.

**P29. "SlimUi renders blurry or at a size of zero."**
- Rule: the mandatory preview elements must have a real size off-screen, not `display:none`.

**P77. "SlimUi does not switch the variant", or "a price rule on the headline never applies", although the shopper changed it.**
- Cause: SlimUi's `formFieldChangedCallback` fires only for form fields marked **Price Relevant** in the template, exactly like the full editor's. Everything else changes silently.
- Rule: variant option fields must be Price Relevant (the back office should say so, as in step 04). For the rest, read every value with `slimApi.getFormFields()` — present at runtime, missing from the typings (P2), so feature-detect it — on every `renderPreviewImageCallback` (which does fire for every change) and once more before `createSaveToken()`. Its values are the template's keys, which is what price rules compare (P67).

**P78. "Pressing Enter in SlimUi added the product without a design."**
- Cause: SlimUi mounted inside the add-to-cart form. Enter in a text input submits the form, and a shop that does not refuse a personalizable product without a design adds it plain.
- Rule: swallow Enter on inputs inside SlimUi's container (or mount it outside the form). Only your add button adds.

**P79. "SlimUi opened, but add to basket says no variant is chosen."**
- Cause: nothing was selected when the page loaded, and SlimUi does not report the values it starts with. `getFormFields()` gives keys, which do not match options named by their labels.
- Rule: before loading SlimUi, if the selection resolves to no variant, select the first variant the shop sells (on the hidden selector, without events) and pass its options as `formFields`. SlimUi then starts on a sellable variant and reports every change from there.

## Environment and testing

**P30. "A saved setting has no effect on the storefront."**
- Cause: a full-page cache (reverse proxy, page cache plugin, CDN) is serving an old page.
- Diagnose: compare the page with and without a random `?cb=` query parameter. A non-zero `Age:` response header is the tell.
- Rule: purge the page cache. Tell merchants that product setting changes can take a few minutes.

**P31. "New product settings don't appear after deploying the update."**
- Cause: schema, attribute or field creation ran only in the install routine, and existing installations only run the update routine.
- Rule: make every schema or field change idempotent and run it on **update** as well (and bump the version, if your shop requires it).
- **The part that bites:** several platforms give you no reliable "on update" event at all. WordPress does not fire its activation hook when a plugin is updated — the updater deactivates the old copy silently, swaps the files and brings it back — and the same is true of a directory copied over FTP or a restored backup. So "run it on update" has to mean **gate the routine on a stored version number and check it from the normal boot path**, on every request, not on an install or activation event. The guard is one cached read; the event you were relying on may never arrive.
- Do not flush routing or rewrite caches inside that routine: at install time your own routes are usually not registered yet, so the flush writes a cache without them. Set a flag and flush on a later hook.
- **Migrations should be an optimisation, never a prerequisite.** If the new version also *reads* the old location when it has no value of its own, a migration that has not run yet cannot break the shop.

**P32. "Admin change is not visible."**
- Cause: a single-page-app back office keeps the old JS bundle.
- Rule: after rebuilding admin assets, hard-refresh the admin tab.

**P33. "The real shop token was gone after testing."**
- Cause: a test set a setting to a dummy value, then "restored" it to empty.
- Rule: when test-writing settings, read and store the real current value first, then restore **that value**.

**P34. "The production test only proves that errors work."**
- Cause: a fake save token only yields "template not found".
- Rule: use a **real template name** from a configured product as the save token for live production tests. Don't live-test dropshipping with a real product definition unless you really intend to ship.

## Languages, themes and settings that do not apply

**P35. "The editor language setting has no effect for Brazilian Portuguese."**
- Cause: the translation key was validated against `/^[a-z]{2}$/`. The editor's identifier list
  includes `pt-BR`, `pt-PT`, `zh-Hans`, `zh-Hant`, `en-GB` and `en-US`, so a two-letter test turns
  every regional variant into "no language set".
- Rule: validate against the editor's identifier list, not a pattern. Accept an underscore where the
  identifier uses a hyphen, because several shop systems write locales that way (`pt_BR`). Offer the
  merchant's own translations from `/user/translations/load` first, then the rest of the list.

**P36. "There is no API for editor themes, so the theme has to be a text field."**
- Cause: looking only at the OpenAPI spec. `/user/settings/read` with `{"keys":["bcui-all-themes"]}`
  returns them, double-encoded like every other value from that endpoint.
- Rule: check `/user/settings/read` before concluding that account data is not available. An empty
  themes list still means `DEFAULT` exists; it is built in and not reported.

**P37. "A global setting that does nothing, shipped because the reference integration had it."**
- Cause: copying "per-language product settings" into a shop whose custom fields are not
  language-scoped. In Shopware the setting is necessary; in WooCommerce post meta is not translated,
  and multilingual plugins duplicate the product as a separate post, which a variant-to-parent
  resolver already follows.
- Rule: before porting a setting, check whether the problem it solves exists on the target platform.
  A switch that does nothing is worse than no switch: merchants toggle it when something is wrong and
  then trust the result.

## Back-office screens over a previous version's data

**P38. "The upgrade wiped every product's configuration."**
- Symptom: after installing the new version, the back-office product screen shows empty Printess
  fields on every existing product, while the storefront still personalizes them correctly.
- Cause: the new version owns new keys and falls back to the old ones **on read** — but only in
  the storefront resolver. The back-office screen read the new key directly, which is empty until
  someone saves the product under the new version.
- Why it is worse than a display bug: the merchant then saves that product for an unrelated
  reason and the empty field overwrites a working configuration. The failure arrives later, on a
  different screen, with no obvious cause.
- Rule: **the edit screen reads through the same fallback as the storefront.** A value the shop is
  using and the merchant cannot see in the field that claims to hold it is a data-loss bug waiting
  for the next save. Do not paper over it with a status line showing the real value next to the
  empty field: that puts the value somewhere it cannot be edited and still loses it on save.
- The reader for an edit screen is not the reader for the storefront, and the difference matters:
  - storefront, production and pricing walk variant → parent and apply your extension filters;
  - an edit screen shows the value stored **on that record only** — legacy keys included, but no
    parent walk and no filters.
  A variant field showing its parent's value claims an override that does not exist and creates
  one on the next save.
- Make the legacy declaration **exhaustive**: list every setting, including those with no old
  counterpart, each with a note saying why it has nothing to inherit. Then adding a setting
  without deciding what the old version called it is a visible omission, not a silent loss of
  history. Assert it with a test that compares the declaration against the key list.
- Expect shapes to differ, not just names. Real examples from one plugin: a value sometimes stored
  as `{key: value}` instead of the bare value, three numbered fields collapsing into one list, and
  sentinel numbers (`-1`, `0`) standing for modes. Convert on read, in one place, and share that
  conversion with the settings importer — a per-product override that reads `-1` differently from
  the shop default ships the wrong way round.
- Not everything old should be inherited automatically. A free-text field the new version replaces
  with a validated picker carries the merchant's typos across with it; migrate that one
  deliberately, in the step that builds the picker.

**P39. "There is nothing where I can type the name."**
- Symptom: a template picker's help text promises that a name not yet in the list can be typed,
  and the merchant cannot find anywhere to type it.
- Cause: the control did support it — an unmatched search term was accepted on Enter — but there
  was no visible target: the list said nothing matched, there was no row to click, and no reason
  to believe a key would do anything. With a "no selection" entry pinned to the top of the list,
  Enter usually selected *that*, so the one merchant who guessed the gesture got their field
  cleared.
- Rule: an alternative path through a control needs a visible target. Offer the typed term as an
  ordinary row at the top of the list — *Use "Name"* — clickable and reachable with the arrow keys
  like any other entry. One code path, no hidden gesture.
- Two details that only appear once it is real: the clear entry has to step aside while a term is
  being typed, or it catches the Enter; and the row must carry the **raw** term, not the lowercased
  one the filter compares against, or every custom name is silently downcased.
- A help text that describes a gesture is a sign the affordance is missing. Build the affordance.

**P40. "Our own control works, but the shop never noticed the merchant used it."**
- Symptom: a custom back-office control (a searchable picker replacing a text field) renders and
  behaves correctly, but the host screen's *Save* button stays disabled and the value is discarded.
- Cause: host screens watch **form events on form controls**. WooCommerce's variations metabox, for
  one, enables saving from a delegated `change`/`input` handler bound to form elements inside a row.
  A custom element is not a form element, and assigning to a hidden input's `value` from script
  dispatches no event at all.
- Rule: a control that stands in for a form field must dispatch a **native, bubbling `change` from
  the element that carries the value** — the hidden input, not the wrapper. Emit your own richer
  event as well if you have one, but never instead.
- Two more traps in the same place, if the host renders that form over AJAX:
  - **Re-bind after every swap.** Custom elements upgrade by themselves when inserted, so the
    control appears — but whatever your script attached at page load (the data loader, usually) was
    never attached to rows that arrived later. Hook the host's own "rows loaded / added / saved"
    events and make the binder idempotent so re-running it over the whole container is free.
  - **Clean up on removal.** Such a form is usually replaced wholesale on every load, save and page
    change. An element removed while its popup is open leaves a document-level listener and a
    pending timer behind.
- And where a label points at your control: put the id on the fallback input so the label works
  before your script runs, then move it to **the element**, not to the button it renders. Code that
  looks a field up by id goes on to read `.value` and listen for `change`; a button answers neither.
- Finally, check the container for `overflow: hidden` before assuming an absolutely positioned
  popup will be visible.

**P41. "The personalize button is there, the script is there, and clicking it does nothing."**
- Symptom: the button renders, the integration's JavaScript file is in the page, no meaningful
  console error — and the editor never opens.
- Cause: the configuration that the script needs was attached to the script handle *after* the
  platform had decided what was registered. On WordPress block themes the product template renders
  **before** the asset-registration hook, and the two calls fail differently: enqueueing an unknown
  handle still resolves later (so the file loads), while attaching inline data to an unregistered
  handle is silently discarded (so the configuration never appears).
- Rule: register assets at the earliest general-purpose hook your platform offers, not at the one
  the documentation recommends for enqueueing, and make the registration idempotent so the render
  path can call it itself. More generally: **"the file is in the page" is not evidence that the
  configuration attached to it arrived.** Check for the configuration, not the script tag.

**P42. "The personalize button should replace add to cart, not sit next to it."**
- Symptom: two buttons on a personalizable product. The shopper can click the shop's own one and
  add an unpersonalized line.
- Cause: hiding the shop's button in script. It runs after paint, so both are briefly visible and
  clickable, and it depends on finding the add-to-cart form in a DOM the theme controls.
- Rule: do the swap in **CSS, from markup the server already emits**, so it has happened before the
  page is painted. Prefer a rule scoped by the relationship between your markup and the button —
  your button is rendered inside the form, just before theirs, so a sibling selector reaches it —
  over a page-level class, which goes stale when a theme renders two product forms. Keep the
  script version only as a fallback for layouts the selector cannot reach.
- Style your button with **the platform's own helper for theme button classes**, not a copied class
  list: WooCommerce has `wc_wp_theme_get_element_class_name( 'button' )`, and other platforms have
  an equivalent. A hard-coded list matches the theme you tested and no other. Do not also copy the
  class that *identifies* the real add-to-cart button, or your button matches your own hide rule.
- **Do not offer to personalize something that cannot be bought.** Designing for ten minutes and
  then being told the product is sold out is worse than never being offered it. Where the shop can
  answer this on the server (a simple product), render nothing. Where it depends on a choice the
  shopper has not made yet (a variant), start inactive and follow the platform's own variant events
  — WooCommerce's `found_variation` already carries `is_purchasable` and `is_in_stock`.
- The rule in one line: **the personalize button replaces add to cart exactly when the current
  product or variant has a template and can actually be bought.**

**P43. "Our button is on the wrong side of the quantity field and the row looks broken."**
- Symptom: the personalize button renders in the product form but in the wrong position, and the
  quantity selector next to it changes height or drops onto its own line.
- Cause 1 — **the hook that sounds right is not the right slot.** WooCommerce's
  `woocommerce_before_add_to_cart_button` fires *before the quantity input*, not immediately before
  the button; the slot next to the button is `woocommerce_after_add_to_cart_quantity`. Expect the
  same trap on any platform: read the template rather than the hook name, and confirm the order.
- Cause 2 — **a wrapper element with a box of its own.** Product rows are often laid out with
  floats (WooCommerce floats `.button` inside the add-to-cart form). A block-level wrapper around
  your button lets the float escape it, collapses the wrapper to zero height and pushes the
  quantity field out of the row. `display: contents` on the wrapper removes its box while keeping
  it in the DOM, so your button is laid out exactly like the button it replaces.
- Rule: a control that stands in for one of the shop's own controls renders **in that control's
  slot** and adds **no box** of its own. Check whether the surrounding layout is floats or flex — a
  wrapper is fatal to a float layout in a way it is not to a flex one.
- If you hide the shop's button with a sibling selector, note that block-based renderers may splice
  extension output *after* their own content, reversing the order. That needs `:has()`, and it must
  be **its own rule**: one unsupported selector invalidates an entire comma-separated list, so an
  older browser would lose the working rules along with it.

**P44. "Saving the design fails every time, from a route that works when tested directly."**
- Symptom: the endpoint that receives the finished design always refuses, although the same code
  works when called from a script.
- Cause: many shop platforms do not build a shopper session or a cart for API requests, because
  those are assumed to be server-to-server. WooCommerce is explicit about it — its
  `is_request( 'frontend' )` check excludes REST — so `WC()->session` and `WC()->cart` are null in a
  plugin's own REST route.
- Rule: a storefront endpoint that touches the cart or the session must **establish them itself**,
  with the platform's own idempotent helper (`wc_load_cart()` in WooCommerce), at the start of each
  route rather than once at bootstrap.
- The follow-on trap: **writing to a session does not necessarily give the browser a session
  cookie.** A guest who has not got one yet gets their data written under an id they never learn,
  and the very next request — the add to basket — arrives as a different session with the design
  gone. Ask for the cookie explicitly at the point you store something a later request must find.
- And a testing rule worth more than either: **a test that sets up the context it is meant to be
  testing proves nothing about that context.** Every one of our cart tests loaded the cart in its
  own setup, so none of them could see this. Write at least one harness that reproduces the request
  type for real and *asserts the missing precondition* before exercising the code.

**P45. "The test suite passed, and the live shop was left with invented settings."**
- Symptom: a harness that snapshots real settings, writes test values and restores them at the end
  leaves them behind whenever anything goes wrong before the end. The next run then snapshots the
  polluted values as if they were real, and its failures look like code bugs.
- Rule: **restore from a shutdown handler, not from the end of the script.** A fatal, an uncaught
  exception and an early exit all skip the tail; none of them skip a shutdown handler.
- **Record whether a setting existed, not only its value.** Restoring an absent setting to an empty
  string leaves a row that looks like a deliberate choice — and for a product setting that is the
  difference between "inherit from the parent" and "explicitly nothing".
- Set the values a test depends on at its start rather than assuming the shop's state, register
  throwaway records for cleanup as you create them, and prefer intercepting the platform's HTTP
  seam over replacing your API client, so the client's own encoding and error handling stay under
  test.
- If it does happen: on most databases the row ids are monotonic, so a row whose id equals the
  table's maximum was created last. That is often enough to prove a value did not exist before, and
  therefore that restoring means **deleting** rather than writing an empty value.

**P46. "The theme diagnostic said it would work, and it didn't."**
- Symptom: a back-office report tells the merchant which add-to-cart path a product page will use,
  and the page then does something else.
- Cause: the server cannot know. Where an integration chooses its path from the DOM the theme
  actually produced — and on a variant product, from a choice the shopper has not made yet — a
  server-side report can only guess.
- Rule: a diagnostic that overstates what it knows is worse than no diagnostic, because the
  merchant acts on it. Report what the server genuinely knows (the active theme, the hook your
  button renders on, the selectors you will try, the configured override, and per product whether
  a button can appear at all), and say plainly where the real decision is visible — a storefront
  log line is enough.
- Related: **do not read another system's feature flag by invoking its filter or event.** That runs
  every other listener's callback for the sake of a read-only report. Ask whether anything has
  hooked it instead; "something on this site is deciding" is the actionable fact either way.
- Keep the override itself a **global** setting. It describes the theme, not a product, and a
  per-product copy of it is a support burden with no use.

**P47. "The settings page told me to switch something on, and it wasn't there."**
- Symptom: help text in the back office refers to another setting by position — "below", "above",
  "on this page" — and a later reorganisation moves one of them. Nothing fails; the sentence just
  becomes false, and the person who discovers it is a merchant who is already stuck.
- Rule: **never refer to a setting by position. Name it and link to it**, and assert the link in a
  test. Copy in a settings UI goes stale exactly like code, and it is the only part nothing checks.
- Write the instruction for the person who needs it. "Look at the console" is jargon most
  merchants do not have; say which key opens the browser's developer tools **on both Windows and a
  Mac**, and which tab to look at. A Mac user who presses F12 and sees nothing concludes the
  feature is broken, not that the instruction was incomplete.
- Related, and worth doing once for the whole integration: **say what your debug switch actually
  logs.** A toggle with undocumented scope gets switched on in a live shop and left there. State
  the kinds of line it adds, whether errors are logged regardless of it, and — most importantly —
  that tokens and request bodies are never written. A merchant cannot make that decision without
  that sentence, and the honest answer is also a good reason to design the logging that way.

**P48. A diagnostic that says "it depends" when it could have counted.**
- Symptom: a back-office report classifies a variant product as "depends on the variant", and the
  merchant knows perfectly well it does not — the template is set once on the parent and every
  variant inherits it.
- Cause: classifying by *type* instead of answering the question. Whether each variant resolves to
  a template follows from the same parent fallback the storefront uses, and whether it can be
  bought is a property the shop already holds. Both were knowable; the code did not ask.
- Rule: in a diagnostic, **"it depends" must be a measured answer, not a category**. Count it —
  "shows for all 15 variants", "for 12 of 15", "no variant can show it" — and report separately how
  many variants carry a setting **of their own**, which is what a merchant needs before editing the
  parent's.
- Where the count genuinely is out of reach, bound it and say so ("too many variants to check from
  here") rather than reporting a number that covers only part of the catalogue.
- The general shape: when a report is about to say something vague, check whether the vagueness is
  in the domain or only in your code.

**P49. "Checkout takes a minute" — measure before blaming the integration.**
- Symptom: placing an order, or moving one to a paid status, takes about a minute. The production
  call happens on exactly those events, so it looks like the obvious culprit.
- On the shop this was found on it was **not** the integration: the order email went to a dead
  placeholder address and the host's mail transport spent sixty seconds failing to deliver it. The
  production hook took 0.00s.
- Rule: profile the **whole request** — every callback on the status-transition hooks and every
  outbound HTTP call with its duration — and read where the gap is. Timing only your own code shows
  everything green and proves nothing.
- Two things to check first on any shop reporting this: the store's email addresses actually
  receive mail, and the mail transport does not block. Most shop systems send order mail
  synchronously, so a slow transport is charged to whoever pressed the button — and it looks
  exactly like whatever extension was installed most recently.

**P50. Never send to production inside the request that triggered it.**
- Symptom: checkout waits for the production call. Even when it is quick, the shopper is waiting on
  a rendering service for an answer they cannot act on; when it is not quick, they see a minute of
  spinner and may reload — which on some shops re-submits the order.
- Rule: hand production to the platform's background queue (Action Scheduler in WooCommerce, the
  message queue in Shopware, a job in most others). Deduplicate on enqueue as well as guarding on
  status, because payment events repeat and two queue runners can overlap. Fall back to running
  inline if the queue is unavailable — a slow checkout is bad, an order that never produces is worse.

**P51. "Empty" must not mean "not done yet" in code that spends money.**
- Symptom: after switching from an older integration, orders that the old version already produced
  are produced again, and the merchant is billed twice.
- Cause: the idempotency guard reads a status field the **new** version introduced. Every record
  written by the old version has it empty, which the guard reads as "never handled".
- Rule: when a new version owns a new status field, decide explicitly what the old version's records
  mean and read *their* keys — here, an existing job id means "in production" and an existing result
  means "finished". Check this before the first merchant switches, not after: the orders at risk are
  exactly the ones in flight at that moment.

**P52. "The order says produced, but there are no print files."**
- Symptom: an order produced by a previous version of the integration shows a completed status and
  an empty file list. The merchant concludes the files are gone and re-produces the job — and pays
  for it again.
- Cause: the new version reads the result in its own format. The old one very likely stored
  something else under the same key: a JSON **string** rather than an object, the whole callback
  payload rather than the extracted files, and Printess's own `r` and `p` rather than your names.
- Rule: when taking over another version's records, read **their** format. Accept every shape that
  key has ever held; it costs a few lines and it is the difference between a working migration and
  a support queue.
- Check what the old version did with **failures**, not only successes. If it stored failed jobs in
  the same place, then "a result exists" does not mean "it worked", and any status you infer from
  presence alone will report failures as successes. Look inside: files present means produced, none
  means failed.
- And take the old version's failure text with it. It usually kept the reason somewhere, even
  without a dedicated field — `failureDetails` in a stored payload here. "Production failed" sends a
  merchant to support; "Production failed: the template could not be rendered" sends them to the
  template.

## Replacing an integration that is already live

**P80. "After the new integration was installed, orders already in production never finished."**
- Cause: the old integration had given Printess callback URLs for every job in flight, and the new one registered its own routes only. Printess calls the URL it was given; there is no way to change it afterwards.
- Rule: keep **every** URL the old integration ever handed to Printess answering — production finished, dropship status, external approval — for as long as a job started under it can still call back. The new code also has to read the old order-line data shapes those callbacks write. Do the same in reverse if the shop can switch back.

**P81. "The rewrite is not a drop-in replacement, and nobody could say exactly where."**
- Cause: the old integration's behaviour was known from memory and its code. It was never written down, and quirks that merchants rely on are invisible in a code review: a default that is not the value used, a sentinel id that means "dropship", a payload field a template binds to.
- Rule: before replacing or cleaning up a live integration, **record what it actually does**: production request bodies, order-line data, cart data, callback handling, rendered markup, the add-to-cart round trip. Use a characterization harness that runs the old code in isolation with every outgoing request answered locally. Compare the old and the new against those recordings, and decide each difference on purpose. Keep the recordings, because they are also the regression test for any cleanup of the old code.

**P82. "The order screen went blank whenever Printess could not be reached."**
- Cause: the admin order screen asked Printess for each line's save-token expiry while rendering, and an exception from a failed request (network error, blocked outbound HTTP, an expired service token) went uncaught all the way up. A test setup that stubs every Printess request never sees it, because the stub always answers.
- Rule: every Printess call made **while a page renders** (order screen, product page, cart, account pages) has a timeout, catches every failure, and renders the page without that piece of data, with a notice at most. Run at least one test with outgoing HTTP blocked instead of stubbed.

**P83. "The update passed testing and still broke on a shop."**
- Cause: the test copied the new files over the old ones. A shop system's real update paths differ from that and from each other. One replaces the whole folder. Another runs in a background job with no admin session. A manual upload leaves the old files in place. Then there is the merchant rolling back. Each path has its own way to fail: a deactivated module, a missing file in the moment the folder is swapped, a scheduled job the old version cannot run.
- Rule: before releasing an update of a live integration, install the **old package** on a throwaway shop with realistic data and update it to the new package along **every** update path the shop system offers, then roll back. After each path, check that the integration is still active, that settings, product data, order-line data and saved designs are unchanged, and that the pages it touches load without errors. Keep the test, because the next release needs it again.

**P84. "The cart block showed no items and no totals after a design was edited."**
- Cause: a hint for the shopper ("This item was edited") was printed with `echo` from inside the hook that supplies a cart line's data. On a classic page the HTML lands somewhere in the cart; in the shop's JSON cart API it lands in front of the JSON, and every client that parses that response (cart block, mini-cart, headless storefronts) gets nothing.
- Rule: hooks and filters that return data never print. A note for a cart line is returned as one more key/value entry of the line's data, so each cart, page-rendered or API-driven, displays it its own way.

**P85. "Design saving is switched on in the shop, but the editor shows no Save button."**
- Cause: the editor has two saving modes. (1) **Template buttons:** Save and Load buttons switched on in each template's settings in Printess; the shop only receives the save callback. Version 1 of the WooCommerce plugin works this way, so a template without those buttons shows none. (2) **Shop saving:** the editor adds Save and Load by itself when the integration passes the shop callbacks of step 13 (`shopUserId`, `shopLoginCallback`, `getShopDataCallback` and the rest), whatever the template says.
- Rule: build step 13's shop saving, which works for every template. When an integration relies on the template buttons instead, say so next to its saving setting: the templates in use need Save and Load enabled.

**P86. "The rewrite went out as an update, and every shop was on it the same day."**
- Cause: the only channel to existing shops is an update of the module they already have. Replacing the old code with the new moves every shop at once onto code never tested with its data, and the only way back is a downgrade. Porting the new code into the old one piece by piece is worse: every release ships a mix of the two that nobody has tested.
- Rule: ship both in the same module. Keep the old code frozen as a *legacy engine*, put the new one beside it, and run **exactly one per request**, chosen per shop and stored. Decide at the first point where the shop system loads the module, before either engine registers anything; the shop system's other modules may not be loaded yet, so read what you need from their files rather than their APIs. When no choice is stored yet, resolve it once from the old integration's footprint (its credentials, products configured for it) and store it at once, so it never flips by itself: shops that used the old integration stay on it until the merchant switches, fresh installs start on the new one. Keep the module's identity (entry file, asset URLs), offer a way to force an engine outside the admin (a configuration constant) for when the admin itself fails, and never let one engine delete the other's data. Test both starting points: the update from the last old release must stay on the old engine, a fresh install must start on the new one.

**P87. "After switching back to the old integration, its order screen crashed and the products looked unconfigured."**
- Cause: while the new integration ran, it stored order data under the old keys in its own shapes (a structured array where the old code expected a JSON string or a bare id), and it kept its product and shop settings under its own keys only. The old code read the old keys and found shapes it could not parse, or nothing at all.
- Rule: while two integrations can take turns on one shop, every key both of them read keeps the **old shape**; whatever the new one needs beyond that goes under keys of its own. Settings move **at the moment of switching**, in both directions, and only where a value differs: list the differences first, let the merchant confirm, never write an empty value, never delete, and keep what was overwritten. Test the round trip: old → new → change something → old, and check that the old integration renders every order and product the new one touched.

**P88. "The saved designs we moved to Printess vanished after a month."**
- Cause: an entry in Printess's saved designs (`shop/data/*`, created by `api.saveTemplateToShop`) always lives 30 days from when it was saved. The parameter type has an `expiresOn`, but it is only what `shop/data/load` reports; a value passed on save is ignored, and `/savetoken/lifetime/extend` lengthens the token, not the entry. A shop system that kept saved designs itself, often for a year, loses most of each design's remaining life if they are re-registered at Printess.
- Rule: do not migrate saved designs that live longer than 30 days into Printess's saved designs. Show them from where they are, read-only, until their own expiry, open them in the editor from there, and let a new save in the editor create the Printess entry. Tell customers the expiry date of each list.

**P89. "The product's 'page after add to cart' works on one theme and not on another."**
- Cause: the shop system's own "after add" redirect only runs on a full form post. The same add arrives over AJAX when a theme submits the form in the background, and through the shop's cart API (or the integration's own endpoint) where there is no usable form. Then nobody redirects and the shopper stays on the product page. The old workaround, navigating on a timer after submitting the form, races the real post: it can cancel it, losing the design.
- Rule: send the shopper on from the server for a form post. For every other way in, navigate in the browser **after the add has succeeded**: when the cart API call or the endpoint resolves, or when the shop system announces an AJAX add (its "added to cart" event). Never navigate on a timer. Keep exceptions (an edited cart line, a reopened saved design going to the cart) on the server as a posted marker, so a page from the old integration that still sends it is honoured too.

**P90. "The dropshipper's mail shows order id 0", or no order number at all.**
- Cause: the dropshipper learns the shop's order number only from `dropship.data.shopOrderId`. Without it there is none. With `callbackType: 3` the email dropshipper instead reads the callback payload as WooCommerce's and takes its numeric `orderId`; a payload without one (URL and nonce only) gave `0`, and that `0` also hid `data.shopOrderId` (fixed in the backend on 2026-11-11: the payload's id now only counts when above 0).
- Rule: always send `data.shopOrderId` with the order number the merchant knows, with a suffix where step 09 requires one. With callback type 3, either put a numeric `orderId` into the payload or make sure the backend fix is live before relying on the mail showing `data.shopOrderId`.

**P91. "The merchant switched the price in the editor off, and now the editor shows the price as updating forever."**
- Cause: the obvious way to hide the price, never calling `ui.refreshPriceDisplay`, collides with P60: the editor shows its price as updating after every `priceChangeCallback` until it is answered. The panel UI has its own switch for the price block instead, the panel setting `pricing` (`show` | `hide`). `ui.writeSetting` and the key are in the typings; the values are not (they are in the editor's `BcPanelBasket`). Hidden, the block takes the product name and the legal notice with it. Separately: the block's title is the **template's** title unless the refresh carries a `productName`.
- Rule: keep answering every price callback, and hide the block with `ui.writeSetting( 'pricing', 'hide' )` (feature-detected, P2) before the answer. Do not write `show` when the price is wanted: a theme in the Printess account may hide it on purpose. Send `productName` only when the shop wants its product's name instead of the template's title.

**P92. "The setting is unticked, saved, and after reloading it is ticked again."**
- Cause: a shop system that stores `false` as an empty string (WordPress does) and a settings layer that reads an empty string as "nothing stored, use the fallback" (the old integration's value, then the default). A box that is on by default can never be switched off. The same reading loses the **old** integration's "off" when its unchecked boxes are stored as empty strings too, and some old options mean the opposite when they were never saved at all.
- Rule: store booleans as two non-empty values (`1`/`0`). When reading the old integration's options, read each the way the old code read it, written down once per option (its default when unsaved, which values count as on, which stored value is merely its default), and use that one reading for the fallback, the import, the pre-flight check and the switch back.

**P93. "The customer's photo from their profile never shows up in the design", or only on the live shop.**
- Cause: an image address passed as a form field value is just text to the editor; the image has to be put into the editor first. There are two ways, and they fail differently. `api.uploadImage( file, null, false )` takes a `File` the browser downloaded: it works for the shop's own images, also on a shop that is not public, but the browser may not read an image on another site without CORS. It is commented out of the typings yet still in the running editor (P2: check at runtime). `api.importImageFromUrl( url, false )` lets Printess's backend fetch the address: no CORS, but the address must be reachable from the internet (not a staging or local shop), and the image may come back without a name (use its `id` then).
- Rule: after the template has loaded (and after every reuse), for each preset form field whose value is an `http(s)` image address, download it in the browser and `uploadImage` it, fall back to `importImageFromUrl`, then `setFormFieldValue( field, image.name )`. One field at a time, each with its own image; a failure leaves the field alone. Only when the design starts from the template: a design opened from a save token is the shopper's and keeps its images. Recognise the type by the file name's last extension (`png`, `jpg`, `jpeg`, `gif`, `webp`, `svg`, `heic`, `heif`). Where the shop system stores images as attachments (an id or an object), send their URL.

**P94. "The shop charges 16 prints, and the printer printed 256", or the shop charges 3 for 16 prints.**
- Cause: a table form field used as the data source can have a column `circulation`. Printess's renderer repeats each row that many times in the **one** output PDF (0 or less: not at all; no number: once), and only for a column with exactly that name. The editor reports `printedRecordsCount` (its own count, which treats 0 as 1) and `pureRecordsCount` (the rows). A shop that makes the count the line quantity and also sends the quantity as production `copies` prints count × count; a shop that charges by rows undercharges.
- Rule: keep the cart quantity as "sets", charge (unit price + surcharges) × prints, and send production `copies` = the quantity. Count the prints on the server from the saved design, `/template/formFields` with the save token as `templateName` (service token; it returns the design's form fields with their current values), not from what the browser says; use the renderer's rule. In the editor, read the table live with `api.getFormFieldValue( name )` (rows, or their JSON) to show the price; The column is always `circulation`: don't make it a setting (another column would change the price but not the PDF). `/template/formFields/list` has no table column definitions, so check for a `circulation` key in the table's default rows and warn when it is missing (an empty default table has nothing to check).

**P95. "I assigned a template, built the product options from it, and my changes were gone."**
- Cause: a back-office action on the product screen that saves on the server and then reloads the page (building options and variations from the template does, because the shop's own option panels only show what they were rendered with) throws away everything in the form not saved yet. A note inside the action's dialog is not read. Worse, such an action often reads the template from the unsaved field, so it worked with an assignment that is then lost.
- Rule: before such an action starts, check the form for unsaved changes and, if there are any, say "save first" instead of starting it. Compare the form's named fields with a baseline taken at the merchant's first real click or key press (not at load: scripts write fields while the screen sets itself up; not change events alone: editors add and remove rows by script). Leave out what the platform rewrites by itself (nonces, locks, rich-text textareas) and use the platform's own dirty checks for its rich-text editors and AJAX-loaded panels.

**P96. "The product is out of stock" right after its variants were created from the template, though nothing tracks stock.**
- Cause: variants created by the integration without a price. Shop systems do not sell a variant without a price, and some (WooCommerce) say "out of stock" for any product none of whose variants can be bought. The variant builder had no price to copy: on a product that is already a variant product, the shop may keep no product-level price at all.
- Rule: give every variant you create a price: a similar existing variant's, else the product's base price (where the shop keeps one only from before the product had variants, look for it there). When none exists, say so in the preview, before anything is created, and tell the merchant where to enter the prices.
