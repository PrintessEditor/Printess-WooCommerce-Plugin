# Pitfalls

Traps hit while building Printess Editor V2, and what the fix was. Written for the next person
integrating Printess into **any** shop system, not only WooCommerce: each entry says what is
general and what is WooCommerce-shaped.

Format, matching the integration guide's own `reference/pitfalls.md`: **symptom → cause → rule**.

Numbering starts at `W1` so these never collide with the guide's `P1`–`P34`. Anything here that
turns out to be shop-agnostic gets promoted into the guide as a `P` entry.

---

## Theming and add-to-cart

### W1. "The personalize button shows on the classic theme but not on the block theme."

- **Cause.** In a block theme the product page is rendered by the `AddToCartWithOptions` block, not
  by the classic template. It does fire every classic add-to-cart hook and splices their output
  inside its form — but only inside
  `if ( ! apply_filters( 'woocommerce_disable_compatibility_layer', false ) )`. A theme, a site
  filter, or a template that already contains the legacy-template block can switch that off, and
  then none of the classic hooks run.
- **Rule.** Treat the classic hooks as the *preferred* mounting point, never as the only one.
  Detect at runtime whether they actually fired, and have a client-side mount that does not depend
  on them.
- **General lesson.** Every shop system eventually grows a second rendering path. Ask "what happens
  when the hook I am mounting on does not run?" before you build on it.

### W2. "Add to cart lost the design on a page-builder theme / quick-view modal / AJAX add-to-cart."

- **Cause.** The classic approach is to write hidden inputs into the theme's add-to-cart form and
  let the normal post carry them. Plenty of themes never submit that form the standard way: page
  builders rebuild it, quick-view modals clone it, AJAX handlers serialize a subset of it, and some
  themes replace the template entirely.
- **Rule.** **Do not let the theme's form be the contract.** Stage the design server-side and give
  it an opaque reference, then support several transports that all converge on one server-side add:
  1. the theme's form, carrying only the reference — preferred, because a real post is also what
     *other* add-to-cart extensions need in order to see their own fields;
  2. the shop's own cart API — in WooCommerce, a callback registered with
     `woocommerce_store_api_register_update_callback`, reached from the browser through
     `wc.blocksCheckout.extensionCartUpdate()` and served by `/wc/store/v1/cart/extensions`;
  3. a plain endpoint of your own that adds to the cart directly and returns whatever the theme
     needs to refresh — the universal fallback.
- **General lesson.** Transport and payload are separate problems. Once the payload lives on the
  server, adding a transport is small, and the shop can pick one per site.

### W3. "Which transport is even being used on this shop?"

- **Cause.** Automatic detection is right almost always, and impossible to debug the rest of the time.
- **Rule.** Ship a diagnostics screen that names the active rendering path, whether the
  compatibility layer is on, which hooks fired, which form selector matched and which transport was
  chosen — plus a manual override. It turns "it doesn't work on my theme" into a screenshot.

### W4. "We ended up with theme-specific CSS and login-form shims in the core plugin."

- **Cause.** One theme misbehaved, a targeted hack fixed it, and it stayed. Version 1 carried
  Woodmart-specific CSS overrides and a Woodmart login-form query-parameter shim in its main file.
- **Rule.** Theme quirks belong behind documented filters, never in the core path. Give theme
  authors an opt-in (a selector filter and a data attribute) instead of shipping a list of themes.

---

## Shop platform APIs

### W5. "The cart block shows the product photo instead of the design."

- **Cause.** The block cart is rendered from the Store API, not from the PHP cart templates, so
  `woocommerce_cart_item_thumbnail` never runs.
- **Rule.** There is a server-side filter for it — `woocommerce_store_api_cart_item_images` — so no
  JavaScript build is needed. Equally, `woocommerce_get_item_data` *does* reach the block, because
  the schema calls it. Check which of your classic hooks the new API already re-uses before
  writing a client-side extension.

### W6. "The block integration stopped working after a platform upgrade."

- **Cause.** Version 1 imported `Automattic\WooCommerce\Blocks\StoreApi\Schemas\CartItemSchema`, a
  namespace removed in WooCommerce 7.2, with no `class_exists()` guard, and included the file
  unconditionally.
- **Rule.** Import platform internals through their current public path
  (`Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema`), and guard anything optional.
  A missing class must degrade a feature, not fatal the request.

### W7. "Editing a cart line dropped data another extension had put on it."

- **Cause.** Building a fresh line instead of copying the existing one.
- **Rule.** Clone the original line — quantity, flags and every other extension's data — then change
  only your own fields and the variant, add the clone and remove the original.

---

## Data and storage

### W8. "An order placed before the upgrade can no longer be produced."

- **Cause.** The rewrite renamed the order-line fields. Production, the merchant order view and the
  callback that Printess already holds a URL for all read the old names.
- **Rule.** Order-line storage is a **wire format**, not an implementation detail. Reuse the old key
  names verbatim even when they are ugly, and put the tidy new names only on genuinely new fields.
  Settings are different: those can move to a new namespace with a read-through fallback, so the
  two versions can be installed side by side.
- **Related.** Keep the old callback routes registered by the new plugin too, guarded and matched on
  job id, so jobs that were already in flight at the moment of the switch still land.

### W9. "A saved design belongs to a customer, until the day it does not."

- **Cause.** Deriving the per-customer id from a shop secret or a hash of the customer record. The
  day that secret rotates or the record changes, every saved design is orphaned.
- **Rule.** Generate the id once from a cryptographic random source, **store** it, and never
  re-derive it.

### W10. "The account endpoint 404s until permalinks are re-saved."

- **Cause.** `add_rewrite_endpoint()` was called on every request but `flush_rewrite_rules()` never
  was, because the plugin had no activation hook.
- **Rule.** Register the endpoint on every load, flush exactly once on activation and on
  deactivation. Never flush on a normal request — it is an expensive write.

### W11. "Schema changes ran on every page load."

- **Cause.** `dbDelta()` was hooked to `plugins_loaded` so that upgrades would not be missed.
- **Rule.** Guard schema work behind a stored version number, and run it on activation and on
  version change. Missing an upgrade path is a real risk, but the fix is a version check, not
  running DDL on every request.

---

## Security

### W12. "Debug mode is a credential leak."

- **Cause.** Version 1's debug switch also set `sslverify => false` on every outbound API call, so a
  shop that left debug on was sending its service token over an unverified connection.
- **Rule.** A debug setting changes what you *log*, never what you *trust*. Certificate verification
  is not a debugging convenience.

### W13. "Any logged-in user could read the service token."

- **Cause.** The back-office template search called Printess from the browser, so the service token
  was printed into the product edit page as a `Bearer` header value.
- **Rule.** The service token never leaves the server. Back-office pickers call your own endpoints,
  which check a capability and a nonce and then call Printess server-side.

### W14. "A nonce is not authorization."

- **Cause.** Four admin actions verified a nonce and checked no capability at all, and three REST
  routes used `permission_callback => '__return_true'` while writing order meta from unvalidated
  input.
- **Rule.** A nonce proves intent; a capability check proves permission. Every admin action needs
  both. A genuinely public route — a production callback has to be one — gets its own verification:
  match the job id you stored, and carry a per-job secret in the callback URL you registered.

---

## Tooling and standards

### W15. "Plugin Check fails on a perfectly readable template string."

- **Cause.** `PluginCheck.CodeAnalysis.Heredoc` forbids heredoc and nowdoc syntax outright.
- **Rule.** Render admin markup from PHP partials rather than from strings built in PHP. Escaping
  then stays visible at the point of output, which is what a reviewer is looking for anyway.

### W16. "`load_plugin_textdomain()` is flagged as discouraged."

- **Cause.** Since WordPress 4.6 translations load just in time, from the language directory and
  from the plugin's own `Domain Path`. The explicit call is redundant.
- **Rule.** Declare `Text Domain` and `Domain Path` in the header and delete the call. Fix the
  warning by removing the code, not by suppressing the sniff.

### W17. "Every list endpoint became a text box because the API has no search."

- **Cause.** Assuming a picker needs server-side search to be worth building. Printess's
  `/templates/list` supports neither search nor paging.
- **Rule.** Fetch once, filter in the browser, cap how many results are rendered and say how many
  were hidden. A list of a few thousand templates is perfectly fine client-side; a text box where a
  merchant has to type an exact template name never is.
- **And:** check the API surface before deciding a field must be free text.
  `POST /template/formFields/list` returns form field names, labels, price relevance and allowed
  values, and turns three free-text screens into real pickers. The reference integration we compared
  against did not use it and typed field names by hand.

### W18. "`/productDefinitions/load` returns 400 from PHP but works from the documentation."

- **Cause.** The endpoint requires a JSON **object** body, and `wp_json_encode( array() )` produces
  `[]`, not `{}`.
- **Rule.** Cast to an object — `(object) array()` — when an API distinguishes the two. PHP's single
  array type hides a distinction that JSON makes.

### W19. "The API host reached the HTTP client without its scheme."

- **Cause.** A settings accessor normalized stored values but returned declared defaults as-is.
  Nobody noticed, because the shop being developed against had the value stored, so the default
  path was never exercised until a fresh install.
- **Rule.** Run the default through the same normalizer as a stored value. A default is a value,
  not a special case — and the fresh-install path is the one your first customer takes.

### W20. "The settings screen handed the service token to anyone who could open it."

- **Cause.** Rendering a stored credential back into the form field it was typed into. It
  feels like the obvious thing for a settings screen to do, and it puts the secret into the
  page source, into the browser's autofill store and into any screenshot of that screen.
- **Rule.** Never render a stored credential. Show its length, leave the field empty, and read
  an empty submission as "keep what is stored". Clearing a credential then needs its own
  explicit control, which also stops a half-finished edit from silently unsetting a live token.
- **General lesson.** "Never echo the token back in full" is easy to satisfy for the *page* and
  easy to forget for the *form*.

### W21. "An empty value on a variant hid the value on its parent."

- **Cause.** Reading a product setting from the variant and treating the empty string it gets
  back as an answer. Most storage layers cannot distinguish "stored as empty" from "never
  stored" without a second lookup, and the empty string is what both return.
- **Rule.** Treat empty as absent and fall through to the parent. Where a merchant genuinely
  needs to switch a parent value off for one variant, give that setting an explicit enable
  switch rather than relying on an empty value to mean something.
- **Why it is worth a test of its own.** This is the same defect the guide records as P16,
  where dropship products were produced without dropshipping. It is invisible until a variant
  happens to have been saved once with the field blank.

### W22. "The editor language setting had no effect for Brazilian Portuguese."

- **Cause.** Validating the translation key against `/^[a-z]{2}$/`, which is what the integration
  guide prescribed. The editor's own identifier list contains `pt-BR`, `pt-PT`, `zh-Hans`,
  `zh-Hant`, `en-GB` and `en-US`, and a two-letter test silently turns every one of them into
  "no language set".
- **Rule.** Validate a translation key against the editor's identifier list, not against a pattern.
  Accept an underscore where the identifier uses a hyphen, because that is how WordPress writes its
  own locales (`pt_BR`).
- **General lesson.** When a specification describes a closed set with a regular expression, check
  the set. The expression is a summary of the set as it was, not a definition of it.

### W23. "A migration screen nobody needed."

- **Cause.** Building a settings-import wizard for an upgrade. A merchant upgrading a plugin expects
  their configuration to still be there, not a task to complete before the shop works again.
- **Rule.** Import automatically, once, filling only the settings the new version has no value for,
  and report what was taken over as a dismissible notice. Keep the old version's own storage
  untouched so going back stays possible. Reserve a visible migration screen for data that genuinely
  cannot move on its own — records that have to be re-registered with a third party, for instance.

### W24. "The upgrade routine never ran, because nobody re-activated the plugin."

- **Cause.** Putting install work in `register_activation_hook()` alone. That hook does **not** fire
  when a plugin is updated: the WordPress plugin updater calls `deactivate_plugins( $plugin, true )`
  — silently, so no deactivation hook runs either — replaces the files, and brings the plugin back
  without a fresh activation. The same is true of a directory copied over FTP, a restored backup, or
  a deployment that syncs files. Hooking `admin_init` instead is no better: an administrator may not
  open an admin page for weeks, and a cron- or storefront-only site may never.
- **Rule.** Gate install work on a **stored version number**, not on activation, and run the check
  from the normal boot path on every request. The guard is one read of an autoloaded option, so it
  costs nothing on an up-to-date site. Keep the activation hook as well, so a fresh install is
  configured immediately rather than one request later, and make every step safe to run twice.
- **Related.** Do not flush rewrite rules inside that routine. On activation the plugin's own
  endpoints have not been registered yet, so the flush writes rules that do not include them. Set a
  flag and flush once on a later hook, after the rules exist.
- **General lesson.** This is the guide's P31 seen from the other side: P31 says make schema changes
  idempotent and run them on update too. The part that bites is that most platforms give you no
  "on update" event at all, so "on update" has to mean "whenever the recorded version is not the
  running one".

### W25. Correctness should not depend on the migration having run.

- Version 2 reads a version 1 option whenever it has no value of its own, *and* imports those values
  once. The import only materializes what the fallback already returns.
- That ordering matters: a shop whose import has not run yet — because the plugin was activated
  before version 1 was configured, or because a request failed halfway — still behaves correctly.
  The migration is an optimisation and a tidy-up, never a prerequisite.

### W26. "The build tool made the plugin fail its own compliance check."

- **Cause.** Putting a command-line tool that rewrites source files inside the plugin directory.
  Plugin Check then judged it as plugin code and objected, correctly, that it writes into the plugin
  directory, has no direct-access guard, calls the filesystem directly and echoes unescaped output.
  Excluding it from the project's PHPCS ruleset did not help: Plugin Check runs its own ruleset over
  the whole directory and does not read yours.
- **Rule.** Development tooling lives outside the distributable, not merely excluded from it. Those
  four checks are right about plugin code and irrelevant to a build script, and the honest
  resolution is for the script not to be plugin code — not four suppressions.
- **Also:** avoid `.dist` as a file extension. Plugin Check lists it among application file types,
  so `phpcs.xml.dist` is an error while `phpcs.xml` is fine, and PHP_CodeSniffer discovers both.

### W27. "A licence header broke the file comment the coding standard expects."

- **Cause.** Pasting a licence block above the existing file doc comment. PHP_CodeSniffer treats the
  **first** doc comment as the file comment and requires `@package` in it, so every file suddenly
  reported a missing tag.
- **Rule.** Make the licence block itself the file comment by giving it the `@package` tag, and let
  the file's own description follow in a second doc comment. The description stays readable at the
  top of the file instead of being buried inside twenty lines of licence text.
- **Worth automating:** a header that has to be pasted into every new file will be missed. A tool
  with an `--add` and a `--check` mode, wired to fire whenever a file is written, makes it
  structural rather than remembered — and generating the `LICENSE` file from the same lines stops
  the two from drifting.

### W28. "Our plugin broke the product screen."

- **Cause.** Rendering a back-office tab that talks to a third-party service without a net. Any
  failure — an unreachable API, a response shape nobody anticipated, a filter another plugin
  registered that throws — takes the whole product editor with it, and the merchant can no longer
  touch price, stock or description either.
- **Rule.** Every entry point a host screen calls into is wrapped: the panel render, the per-row
  render, and both save handlers. A failure logs and degrades to a message that says the rest of the
  product is unaffected. **The save path especially** — a problem in one field must never abandon
  the rest of a merchant's edit.
- **And at the API boundary:** a response reshaper runs inside a `try`, so a surprise becomes a
  failed result the caller can report rather than an exception; the HTTP call catches `Throwable` as
  well as checking for the platform's error object, because another plugin's transport filter can
  throw where the platform would have returned; and the admin endpoints answer a failure with a
  reported error instead of a bare 500, so a picker can say what went wrong.
- **General lesson.** "Degrades to a message" is a different requirement from "handles errors", and
  only the first one keeps the merchant working. Write the failure path as a feature and test it by
  actually breaking something.

### W29. "The picker vanished when JavaScript did not run."

- **Cause.** Rendering a custom element and nothing else. If the script fails — a conflict with
  another plugin, a blocked asset, a console error earlier on the page — the element is inert and
  there is no visible control at all, so the setting cannot be seen or changed.
- **Rule.** Render a real input inside the custom element and let the element demote it to the
  hidden value carrier when it takes over. Without the script the plain field stays visible,
  editable and saveable; with it, the searchable picker appears. The value round-trips either way.
- **Related:** do not put a custom element in a row the host clones. WooCommerce loads variation
  rows over AJAX and clones them as rows are added, and an element cloned mid-initialisation is a
  reliable source of half-wired controls. A plain field is the right choice there.

### W30. "Not configured" is not a diagnosis.

- **Cause.** Treating two credentials as one boolean. A single "not configured" notice tells a
  merchant that something is wrong but not which half of their shop is broken, and the two tokens
  fail in completely different places: without the **service** token the back office cannot read the
  account and paid orders never reach production; without the **shop** token the editor cannot load
  in a customer's browser, so nothing is personalizable however well the back office is set up.
  A shop with one of the two set looks identical to a shop with neither.
- **Rule.** Report which credential is missing **and what it stops working**, in the places where the
  merchant hits the consequence: the settings screens, the product screen, and inside the control
  that just failed to load. The same notice component in all three, so the wording cannot drift.
- **Translation note:** do not build these messages by substituting the credential's name into a
  shared sentence. The substituted word goes untranslated, and its position in the sentence is not
  the same in every language. Write each message out in full.

### W31. A searchable dropdown that filters on every keystroke.

- **Symptom.** The control feels fine against a demo account and stalls against a real one. Printess
  has no server-side search on `/templates/list`, so the whole list is filtered in the browser, and a
  merchant with a few thousand templates is exactly the merchant who depends on the search box.
- **Causes, in order of cost.** Rebuilding each option's searchable text on every keystroke rather
  than once; re-splitting the search term per option; and above all rebuilding the rendered rows once
  per character instead of once per burst.
- **Rule.** Cache the searchable text per option and drop the cache when the options change. Then
  **throttle** the filter, not debounce it: a debounce shows nothing until typing stops, which on a
  long list reads as the control having hung. While a pass is pending, later keystrokes only update
  the term; the pass that runs uses the last one typed, so the list cannot fall further behind the
  faster someone types.
- **Two details that are easy to miss.** Keyboard commits must flush the pending pass first, or Enter
  selects from a list that is one term out of date. And closing the panel must cancel the pending
  pass, so no timer is left pointed at a hidden list.
- **Measured** on 4 000 options, typing 12 characters: 12.5 ms of filtering became 1.6 ms, and the
  row rebuild — the part that actually blocks paint — went from 12 passes to 1.

### W32. The upgrade looked like it wiped every product's configuration.

**Symptom.** A shop full of products configured under v1. After activating V2 the product
screen's template picker was empty on every one of them, while a badge underneath read
*"Personalizable with TableRecordCount"*. Nobody could work out what the badge meant, and the
obvious reading — that the setting was gone — was wrong but entirely reasonable.

**Cause.** Two separate mistakes that looked like one.

The resolver had the v1 fallback and worked correctly; the *edit screen* did not use it. It read
`get_post_meta( $id, '_printess_v2_template_name' )` directly, which is empty until someone saves
the product under V2. So the storefront was personalizing happily while the screen that
configures it showed nothing.

That was then papered over with a status line computed from the resolver. It is worth naming why
that made things worse rather than better: it put the real value somewhere the merchant cannot
edit it, next to a field that claims to hold it and does not. A merchant who saves that product
for an unrelated reason submits the empty field over the top of a working configuration.

**Rule.** An edit screen reads through the same fallback as the storefront. A value that the shop
is using and the merchant cannot see in the field they would edit is a data-loss bug waiting for
the next save, not a display quirk. The field is the only place the value belongs — a badge
explaining that the field is lying is not a fix.

The reader for an edit screen is not quite the reader for the storefront, though, and the
difference matters:

- **storefront, production, pricing** — walk variation → parent, apply the extension filter;
- **edit screens** — the value stored *on that post*, legacy keys included, but **no** parent walk
  and **no** filter.

A variation showing its parent's value would claim an override that does not exist and create one
on the next save. A field showing a filtered value invites the merchant to save a computed value
as real data and make the filter permanent behind their back.

And make the legacy declaration exhaustive. Ours now lists every product setting, including the
ones with no v1 counterpart, each with a comment saying why it has nothing to inherit — so adding
a setting without deciding what the old plugin called it is a visible omission rather than a
silent loss of history.

### W33. A feature nobody can find is a feature that does not exist.

**Symptom.** The template picker's help text promised *"You can also type a name that is not in
the list yet."* The merchant's reply: *"There is nothing where I can type in the name."*

**Cause.** The dropdown did support it. Typing a name that matched no template and pressing Enter
committed the typed text. But nothing said so: the list said nothing matched, there was no row to
click, and no reason to believe a key would do anything. Worse, with a "no selection" entry pinned
to the top of the list, Enter usually selected *that* instead — so the one person who guessed the
gesture got their field cleared.

**Rule.** An alternative path through a control needs a visible target. The typed term is now an
ordinary row at the top of the list — *Use "BrandNewTemplate"* — clickable, arrow-key reachable,
and committing the raw text with its original casing. One code path, no hidden gesture.

Two details that only show up once it is real: the clear entry has to step aside while a term is
being typed, or it sits above the custom row and catches the Enter; and the row must carry the
**raw** term, not the lowercased one the filter works with, or every custom name is silently
downcased.

A help text describing a gesture is a sign the affordance is missing. Build the affordance.

### W34. A custom element in a metabox that renders its rows over AJAX.

The variation template field started as a plain text box, on the assumption that WooCommerce
clones variation rows and that a custom element cloned mid-initialisation half-wires itself.
**That assumption was wrong**, and it cost the merchant a usable control for no reason:
`meta-boxes-product-variation.js` contains no `clone()` at all. Rows are rendered on the server
and injected, which upgrades a custom element normally.

Replacing it turned up four things that are worth knowing before putting any custom element into
a host screen's AJAX-rendered form.

**The control is fine; the wiring is not.** Custom elements upgrade on insertion, so the picker
builds itself in a row that arrived after page load. What does not happen is the binding a script
did at `DOMContentLoaded` — here, attaching the loader that fetches the list. Re-run the binder on
the host's own events (`woocommerce_variations_loaded`, `woocommerce_variations_added`,
`woocommerce_variations_saved`) and make it idempotent so re-running over the whole metabox is
free.

**Setting `.value` from script fires nothing, and host screens listen for events.** WooCommerce
enables its *Save changes* button from a delegated `change input` handler bound to `:input` inside
a variation row. A custom element is not an `:input`, and assigning to a hidden input's `value`
dispatches no event — so a merchant could pick a template, watch the button stay disabled, and
lose the choice. The control now dispatches a native bubbling `change` **from the input that
carries the value**, alongside its own richer event. Any control that replaces a form field owes
the host that event.

**An id has to land on something that answers `.value`.** The server puts the field id on the
fallback text input so the label works before the script runs. When the input becomes hidden that
id must move — but not to the button, because other code looks a field up by id and then reads
`.value` and listens for `change`, and a button answers neither. It moves to the element itself,
the button gets a derived id, and the label is repointed at the button. Read `input.labels` before
hiding the input: it is null for a hidden input, and it beats an attribute selector that would
need escaping.

**Implement `disconnectedCallback`.** The metabox replaces its rows wholesale on load, save and
every pagination step. An element removed while open leaves a document-level pointer listener
behind and a pending timer aimed at a list nobody can see.

One thing that did *not* bite, but was checked rather than assumed: the popup is absolutely
positioned and would be clipped by an ancestor with `overflow: hidden`. WooCommerce sets
`.wc-metabox.postbox` to `overflow: visible`, so there is no clipping here — worth re-checking
before reusing the control in a different container.

### W35. The plugin's one `phpcs:ignore`, and why it is there.

`Cart_Item_Data::reference_for_this_add()` reads `$_POST['printess_v2_design_ref']` without a
nonce, and suppresses `WordPress.Security.NonceVerification.Missing` to do it. It is the only
suppression in the codebase, so it is worth stating the argument rather than the excuse.

**WooCommerce add-to-cart has no nonce, by design.** `?add-to-cart=123` is meant to be linkable,
and the POST form carries no token either. There is nothing to verify; adding one of our own
would only be checkable on the transports we control, and a full-page cache serving a stale nonce
would then stop real shoppers from adding a design — a routine failure on a cached shop, in
exchange for nothing.

**Nothing is exposed.** The value is not a capability. It is a 128-bit random id that names an
entry in the caller's own session, generated by their own earlier request. Someone who forges the
request has no id to send; someone who sends a valid one is the shopper. Everything that decides
what the line is worth — the save token, the product, the page count, the price-relevant fields —
was validated once in `Design_Session`, against the product, before the reference existed.

So the sniff is right about the pattern and wrong about this instance, which is the only case the
house rules allow a suppression for. It carries a one-line reason at the call site pointing here.

The same reasoning is why the storefront REST routes have no nonce either, and that is documented
on the class rather than suppressed, because a `permission_callback` of `__return_true` deserves an
argument in the file where someone will question it.

### W36. Plugin Check only reads the first 50 lines when looking for the ABSPATH guard.

**Symptom.** `missing_direct_file_access_protection` on exactly one file, which plainly has
`defined( 'ABSPATH' ) || exit;` in it.

**Cause.** `Direct_File_Access_Check` slices the file to its first 50 lines **before** stripping
comments, so every comment line counts against the budget. Our mandatory MIT header is 27 of those
50. The file that failed had simply grown a longer `use` block, pushing the guard to line 59.

Note the AST path of that check does not help: it walks only top-level nodes, and in a file with
`namespace X;` everything is nested inside the namespace node — so for any namespaced plugin it is
always the 50-line regex that decides.

**Rule.** Put the guard **directly under the `namespace` declaration, above the `use` block**. PHP
allows a statement there — `use` is a compile-time construct and is hoisted — and it is genuinely
better than the conventional placement, because direct execution now stops before anything else in
the file is reached. It is also immune to the import list growing later. Applied to all 34
namespaced files here rather than the one that happened to break.

The general lesson for anyone adding a required file header: a long header eats a scanner's
budget. Check the tools' line windows before standardizing on one.

### W37. What actually makes the block product page post a real form.

Worth recording because it is not documented anywhere and it decides which add-to-cart transport a
block theme gets.

`AddToCartWithOptions` renders its own add-to-cart through the Interactivity API — no form post, so
nothing an extension puts in `$_POST` ever arrives. But it calls `has_form_elements()` on the
buffered output of the classic hooks, and if that output contains an `INPUT`, `TEXTAREA`, `SELECT`,
`BUTTON` or `FORM`, the block switches to an ordinary HTML form post instead.

So emitting the hidden design-reference input is not merely *how* the reference travels; it is what
makes the preferred transport exist at all. One `<input type="hidden">` changes the block's entire
submission model.

Two reasons not to lean on it:

- the whole classic-hook splice sits behind `woocommerce_disable_compatibility_layer`, which a site
  can switch off;
- `has_form_elements()` is an internal optimisation, not a contract.

Hence three transports with runtime detection rather than one clever trick. The plugin asserts this
behaviour in a test against WooCommerce's own method, so if it ever changes, a test says so instead
of a merchant.

### W38. On a block theme the product renders *before* `wp_enqueue_scripts`.

**Symptom.** The personalize button appears, the script file is in the page, and clicking the
button does nothing at all. No console error worth the name.

**Cause.** `Storefront\Assets` registered its assets on `wp_enqueue_scripts` and enqueued them
from the add-to-cart hook, which is the conventional WordPress shape. On a block theme that order
is inverted: the block template — product content included — is rendered before
`wp_enqueue_scripts` runs. A probe on a real request said it plainly:

```
hook fired, did_action(wp_enqueue_scripts)=0  registered=n
at wp_footer: before-items=false
```

What makes this nasty is that it half works, and the half that works is the visible half.
`wp_enqueue_script()` on an unregistered handle still queues the name, and when registration
happens later the handle resolves and the file loads — so the page looks correct. But
`wp_add_inline_script()` requires a **registered** item; with none, it returns false and drops the
data on the floor. The result is a script with no configuration: `window.printessConfig` never
exists, so the button opens nothing.

**Rule.** Register assets on `init`, not on `wp_enqueue_scripts`, and make the register call
idempotent so the enqueue path can call it too. `wp_enqueue_scripts` is the right hook for
*enqueueing* from a page-level decision; it is the wrong hook for *registering* something that
content rendered by a block theme will ask for.

**Generally:** treat "the file is in the page" as no evidence that `wp_add_inline_script` worked.
The two fail independently and only one of them is visible.

### W39. Replacing the add-to-cart button, rather than sitting next to it.

Three separate things the first attempt got wrong, all reported from a browser and none visible in
a PHP test:

**The button was unstyled.** It carried `button alt`, which is WooCommerce's classic pair, on a
block theme that styles buttons through `wp-element-button`. WooCommerce answers this itself:
`wc_wp_theme_get_element_class_name( 'button' )` returns whatever class the active theme uses, and
it is what WooCommerce puts on its own add-to-cart button. Use it rather than a hard-coded list —
a hard-coded list matches one theme and no other. Do **not** also take
`single_add_to_cart_button`: that class identifies the real submit button to WooCommerce's scripts
and to the rule that hides it, so claiming it makes the button hide itself.

**Hiding the shop's button in script is too late and too fragile.** It depends on finding the form,
and it happens after paint, so the shopper sees two buttons and can click the wrong one. The swap
belongs in CSS. A body class would work but is page-level state; better is a **sibling rule**,
because the personalize markup is rendered inside the form immediately before the submit button:
`.printess-design--is-active ~ .single_add_to_cart_button { display: none !important }`. That
scopes it to exactly the form that has a Printess button in it, with no page-level state to go
stale when a theme renders two product forms. Keep the script version as the fallback for layouts
the sibling rule cannot reach.

**A sold-out product must not offer personalization.** Designing something and only then being told
it cannot be bought is worse than never being offered it. For a simple product the server settles
this and renders nothing. For a variable product neither the template nor the stock is known until
a variation is chosen, so the markup starts inactive and the script follows WooCommerce's own
`found_variation` event, which already carries `is_purchasable` and `is_in_stock`. `reset_data`
and `hide_variation` stand it down again.

The resulting rule is one line: **the personalize button replaces add-to-cart exactly when the
current product or variation has a template and can actually be bought.**

### W40. The button was in the wrong slot, and its wrapper broke the row.

**Symptom.** On a block theme's product page the personalize button sat to the *left* of the
quantity selector while add to cart sat to the right, and the quantity field grew noticeably
taller. The design of the row was visibly broken.

**Two causes, and neither is obvious from reading the hook names.**

**Wrong slot.** The button was rendered on `woocommerce_before_add_to_cart_button`, which sounds
like the position immediately before the button. It is not. In `simple.php` that hook fires
*before* the quantity input; the slot immediately before the submit button is
`woocommerce_after_add_to_cart_quantity`. A button that replaces add to cart has to render where
add to cart renders, so that is the hook to use. It holds for variations too
(`variation-add-to-cart-button.php`), and WooCommerce's add-to-cart block buffers it as well, so
it still trips the check that switches the block to a real form post.

**A wrapper with a box.** WooCommerce lays this row out with floats — `form.cart .button` is
`float: left`, and the quantity sits beside it. Wrapping the button in a block-level `<div>` breaks
that: the float escapes the wrapper, the wrapper collapses to zero height, and the quantity ends up
in a row of its own. `display: contents` on the wrapper removes its box, so the button is laid out
as a direct child of the form exactly like the button it stands in for. Sibling selectors still
work, because they are about the DOM and not about boxes.

**Rule.** When your markup replaces one of the shop's own elements, render it in that element's
own slot and give your wrapper no box of its own. Check what the surrounding layout is built from —
here it is floats, not flex, and a wrapper is fatal to floats in a way it is not to flex.

**A CSS detail worth knowing while fixing this:** the add-to-cart block splices the hooks it
buffers *after* its own content, so on that path the personalize markup comes after the button and
no sibling combinator can reach backwards. That needs `form:has(…)`. Put it in **its own rule**, not
as another entry in the sibling rule's selector list — one unsupported selector invalidates an
entire comma-separated list, so an older browser would lose the plain rules along with the `:has()`
one.

### W41. A REST request has no WooCommerce session and no cart.

**Symptom.** "This design could not be saved. Please try personalizing the product again." — every
time, for everyone.

**Cause.** `WooCommerce::init()` only initialises the session and the cart when
`is_request( 'frontend' )`, and that is explicitly false for a REST request:

```php
case 'frontend':
    return ( ! is_admin() || defined( 'DOING_AJAX' ) ) && ! defined( 'DOING_CRON' ) && ! $this->is_rest_api_request();
```

So in a route under our own namespace, `WC()->session` and `WC()->cart` are both `null`. The
design staging writes to the session, found none, and refused — correctly, and with a message that
described the symptom rather than the cause.

**Fix.** `wc_load_cart()` at the start of each storefront route. It is WooCommerce's own function
for exactly this, it is idempotent, and it must not run before `woocommerce_init` — REST dispatch
is far later, so that is not a constraint in practice.

**The second half, which would have been the next bug.** Writing to the session does not by itself
give the browser a session cookie. A guest with no cookie yet — which is most people designing
something — would have had the design written under a customer id their browser never learned, and
the add-to-cart request that followed would have arrived as a different session with the design
gone. `Design_Session::stage()` now calls `set_customer_session_cookie( true )` after storing,
because it is the one place that knows a later request has to find something.

**Why no test caught it.** Every cart harness called `wc_load_cart()` in its own setup, so all of
them tested a world the runtime never provides. This is the same mistake as W38 in a different
costume: **a test that arranges the context it is supposed to be testing proves nothing about that
context.** There is now a harness that defines `REST_REQUEST`, sets a `/wp-json/…` request URI, and
asserts up front that WooCommerce has loaded neither session nor cart — so the precondition of the
bug is itself an assertion. Verified over real HTTP as well: stage, then a real form POST, ending
in a cart line with the token, thumbnail, page count and form fields, at the quantity the shop's
own field asked for.

### W42. A test that restores only on the happy path is not a restore.

This one is embarrassing enough to be worth writing down properly, because it is the failure
mode the project's own testing rules exist to prevent and it happened anyway.

The production harness snapshotted two live settings, wrote test values, and restored them at the
end of the script. Then an unrelated line threw a fatal — `Api\Client` is `final` and an anonymous
class tried to extend it — and the script died **before the restore block**. Two invented values,
`ShopDefault` and `ProductOverride`, were left on a live shop, along with eight throwaway orders.

The next run then snapshotted *those* as the "real" values, and two assertions failed for reasons
that had nothing to do with the code under test. A polluted shop does not announce itself; it
disguises itself as a bug.

Recovering the originals was possible only because of a coincidence worth remembering:
`option_id` and `meta_id` are monotonic, so a row whose id equals `MAX(id)` for its table was
created last. Both were, which proved the rows had not existed before and that restoring meant
**deleting** them rather than writing an empty value back.

**Rules.**

- Restore from `register_shutdown_function`, not from the end of the script. A fatal, an
  uncaught exception and an early `exit` all skip the tail; none of them skip a shutdown handler.
- **Record existence, not just the value.** Restoring an absent setting to `''` leaves a row that
  looks like a deliberate choice, and for a product setting that is the difference between
  "inherit from the parent" and "explicitly nothing".
- Register throwaway records for cleanup **as they are created**, not in a list at the end.
- Set the values the test depends on at the start rather than assuming the shop's own state. Two
  of the failures here were simply the live shop already having a default print setting.
- Prefer intercepting at a seam the framework provides — `pre_http_request` here — over replacing
  a collaborator. It needs no design change for testability, and it exercises the real client's
  encoding and error handling as well.

### W43. The second `phpcs:ignore`, and what the theme report can honestly claim.

Two small decisions in the theme diagnostic are worth recording, because both are places where
the easy version would have been wrong.

**A diagnostic must not run other people's callbacks.** Reporting whether WooCommerce's
classic-hook compatibility layer is on looks like a job for
`apply_filters( 'woocommerce_disable_compatibility_layer', false )`. It is not: applying a filter
you do not own executes every other listener's callback, and a read-only report has no business
causing side effects. It also trips the hook-prefix sniff, correctly. `has_filter()` answers the
actionable question instead — nothing hooked means the layer is on, and something hooked means
*this site is deciding*, which is exactly what the merchant needs to be told.

**The suppression.** Finding which products carry a Printess template needs a `meta_query`, and
`WordPress.DB.SlowDBQuery` objects. The sniff is right about storefront paths and wrong here: this
is an admin diagnostic a merchant runs by hand, bounded to 21 rows, and product meta is the only
place the question can be asked. One line, with the reason at the call site. That makes two
suppressions in the plugin, both argued rather than waved through (the other is W35).

Note the annotation form matters: `phpcs:ignore` inside a `/* … */` block comment does **not**
apply to the following line. It has to be its own `// phpcs:ignore Code -- reason.` line, with any
longer explanation in a separate comment above it.

**What the report refuses to say.** It would be easy to print "this page will use the theme form".
The server cannot know that: the transport is chosen in the browser, from the DOM the theme
actually produced, and on a variable product it is not settled until a variation is picked. So the
report states the configured method, the hook, the selectors and — per product — whether a button
can appear at all, and then says plainly that the real choice is printed to the browser console
with logging on. A diagnostic that overstates what it knows is worse than none, because a merchant
acts on it.

### W44. "Switch on logging below", where there is no below.

A merchant read the theme report's own instructions, went looking for the switch it named, and
found nothing: the report is on the Storefront tab and the logging switch is on the Editor tab.
The text had been written as though they were the same screen.

Worth recording because it is a whole category, not one typo. **Instructions inside a settings UI
go stale exactly like code, and nothing checks them.** A sentence saying "below", "above" or "on
this page" is a positional claim that any later reorganisation silently falsifies, and the person
who finds out is a merchant with a problem — the worst possible moment.

**Rule.** Never refer to another setting by position. Name it and link to it. Then assert it: the
test here checks the note contains no "below", has a placeholder for a link, names the real
setting, and that the URL resolves to a registered settings page.

**And write for the person reading it, not for yourself.** The same note originally ended "the
console prints the choice" — a word that means nothing to most merchants, who then conclude the
instruction is for someone else. It now says which key opens the developer tools, **on both
Windows and a Mac**, and which tab to look at. The Mac shortcut is not a nicety: a merchant on a
Mac who presses F12 gets nothing and reasonably concludes the feature is broken.

The same question exposed a second gap: the switch never said what it actually logs. A debug
toggle whose scope is undocumented gets switched on in production and left there. Ours now states
the six kinds of line it adds, that **errors are logged whether it is on or off**, and — the part
worth being explicit about — that request bodies and tokens are never written, only the endpoint
and which kind of token was used. A merchant deciding whether to switch this on in a live shop
needs exactly that sentence.

### W45. "Depends on the variation" was a shrug where a count was available.

**Symptom.** A merchant looked at the theme report and saw their variable product listed as
*depends on the variation* — but the product has a template on the parent and none on any
variation, so nothing about it depends on the variation at all.

**Cause.** The report classified by product *type* rather than by the question being asked:

```php
'decidedBy' => $product->is_type( 'variable' ) ? 'variation' : 'server',
```

That is one of the easiest mistakes to make in a diagnostic, and the most damaging, because it is
indistinguishable from an answer. A parent template applies to every variation unless one
overrides it, and whether a variation can be bought is a property the server holds. Both halves of
"will the button show" were knowable; the code simply did not ask.

**Rule.** In a diagnostic, "it depends" has to be a *measured* answer, not a category. Count it:
the report now says **button shows for all 15 variations**, or *for 12 of 15*, or *no variation
can show it*, and separately how many variations carry a template of their own — which is what a
merchant needs before editing the parent's.

Where the count really is out of reach, say which: past 300 variations across the whole report it
answers "too many variations to check from here" rather than reporting a number that covers only
part of the catalogue. An honest limit reads very differently from a shrug.

**The general shape:** when a report is about to say something vague, check whether the vagueness
is in the domain or only in the code. Here it was only in the code.

### W46. A minute per order, and it was not the plugin.

**Symptom.** Placing an order took about a minute before the thank-you page appeared, and switching
an order to *processing* in the back office took the same. Suspicion naturally fell on the Printess
production call, which happens on exactly those events.

**It was `wp_mail()`.** A temporary request profiler — every hook callback timed, every outbound
HTTP call timed — produced this:

```
 0.01s  Production_Service::on_order_paid              (before and after: 0.00s)
 0.05s  BEFORE wp_mail to admin@example.com  "Your PrintessWP order has been received!"
60.06s  AFTER  wp_mail
```

The shop's addresses were all `admin@example.com`, and the host delivers through
`/usr/sbin/sendmail`, which spent sixty seconds trying to reach `example.com` before giving up. A
direct comparison settled it: `wp_mail()` to `admin@example.com` took **60.25s**, to
`root@localhost` **0.00s**. Nothing to do with this plugin; WooCommerce sends order emails
synchronously, so any slow transport is paid for by whoever pressed the button.

**Worth recording for three reasons.**

*Measure before you believe the obvious suspect.* The Printess produce call runs on precisely those
two events and would have been an entirely plausible culprit. It took 0.00s. Guessing would have
sent the investigation into the API client for an afternoon.

*Profile the whole request, not your own code.* Timing only this plugin's hooks would have shown
everything green and proved nothing. What identified it was timing **every** callback on the
transition hooks plus every outbound HTTP call, then reading where the gap was.

*A dead placeholder address is a sixty-second tax on every order.* `admin@example.com` is the
WordPress default. On a development host with no mail server it is not an inert placeholder, it is
a hang, on every order-status change — and it looks exactly like whatever plugin you happen to be
working on.

### W47. Two real bugs the investigation turned up anyway.

**Production ran inside the request that triggered it.** `/production/produce` submits a job to a
rendering service and answers when it answers; the shopper who pressed *Place order* waited for it,
and so did a merchant changing a status. Neither can act on the answer. It now goes through Action
Scheduler, which WooCommerce already ships: `as_enqueue_async_action`, deduplicated with
`as_has_scheduled_action` so repeated payment events cannot queue two jobs, and falling back to
running inline if Action Scheduler is ever missing — a slow checkout is bad, an unproduced order is
worse.

**Orders produced by version 1 would have been produced again — and billed again.** Version 1 wrote
`_printess-job-id` but had no production status, because the status key is version 2's. The
idempotency guard reads that status, saw nothing, and concluded "never handled". Every order in
flight at the moment a merchant switched would have been sent to production a second time, on the
next status change, at their expense. Four such orders were sitting on this very shop.

The fix is to read version 1's keys as what they mean: a job id is a job in production, and a
result is a finished one. **When a new version owns a new status field, every record written before
it exists has that field empty — and "empty" must not be a synonym for "not done yet" in any code
that spends money.**

### W48. Reading the previous version's production results.

**The question that found it:** on an order produced by version 1, do the PDFs still appear?
**They would not have.** The status pill would have said *Produced* and the file list would have
been empty — which is the worst of the three possible outcomes, because a merchant reads it as "the
print files are gone" and re-produces a job they have already paid for.

Version 1 wrote `wp_json_encode( $parameters )`: the **entire callback payload**, as a JSON string,
with the files nested under its `result` key as `r` (document name → PDF) and `p` (page images).
Version 2 writes an array of `{documents, pages}`. Same meta key, three differences: string versus
array, whole payload versus extracted files, and `r`/`p` versus `documents`/`pages`.

The reader now accepts all of it — version 2's array, version 1's JSON string, and a bare `{r, p}`
as a status response returns it.

**Two things fell out of looking properly, and both matter more than the first.**

*Version 1 stored failures in the same place as successes.* A failed job left a payload too, so
"there is a result" is not the same as "it worked". Inferring `completed` from the presence of a
result would have reported failed jobs as produced and sent merchants hunting for files that were
never made. The inference now looks inside: files present means completed, none means error.

*And it keeps version 1's reason.* Version 1 had no error field, but the reason is in that stored
payload as `failureDetails`. "Production failed" sends a merchant to support; "Production failed:
the template could not be rendered" sends them to the template.

**The general rule, and it is the same one as W47:** when taking over another version's records,
read *their* format, not yours with a shrug for the difference — and check what they did with the
unhappy path, because the happy path is the one that gets tested and the unhappy one is the one
that silently lies.

---

## Variants and form fields (step 04)

### W49. Every "Design now" after the first opened the template's draft.

**Symptom.** None visible on this shop — which is what makes it dangerous. The first click loads
the published template; every later click on the same page loads whatever the designer is
currently working on in the Printess editor, half-finished or not.

**Cause.** `api.loadTemplateAndFormFields()`, the call that reuses the one editor instance
(P5), has a seventh parameter `templateVersion`, and **it defaults to `"draft"`** "for backward
compatibility". `load()` is given `templateVersion: 'published'` in its parameters; the reuse call
had no such argument, and neither does the example in the integration guide's own `editor-api.md`,
which this code followed. It had been like that since step 03.

**Rule.** Pass `'published'` as the seventh argument of every `loadTemplateAndFormFields()` and
`loadTemplate()` call in a shop. Promoted as P53, and the guide's example is fixed.

### W50. The editor opens on the right size and then never switches the variation.

**Cause.** `formFieldChangedCallback` fires only for form fields marked **Price Relevant** (the
typings' doc comment calls it "Impact-Price"; the editor's own label is Price Relevant) in the
template (typings, `formFieldChangedCallback` doc comment; `attach-params.md`). Step 04 of the
guide did not say so. A `Size` list field without the flag receives the shop's value on open —
`formFields` works for any field — and then reports nothing when the shopper changes it.

**Rule.** The product screen reads `isPriceRelevant` from `/template/formFields/list` and, for
each of the product's options, says one of three things: passed and followed, passed but not
Price Relevant (so the editor will not switch the variation), or not in the template at all. It is
the only place this can be caught before a shopper does. Promoted as P54.

### W51. The editor's callbacks belonged to the first product the shopper opened.

**Cause.** The callbacks are handed to `load()` once and live as long as the page. They closed
over the context object of the first click, so after a reuse — a second product on the page, or
the same product after its markup was replaced — `addToBasketCallback` staged the design against
the first context's form, possibly detached. Latent since step 03; step 04's variant switch would
have made it routine.

**Rule.** The callbacks read a module-level `current` context, set on every open, and every
context is re-pointed at live markup (`refreshContext`) before it is read. Promoted as P55.

### W52. Personal preset values come from admin-ajax, not the REST API.

`customer.firstName` and the address variables are personal, and the product page may be served
from a full-page cache to someone else (P30). Version 1 and the Shopware reference both printed
them into the page.

The obvious fix — a REST route the browser calls — does not work here either. The REST API only
recognises a logged-in visitor when the request carries a valid `X-WP-Nonce`, and the only nonce
the storefront has is the one in the page, which on a cached page was minted for somebody else.
The request silently runs as a guest and every shopper gets the fallback.

admin-ajax identifies the visitor from the login cookie alone and is never page-cached; WordPress
sends `nocache_headers()` for it, and the handler sends them again. It takes **no input**, changes
nothing and returns only the caller's own values, so no nonce is needed: another site can make the
browser send the request but cannot read the answer. The page carries only a flag saying whether a
product needs it at all, so products without customer variables make no extra request.

Verified over real HTTP: a guest gets `{}` with `no-cache, no-store`; a request with only a
`logged_in` cookie and no nonce gets that user's values.

### W53. Every WordPress text sanitizer strips `%xx`, and tags inside JSON.

Two consequences, both designed around rather than suppressed:

- **Rows are posted as real fields** (`_printess_v2_form_fields[3][name]`), not as one JSON string
  in a hidden input. Sanitizing a JSON blob with `sanitize_textarea_field()` strips anything
  tag-shaped *inside the JSON* and can corrupt the whole structure; not sanitizing it at all fails
  PHPCS. `map_deep( wp_unslash( … ), 'sanitize_textarea_field' )` on an array is both correct and
  clean. A hidden marker field distinguishes "all rows deleted" from "the panel never rendered", so
  a failed panel can never wipe a product's presets.
- **Property ids are decoded.** `sanitize_title()` percent-encodes non-ASCII, so a Cyrillic
  attribute's key is `%d1%80…` — and the first save would have erased it. `Option_Map::property_id()`
  is `rawurldecode( sanitize_title() )`, and the variable validator accepts Unicode letters.

Stored with `wp_slash()`, because `update_post_meta()` unslashes and a value may contain a
backslash. The harness asserts `Back\slash "quoted"` and `50% off` both survive a save.

### W54. `cloneNode()` copies a "bound" flag without copying the listener.

The storefront marked bound containers with `data-printess-bound`. A quick view or a theme script
that clones the product markup copies the attribute, and the copy then looks bound while having no
click listener. Found by the step 04 harness replacing the container mid-session. Bound
containers are now tracked in a `WeakSet`, by node identity. (The admin rows editor guards its
cards the same way.)

### W55. Switching a WooCommerce variation from script.

What works, against WooCommerce's real `add-to-cart-variation.js` in both its modes:

- Set the `attribute_*` fields from the JS-side selection record, then dispatch **one native
  `change`** on the last field changed. WooCommerce's delegated jQuery handler sees native events,
  so the same dispatch serves the classic form and anything else listening.
- Listen **before** dispatching. Below the AJAX threshold (30 variations by default) WooCommerce
  resolves the variation inside the dispatch, and `found_variation` has fired before the next line.
- Above it, WooCommerce aborts its own previous `get_variation` request, so two quick switches
  produce **one** answer. Each switch therefore listens under its own event namespace
  (`found_variation.printessSwitch<id>`); a shared namespace let one request detach the other's
  listeners, and an old request's timeout could later detach a new one's.
- `reset_data` is the "no such combination" answer. A `<select>` silently refuses a value it has no
  option for, so the field is read back after assignment.
- An add-to-basket that arrives while a lookup is still running waits for it; staging earlier would
  read the empty `variation_id` WooCommerce sets while it looks.
- The URL gets the `attribute_*` query arguments via `replaceState`, which WooCommerce itself uses
  to preselect a variation on reload.

A harness note that cost time: WooCommerce fills `$wc_product_attributes` on `init`, so a global
attribute created mid-request has no label until the global is filled by hand.

### W56. Check the template against what is *saved*, and match values by key or label.

Two things the template check on the product screen has to get right, found building its
"Check again" button:

- **WooCommerce saves the attributes tab over AJAX**, without reloading the screen. A check that
  compares the template with the options the page was rendered with would keep reporting a problem
  the merchant has already fixed. "Check again" asks the server for the saved options
  (`GET /product/options`) and fetches the template past both the browser's and the transient
  cache.
- **A list entry has a key and a label, and either can be what the shop uses.** Wallpaper's size
  field is `DOCUMENT_SIZE`, labelled `Size`, with keys like `75x125` and labels like `75cm x 125cm`;
  the product's option values are the labels. The editor's `formFieldChangedCallback` passes both
  (`value` and `label`), and the storefront matches either, so the check does too. Anything that
  matches only when case is ignored is reported as a warning, because the storefront compares
  exactly.

### W57. WooCommerce's product panel CSS is written for its own label column.

Two rules in `woocommerce/assets/css/admin.css` break any custom layout placed inside
`.woocommerce_options_panel`, which is what every product data tab is:

- `.woocommerce_options_panel label { float: left; width: 150px; margin: 0 0 0 -150px }` builds
  WooCommerce's label column out of the padding of `p.form-field`. Anywhere else it drags the label
  150px to the left, **underneath** the control beside it. Text inputs and selects are floated at
  50% width by sibling rules.
- `#woocommerce-product-data` and `.panel-wrap.product_data` are `overflow: hidden`, so an
  absolutely positioned popup near the bottom of a tab is cut off.

The first is undone inside the Printess panel with a two-class selector
(`.printess-product-panel.woocommerce_options_panel label`), which wins whichever stylesheet loads
last. The second cannot be undone without breaking WooCommerce's tab layout, so
`<printess-select>` measures the space instead: viewport and every clipping ancestor, opening
upwards when there is more room there and shortening its list to fit. A third, smaller one: WordPress 7 sizes native
selects and inputs at 40px (`forms.css`), so a custom control has to copy that height or it sits
a few pixels short beside a native one in the same row. Both were invisible in
jsdom, which does no layout; they were found and verified with headless Chromium
(`shot.mjs`, `clip.mjs` in the scratchpad) against the real product screen.

### W58. Colour fields are lists the API does not enumerate.

`/template/formFields/list` describes the control in `userInterface`. Lists are `select-list`,
`select-list+info`, `tab-list`, `image-list`, `image-list+caption`, `color-list` and `color`.
A `color-list` returns its entries (hex key, colour-name label); a field with `dataType: color`
and a `textbox` control returns **none**, although the editor offers the template's colours and
the field reads, writes and — when Price Relevant — reports changes like any other. So "no
entries" must mean "values not listed", never "not a list": the template check says nothing about
it, and the variant sync keeps the product's own values for it rather than removing them all.

### W59. Building variations from a template without destroying the merchant's work.

What `Variant_Sync` does, and why each rule is there:

- **One plan function for preview and apply**, fed the merchant's choices, never a change list,
  so what is applied is what was shown.
- **Labels win.** A local option takes the field's label and its values the entries' labels,
  whatever they matched by — name, key, or only ignoring case. Labels are what the shopper reads in
  the editor, and a reserved name such as `DOCUMENT_SIZE` cannot be renamed in the template at all,
  so its label is the only wording a merchant controls. Renaming re-keys the attribute
  (`document_size` → `size`), and existing variations follow to the new key.
- **Existing variations are updated in place** wherever they still fit, because their price,
  stock, SKU and images are the merchant's work. A new option gives every existing variation its
  first value.
- **Removing an option makes variations collide.** Size × Colour minus Colour leaves six
  "Size: A4" variations; the oldest is kept, the others are merged away and listed as such.
  Keeping the option is how to keep them apart.
- **Keeping a variation keeps its values and options**, or it would point at a value the product
  no longer has.
- **New variations copy** price, sale dates, tax, stock status, shipping class, size and a
  per-variation Printess template from the variation sharing most values — never the SKU (must be
  unique) or a stock quantity (would count stock twice).
- **Global attributes are shared**: terms are added when missing, never renamed or deleted;
  a case difference is reported instead.
- **Capped per run** at WooCommerce's own `WC_MAX_LINKED_VARIATIONS` (50), filterable through
  `printess_v2_sync_max_new_variations`; the dialog says how many remain.

### W60. WooCommerce's meta box error queue prints where nobody looks.

`WC_Admin_Meta_Boxes::add_error()` queues a message for the top of the next admin screen. For a
problem with one row in one tab it is the wrong place: the merchant is looking at the tab, the
message is a screen-height away, and by then the offending row has been dropped from the form.
Refused rows are now kept in a short transient (per product and user) and rendered back into the
editor on the next load, marked, with the message directly above them.

### W61. A colour's name only exists inside the running editor.

**Symptom.** Every colour switches the variation except one. The template check shows nothing,
because it cannot compare a colour field's values at all (W58).

**Cause.** The template called it "Grey green", the product "Gray green". A colour field reports
the colour's **name** as its value, with an empty `label`, so nothing matched. The names are not in
`/template/formFields/list` or `/template/details`; the editor has them as its colour properties
(`getAllProperties()`, kind `color`, id `CO_<name>`).

**Rule.** Spell the product's colour values exactly like the template's colours. `editor.js` logs
in debug mode when the editor picks a value for one of the product's options that the product
does not have — the one place such a mismatch can be seen.

Two things that cost time on the way:
- **The editor refuses plain http** ("You must use https for the Printess Editor"). A headless
  probe has to use `https://` with certificate errors ignored.
- **Mutating a `WC_Product_Attribute` in place and saving does nothing.** `set_attributes()` sees
  the same objects it already holds and records no change. Clone the attribute first.
  `Variant_Sync` does; an ad-hoc fix did not.

## Interim variation price in the editor (before step 08)

### W62. The variation belongs to the form, not to our container.

**Symptom.** The editor showed the product's own price — on a variable product the lowest
variation's — on open and on every reopen, and the right price only after a switch made inside
the editor.

**Cause.** The chosen variation was remembered per `.printess-design` container. A form can hold
two: a theme that fires the button hook twice, a page builder repeating a block, or — where it was
found — the harness, whose fixture is the real render and so already contains one, to which it
added a second. `bindVariations()` begins with `$form.off( '.printess' )`, so the second
container's bind removed the first's listeners. The editor opened from the first container; the
variation had been recorded under the second.

**Rule.** Key the chosen variation by the **form**. (The first version also sent the price on open,
on reopen and on `found_variation`. That was the wrong moment altogether; see W63.)

Still open from this: with two containers in one form, only the last one's `applyState()` runs, so
the other's button never activates. The price no longer depends on it; the button does.

**Choices worth justifying to another integration:**
- **Source.** WooCommerce's `found_variation` data (`display_price`, `display_regular_price`),
  which is its own answer for this customer, currency and tax display. Never the price markup on
  the page, which the theme owns (P14).
- **Formatting is the shop's, not `Intl`'s.** Symbol, position, separators and decimals travel as
  `printessConfig.currency`. This shop is JPY with no decimals; a WooCommerce shop's price format
  is a setting, not a function of the page language. Two traps in doing it by hand: `toFixed`
  rounds the binary value (1.005 → "1.00" where PHP's `number_format()` says "1.01"), so round by
  shifting the exponent; and `String.replace` treats `$&`, `$'` in a replacement string as
  patterns, so replace through functions.
- **Trimmed zeros are asked of `wc_price()`, not of WooCommerce's filter.** Calling
  `apply_filters( 'woocommerce_price_trim_zeros', … )` is flagged by PHPCS as an unprefixed hook,
  and rightly so in spirit: the plugin does not invoke other plugins' hooks (the theme report uses
  `has_filter()` for the same reason). Formatting `1` and looking for the decimal separator gives
  the answer with every filter already applied.
- **The tax suffix** becomes the editor's `legalNotice` only when it has no `{price_…}`
  placeholder. Those resolve against one price and would go stale on the first switch.
- **It is interim and display-only**: the shop's per-unit price, not moved by the design. Nothing
  is posted back. Step 08 replaces the source and keeps the plumbing.
- **When** it is sent is W63.

### W63. The price is an answer to the editor's price callback, and nothing else.

**Symptom** (reported by the merchant). With the price sent on open, on reopen and on
`found_variation`, the editor kept displaying its price update as in progress.

**Cause.** The editor raises `priceChangeCallback` after the initial load, about 0.9 s after every
price-relevant change and after a reuse (measured in the real editor on Wallpaper, 2026-09-28), and
then shows its price as updating until `refreshPriceDisplay` answers. A refresh sent on the shop's
own schedule lands in the middle of that and is replaced by the progress display.

**Rule, as built in `editor.js`:**
- `priceChangeCallback` keeps `lastPriceInfo` synchronously, takes a request id and hands over to
  `onPriceChanged()` in `setTimeout( …, 0 )`. Every call is answered — even when the value matches
  nothing, with the kept variation's price — and `refreshPriceDisplay` is called nowhere else.
- The callback carries **every** price-relevant field, so it drives the variant as well:
  `takeOptions()` matches them through the option map, records them in `selection` and switches
  the form where it differs. The price comes from `resolveVariation()` over the form's current
  options with `selection` laid over them, from the form's own `data-product_variations`, so it
  does not wait for the page. On an AJAX-resolved product (no variation data in the page) it waits
  for the switch and answers from `found_variation`; an overtaken answer is dropped.
- `formFieldChangedCallback` still starts the switch, ~0.9 s earlier, so an add made in between
  gets the right variation. `takeOptions()` starts nothing for an option the form already has, so
  both callbacks reporting one change switch once.
- The runtime entry is `{value, tag, label, length, type, uiLabel}` keyed by the field's name —
  Wallpaper's size is `DOCUMENT_SIZE` with `uiLabel: "Size"`, `value: "75x300"`,
  `label: "75cm x 300cm"` — so matching is by name or `uiLabel`, and value or `label`, as for the
  change callback.
- A callback before `load()` has returned the instance is answered once it has.
- `resolveVariation()` is pure (variation list + options → variation), so the cart line editor of
  step 05 can use it without a product form. Step 05 must honour the same contract.

**Also cost time:** this shop is in WooCommerce's **coming-soon mode**. An anonymous request for a
product page gets a placeholder with no product form and no plugin markup, which looks exactly
like the storefront failing to render. Fetch as a logged-in admin, as `render-check.php` does.

## Cart line editing (step 05)

### W64. On a REST request the cart is empty until someone calls `get_cart()`.

**Symptom.** The edit page's save answered "This design is no longer in your cart." for a line
that was plainly in it. Checking the phase 1 route with the same eyes: `POST /cart/add` (the
*direct* transport, for pages without a usable add-to-cart form) on a guest cart that already held
a plain line left a cart holding **only** the design. The shopper's other lines were gone.

**Cause.** WooCommerce loads a cart's lines from the session on `wp_loaded`. On a REST request it
creates no cart at all (see `ensure_cart()`), and `wc_load_cart()` creates one during
dispatch — after `wp_loaded`. From then on only `WC_Cart::get_cart()` loads the lines.
`get_cart_item()` and `get_cart_contents()` read them directly, and `add_to_cart()` only asks for
them on the managed-stock path. An add on the unloaded cart saved a one-line cart.

**Why nothing caught it.** Every in-process test builds its cart in memory; the merchant's browser
round trips used the form transport, which never goes through REST. It needs real HTTP, a real
session cookie and a cart that already holds another line — now `tools/harness/http-cart-check.php`.

**Rule.** `Storefront_Controller::ensure_cart()` calls `get_cart()` after `wc_load_cart()`, for
every route; `Cart_Line_Editor::cart()` does too, for any other caller.

### W65. Cart line editing: the choices, for another integration.

- **The link is an item data row** (`woocommerce_get_item_data`), not template markup: the classic
  cart, mini-cart widget and checkout review print it through `wc_get_formatted_cart_item_data()`,
  and the Cart, Checkout and Mini-Cart blocks get it from the Store API, whose client keeps
  `<a href class>` in these rows. Verified in all six, on this block theme and by rendering
  WooCommerce's own classic templates. Version 1 scraped and polled the block's DOM.
- **The edit page is a standalone document** at `template_redirect` from a public query var on the
  cart URL: no rewrite rules, no theme template, only the plugin's assets (the theme's head and
  footer on request, for consent tools). Plain `$_GET` reading would have needed two
  `phpcs:ignore` lines; a registered query var read with `get_query_var()` needs none.
- **The replacement** takes the line out with `set_cart_contents()` (not `remove_cart_item()`, so
  no "undo" notice and no removal hooks), adds the clone, restores the snapshot on refusal with
  WooCommerce's own reason (`Cart_Bridge::refusal_reason()`, now shared), and puts the clone at
  the original's position. Out first, because with managed stock the original counts against the
  stock. Same computed line id → nothing to do.
- **A nonce here but not on `/cart/add`**: the edit page is never cached, so the nonce is fresh;
  guest nonces are bound to the WooCommerce session.
- **A refusal keeps the editor open** with the reason, instead of the guide's "go to the cart
  anyway": a sold-out size is the usual refusal, and the shopper can pick another.
- **`core.js`** now holds what the product page and the edit page must agree on: formatting,
  variation resolution, option matching, the price answer and the base load parameters.
- **Found in the screenshot, not a bug:** after the replace, the new line's link looked
  unstyled — the test's mouse was still hovering where it had clicked, and this theme drops the
  underline on hover. The test now asserts the link and moves the mouse away.

### W66. Merge templates: the choices, for another integration.

- **One row model for every stored shape** (`Product\Merge_Templates::normalize()`): rows, a single
  row, version 1's string list, JSON and HTML-encoded JSON (version 1 saved variation names through
  `esc_attr()`), and a plain string. No migration step; the shape is fixed on the next save.
- **`documentName` belongs to the merged template** (skill P66). The session notes had planned a
  picker over the *product's* documents; the typings and the upstream example say otherwise. The
  document picker reads the row's own template.
- **Pasted snippet ids are looked up**, not trusted: a bare id becomes `sid~<id>`, and a global one
  gets its `~gid`, from `/layoutSnippets/loadbyid` — which wants bare ids and returns `[]` for a
  stored reference (skill P64; found live before any code relied on it).
- **The snippet tag and keyword are filters only**, built by the script and never posted.
- **Verified in the real editor** with `getAppliedLayouts()` and pixels, not form fields: merged
  frames are not form fields, and `getFormFieldsAsProperties()` returned `[]` for both the plain and
  the merged template (`step06-e2e.mjs`).

### W67. Version 1's "Is merge template" variation was read as a template override.

- Symptom (latent; no product on this shop used it): a variation ticked "Is merge template" in
  version 1 would open its merge template **on its own**, without the product's template.
- Cause: the legacy reader mapped `printess_template_name` on a variation to the template override,
  ignoring `printess_template_is_merge_template = "on"`. Version 1 loaded the parent's template and
  merged the variation's after the parent's merge templates.
- Fix: `Legacy_Product_Meta` returns no template for such a variation (the parent's applies) and
  gives it a merge list of the parent's version 1 entries plus its own. Version 1 also stored these
  names HTML-encoded (`Size &amp; Color`); template names read from version 1 are now decoded.

### W68. Emptying a list version 1 still holds brings version 1's list back.

- Cause: an empty value is deleted, and a deleted value falls back to version 1's keys. For merge
  templates that would undo the merchant's "remove all".
- Fix: when the list is emptied and version 1 still has entries for that post, store the explicit
  JSON `[]`, which counts as a value. A variation in that state does not inherit the parent's list;
  that is what removing version 1's entries meant there. Templates have the same latent issue and
  were left as they are.

### W69. "Add to basket" on a simple product reloaded the page and added nothing.

- Symptom: found by the step 06 browser test, the first on a simple product. The editor closed, the
  form posted, the product page came back without a notice, and the cart was unchanged.
- Cause: the form transport called `form.requestSubmit()` without a submitter. WooCommerce's simple
  product form names the product only through `<button name="add-to-cart" value="<id>">`, which is
  posted only when it is the submitter. Variable products carry a hidden `add-to-cart` input, so
  every earlier browser test (all on Wallpaper) passed. Phase 1 code.
- Fix: `requestSubmit( button )` with the shop's own `[type=submit][name=add-to-cart]` (or the
  first submit button). Asserted in `step04-editor.mjs` and live in `step06-e2e.mjs`. Skill P65.

### W70. Custom pricing: the choices, for another integration.

- **One calculator** (`Pricing\Price_Calculator`, pure, no WordPress) behind both the cart
  (`Pricing\Cart_Pricing` on `woocommerce_before_calculate_totals`, priority 20) and the preview
  (`GET /printess/v2/price`, `Rest\Price_Controller`). The browser never sends a price; the preview
  is public, read-only and `no-store`, and only published, personalizable products answer.
- **Idempotent without a stale base** (skill P68): `Cart_Pricing` remembers per product object the
  price it set and the surcharge in it. Price unchanged → surcharge taken off and re-added; price
  changed by someone else → that is the new base. A first version restored the price remembered at
  the first calculation, which would have overwritten a quantity-tier extension.
- **Display amounts** go through `wc_get_price_to_display()` and are stored in the breakdown
  (`displayPageSurcharge`, `ruleSurcharges[].displayPrice`), so orders show what the shopper saw.
- **The page resolves the variation** and sends its id; the preview only checks it belongs to the
  product. `customPricing` in the page config means "ask"; without it the interim local price
  stays and no request is made. A failed preview answers with the local price (P60: never leave a
  callback unanswered); an overtaken one is dropped; identical questions are asked once per page.
- **Form fields are read by `Design_Session::form_fields()`** in the preview too (made public), so the
  preview and the cart flatten and bound them identically.
- **Rows** come from one place (`Pricing\Line_Details`): the cart through `woocommerce_get_item_data`
  (classic and Store API), the order through `woocommerce_order_item_get_formatted_meta_data`
  (order received, My Account, emails, admin). Plain-text values; amounts per unit.
- **Labels per language** only when WPML or Polylang is active (`Compat\Multilingual::languages()`);
  otherwise one text field, stored as a string.

### W71. The page count showed on every personalized line; now only where the product asks.

- Before 2026-10-01 `Storefront\Cart` added "Pages: n" to every personalized cart line with a
  page count — "Pages: 1" under every wallpaper. The merchant asked for a per-product switch, off by
  default (`_printess_v2_show_page_count`). The choice is copied to the order line at checkout
  (`_printess-show-page-count`) so a later change does not rewrite old orders.
- Version 1 never showed it. Its `printess_page_count_option` is a different thing (the attribute
  holding a book's page count, step 07).

### W72. A list field's value is its key, so a price condition must hold the key.

- Seen in the real editor (`step08-e2e.mjs` probe): `DOCUMENT_SIZE: {value: "75x300", label:
  "75cm x 300cm"}`. The cart stores the flattened `value`, so a condition on the label never matches.
  The condition's value picker shows labels and writes keys (skill P67).

### W73. Tests read the live product 71, which the merchant changed.

- On 2026-10-01 product 71 was edited (Size × Color became one "Text Style" attribute) while
  `step04-test.php` and `fixture.php` (for `step04-editor.mjs`) read it as a fixture. Both now build
  a scratch product of the old shape and delete it. Live products are the merchant's to change; a
  test reads one only to check a live render, never as its fixture.


### W74. "Adding pages does not change the price" — the book started below the included pages.

- Reported on Photobook (1440): 38 pages included, the self-designed Magic Photobook starts at 28,
  and the editor's "+" adds 4 pages. The first clicks are free by configuration; the price moves from
  40 pages on. Verified in the real editor (28 → 56 pages: ¥50, 50, 50, 53, 59, 65, 71, 77).
- The editor's start differs by path: the AI path reported 40 then 38 pages, "design it yourself" 28.
- Made visible rather than changed: the debug log now prints the page count, the pages charged and
  the surcharge with every price, and the Pricing card explains the included pages.

### W75. Photobooks: what the real editor does with book settings and page counts.

All found live (`step07-e2e.mjs` and its probes), on this account's Magic Photobook and BookTemplate:

- `bookSettings` with `initialFreestylePhotobookPages: 32` (and minPages 20) → the freestyle book
  starts with 32 pages. Through `adjustBook()` that key does nothing (upstream says so too).
- `bookInsidePages: 24` on the **BookTemplate** → 24 pages. On the **Magic Photobook** → ignored:
  choosing "Gestalten Sie das Buch selbst" rebuilds the book from its freestyle start (40 here, its
  minimum at the default size). `setBookInsidePages()` and `addSpreads()` afterwards changed the
  page list but not the `pageCount` the price callback reported.
- `bookSettings: {initialFreestylePhotobookPages: 24}` sent to the **BookTemplate** → it opened with
  **6** pages. So `bookSettings` only go to products whose Magic Photobook switch is on (the config
  carries `magic: true` for that, even with no field filled), and only those get the page count as
  the freestyle start as well.
- The editor's "+" adds 2 pages on the scratch book (4 on the merchant's Photobook): page count
  option values must match reachable counts. 48 → 50 matched nothing and changed nothing; 52
  switched the product to "52 Pages" and its price.
- The skill's step 07 said "adjustBook after load" only; corrected (skill P69).

### W76. Step 07: the choices, for another integration.

- **Two exclusions, on the server too** (merchant, 2026-10-01): Magic Photobook settings ↔ fixed
  count, and a product option for the page count ↔ fixed count. The card shows the theme on its
  own line and the option and the fixed count side by side, each blocking the other with a reason.
- **Mutual exclusion on the server too:** both switches posted on → the one that was on stays,
  the other is refused with a message shown in the card on the next render (transient, as W60);
  neither on before → the fixed count gives way. A switched-off mode's fields are disabled, so not
  posted, and its stored values are kept.
- **Version 1's page count option is a plain alias** (`printess_page_count_option` stored the
  attribute's name, as version 2 does). It is resolved to the option map's group id on the server.
- **The page count becomes an option "field"** (`core.pageCountField()`), so the step 04 option
  recording and variant switch do the rest, on the product page and the cart edit page alike.
- **Theme on the edit page:** the guide wants `PHOTOBOOK_THEME` passed when reopening a design; it is
  the only form field the edit page sends, and only when a theme is set.


### W77. WooCommerce's "Order again" sells a design as a blank product.

**Symptom.** A completed order with a personalized line: "Order again" puts the product in the
cart with no design on it. Paid like that, it is a product nobody personalized.

**Cause.** `WC_Cart_Session::populate_cart_from_order()` builds the cart lines itself and never
calls `add_to_cart()`, so `woocommerce_add_cart_item_data` (where the design is attached) never
runs. It only offers `woocommerce_order_again_cart_item_data`, which could copy the ordered save
token, and the skill says a new line must never reuse the ordered token.

**Rule.** The merchant's choice (2026-10-06): the button is **hidden** on orders that contain a
design (`remove_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' )`
at priority 5, put back at 11 for the next order). Where it cannot be hidden (a theme's own button,
a typed `?order_again=` address), `woocommerce_order_again_cart_item_data` flags the personalized
lines and `woocommerce_add_to_cart_validation`, which the copy loop does call, refuses them with
one notice linking to the order. Plain lines are still copied. Then WooCommerce counts the refused
lines as "currently unavailable": that error is the first one added after `woocommerce_ordered_again`,
so `woocommerce_add_error` drops it when designs were all that was missing, or restates it with
the lines that really were unavailable.

### W78. `woocommerce_order_item_meta_end` fires in emails too.

The hook that reaches both the classic order details and the Order Confirmation block
(`OrderConfirmation\Totals` prints it) is also printed by `emails/email-order-items.php`, with
`$plain_text` **false** for HTML mails. A button there would send a guest a link that needs a
login or the order key. Skipped while `doing_action( 'woocommerce_email_order_details' )` or
`'woocommerce_email_order_items'`, and whenever `$plain_text` is set.

### W79. Reorder lives as long as the save token, and this plugin does not extend it.

Save tokens expire after 30 days by default. Version 1 extended ordered designs at checkout
(`/savetoken/lifetime/extend`, setting "ordered design lifetime") and wrote the date on the line as
`_printess-valid-until`. The merchant chose **not** to extend in version 2 (2026-10-06), so "Open
in editor" is shown only while the design should still open: until `_printess-valid-until` where an
old order has it, else the order date plus 30 days (filter `printess_v2_reorder_design_lifetime_days`).
The token is a little older than the order (it was made at add to cart), so a design can expire a
little before the button goes; the reopen page then says the design may no longer be available,
with the way back. "Restart production" (step 09) has the same limit.

### W80. Guest reorder: the order key is the proof, and the button may vouch for it.

WooCommerce shows a guest order's lines only to a visitor it has let in (order-received page and
Order Confirmation block: the `key` in the address; tracking form: the email address), so while it
prints them the button carries the order's own key. The reopen page and the save check the key
again with `hash_equals()`. A WordPress nonce proves nothing here: every guest without a session
shares one. A customer's order is reopened only by that customer, logged in — not by an admin
viewing it, either.

**Not tested in a browser:** the shop is in coming-soon mode, which shows anonymous visitors a
placeholder (W62), so the guest path is covered in-process only (`step11-test.php`: wrong key 403,
right key 201, order unchanged).

### W81. A design template's form fields are only half the template.

**Symptom.** The template check warned "The template has no form field called …" for options whose
form fields are plainly in the editor on the product page, and the preselected-field and price-rule
pickers did not offer them either.

**Cause.** Printess has two template types that belong together. A **design** template names a
**base** template, and what a shop opens is the *base* template with the design merged into it.
Form fields wanted on every product are put on the base template once and reach every design
template through that merge. `/template/formFields/list` reads one template and resolves nothing:
asked for the design template it returns neither the base template's fields nor a sign that there
is a base template.

**Rule.** `Catalog::template_form_fields()` asks `/template/details` for the template first and
reads `template.baseTemplate` (`null` when there is none), then reads that template's form fields
too and appends them under every name the chosen template does not define itself. Every screen that
goes through that method — the check, the preselected rows, the price rules, building options from
the template — sees them. The check names the base template it read, so the merchant can tell where
a field comes from.

The stored name carries the version and where the template lives, and is stripped the way Printess
strips it when it loads the template for the editor: `~draft`, `~published`, `~merged`, then a
trailing `~gid`. The published version is read unless the name says `~draft`. A `~gid` base template
belongs to the **global** account, which `/template/formFields/list` cannot reach (it resolves names
in the account the token belongs to) — that is reported in `baseTemplateError` and the check still
shows everything else, rather than failing.

**General lesson.** Before comparing a shop's options against "the template", ask what the shopper's
template actually is. Here it is a merge of two.

### W81. The plugin stylesheet is not on the pages that show orders.

**Symptom.** "Add to basket" in the customer's order view hung over the row's bottom border.

**Cause.** The button carries the theme's button classes (`wp-element-button`, 16px padding), and
the plugin's `display: inline-block` for it lives in `storefront.css`, which only loaded on product
pages and the editor pages. As an inline element the padding takes no room in the line, so the
button spilled out of its paragraph and, with a 9px cell padding, past the cell.

**Rule.** A button printed on a page the plugin does not otherwise style needs the stylesheet there:
`Reorder` queues it on `wp_enqueue_scripts` for My Account and the order-received page, and the
button queues it again for any other page that prints order details (it then arrives in the
footer). `step11-e2e.mjs` checks the button stays inside its cell.

### W82. The Order Confirmation block prints no WooCommerce notices.

My Account prints the session's notices; the block-theme order-received page (Order Confirmation
blocks) does not. A plain line's "Add to basket" clicked there returned with nothing to show, and
"added to your cart" turned up later in the cart. `Reorder::print_notices()` prints waiting notices
on `woocommerce_order_details_before_order_table` (the classic template and the block's `Totals`
both fire it) on the order-received page only; `wc_print_notices()` clears what it prints, so a
page that prints them itself never shows them twice.

### W83. Plain lines on orders whose "Order again" is hidden (merchant, 2026-10-06).

Hiding "Order again" on orders with a design (W77) took the only way to buy their plain lines again.
Those lines now get the same "Add to basket" label, but it adds them straight to the cart: a GET link
with a nonce (as WooCommerce's own "Order again" is), ownership checked as for designs (customer id,
or the guest's order key), the ordered product, variation, attributes and quantity through
`WC()->cart->add_to_cart()` so stock checks and notices are WooCommerce's. Not offered when the shop
keeps "Order again" (`printess_v2_hide_order_again_button` false) or on orders without designs.

### W84. "Edit design" as a button, without leaving the item data row (merchant, 2026-10-06).

The merchant wanted the link more prominent, "as a button on the bottom of the properties list".
It stays a `woocommerce_get_item_data` row (P63), so it still reaches every cart; only CSS changes
how the row looks:

- **The Cart, Checkout and Mini-Cart blocks print the plugin's rows above the variation
  attributes**: `.wc-block-components-product-metadata` holds two sibling
  `.wc-block-components-product-details` lists, item data first. The container becomes a flex
  column and the list holding the button gets `order: 10`, which also takes "Pages: 40" below size
  and colour, before the button.
- **The label**: the block prints `<span class="…__name">Design:</span>` (its class comes from the
  translated key, so the rules find the row with `:has(.printess-edit-design--button)` instead),
  and the previous row's " / " separator; both hidden. The classic `dl.variation` prints
  `<dt>Design:</dt>`, which WooCommerce or the theme styles more specifically than any selector here
  could match, so that one rule is `display: none !important`.
- **The Store API sanitizer keeps `class`** on links in item data (allowed attributes `target href
  rel name download class title`), so the theme's `button` / `wp-element-button` classes reach the
  block cart and give the button the theme's colours.
- **The stylesheet has to be wherever a cart is**: cart and checkout pages, and wherever the
  Mini-Cart block renders (`render_block_woocommerce/mini-cart`, which a block theme renders before
  the head) or the classic widget (`woocommerce_before_mini_cart`).
- Filter `printess_v2_edit_design_classes` returning only `printess-edit-design` brings back the
  plain link. `step05-shot.mjs` checks all four places (classic through a temporary private page
  with `[woocommerce_cart]`, deleted afterwards).

### W85. "Newest items first" sorts the cart itself, by a time that is not part of the line key.

The merchant asked for an option to list the newest cart items first (2026-10-06); version 1 did it
always. Choices, and why:

- **Sort the stored cart, not a view of it.** Every rendering (classic templates, the Store API
  behind the blocks, the checkout, the order lines) lists `WC()->cart` in its own order, so sorting
  that one array covers them all with no template or block touched. Reversing it in the
  `woocommerce_get_cart_contents` filter instead would look the same but flips the stored order on
  every save, because WooCommerce saves the session from that same getter.
- **A time per line, not "move the new line to the top".** Sorting from a stored time keeps the
  order right after the setting is switched either way, and for carts filled before it existed
  (no time: the oldest, in their own order). Switched off, the cart goes back to the order the items
  were added in.
- **Not in the cart item data.** Version 1 added `printess_date_added` in `woocommerce_add_cart_item_data`;
  that data is hashed into the line key, so adding the same plain product twice made two lines
  instead of quantity 2. Here the time is set in `woocommerce_add_cart_item`, after the key exists.
  WooCommerce stores every field of a line in the session and restores it, so nothing else is needed.
- **One time per request.** A bundle adds its parts during the parent's add; equal times keep their
  order, so they stay together, parent first.
- **Changed lines keep their time**: a quantity raise does not create a line, and a step 05 edit
  clones the line with everything on it. When it is on, the order the checkout creates is newest
  first as well.
- Sorted in `woocommerce_cart_contents_changed` (after every add, so the same request's Store API
  response is already sorted) and `woocommerce_cart_loaded_from_session`.

### W86. Version 1's "Default dropshipping" was not a default.

Its label was "Overwrite product drop shipper in case of template mode": v1 applied it only to
products set to "Use template settings" (0), and a product set to "No dropshipping" (-1) was never
dropshipped. The integration guide's global setting is a default for every product without a
setting, with no opt-out. Imported as the guide reads it, a v1 product the merchant had excluded
would have started shipping on the day of the switch. Fixed by a product mode `off` and by mapping
v1 product values to what v1 did (SETTINGS-KEYS, "Dropshipping"). Merchant's decision, 2026-10-06.

### W87. A linked dropship id must be new for every production run.

The backend groups linked lines by `linkedOrderLineItemsId`. Reusing one (a restart, a reorder, a
second shop on the same account with the same order number) attaches the new lines to an old
shipment whose `linkedOrderLineItems` count no longer matches — what broke reorders on Shopify. The
id is `<host>-<order>-<UTC time with ms>`; a run is what is produced together (the paid order's
lines, or one line approved or restarted on its own, which is then a shipment of its own). In
approval mode an approved line is therefore its own parcel, unless the merchant uses "Approve all N
lines", which approves every waiting line in one run (added 2026-10-06 at the merchant's request,
with a note on each waiting dropship line saying that approving it alone ships it separately).

### W88. A harness that writes a setting must restore every setting it writes.

`step10-test.php` switched "Review designs before sending them to production" off and on for its
approval case and, in its first run, restored the two dropshipping options but not that one: the
live shop's approval was off for a few seconds and then left off, until noticed and restored to its
read value (`'1'`) straight away. A paid order in that window would have gone into production
unreviewed. The suite now reads and restores it like the others and reports it in its last line.
Any new harness: list every option it touches at the top, restore all of them in `finally`.

### W89. A dropship line whose address Printess does not take is an error, not a parcel without address.

The guide's reference sends `dropshipDataId: null` when `/dropshipData/save` fails. Here the line
goes to `error` before anything is produced ("The shipping address could not be sent to Printess
for dropshipping: …"); "Restart production" tries the address again. Merchant's decision.

### W90. An unticked checkbox is absent from the request, so `filter_input( …, FILTER_REQUIRE_ARRAY )` returns `null`, not an array.

Reported from the field as a warning in a merchant's log: `Trying to access array offset on null`,
`printess.php` line 3199 — v1 1.6.92/1.6.93, the same statement still live at line 3219 of 1.6.96.
v1's `printess_save_custom_field_variations()` reads two posted arrays and guards only the first:

```php
$template_names    = filter_input( INPUT_POST, 'printess_template_name', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
$is_merge_template = filter_input( INPUT_POST, 'printess_template_is_merge_template', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );

if ( ! isset( $template_names ) ) {
    return;
}

$template_name     = $template_names[ $i ];
$is_merge_template = $is_merge_template[ $i ];   // warning
```

- **Cause.** The merge flag is a checkbox, and a browser posts nothing at all for an unticked one.
  With no variation ticked the whole field is missing from the request, `filter_input()` returns
  `null`, and indexing `null` warns. This is the *normal* configuration, not an edge case: every
  merchant who does not use merge templates got one warning per variation on every variable-product
  save, which is why it surfaced as log noise rather than as a broken feature. The one `isset()`
  also guards the wrong thing — it proves the array exists, never that the index does, so a product
  where only *some* variations are ticked warns `Undefined array key` on the others.
- **Rule.** Guard the index you actually read, not the array you read it from: `$a[ $i ] ?? null`.
  Treat "field absent" and "field present but this row unticked" as the same case, because for a
  checkbox they mean the same thing.
- **General lesson.** Any shop system's product-variant form has this shape. A boolean per row is
  never transmitted as `false`; it is transmitted as *nothing*, and the row index you are saving
  may be missing from a map built only from the ticked rows. Never derive "how many rows were
  posted" from a checkbox field.
- **v2 does not have this.** `Product_Tab::save_variation()` reads every `$_POST` entry through
  `isset( $_POST[ $field ][ $loop ] )` before touching it, and treats a missing merge marker as an
  early return. Fixed in v1 1.6.97 with `?? null` on both reads; the stored meta is unchanged in
  every case (verified old-vs-new over real POST bodies — an unticked box still clears the flag).

### W91. An api wrapper that throws is only safe if every entry point that reaches it catches.

Reported from the field: a merchant saw a white screen when clicking "Approve and send to
production." on an order, and could find no log entry anywhere.

- **Cause.** v1's `PrintessApi::send_post_request()` throws on a transport failure *and* on any
  non-2xx response. Four request handlers reach it — approve, manual status check, save edited line
  item, and the automatic `woocommerce_order_status_processing` hook — and not one of them had a
  try/catch. An uncaught exception inside a hook is a PHP fatal, so the response was a blank 500.
  The approve link points at `home_url()`, so the fatal happened on the storefront, where the
  merchant has no idea what to look at. The author *had* wrapped two of the less important calls
  (`get_dropshipping_info()`, `unexpire_save_token()`) in try/catch with a logger call, which is
  what makes this look deliberate rather than forgotten.
- **Rule.** A throwing api client needs a catch at every request handler, not at the clever call
  sites. Decide once, at the boundary: a handler that a merchant can click must never be able to
  end in an exception. Record the failure where the merchant will look, and send them back to the
  screen they came from.
- **The "no log entry" half is its own trap, and the more useful lesson.** The plugin logs through
  `wc_get_logger()` in several places, so the merchant quite reasonably searched WooCommerce →
  Status → Logs for a Printess source and found nothing — the production path logged nothing at
  all. Two things follow. First: **log the path that matters most, not only the ones that were easy
  to wrap.** Second: WooCommerce registers its own shutdown handler
  (`WooCommerce::log_errors()`, `includes/class-woocommerce.php`) that writes `E_ERROR` — which an
  uncaught exception becomes — to the log source **`fatal-errors`**. So the entry *did* exist, under
  a source nobody thinks to open. When a shop system swallows your crash, find out where its own
  crash log lives before concluding there is no evidence.
- **General lesson.** "There is no log entry" almost never means "there was no error". It means the
  error went somewhere the integration does not own: the host's PHP error log, or the shop system's
  own fatal log.
- **v2 does not have this.** `Production_Service` catches `Throwable` at every entry, routes
  failures through `fail()` (line status `error`, message on the item, logger entry), and
  `produce_order_by_id()` carries an explicit comment that a production failure must never stop an
  order from being paid. Fixed in v1 1.6.98 by catching at all four handlers, logging under
  `printess-editor`, adding an order note and showing an admin notice. The api error text carries
  the whole production payload, so the note and the notice get a 300-character summary while the
  log keeps the full message.

### W92. WordPress's `.button` beats the `hidden` attribute, so a hidden admin button stays on screen.

Found while testing step 12: an order with **one** line waiting showed "Approve all 1 lines".

- **Cause.** The order panel shows and hides its actions with the `hidden` attribute (step 10's
  "Approve all", and after any action the "Approve" and "Check status" buttons). The browser's
  `[hidden] { display: none }` is a user-agent rule, and `.wp-core-ui .button { display:
  inline-block }` outranks it, so every one of them stayed visible. The step 10 jsdom test
  (`step10-order.mjs`) asserted the `hidden` *property*, which was right all along; nothing ever
  looked at what is drawn.
- **Rule.** Any admin markup that hides with `hidden` needs `[hidden] { display: none !important }`
  scoped to its own container (now in `order.css`). A test of shown/hidden must read
  `getComputedStyle().display` in a real browser, not the attribute (`step12-e2e.mjs` now checks the
  buttons actually drawn).

### W93. `wp_nonce_url()` returns an HTML-escaped address.

It runs `esc_html()` on its result, so the `&` between arguments come back as `&amp;`. Fine when
echoed straight into an attribute; wrong when the address is returned from a function and escaped
again on output, or compared, or put into JSON. `Design_Editor::url()` adds `_wpnonce` with
`add_query_arg()` instead and leaves escaping to the place of output.

### W94. Step 12 design decisions (merchant edits an ordered design).

- **The page is a hidden admin page** (`admin.php?page=printess-v2-order-design`, registered with
  `add_submenu_page( '', … )`) whose `load-` hook prints a document of its own and exits before the
  admin header. A real navigation, so nothing on the order screen keeps running (P5); inside wp-admin,
  so WordPress checks the capability before any of our code runs. It reuses the shared design page
  view, never the theme's head. No PHP notice under `WP_DEBUG` on PHP 8.4 (checked: the deprecation
  people report for an empty parent comes from the admin header, which this page never reaches).
- **One capability, `edit_shop_orders`,** for the page and the save, the same as the panel's
  production actions. The guide allows "view orders" for opening; here there is nothing to do on
  the page except change the order, so a viewer-only role would only reach an editor whose save
  fails.
- **The link carries a nonce per order and line.** The page only reads, but reading `$_GET` in admin
  without one is what PHPCS flags, and a per-line nonce costs nothing. An expired link (after a day)
  explains itself and links back.
- **The customer's design is kept** in `_printess-original-save-token` — version 1's key and meaning,
  written by the first edit only — and shown in the panel as "Customer's original design". No
  "restore" button: v1 had one, but opening "Edit design" again does the same job and the original
  thumbnail was never stored.
- **`_printess-valid-until` is deleted** on an edit: it was v1's extension of the *old* token. Without
  it, the reorder button's lifetime counts from the order date again, which may hide it early for
  the new token but never offers a dead one.
- **An unpaid order's untouched line stays untouched.** Only production state is reset, and an
  unpaid line has none; setting it to "waiting" would have stopped the payment from producing it.
- **The editor's price display is answered with the ordered line subtotal** and "As ordered,
  quantity N. Editing the design does not change the order." (P60). The editor's own button still
  says "Add to basket"; no load parameter relabels it.
- **Editing a line in production** asks first (order.js, from the panel's current status): the old
  job keeps running at Printess, and only its callback is refused (P73).
- An internal order note records both tokens, and `printess_v2_order_design_replaced` fires for
  anyone who wants to tell the customer.

### W95. "Produce again" for dropship lines: design decisions (merchant, 2026-10-07).

- **When it is asked.** On "Restart production" of **every** dropship line, and on "Approve" of a
  dropship line that has been sent to Printess for dropshipping before — recognised by the
  `_printess-dropshipping` block, which is written before the produce call and survives every reset.
  *Corrected the same day:* at first Restart also asked only for a line sent before. On order 2415
  the merchant restarted a photobook that had never been produced (edited in step 12 on an unpaid,
  on-hold order, so still unhandled), got the plain question, and it went to the dropshipper. Whether
  a line has reached the dropshipper is invisible on the order screen, so a rule that depends on it
  looks broken to the merchant; and the choice of lines applies either way. Approve keeps the
  condition: a first production has no order number to repeat. That covers the step 12
  case: after a merchant edit, the editor page sends the merchant back to the order screen with
  `printess_reproduce=<line>` and the dialog opens there, instead of the plain "Start production
  now?". Other lines keep the plain confirmation.
- **Which line items** (merchant, prompts 94 and 95): "Only this line item: <name>" (the one whose
  button was clicked, named, because the dialog is an overlay and nothing else says which it is);
  "All dropship line items of this order (N), as one shipment" — **always offered**, even with
  N = 1; and "All personalized line items of this order (N)", dropshipped or not, offered only when
  some design is not dropshipped (otherwise it is the same list). The question is never hidden:
  hiding it on a single-line order (2415) left the copy question pointing "above" at nothing. The
  copy then holds "Only the line items to be produced" or "All line items of this order, including
  items without a design" — no wording that refers to another part of the dialog.
- **The copy** (`Order\Reproduction::copy()`): new HPOS order via `wc_create_order()`, created via
  `printess-reproduction`, `_printess-reproduction-of` = the original id (set first, so the email
  guard applies from the start). Billing and shipping address, currency and the shipping lines are
  copied; the chosen product lines with prices, taxes and every meta except the production state
  (`_printess-job-id`, `-result`, `-production-status`, `-production-error`, `-dropshipping`,
  `-valid-until`) and WooCommerce's `_reduced_stock`. **Coupon lines are not copied**: WooCommerce
  counts coupon usage again when an order reaches processing, and the item totals already carry the
  discount. Fees of the original are not copied either; they are charges, not items.
- **Free of charge**: one fee line "Reproduction – no charge" with total `-(sum of line and shipping
  totals)` and every tax rate negated exactly, then `update_taxes()` and `calculate_totals( false )`
  — taxes are not recalculated, so the negation stays exact. Total 0, tax 0. A merchant who presses
  WooCommerce's "Recalculate" on the copy recomputes the fee's tax from the shop's rates; that is the
  merchant's action, not ours.
- **Order of steps**: lines copied → fee → saved → lines not produced again set to awaiting approval
  → notes → produce the chosen lines → only then `processing`. The paid status triggers step 09's
  automatic production, which then finds every personalized line claimed.
- **Stock**: WooCommerce reduces stock for the copy when it reaches processing, as for any order.
  With "all lines" the stock items really leave again, so that is right; personalized products are
  rarely stock-managed.
- **Emails**: `new_order`, `customer_processing_order`, `customer_completed_order` and
  `customer_on_hold_order` are switched off for every copy, for good (`woocommerce_email_enabled_*`).
  The customer notice is added as a customer note with `customer_note` off **for the rest of that
  request only** — not reset right after the note, because a shop that defers transactional emails
  sends it at shutdown. A customer note the merchant adds later is emailed normally. The invoice
  email is left alone: it is only ever sent by hand.
- **The notice**: setting `reproduction_notice` (Production tab, textarea; empty = the built-in
  text, which follows the site language; `{order}` = original order number), proposed in the dialog
  and editable there. `sanitize_textarea_field()` on the way in, so line breaks survive.
- **The dialog** is printed once per order after the first personalized line's panel, inside
  WooCommerce's order form. A `<form>` cannot nest there, so it has none, and `order.js` moves it to
  `<body>` when it opens so its fields are not posted with the order (and drops the duplicate a
  refresh of the items table prints). After a copy, the browser opens the copy's order screen.

### W96. Step 13 design decisions (saved designs).

- **`shopUserId` is random and stored, not v1's user id.** v1 passed the WordPress user id as
  `shopUserId`. The shop token is in every product page, and with it `shop/products/load` and
  `shop/data/load` answer for any `shopUserId` — so a guessable id lets anyone list another
  customer's designs and open them by save token, and `rename`/`delete` need only a `sortKey` from
  that list. v2 uses 32 random bytes (`_printess-shop-user-id`). Cost: images a customer uploaded
  under v1 (Printess keys uploads by `shopUserId` too) are not offered again in v2's editor. v1 kept
  saved designs in its own table, not at Printess, so no saved design is lost by this; the table is
  for the phase 4 migration tool.
- **Who the shopper is never goes into the product page** (P30): `printessConfig.saving` says only
  where to ask; the id comes from the `printess_v2_shop_user` admin-ajax action, uncached, before the
  editor loads. The resume page prints it, because that page is a logged-in, `nocache` document.
- **The login callback is passed under both names**, `shopLoginCallback` (works at runtime) and
  `getShopLoginCallback` (the typings), P2. Verified: `api.getShopLoginCallback()` returns ours.
- **The pending design rides the WooCommerce session**, and WooCommerce moves a guest session onto
  the account at login — verified live: anonymous Save → login form → resume page with the design.
  The way back is three login-redirect filters (`woocommerce_login_redirect`,
  `woocommerce_registration_redirect`, `login_redirect`), plus a catch on the account page for
  logins that bypass them (a social-login plugin). Registration is off on this shop, so "register"
  lands on the same login form.
- **Saved under the account once** (skill P75): the resume page marks the record `resumed` as it is
  served, so a reload cannot run `saveTemplateToShop` again and leave two copies. Verified live.
- **The update question is asked before the cart add**, worded "will be added", and cannot be
  dismissed (Escape is swallowed). The add happens either way; "yes" then saves the new version and
  deletes the old `sortKey` (P24). A failure of that step is reported, and the shopper still goes to
  the cart, which already has the line.
- **The account tab keeps v1's address**, `printess_saved_designs`. A rewrite-version option flushes
  the rules once through the installer's existing flag.
- **Testing on this shop needs the coming-soon private link.** Coming-soon mode shows the store only
  to shop managers; WooCommerce honours the share-link cookie only with "private link" on. The step
  13 browser test switches it on for the run and restores the recorded value (`no`) in `finally`.

### W97. SlimUi reports only Price Relevant fields (step 14).

SlimUi's `formFieldChangedCallback` fires only for form fields marked Price Relevant, like the
full editor's — the typings say so, the step 14 guide said "collect every change". Found when the
edit page of a card whose `size` is not Price Relevant changed neither price nor variation.
`getFormFields()` (runtime only) has every value, so `slim-ui.js` and `cart-edit.js` re-read it on
every render callback (which does fire for every change) and before `createSaveToken()`: the
line's form fields and the price rules see headline text too. Variant sync still needs the option
fields Price Relevant, which the product screen's template check already says. Skill P77.

### W98. `sanitize_key()` lowercases, and SlimUi's feature keys are camelCase.

The first save handler ran the posted features through `map_deep( …, 'sanitize_key' )`, so
`pageNavigation` arrived as `pagenavigation`, matched no known key, and the feature was never
stored. Only `step14-test.php` saw it: the browser test had set features in the database. Now
`sanitize_text_field`, and `Slim_Ui::sanitize_features()` keeps only the known keys.

### W99. Enter in a SlimUi text field would add the product without a design.

SlimUi is mounted where the variant selector was, inside the add-to-cart form, and nothing on the
server refuses a personalizable product without a design reference. Enter in one of SlimUi's
inputs is an implicit submit; `slim-ui.js` swallows it, so only the button adds. Skill P78.

### W100. Step 14 design decisions (SlimUi).

- **No variation chosen: start on the first one the shop sells.** SlimUi does not report its
  starting values, and `getFormFields()` gives keys where this shop's options are labels, so a
  product page with nothing selected could never resolve a variation. The options of the first
  purchasable, in-stock variation are set on the form (no event) and passed as `formFields`. Skill
  P79.
- **The variation is resolved in the browser from reduced rows** (`Assets::variation_rows()`, now
  shared with the design page), and written into `variation_id` without an event (P27): an event
  starts WooCommerce's variation script, which swaps the gallery's first image.
- **One template per page, the product's own.** SlimUi cannot switch templates when a variation
  with its own template is chosen; the card says so.
- **Gallery:** WooCommerce's own gallery (also in the block theme's Product Image Gallery block):
  slides are numbered, every other image (thumbnails built from `data-thumb`, the `.zoomImg`,
  clones) is tagged by URL, a `MutationObserver` tags new ones and follows `.flex-active-slide`.
  A one-page design shows on the viewed image and moves with it, putting the photo back where it
  was; a multi-page design shows page N on image N. Without a gallery, SlimUi's own preview is
  shown above its controls. All selectors are `printess_v2_slim_ui_selectors`.
- **The page's price element is rewritten** (block price or `.summary .price`) with DOM calls in
  WooCommerce's markup; WooCommerce's own variation price under the form is hidden in SlimUi forms.
- **The SlimUi edit/reorder page always passes a page-buttons container**, so a multi-page design
  can be paged there; SlimUi draws nothing for one page. No photobook theme: a SlimUi product
  ignores its book settings.
- **The cart transports moved to `core.js`** (`core.cart()`, `core.presetFields()`), so SlimUi
  and the full editor add a design by the same code. `editor.js` keeps local aliases; every
  editor suite passed unchanged.
- **Step 12 stays on the full editor** for SlimUi lines, as the guide allows.

### W101. On a simple product the SlimUi row and the stand-in button broke the block form's grid.

Found on the merchant's test product (3677), the first simple SlimUi product; the test products
were variable. WooCommerce's Add to Cart Form block makes `form.cart` a column grid
(`min-content auto auto`) and places only `.single_add_to_cart_button` in column 2. SlimUi's mount
stayed in the button row (there was no variant table to take the place of), and our button — which
cannot wear that class without hiding itself — was auto-placed into new columns, pushing quantity
and button apart. Now the mount goes above the form when there is no variant selector, the status
line below it, and `storefront.css` puts `.printess-design__button` into the shop button's cell.
That last rule also straightens the full editor's "Design now" on simple products.

### W102. The workspace's `tools/` folder is inside the web root (2026-10-09).

Apache serves `tools/` like any other folder, so its scripts (which load WordPress and act as an
admin) run when requested. The merchant: not a concern — this is a local development machine in a
secure network. A `tools/.htaccess` with `Require all denied` was added anyway and does no harm
(the scripts are command-line only); remove it if web access is wanted. Still a rule for a shop
that is reachable from outside: keep such scripts out of the web root.

### W103. SlimUi's edit page shows the thumbnail and the page buttons but no controls (upstream).

SlimUi renders **only the form fields of the page it is currently showing** (`previews[i].clusters`
→ `propertyIds`), and it starts on page 0. Loading the *template*, page 0 "Front" of
`Greeting Card Slim` has one field; loading a *save token* of the same design, it has no clusters
at all, so the controls panel renders empty — 146 bytes of markup, 0 px high — while the preview
and the page buttons look normal.

| Page | from the template | from the save token |
|---|---|---|
| 0 Front | 1 field | **none** |
| 1 Inside | 4 fields | 4 fields |
| 2 Back, 3 Preview | none | none |

Probed live on the merchant's own cart line (product 3677): `setPreview( 1, 0 )` fills the panel at
once (Headline, Text, Greeting, Text Style; 606 px). So SlimUi loads correctly and the plugin
passes the right parameters; the per-page assignment differs between a template and its save token.

**The merchant's decision (2026-10-09): a SlimUi/backend bug, to be fixed upstream — no plugin
change.** Until then the shopper clicks the second page in the page buttons, which the edit and
reorder page always shows. If it is ever to be worked around here, the move is to pick the first
preview whose clusters carry properties and `setPreview()` to it once SlimUi has loaded (both on
`slim-ui.js` and in `cart-edit.js`'s slim mode), and `previews[].clusters` is runtime-only (P2).


---

## Shipping v2 under the v1 slug (phase 6, from 2026-11-04)

### W104. The main file name is the plugin's identity on every shop.

WordPress stores an active plugin as `printess-editor/printess.php` in `active_plugins`. An update
that ships a different main file leaves that entry pointing at nothing, and WordPress deactivates
the plugin silently on the next admin page load, on every shop at once. So `printess.php` stays the
main file for good. It is a small bootstrap with the unchanged header, and the code it loads
lives elsewhere (`legacy/` since the 1.7.0 restructure). The same applies to the HPOS
declaration: `FeaturesUtil::declare_compatibility()` identifies the plugin by its **main file**, so
the call passes `PRINTESS_EDITOR_FILE` and not the `__FILE__` of the file it sits in. The legacy
harness's `wc-features` case checks it.

### W105. Public asset URLs are referenced by cached HTML.

Page caches, CDNs and the browser cache hold product pages that name
`printess-editor/includes/js/printessEditor.js`, `…/printessWoocommerce.js` and `…/printess.css`.
Moving those files would break the editor on every cached page until it expired. So the move to
`legacy/` covered the PHP files only, and the public assets stay at their URLs until the legacy
engine is removed. A related problem: version 1 enqueued all three with the version `'1'`, so a
changed file was served stale from browser caches. They now carry the plugin version.

### W106. Version 1 reads the raw request, so in-process tests cannot feed it.

`filter_input( INPUT_POST | INPUT_GET, … )` reads the request as the SAPI received it, not
`$_POST`, and returns null under the CLI whatever `$_POST` holds. Every add-to-cart field, the
product and variation save, and the `?action=` order handlers read the request that way. The legacy
harness therefore runs those paths over real HTTP. A must-use plugin
(`wp-content/mu-plugins/printess-harness.php`, inert without the secret in
`tools/harness/legacy/.secret`) swaps v1 in for v2 for that one request. The product save is
reached through a harness-only endpoint that calls v1's handler inside a real POST.

### W107. What version 1 actually does, as recorded by the characterization harness.

The harness found these behaviours. Each matters for the engine switch because v2 has to
reproduce it, or deliberately not:

- A product whose `printess_dropshipping` is `0` ("use template settings"), with no shop default,
  is **dropshipped with product definition 0**. It goes through `/dropshipData/save` and
  `/dropship/produce`. This settles the audit's open edge case: v2's mapping of `0` to "none" is
  a behaviour change.
- The production payload's `Customer*` fields are always empty under HPOS. v1 reads
  `_customer_user` with `get_post_meta()` on the order id.
- Re-editing a cart line sets `printess-was-edited` on the old line, then loses the flag when the
  sorted copy of the cart replaces it, so the flag never persists.
- `printess_validate_url_token()` throws a `TypeError` on a token that does not decrypt to JSON,
  because it only catches `Exception`. A malformed `token` in the login redirect therefore ends in a
  fatal error.
- `POST printess/v1/job/finished` with an unknown line id calls `get_meta()` on `false`, which is a
  fatal error and a 500 response.
- The mini-cart edit link never carries `design_name`, because it writes to an undefined variable.
- The admin order screen dies with a fatal error whenever Printess cannot be reached.
  `PrintessApi::get_expiration_date()` throws, and nothing on the way up catches it. Found by the
  upgrade test (W113), whose site blocks external HTTP; the harness stubs Printess and never saw it.

All of these are pinned by the goldens. The cleanup keeps them as they are. Fixes are separate,
individually reviewed changes.

**State on 2026-11-05 (prompt 115, W114):** fixed in 1.7.0, one commit each, each recorded on the
baseline first: the order screens when Printess is unreachable, the malformed token, the callbacks
for an unknown line (and order, also in `order/item/approve`), the mini-cart `design_name`, and the
`Customer*` fields under HPOS. Fixed as well, found on the way: the login redirect extended
`saveToken: null`. Both items held back were built in the next round and then withdrawn by the merchant: the legacy
engine keeps 1.6.98's behaviour for both (W115).

### W108. `git stash -u` cannot restore an untracked file that replaces a renamed tracked one.

After `printess.php` was renamed into `legacy/` and a new untracked `printess.php` was written,
`git stash push -u` followed by `git stash pop` restored the tracked half of the change and refused
the untracked half ("already exists"). Nothing was lost, because the stash entry is kept and its
third parent holds the untracked files. To record goldens on the baseline whatever the working
tree holds, use `tools/harness/legacy/record-on-baseline.sh`. It moves the working copy aside,
installs a `git archive` of the `1.6.98-baseline` tag, and moves the copy back from a trap.

### W109. phpcbf rewrites inline HTML, which is output.

The whitespace fixers (`Generic.WhiteSpace.DisallowSpaceIndent`, `Universal.WhiteSpace.PrecisionAlignment`,
`Generic.WhiteSpace.ScopeIndent`, `Squiz.PHP.EmbeddedPhp`) also reindent the markup that sits
between `?>` and `<?php`. That markup reaches the browser. In v1's formatting pass they changed
149 of its 314 inline-HTML pieces. Whitespace between inline elements renders as a space, and
inside `<pre>`, `<textarea>` or script templates it is content. The snapshots did not catch it,
because they compare v1's dialogs by id, not byte for byte.

The pieces were restored from the previous revision (`tools/harness/legacy/restore-html.php`,
piece by piece, with the same count on both sides). `check-equivalent.sh` now proves every file
equivalent: string literals by value, inline HTML exactly, formatting ignored. A mutation test
shows it catches a flipped `===`, a changed string and one extra space in HTML. In `legacy/` those
four sniffs are switched off (every remaining finding is on an inline-HTML line), and so is
`Universal.Operators.StrictComparisons`, whose fix turns `==` into `===`. A second phpcbf run is a
no-op. **Rule for any formatting pass over templates:** run an equivalence check that treats
inline HTML as output, not only the tests.

### W110. v1's saved-design cleanup now runs weekly through Action Scheduler (merchant's decision, 2026-11-04).

The merchant wanted the cleanup v1 never ran: `cleanup_db()` had no caller and three bugs (wrong
table, unquoted datetime, a `DELETE` through `dbDelta()`). It is replaced by
`Printess_Saved_Design_Repository::delete_expired_designs()` and the job
`printess_cleanup_saved_designs`:

- **Action Scheduler, not raw WP-Cron.** Both run off page requests, so a weekly job on a quiet shop
  runs at the first request after it is due, and a host with `DISABLE_WP_CRON` needs a system cron.
  Action Scheduler ships with WooCommerce. It adds a log, retries, and a screen (WooCommerce →
  Status → Scheduled Actions, group `printess-editor`) where a merchant can see the job ran.
- **It deletes designs that expired more than 30 days ago,** not everything expired. Expired rows
  are already hidden from customers. The grace period covers a `valid_until` that lags behind the
  token's real lifetime at Printess, which v1's history has fixes for. "Unlimited" is stored 30 years
  ahead and is never touched. The filter `printess_saved_designs_cleanup_grace_days` changes it.
- **It is scheduled on `admin_init` if missing**, one query on admin pages and nothing on the
  storefront, so a job cancelled by hand comes back. `register_deactivation_hook()` on the
  **main** file removes it.
- **Table name interpolated, not `%i`.** `%i` needs WordPress 6.2 and v1 declares 5.9. The name is
  `$wpdb->prefix` plus a constant, so the two `phpcs:ignore` lines naming
  `DirectQuery/NoCaching/InterpolatedNotPrepared/UnescapedDBParameter` are justified.
- **For the engine switch (phase 6, step 2):** the job and the table are version 1's. Under the v2
  engine the hook must still be handled, or unscheduled when switching, and the planned saved-design
  migration has to run **before** any cleanup deletes what it could migrate (it skips expired rows
  anyway).

Harness case `saved-designs-cleanup` covers deletion, grace 0, the cache bump, the stamp, single
scheduling and removal on deactivation. A run through the real queue runner logged
`complete` and the WooCommerce log line.

### W111. Cleaning up a frozen engine: what was fixed, what was excluded, and how it was checked.

PHPCS on the plugin is clean as of 2026-11-04. The work on `legacy/`:

- **Fixed, no behaviour change:** MIT file comments with `@package PrintessEditor`, about 45 doc
  comments, explicit `public` on 54 methods, inline comment punctuation, commented-out code deleted,
  a comment in every empty catch, the private `$_product` properties renamed, 26 variables in
  snake_case, 34 Yoda swaps, five `count()`/`strlen()` calls hoisted out of loop headers (no loop
  changes what it measures), two double assignments and three unused trailing parameters removed
  (hooks pass extra arguments harmlessly), `printessBlockIntegrations.php` renamed to
  `printess-block-integrations.php`, and `get_pages()`'s `meta_key`/`meta_value` `''` arguments
  dropped (they are its defaults).
- **Excluded for `legacy/` in `phpcs.xml`, each with its reason there:** `StrictInArray`,
  `json_encode`, `NonceVerification.Recommended`, `EmptyStatement.DetectedCatch`,
  `InvalidClassFileName`, `base64_*`, and `IncludingFile.UseRequireOnce` (W112). Fixing any of these
  would change behaviour or an interface.
- **How it was checked:** `rename-vars.php` refuses a rename when the target name already shares a
  scope with the old one. It caught `$editUrl`/`$edit_url` and the `update_last_ordered()` bug.
  `yoda.php` swaps only when both operands are certain. `check-equivalent.sh` (RENAMES,
  PROPRENAMES, FILE_RENAMES) compares HEAD with Yoda applied against the tree, and leaves only the
  hand edits listed above. Snapshots 33/33, smoke 24/24.
- **Not fixed and worth knowing:** `get_design_live_time_in_days()` returns null for a negative
  setting (the "30 years" is assigned and never returned). That is now documented in its doc comment.

### W112. phpcbf turns `include_once` into `require_once`, and that is not formatting (2026-11-05).

**Symptom.** Found by the upgrade test, not by the goldens. During an automatic update, a request
that arrived while WordPress was swapping the folder logged
`include_once(…/includes/printess-admin-settings.php): Failed to open stream`.

**Cause.** The formatting commit `3207713` ran phpcbf, and its fixer for
`PEAR.Files.IncludingFile.UseRequireOnce` changed five top-level `include_once` statements into
`require_once`. The difference only shows when a file is missing: a broken FTP upload, or a request
in the moment an update swaps the folder. Then `include_once` logs a warning and the shop runs on,
while `require_once` stops the page. `tokeq.php` folded the two into one token, so
`check-equivalent.sh` reported the commit as equivalent.

**Rule.** For a frozen engine, the include kind is behaviour. `tokeq.php` no longer folds include
and require; the five statements are `include_once` again, as in 1.6.98 (`e687982`); the sniff is
excluded for `legacy/` in `phpcs.xml`. More generally, an auto-fixer is only "formatting" for the
sniffs whose fix has been read once. Of the 17 `include_once` and 15 `require_once` in 1.6.98, all
are now the same kind as before.

One line of the five never runs at all. `legacy/includes/printess-admin-settings.php` returns early
on `class_exists( 'PrintessAdminSettings', false )`, which is already true at that point: PHP
declares a file's top-level classes before running it. Its include is dead in 1.6.98 as well.

### W113. The upgrade test, and what it takes to make a WordPress update test trustworthy (2026-11-05).

`tools/harness/upgrade/upgrade-test.sh OLD_REF NEW_REF WORK` installs the old zip on a throwaway
WordPress and updates it to the new zip along every path a merchant can take, then rolls back.
**1.6.98 → 1.7.0 passes on all six paths**: "Update now" (AJAX and without JavaScript), "Replace
current with uploaded", the automatic background update, FTP copy over the old folder, and the
rollback. After each one the plugin is still active, settings, product meta, order meta and saved
designs are unchanged, and seven pages load without a PHP message from the plugin. The README has
the details. Traps met while building it, each of which made a path fail for reasons that had
nothing to do with the plugin:

- **`php -S` keeps OPcache on** (`opcache.enable` applies to the cli-server SAPI, not
  `enable_cli`) and revalidates every two seconds. A test that swaps plugin files with `rm` and
  `unzip` is then served the old compiled code against the new files. WordPress's own upgrader
  invalidates OPcache for what it writes; a test's own file swaps do not. The server runs with
  `-d opcache.enable=0`.
- **`( cd … && php -S … & echo $! )` records the subshell's PID, not the server's.** Killing it
  leaves the server and its workers running and holding the port. Every later run then failed to
  bind ("Address already in use" in the server log) and silently talked to the first run's server,
  with its OPcache and state. The script now starts the server directly, kills it with its workers,
  and refuses to start while the port answers.
- **Background requests cross from one path into the next.** Action Scheduler's async runner and
  WooCommerce's background processes post to the site non-blocking and land after the reset for the
  next path. The throwaway site's mu-plugin answers non-blocking requests to itself without sending
  them.
- **An update offer written into the `update_plugins` transient does not stay there.** WordPress's
  update check rewrites it. The offer is added on every read instead (`site_transient_update_plugins`).
- **WooCommerce redirects the first admin page after activation to its setup wizard.** The seed
  clears `_wc_activation_redirect`.

Two results for the merchant:
- **Rollback** from 1.7.0 to 1.6.98 works and keeps all data. The weekly cleanup job stays
  scheduled, and 1.6.98 has no callback for it, so Action Scheduler records one failed action a week
  ("no callbacks are registered"). Harmless; it can be deleted under Tools → Scheduled Actions.
- **FTP copy** leaves 1.6.98's `includes/*.php` behind in the plugin root. Nothing loads them, and
  each exits without `ABSPATH`.

### W114. Fixing v1's bugs for 1.7.0: two that were not bugs to fix on their own (2026-11-05).

The merchant asked for the v1 bugs of W107 to be fixed. Seven commits (six fixes and a cleanup), from `6365f28` to `0e84a67`.
Each case was recorded on `1.6.98-baseline` first, so the golden shows the bug, and each re-recorded
golden was checked to differ by exactly the intended change (README of `tools/harness/legacy`). Two
were held back:

- **The "was edited" hint is a feature that never worked, and turning it on breaks the block cart.**
  The flag is lost because the cart sort works on a copy taken before the flag is set. A one-line
  fix keeps it, and the test then showed `printess_get_item_data()` **echoing** its
  `<dl class="variation">This item was edited…</dl>` from inside the `woocommerce_get_item_data`
  filter. In a Store API response that HTML lands in front of the JSON, and the block cart and
  mini-cart get an unreadable cart (`http-add-to-cart`: empty items, no totals). In 1.6.98 the flag
  almost never survives, because WooCommerce appends the new line and the sort then changes the
  order, so the echo almost never runs. The fix was reverted. Making the hint work means returning it
  as item data (shown everywhere, as a "key: value" row) or echoing it outside REST requests only;
  that is the merchant's call.
- **Dropshipping with definition 0 is probably intended.** `0` is the dropdown's **"Use template
  settings"**, so sending `productDefinitionId: 0` presumably asks Printess for the template's own
  dropship settings. A product never saved with the field has `''`, which v1 also turns into 0. Left
  as it is until the merchant confirms what Printess does with 0; it decides whether v2's mapping of
  0 to "no dropshipping" is a behaviour change.

### W115. Unconfigured dropshipping and the "was edited" note: built, then withdrawn (2026-11-05).

**Decision (prompts 116–117).** Both were built as the merchant asked and then withdrawn by the
merchant: the legacy engine stays as it is, and v2 is expected to do better. The working-tree diff
is kept in the session scratchpad as `w115-unconfigured-dropshipping-and-edited-note.patch`; it was
reversed with `patch -R`, no git action. The legacy harness keeps the case
`production-dropship-unconfigured`, recorded on the baseline, because it pins what v1 does:
- a product that never had its dropshipping field saved goes out as definition 0;
- with the template-mode overwrite set, it goes out as the overwrite;
- either way, exactly like an explicit 0.

**What the attempt showed, still true of the legacy engine:**
- **The "was edited" note is printed from a data filter.** `printess_get_item_data()` echoes its
  `<dl>` inside `woocommerce_get_item_data`. The cart sort almost always drops the flag, so the echo
  almost never runs. Keeping the flag without changing the output breaks the Store API's JSON (W114,
  skill P84). So the legacy engine must keep losing the flag.
- **The product tab shows an empty dropshipping value as "Use template settings"**, so the first
  product save stores an explicit `0`.
- **`register_setting()` defaults only apply on admin pages**, because v1 registers on `admin_menu`.
  `printess_system_default_dropshipping`'s registered default `-1` is seen by an Approve on the order
  screen, while a checkout sees `''`. Shops that saved their settings page have the option, so this
  rarely matters.

**v2 already behaves the way the merchant wanted** (checked 2026-11-05):
- `Legacy_Product_Meta::product_dropshipping_from_id()` maps a v1 `''` to `none`, which means "use the
  shop default".
- The shop default, `printess_v2_default_dropshipping`, is "no dropshipping" out of the box, and is
  imported from v1's overwrite when one is set.
- v2's two `woocommerce_get_item_data` filters (`Cart::add_cart_item_meta`, `Cart_Edit::add_edit_link`)
  return data and never print.

Note for phase 3 parity: v1 dropships an unconfigured product with definition 0, and v2 does not
dropship it unless the shop default says so. That is the intended difference. The engine switch's
pre-flight should list such products, because their production changes on switching.

**Open:** one full `snapshot.php compare` straight after a `record-on-baseline.sh` run reported
four differing cases. Two runs after it, and a repetition of the same sequence, passed. The output
of that run was not kept, so the cause is unknown.

### W116. After switching from v2 back to v1, the products set up under v2 look unconfigured (2026-11-05).

**Symptom.** The merchant deactivated v2 and activated v1 (1.7.0) on this box, and the products
had "lost their Printess settings".

**Cause.** Nothing was deleted. v2 reads v1's product meta as a fallback (`Legacy_Product_Meta`)
and never writes or deletes v1's keys, but it stores its own settings under `_printess_v2_*`, which
v1 does not know. On this box Wallpaper (352), Photobook (1440) and the SlimUi card (3677) were
created under v2, so they have no v1 rows at all. Variable Product (71) has empty v1 rows, which
is what v1's own product save writes for an empty template field. 64 and 95 keep their v1
templates (`WcCustomerFieldsTest`, `TableRecordCount`).

**Rule.** Data flows one way today: v1 → v2. For the merged plugin, "switch back" must run a reverse
import, v2 → v1, for what v2 changed or created after the switch, shown as a diff first and never
deleting anything. In normal use v2 still never writes v1's keys. The plan has this under phase 3a,
"Rollback safety". The same applies to shop settings.

**Dropshipping is part of it (prompt 131).** Copying the template names (prompt 119) was not
enough. Photobook (1440) has its dropshipping only in v2 (`_printess_v2_dropshipping`, definition
1420), and v1's `printess_dropshipping` is empty. v1 reads empty as definition 0, and with the shop
override at -2 (not set) it posts `/dropship/produce` with `productDefinitionId: 0`. Printess
answers 406. The token was not the cause: v1 sends its own `printess_service_token`, which is a
different issue than v2's but for the same account. The reverse import must carry dropshipping too,
and must show it in the diff: a definition there sends real orders to a real dropshipper.

**Seen by the merchant on 2026-11-05 (prompt 123).** It is not only theoretical in 1.6.98. With a
re-edited line in the cart, removing the first line, which is the newest and the re-edited copy,
leaves the cart already in order. The flag survives, the echo runs, and the cart block shows a JSON
error dialog. From then on every Store API cart request fails. Reproduced on `1.6.98-baseline` and
on 1.7.0 alike.

**Then fixed (prompt 124).** The note part of W115 is back: a cart detail line, and the sort keeps
the flag. The dropshipping part stays withdrawn. The remove-first scenario now returns JSON in every
round.


### W117. Version 1's JavaScript is now built from sources inside the plugin (2026-11-05).

**The save crash.** In 1.6.98 and 1.7.0, the editor's Save did nothing on a variable product whose
variation attributes are custom (defined on the product, not under Products → Attributes):
`TypeError: Cannot read properties of null (reading 'includes')` in `getInvalidVariantOption()`.
`PrintessProductHelpers::get_product_attributes()` fills `valueKeys` (term slugs) only for taxonomy
attributes, so it is `null` for custom ones. `getCurrentVariant()` already skipped `null`
`valueKeys`, but `getInvalidVariantOption()` did not. Every variable product on this box uses custom
attributes, while customer shops probably use global ones. Fixed in the source with the same skip,
and checked in a browser: the editor's `save` message on the harness card (custom attributes) gave
the crash with the shipped JS and the save dialog with the fixed JS.

**The sources.**
- `includes/js/printessEditor.js` and `printessWoocommerce.js` were compiled TypeScript from
  `shopIntegrations/baseintegration` in the Printess repository (commit 7ab1eff66). That build also
  produced Shopify, Magento and Shopware scripts. The merchant will remove the folder later; it was
  only read.
- The three sources v1 needs are now in `js-src/`, built by `node js-src/build.mjs`, which needs
  node and tsc on the PATH.
- The build reproduces the shipped `printessEditor.js` byte for byte.
- `printessWoocommerce.js` gains the 13 lines by which today's `printessSharedTools.ts` is newer
  than the shipped copy, which predates 34bbaa40b: an optional `globalMergeModeOverwrite` parameter
  that v1 never passes, and `|| ""` guards against `undefined`. All of them keep v1's behaviour.

**Build details worth knowing:**
- `KillExport` (a .NET tool) only turned `import` lines into `;` and removed `export ` together with
  the line break before it. `build.mjs` does the same in two regular expressions. The result was
  checked byte for byte against `dist/` on all three files.
- The shipped files were then hand-tidied: a BOM, no leading `;` lines, no source-map comment, no
  final line break. `build.mjs` writes that format, so a rebuild without source changes changes
  nothing.
- **tsc 7 enables strict checking by default.** The sources were written without it, so
  `tsconfig.json` sets `"strict": false`. The output is identical either way.
- **A Node script, not a shell script:** Plugin Check reports `*.sh` in a plugin as an error
  (`File_Type_Check::look_for_application_files`).


### W118. One plugin, two engines: how printess.php picks one (2026-11-05, phase 2).

**Design.** `printess.php` stays the main file and runs exactly one engine per request: version 1
(`legacy/`) or version 2 (`includes/`). The choice is `Engine::current()`
(`includes/engine/class-engine.php`):
- **Made while the plugin file is included**, not on a hook. Version 1 registers its hooks
  (`woocommerce_init`, `admin_menu`, `plugins_loaded`, the HPOS declaration) when its file is
  included, so the choice has to come first.
- **WooCommerce is not loaded yet at that point.** `printess-editor/` sorts before
  `woocommerce/`, so `WC_VERSION` is undefined. Its version is read from
  `woocommerce/woocommerce.php`'s header, which is only needed for a requirement check.
- **No translations there.** Before `init`, WordPress refuses to load a plugin's translations, so
  `Engine` returns data, and `Engine_Page` builds the sentences.
- **Resolved once, stored at once.** The option `printess_engine` holds `legacy` or `v2`. When it is
  unset, version 1's footprint decides. The footprint is a token, or a product with a v1
  template. Saved designs and ordered v1 lines need no lookup, because neither can exist without a
  token and v1 never deletes its tokens. That saves two direct SQL queries the WordPress standards
  would object to. The product lookup is a `meta_query` (`phpcs:ignore` for
  `slow_db_query_meta_query`): it runs once per shop and reads at most one row. Post types and
  statuses are named explicitly, because they are not registered before `init`.
- **Requirements.** Version 2 needs WordPress 6.5 and WooCommerce 9.0, while the plugin header keeps
  v1's 5.9 and 5.8 so that every shop still receives the update. Below that, resolution picks
  legacy, and the Engine screen disables the switch and says why.
- **Override.** `define( 'PRINTESS_ENGINE', 'legacy' | 'v2' )` in wp-config.php wins and stores
  nothing. It is the way back when the admin does not load, and the way tests pin an engine. A
  value with a typo is ignored.
- **The Engine screen** (Printess → Engine, `Engine_Page`) loads in both modes, under whichever
  engine's menu exists. If version 2 cannot start (WooCommerce too old), it gets a top-level menu
  of its own. It uses plain WordPress admin markup, because in legacy mode it is the only piece of
  v2 that runs. The confirmation after a switch travels in a per-user transient, so no URL
  parameter is read. For now the screen says plainly that a live shop must not switch yet
  (phase 3a).
- **Kept as they were:** the Store API namespace and the WooCommerce log source stay
  `printess-editor-v2`, like the `printess_v2_*` prefixes. Only the text domain became
  `printess-editor`. `Compat\Legacy_Plugin_Notice` ("version 1 is still active") is gone, because
  both versions are now one plugin. The bootstrap stands aside if the standalone beta plugin is
  loaded as well.

**Checked:**
- v1 against the 1.6.98 goldens: 35/35 snapshots, 24/24 browser checks.
- v2's suites from the new location: 592 in-process checks, 356 jsdom checks, the HTTP suites,
  and the step 05 browser flow with the real editor.
- `engine-test.php`: 43 checks.
- The upgrade test on all seven paths (A–E stay on legacy; F, a fresh install, starts on v2).
- PHPCS clean; Plugin Check 0 errors.


### W119. Tooling traps met during the merge (2026-11-05).

- **PHPCBF "corrected" a comparison.** `WordPress.WP.CapitalPDangit` turned `'wordpress' ===
  $software` into `'WordPress' === $software`. The string was an array key, so the check would
  never match again, and nothing reported it. The keys are now `wp` and `wc`. Rule: review the diff
  of every `phpcbf` run; the sniff treats any string as prose. W112 was the same kind of trap.
- **Plugin Check forbids `'suppress_filters' => true`**
  (`WordPressVIPMinimum…SuppressFilters`, an error). `get_posts()` sets it by default anyway, so
  leaving the key out changes nothing.
- **The upgrade test's `WORKTREE` packed only tracked files.** Everything new in the merge was
  untracked, so the "new" zip would have been 1.7.0 plus a changed bootstrap that requires missing
  files. It now packs `git ls-files --cached --others --exclude-standard`.
- **`mysql < dump` does not remove tables created after the dump.** Path F (fresh install) loaded
  the bare snapshot over a database where v1 had created `printess_saved_designs`, and reported it
  as created by version 2. Path F now drops every `upgt_` table first.
- **`fail=1` inside `$( … )` is lost.** The subshell's variable never reaches the script, so a
  failing check printed FAIL and the run still said "All paths passed". The flag is now set
  outside the substitution.
- **A comment pasted mid-line in bash swallows the rest of the line.** It silently disabled the
  `rm` and the `unzip` of path F, so the old plugin stayed installed. Comments go on their own line.
- **The legacy harness pins the engine itself.** Harness mode defines `PRINTESS_ENGINE = legacy`
  (the mu-plugin loads it before any plugin), whatever the shop stores. The `hooks` case leaves out
  the bootstrap's own `Printess\EditorV2\` classes, so the goldens stay those of 1.6.98.


### W120. Orders in flight across an engine switch, both ways (2026-11-05, phase 3a).

**The risk.** A shop switches while jobs are rendering, lines wait for approval, and dropship
orders are on their way. Each engine had stored order lines in shapes the other could not read,
and only knew its own callback URLs.

**What version 2 does now:**
- **Never-sent v1 lines wait for Approve.** A v1 line with no job id was waiting for approval,
  failed to send, or belonged to an order that was unpaid at the switch. v2 used to read it as
  "unhandled" and would have produced it on the next status change. `Production_Service::status()`
  now reports it as `awaiting_approval`. The marker is `_printess-valid-until`, which v1 writes on
  every line at checkout and v2 never writes. v1 lines with a job id were already read as in
  production or done.
- **It answers v1's four URLs** (`Rest\Legacy_Callbacks`), with v1's checks and v1's response
  bodies:
  - `job/finished` is authorised by the job id (`hash_equals`). It stores the result and fetches
    `result.ff` into `_printess-form-fields`, as v1 did. The fetch is restricted to https through
    `wp_safe_remote_get()`, because the URL arrives in an unauthenticated request and v1 fetched
    any URL.
  - `order/status/changed` is authorised by the line's `_printess-dropship-nonce`. Every line is
    checked before anything is written. The order completes when every line *with a nonce* has
    shipped. v1 counted lines by their checkout dropshipping value instead and missed the
    never-saved ones (W115).
  - `order/item/approve` is authorised by `printess_access_token`. It runs `replace_design()` and
    then `approve()`.
  - `design/add` answers in v1's error shape, asking the shopper to reload. v2's saved designs
    live at Printess, not in v1's table.
- **It writes shapes v1 reads.**
  - `_printess-result` is now a JSON string `{isFailure, result: {r, p}}`. v1's order screen
    `json_decode()`s it, and the array v2 stored before is a fatal TypeError there.
  - `_printess-dropshipping` stays v1's scalar: the definition id, with 0 for "template". v2's
    `dropship` block moved to `_printess-dropship-record`, and the beta's arrays under the old key
    are still read. v1 produces only lines without a job id, so after a switch back it never sends
    a v2 line a second time.
- **Old orders keep showing their data:**
  - The design name, the tracking (linked) and the shipping status become rows of the line
    (`Order_Item_Display::v1_rows()`), so the order view, the emails and the order screen show
    them.
  - The panel shows the v1 saved-design id and the form fields.
  - `printess-additional-settings`, raw client JSON that v1 listed everywhere, is hidden.

**What version 1 gets in legacy mode:** `Engine\V2_Callback_Bridge` answers
`printess/v2/production/callback`. It checks the signature and the job id, and stores the payload
the way v1 stores its own, plus v2's status, so the line is right again after switching forward.
One thing is left as v1 behaves: a v2 line waiting for approval has no job id, so v1 produces it on
the next status change if v1's approval setting is `auto`. That is v1's own rule for its own lines.

**Checked:** `tools/harness/legacy-compat-test.php`, 39 checks, with no request reaching Printess
and the bridge tested in a legacy child process. The legacy goldens are unchanged, and all v2
suites still pass. In step 10, the dropship record now sits under the new key and v1's key holds
`'111'`.


### W121. Production payload parity with version 1 (2026-11-05, phase 3a).

**The gap.** v2 sent the design, the order reference and its print setting. v1 also sent:
- late form fields: shipping, billing and customer addresses, quantity, SKU, date, product name,
  categories and tags, the line's attributes, all product attributes, and YITH add-on values;
- `orderMetaData`;
- `outputType` and `outputSettings`, from product and shop settings;
- `outputFiles`, from `printess_output_files`, with `[[name]]` placeholders.

A template made for v1 that prints `ShippingName`, or names its files after `itemSku`, would have
broken silently after a switch.

**Now** `Order\Production_Fields` builds v1's fields with its own code (v1 is not reused), and
`produce_body()` sends them:
- **`vdp.form` is v1's form plus `orderLineItemId`.** `vdp.data` gains `lineItemId` and `sku`, and
  `orderMetaData` is the form as a JSON string.
- **Output settings follow v1's order of precedence.** The parent decides, even when its value is
  empty; then the shop option; then PDF, 300 dpi and JPEG quality 90. They are sent only when the
  line has no print setting (v2's way of saying the same) **and** the shop ran v1
  (`Engine::has_v1_footprint()`). A shop that never had v1 keeps the template's own output instead
  of v1's defaults.
- **`outputFiles` come from the line's own product.** For a variation that is the variation itself,
  not its parent, as in v1. They are sent whenever the setting is there.

**Checked** by `tools/harness/payload-parity-test.php` (29 checks). It builds the legacy harness's
own fixture, lets v2 produce the orders of `production-auto` and `production-options`, normalizes
the bodies like the goldens, and compares them with what 1.6.98 sent. On all four lines `vdp.form`
matches field for field, in v1's order, and so do `orderMetaData`, the output settings, the output
files, `vdp.data`, the design and the copies.

**Left as it is, on purpose (needs the merchant):** v1 dropship requests use `callbackType: 3`
with a `callbackPayload` (the status-change URL, the line's thumbnail and a nonce), which is how
tracking and shipping status reach the shop. v2 uses `callbackType: 0`, which the merchant confirmed
with a real dropshipper on 2026-10-07, so v2-dropshipped lines get no tracking. Since v2 now
answers `order/status/changed`, it could send type 3 too. That can only be verified against a real
dropshipper, and the house rule says not to test there.


### W122. Settings cross over at the moment of switching, both ways (2026-11-05, phase 3a).

**Into version 2.** `V1_Importer::auto_import()` used to run once, on v2's first boot. A shop that
tried v2, went back to v1, changed things there and switched again would have kept its stale v2
values.
- Now the **Engine screen lists every v1 setting whose value differs from v2's current one**.
  Both sides are compared as `Settings::set()` would store them (`Settings::normalized()`), so v1's
  `on` and v2's `true` count as equal. Secrets are shown only as "set (hidden)".
- On the switch, the merchant takes over v1's values (`apply( true )`, the default) or keeps v2's
  (`apply( false )`, which only fills what v2 never had). The confirmation says how many settings
  were taken over. On this box only the two tokens differ: two token pairs for the same account.

**Back to version 1.** `Engine\Reverse_Import` mirrors the import (W116).
- **Shop:** options v2 stored itself are written in v1's shape: approval as `manual` or `auto`;
  the default dropshipping as a bare id (template 0, none -1); booleans as `on` or `''`; the
  editor domain only as the host of v1's existing embed URL.
- **Products:** a product's *own* v2 template becomes `printess_template`, or
  `printess_template_name` on variations. Dropshipping becomes `printess_dropshipping`: "shop
  default" becomes what it meant, the v2 shop default as a bare id. Merge templates go into slots
  1–3, and the page count option into `printess_page_count_option`.
- **Only what differs is written, never an empty value, and nothing is deleted.** What gets
  overwritten is kept in `printess_engine_reverse_backup`.
- **The Engine screen lists every write before the switch**, with "copy" (the default) or "leave".
  It also lists the v2-only features in use and how many products each touches: print setting,
  custom pricing, cart form fields, photobook settings, SlimUi.
- On this box the plan is the two tokens, dropshipping `-1` for 3677, `1420` for 1440 (real orders
  to a real dropshipper under v1, so the screen says so), and merge template 1 for 71.
- The product lookup is a `meta_query` (`phpcs:ignore`): admin only, once per screen and switch.

**The test that switches for real** (`engine-test.php`, 53 checks) now backs up every
`printess%` option and every v1 product key, and restores them exactly. An independent fingerprint
of all Printess options and product meta was identical before and after a run.


### W123. Old links, cached pages and v1's SKU rule (2026-11-05, phase 3a).

- **Links to a design.** v1 linked to product pages with `?printess-save-token=…&design_name=…`
  from its cart, mini-cart, order view and saved designs, and those links live on in bookmarks,
  cached HTML and emails. v2 registers both as query vars (`Product_Page::LINK_TOKEN`, `LINK_NAME`).
  - It checks only the token's shape: the token is the design's own capability, as in v1.
  - It puts `openDesign` into the config of the page's *main* product only, so a cross-sell row
    stays shut.
  - `editor.js` opens that design once on load, unmerged (P3). Its add to cart is a new line.
  - WooCommerce preselects the variation from the link's `attribute_*` parameters itself.
- **Add to cart from a page cached with v1's script.** That script posts `printess-save-token`
  and `printess-thumbnail-url` with the form. v2 only knew its own staged reference, so the
  product would have gone into the cart *without* its design. `Cart_Item_Data` now takes v1's
  fields when no reference came: the token by its shape, and the thumbnail only over https. That is
  the same trust as the staging endpoint, which also takes the token from the browser. The
  `phpcs:ignore` for the nonce follows W35.
- **v1's Store API namespace** (`printess-editor`) is **not** registered by v2. Cart pages are
  rendered fresh and read v2's own namespace. Only a stale v1 block script would look there.
- **Unique SKUs.** v1 had `wc_product_has_unique_sku` → false at `PHP_INT_MAX`, so its shops may
  hold duplicate SKUs. v2 keeps that rule for shops with a v1 footprint. The filter asks
  `Engine::has_v1_footprint()` only when WooCommerce checks a SKU, so it costs nothing per request.
  A shop that never ran v1 keeps WooCommerce's check.

**Checked:** `legacy-compat-test.php` now has 47 checks (product page config, cached add to cart,
SKU rule), and `step04-editor.mjs` has 118 (the linked design opens once, unmerged; a non-token
opens nothing).


### W124. The pre-flight check on the Engine screen (2026-11-05, phase 3c).

`Compat\Preflight` runs one check per thing v2 does not do the way v1 did, against this shop's
data, and the Engine screen shows the result before a switch to v2. Each check returns `ok`,
`info`, `warning` or `blocker`, a sentence, and up to ten links. Nothing is written.

- **Blockers:** a lost feature that changes prices, production data or customer data.
  - Products with item-usage pricing, record count as quantity, or form-field mappings (the
    mappings were dropped by decision).
  - v1 saved designs (rows in `{prefix}printess_saved_designs`).
  - WordPress or WooCommerce too old.
  - With a blocker listed, the switch needs the "Switch anyway" box ticked. The handler checks this
    again on the server; without it the switch is refused with a notice and nothing is imported.
    The plan said the button should be disabled, but that would also block testing v2 on a shop that
    uses such a feature, this box included.
- **Changes (warnings):** v1 options in use that v2 handles differently or not at all.
  - The page after add to cart, and the editor theme per product.
  - The legal notice, the product name in the editor, user fields, ACF fields and tracking events.
  - The archive buttons off, and add to cart after the editor off.
  - Button classes, ids and hidden elements. The values v1 shipped with
    (`printess-customize-button`, `wpadminbar, page`) do not count.
  - Unsaved-design warnings.
  - Theme, child theme or must-use code that calls v1's scripts or functions (`printessGlobalConfig`,
    `showPrintessEditor`, `PrintessApi`, `printess_get_`…). The scan covers PHP and JS, at most 2000
    files, skipping `vendor` and `node_modules`.
- **Notes:** v1 lines in production or not sent, from up to 200 open orders, which 3a handles;
  products without a saved dropshipping setting (W115), which v2 gives its shop default; products on
  v1's old iframe editor.
- **Product checks count personalized products only** (those with `printess_template`). On a plain
  product, v1 never read these settings.
- **Database access:** v1's table has no API, so it takes direct queries (`phpcs:ignore`, custom
  table; the name is `esc_sql()`'d, because `%i` needs WordPress 6.2 and this runs on 5.9 in legacy
  mode). The product lookups are `meta_query`s (`phpcs:ignore`, admin only).

On this box: OK for requirements and the theme; blockers for record count as quantity (1 product)
and saved designs (3 of 1 customer); notes for 18 lines in flight and Wallpaper's dropshipping; a
warning for user fields. `engine-test.php` (57 checks) covers the refusal and the switch anyway.


### W125. Version 1's saved designs stay where they are, listed until they expire (2026-11-05, 3b).

**Why not migrate.** The planned tool would have re-registered each v1 row at Printess with
`api.saveTemplateToShop`. A live test under a scratch `shopUserId` showed that the entry always
lives 30 days and `expiresOn` is ignored (P88, EXTERNAL-APIS). The v1 rows here run until 2027, and
the merchant pointed out the different lifetime. Printess will add a lifetime setting to the account
portal in the coming days, and v2 saved designs will then follow it.

**What v2 does instead** (`Designs\Legacy_Designs`):
- **The list.** "Saved designs" also lists the customer's own v1 rows whose `valid_until` lies
  ahead, under their product's entry, with "Saved on" (`last_updated_at`) and "Available until"
  (`valid_until`). It shows them even when Printess cannot be reached. Their sort key is
  `v1-<row id>`, so the page, its script and the rename and delete routes are unchanged; `act()`
  branches on the key, with ownership checked against `customer_id` (P22).
- **Rename and delete** change the row, as in v1.
- **Continue designing** opens the row on the resume page. The product, or a variation's parent,
  comes from the row, and only the `attribute_*` values of `product_options` are taken. No
  "Update your saved design?" is offered: saving again creates a v2 design, and the row keeps its
  longer life.
- **Database access:** the table is v1's own, so the access is direct (`phpcs:ignore`, custom
  table). Plugin Check's DirectDB sniff wants `esc_sql()` on the variable that is actually
  interpolated, so the name is escaped into a fresh `$safe` at its use.

**The merchant's warning.** The pre-flight finding "How long saved designs are kept" replaces the
saved-designs blocker. It is a warning whenever design saving is on (v1 or v2) or v1 rows exist. It
says how many v1 designs stay until when, and that a design saved under v2 lives as long as the
saved-design lifetime set in the Printess account, so the merchant should check that setting. The
text names no 30 days: Printess ships the account setting before this plugin version is released
(merchant, prompt 140). The Engine screen's "development build" list no longer names saved
designs.

**Checked:** `legacy-compat-test.php`, 59 checks: own row listed, expired and foreign rows not;
rename and delete own, foreign 404, expired 404; open own, foreign refused; no update offer; the
pre-flight warning. step 13 33/33, engine 57/57, legacy 35/35. The merchant's three real v1 designs
were seen in v2's list in a browser, with the shop on v2 for the look only.


### W126. "Record count is quantity" in version 2, and a meta query that took minutes (2026-11-06, 3b).

**What v1 did** (checked in `printessEditor.ts`, `printessWoocommerce.ts`, `printess-legacy.php`):
- The product setting `printess_use_record_count_as_quantity` = `yes` turns it on.
- The editor's `priceChangeCallback` reports `pureRecordsCount`, the rows of the design's table
  form field, without circulation. v1 kept the last value above 0.
- The editor's price was the unit price times the records.
- On add to cart, v1 set the product page's quantity field to the count and posted
  `printess_hide_quantity=true`. That landed on the line, and **nothing ever read it**: the 1.6.x
  changelog left hiding the selectors to the merchant's theme.
- Production sends `copies` = the line quantity.
- The circulation column (`printedRecordsCount`, `hasCirculationColumn`) is a different thing. v1's
  WooCommerce script never set `propertyChanged`, so it went nowhere (to do in SESSION-STATE).

**What v2 does:**
- **The setting:** `_printess_v2_record_count_quantity`, with v1's key read as a fallback. It is a
  checkbox in the pricing card, and the reverse import copies it back to v1.
- **The scripts:** `core.recordCount()` reads it. `priceDisplay(…, quantity)` multiplies price
  and old price on the product page and on the edit, reorder and resume pages. Staging sends
  `record_count`. Design_Session keeps it only for a product with the setting on, capped at 99999.
- **The cart line** carries `printess-record-count`, and the order line copies it to
  `_printess-record-count` (hidden from the meta list). `Cart\Record_Quantity` owns the quantity:
  - after `woocommerce_add_to_cart` (any transport, the edit page, reorder, resume) it is the count;
  - after any quantity change it is put back;
  - the classic cart shows it as text plus a hidden `cart[key][qty]` (`woocommerce_cart_item_quantity`);
  - the blocks get `editable` false and minimum and maximum equal to the count
    (`woocommerce_store_api_product_quantity_*`), so they show no selector and the Store API refuses
    other quantities.
  This works whatever the theme, except a theme that renders its classic cart without WooCommerce's
  filter, and even there the quantity cannot change.
- **The product page hides `.quantity`** in the form while the product is personalizable. It is
  hidden, not removed, and shows again when no variation is chosen.
- **Checked with the real editor:** `TableRecordCount` reports `pureRecordsCount: 2` (a read-only
  load). The typings say `printedRecordsCount` counts "the total numbers of records in the output
  PDF", so one job already contains every record. v1's `copies` = quantity therefore produces that
  PDF N times. **The merchant decided to keep v1's behaviour (prompt 143): v1 holds the truth.**
  v2 sends `copies` = the line quantity = the record count; the test pins it.

**The trap: a meta query with OR across keys.** `Reverse_Import::products_with()` asked for products
with any of five keys in one `meta_query` (`relation OR`, `EXISTS`). WordPress joins postmeta to
itself once per key: four keys were just about bearable, five ran for minutes in MySQL. The first
test run seemed to hang before its first line, but that was only `grep` block-buffering a pipe;
`information_schema.processlist` showed the five-way join. Now there is one `meta_key` query per
key, merged in PHP: the plan takes 0.3 s. The runs killed while waiting left scratch products and
orders behind (found by the plan, deleted). Rules: never OR more than two meta keys in one query;
read a test's output through a file or `stdbuf -oL`, not `| grep`.

**Checked:** `record-quantity-test.php`, 17 checks (setting and v1 fallback, staging gate, quantity
after add and change, blocks' limits, classic cart, edit page, order line, `copies`, reverse import,
pre-flight); `step04-editor.mjs`, 125 checks (price × records, `record_count` staged, field hidden
and back, nothing without the setting). Every other suite is unchanged.

**The lifetime warning, extended (prompt 142).** The pre-flight finding "How long designs are
kept" also names v1's two settings ("Saved Design lifetime", "Ordered Design lifetime"; 30 and 365
days here, 0 = unlimited). It says that v2 has no such settings: the Printess account portal decides
how long new save tokens, ordered designs and saved designs live. It now shows for every v1 shop.

### W127. Version 1's "Item Usage" in version 2: a price per item on a number field (2026-11-07, 3b).

**What v1 did** (`printessWoocommerce.ts`, `printess-legacy.php`):
- **The setting:** the product setting `printess_item_usage` is JSON in one of two forms,
  `[{formFieldName, pricePerUsage}]` or `{"<field>": price}`. The server read both in one loop; a
  price that is not a number was skipped.
- **In the browser:** `formFieldChangedCallback` fires only for Price Relevant fields. For a
  configured field, v1 kept `parseInt(value)` when it was above 0. The editor's price became
  `unit price + Σ count × price`, then × the record count with "Record count is quantity".
- **In the cart:** the counts were posted as `printess_item_usage` and stored on the line as
  `printess-item-usage`. `woocommerce_before_calculate_totals` set the line price to the
  product's price plus Σ count × price. The counts came from the browser, the prices from the
  product.

**What v2 does:**
- **The configuration:** the setting is part of v2's price configuration, as
  `pricePerUnit: [{name, label?, price}]`. Price relevant fields are already on every line, and one
  calculator prices the preview, the cart and the order, so nothing new travels from the browser.
- **The calculator:** `Price_Calculator::units()` takes the field's leading whole number, as
  `parseInt` did. "3 pieces" is 3, "2.9" is 2 and "1e3" is 1; PHP's `intval()` would make that
  1000. 0, a negative number and text add nothing. Each entry is listed as "Label × count".
- **v1's value is the fallback:** `Legacy_Product_Meta`, shape `item_usage`, so a v1 product keeps
  its price the moment v2 runs. The Pricing card shows it under "Prices per item" (field picker,
  price, label), and saving stores it as v2's own.
- **The trap:** "nothing to charge" used to delete the meta. With a v1 value behind it, deleting
  brings the fallback back, so the merchant could never clear it. An empty configuration is now kept
  whenever v1's value still prices something.
- **v1 lines and pages:**
  - a v1 line still in a cart after the switch (WooCommerce restores every session key) is priced
    from `printess-item-usage` when it has no form fields;
  - a cached v1 page's POST passes `printess_item_usage` as the form fields;
  - editing such a line drops the old counts.
- **The switch back:**
  - the reverse import writes `printess_item_usage` in the list form, unless v1's value already
    says the same. Labels have no place in v1;
  - "Custom pricing" is listed as missing in v1 only for a configuration with more than prices per
    item;
  - the import never deletes, so rows removed in v2 leave v1's value as it was.
- **A bug found on the way:** `Reverse_Import::apply()` wrote without `wp_slash()`, and WordPress
  unslashes what it stores. A JSON value with an escaped quote would have been corrupted, so every
  product write is now slashed.
- **The pre-flight:** the item-usage blocker and its line on the Engine screen are gone. With
  record count, nothing in the pre-flight's product list needs a checkbox clause any more, so
  `in_use_clause()` went too.

**Checked:**
- `item-usage-test.php`, 26 checks: both v1 forms; the parseInt cases; labels; cart = preview =
  breakdown; no double charge on recalculation; × records; a v1 POST, a v1 line and its edit; the
  card's save and clear; the reverse import's plan and slashed write; "Custom pricing"; the
  pre-flight.
- `step08-test.php` 79 and `step08-admin.mjs` 34: the card's new rows, notes, add and remove, and
  what is posted.
- Unchanged: record quantity 17, legacy-compat 59, engine 55, payload parity 29, steps 05 and 10,
  `step04-editor.mjs` 125, legacy 35/35.

### W128. Version 1's "Redirect page" in version 2: the page after add to cart (2026-11-07, 3b).

**What v1 did** (`printess-legacy.php`, `printessWoocommerce.ts`):
- **The setting:** `printess_cart_redirect_page` holds a page's slug, chosen from the published
  pages (plus "Default").
- **The address:** the published page with that slug, or `site_url( slug )` when there is none.
- **A form post:** `woocommerce_add_to_cart_redirect` returned that address for every add of the
  product. That also overrides WooCommerce's "Redirect to the cart page after successful addition".
- **AJAX:** with the AJAX add-to-cart option on, v1's script went there 200 ms after the editor
  closed (1 s after the submit), by timer.
- **The exceptions:** editing a cart line and opening a saved design (`design_id`/`design_name`)
  posted the form to the cart URL with `printess_ignore_redirect`, so those went to the cart.

**What v2 does** (`Storefront\Cart_Redirect`):
- **The setting:** `_printess_v2_cart_redirect_page`, a slug like v1's, with v1's value as the
  fallback.
- **The product screen:** a card "After adding to the cart" with "Page after add to cart":
  "WooCommerce's setting" plus every published page. A slug whose page has gone stays chosen and is
  marked "(no published page)", so saving the product does not drop it.
- **The trap:** as with item usage (W127), choosing "WooCommerce's setting" on a product that still
  has v1's value would delete v2's value and let v1's show through again. In that case
  `Product_Settings::NO_VALUE` (`#none`) is stored instead (generalised in W129; first written as
  `#woocommerce`).
- **A form post:** the same filter as v1. Asked without a product (WooCommerce's scripts' cart URL),
  it leaves the value unchanged. `printess_ignore_redirect` in the request means the cart; v1's
  cached pages still send it. `phpcs:ignore NonceVerification.Recommended` there: add to cart has no
  nonce in WooCommerce (as W35), and only the field's presence is read.
- **The Store API and v2's own endpoint:** the script goes to `redirectUrl` from the product's
  configuration once the add has resolved.
- **A theme that sends the form over AJAX:** the script goes there on WooCommerce's
  `added_to_cart`, never on a timer. A timer can cancel the real post and lose the design; skill P89.
- **A design a v1 link opened** (`?printess-save-token=`) goes to the cart, as v1's did. Its post
  carries `printess_ignore_redirect`, and the other transports use `openDesign.afterAddUrl`.
- **v2's cart edit, saved-design and reorder pages** add through their own routes and never pass
  through this, as before.
- **The switch back:** the reverse import writes the slug into `printess_cart_redirect_page`.
  "WooCommerce's setting" writes nothing, because the import never deletes.
- **The Engine screen:** the pre-flight warning and its line in the gap list are gone.

**Checked:**
- `cart-redirect-test.php`, 29 checks: the address from a page, a missing page, v2 over v1,
  variations and `#woocommerce`; the filter with and without a product and with the marker; a real
  `WC_Form_Handler` post with WooCommerce's cart option off and on; the product screen's save,
  quick edit, delete and v1 cases, and its render; the storefront config; the reverse import; the
  pre-flight.
- `step04-editor.mjs`, 133 (+8): a form post left to the server, the AJAX theme on `added_to_cart`,
  the plugin's endpoint and the Store API after success, nothing without the setting, the linked
  design's marker and its way to the cart.
- `legacy-compat-test.php`: its check of the linked design's config now expects `afterAddUrl`.
- Unchanged: every other suite, legacy 35/35. `step04-test.php` (74) ran with the engine stored at
  v2 for its HTTP part, then set back.

### W129. Version 1's "Editor Theme" in version 2, and one "no value" for every v1 fallback (2026-11-07, 3b).

**What v1 did:**
- **The setting:** the product setting `printess_editor_theme` is a free-text theme name.
- **When it is set**, it replaces the shop's theme wherever v1 opened the editor for that product:
  - the product page. In v1 that page was also used for cart edits and saved designs;
  - the admin's "edit ordered design" page.

**What v2 does:**
- **The setting:** `_printess_v2_editor_theme`, with v1's value as the fallback.
- **The product screen:** a picker "Editor theme" in the Template card. It offers the account's
  themes (the same `editor-themes` source as the shop default on the Editor tab), takes a typed name,
  and offers "Use the shop default".
- **Where it applies:** every place v2 opens the editor for the product:
  - the product page and SlimUi (`editorTheme` in the product config);
  - the cart edit, reorder and saved-design pages (`Design_Page::product_config`);
  - the admin order editor (`Design_Editor::config`).
  `core.baseLoadParams( config, template, theme )` takes it, and SlimUi and the SlimUi edit page use
  the same rule. Without a product theme the shop's applies; without either, no `theme` is sent (an
  empty name is not "no theme").
- **The switch back** writes `printess_editor_theme`. The pre-flight warning and the gap-list entry
  are gone.

**One "no value" for every v1 fallback.**
- **Before:** each v1 setting with a fallback needed its own trick so that "the default" could be
  chosen over a v1 value. The redirect used `#woocommerce`, and the price configuration keeps an
  empty array.
- **Now:** `Product_Settings::NO_VALUE` (`#none`). `read_level()` returns it as `''`, which ends the
  v1 fallback and the parent walk, and edit screens see `''` too.
- **Saving:** `Product_Tab::write_over_v1()` stores it only when a v1 value would otherwise come
  back, and deletes otherwise. The redirect page and the theme both use it. The reverse import skips
  it, because the import never deletes.
- **Why it is safe:** no slug or Printess name starts with `#`.

**Checked:**
- `editor-theme-test.php`, 18 checks: v1 fallback, v2 over v1, variation, every config that opens the
  editor (product page, design pages, admin order editor on a variation line), the screen's save,
  quick edit, delete, `NO_VALUE` and render, the reverse import, the pre-flight.
- jsdom: `step04-editor.mjs` 135 (+2) and `step05-cart-edit.mjs` 53 (+2) check the parameter sent.
- `cart-redirect-test.php` 29 with `NO_VALUE`.
- Every other suite: steps 04 to 14, the admin jsdom suites, engine 55, legacy 35/35.
- **Not run:** SlimUi and the admin order editor are covered only by browser suites, which need the
  live editor. Their change is one line each, on the same rule.

### W130. Version 1's tracking events in version 2 (2026-11-07, 3b).

**What v1 did** (`printessWoocommerce.ts`, `postTrackingEvent`):
- **The setting:** "Write tracking events to DOM", `printess_write_tracking_events` = `on`, off by
  default.
- **The events:**
  - `editor_opened_new_design`, or `editor_opened_save_token` when the editor opened a save token;
  - `design_saved`, on a successful save to the account;
  - `add_to_cart_clicked`;
  - `editor_closed_without_add_to_cart`, on the editor's back button.
- **Where they went:** to `dataLayer.push( { event, ecommerce: { items: [ item ] } } )` when the
  page had a `dataLayer`, **otherwise** `window.dispatchEvent( new CustomEvent( 'printess:' + event,
  { detail: item } ) )`. It was one or the other, never both.
- **The item:**
  - `item_id`: the product id (the parent of a variation);
  - `item_name`;
  - `variant`: "Label: value | …" from the product form's fields, with attribute fields labelled as
    the attribute;
  - `designId`: the template or save token the editor opened with, which never becomes the new save
    token;
  - `price`: the unit price v1 showed in the editor, × records with "Record count is quantity";
  - `quantity`: the form's quantity field, 1 if none;
  - `currency`: the shop's currency **symbol**, not the ISO code.

**What v2 does:**
- **The setting:** `printess_v2_write_tracking_events` in a "Tracking events" card on the Storefront
  tab. It reads v1's option until v2 stores its own (`Settings::get()` falls back), so a v1 shop that
  had it on keeps it on at the switch. The importer and the reverse import go through `legacy`.
- **The events:** the same names, payload, destinations and either/or rule, in `core.track()`.
  - `trackedVariant()` builds v1's text, without WooCommerce's fields and any `printess*` field;
  - `priceAmount()` is the number behind what `priceDisplay()` shows;
  - a throwing `dataLayer` or listener is logged and never stops the editor.
- **Where they fire:**
  - **the product page** (`editor.js`): at open (also when reused), on a save to the account
    (`savingParams` `onSaved`, from the editor's `getShopSavedDataCallback`), on add to cart before
    staging, and on back;
  - **the design pages** (`cart-edit.js`): cart edit, reorder and continuing a saved design. In v1
    all three were the product page, so the same events fire: opening is `editor_opened_save_token`
    with the line's token, saving is `add_to_cart_clicked`, and back is
    `editor_closed_without_add_to_cart`. Their lines now carry `quantity` (cart line, ordered
    quantity; a saved design counts as 1).
  - **Not** in SlimUi (v1 had none) or the admin order editor (v1 tracked buyers only).
- **The price** is the last one the editor showed (custom pricing, item usage and records included).
  Before the editor has asked, it is the chosen variation's or the product's own display price.
  Like everything v2 shows, it follows the shop's tax display, where v1 sent `get_price()`. This is
  the one deliberate difference: the event reports what the shopper saw.
- **The page carries no tracking data while the setting is off:** the product configuration's
  `tracking` (`{name, labels}`) is null.
- **The Engine screen:** the pre-flight warning and its gap-list entry are gone.

**Checked:**
- `tracking-test.php`, 12 checks: default off, v1's `on` read before any import, the importer, no
  product data while off, name and labels while on, the shared config, the design pages' config,
  the Display tab, the reverse import's `on`, the pre-flight. Labels of global (taxonomy)
  attributes are not checked: this shop has none.
- `step04-editor.mjs`, 148 (+13): each event and its item, the order of events, `design_saved`
  through the editor's callback, the shown price on add, the browser event without a `dataLayer`,
  nothing while off, the save token of a v1 link, a throwing `dataLayer`.
- `step05-cart-edit.mjs`, 58 (+5): the design page's three events, its item and quantity, nothing
  while off.
- Every other suite: steps 04 to 14, the 3b suites, the admin jsdom suites, engine 55, legacy 35/35.

### W131. Version 1's user and ACF fields as preset form fields, shop-wide and per product (2026-11-07, 3b).

**What v1 did** (`printess_get_custom_formfields()`, `printessEditor.ts`):
- **"Push user fields"** (`printess_user_fields`) is a list of keys separated by commas or lines,
  case-insensitive. For a **logged-in** shopper each key filled a fixed form field in **every**
  template:
  - `firstname` → `Firstname`, `billingcountry` → `BillingCountry` (the country **code**), and so
    on: 37 keys, with the `client*` keys as aliases;
  - `all` meant every key and every ACF field.
- **Advanced Custom Fields:** every other entry named one of the user's ACF fields, by label, or by
  name with `printess_use_acf_name_instead_of_label`. The form field was that label or name, unless
  `printess_acf_field_mapping` renamed it (JSON or `acf field: form field` lines). The value was sent
  raw.
- **Image URLs:** `autoImportImageUrlsInFormFields` (on unless `printess_image_autoupload_disabled`)
  uploaded image URLs found in form field values into the editor.
- **Where it went:** into the product page's HTML (`printessGlobalConfig.formFields`), so a full-page
  cache could serve one shopper's data to the next (P30).

**What v2 does (the merchant's design, prompt 149):**
- **The variable picker** of preselected form fields offers v1's other fields:
  - display name and biographical info;
  - per address: first and last name, company, email (billing), phone, address lines 1 and 2,
    state, and the country **code** beside the existing country name;
  - the customer's **ACF user fields** as `acf.<name>`. They are listed from the field groups whose
    location rules name a user form or role, and are kept as rows while ACF is off.
- **Resolving the values:** as before, through the uncached customer endpoint, never in the page.
  An ACF value is text, a number or yes/no as it is, and a plain list joined with ", ". Arrays such
  as an image or a file are **left out for now**, and so is v1's image URL import (merchant: later).
- **"Form fields for every product"** (Editor tab, `printess_v2_global_form_fields`) uses the
  product screen's rows and script:
  - its rows go to every personalizable product, whether or not the template has the field;
  - a product's own row of the same name wins;
  - a product option of that name decides the field, as before (`Preselected_Fields::rows()` merges,
    and `public_rows()` drops collisions);
  - the product page and SlimUi get them through `preselected`. The design pages do not, because a
    saved design already holds its values.
- **Compatibility:**
  - until v2 stores the setting, it **reads v1's three options**
    (`Settings::normalize()` → `Preselected_Fields::from_v1()`). Each user key becomes the row v1
    would have filled, with an empty fallback; each ACF entry becomes `acf.<name>` under its label,
    its name or the mapping's rename;
  - **`all` is ignored**, and the Engine screen warns about it. Entries that cannot be resolved are
    named there too: an ACF label while ACF is off, or an unknown key;
  - the pre-flight lists the form fields that are taken over;
  - the switch back writes the user keys and the unrenamed ACF fields into `printess_user_fields`,
    unless v1's list says `all`.
- **On this shop:** `printess_user_fields` is `all`, so v2 pushes nothing until rows are added. The
  Engine screen says so.
- **The Engine screen's diff** stays empty for this setting while v2 has stored nothing, because v2
  already reads v1's value. That holds for every setting with a v1 fallback. The pre-flight entry is
  what tells the merchant.
- **The trap found on the way:** a v1-style "list of scalars" test also matched an ACF image's
  `{url, id}` array and joined it into text. Only real lists (`array_is_list()`) are joined.

**Checked:**
- `global-form-fields-test.php`, 33 checks, with ACF's three functions stood in for (ACF is not
  installed here): the choices, sanitizing, every new variable and the ACF values for a scratch
  customer, v1's translation (keys, case, `all`, unknown entries, both mapping formats, labels and
  names), the fallback read before storing and the save, the merge and both priority rules, older
  callers without settings, the Editor tab, the Engine diff, the pre-flight's three entries, the
  reverse import. All four options are restored.
- `global-form-fields.mjs`, 10: the Editor tab's card with the real script.
- Every other suite: steps 04 to 14, the 3b suites, every jsdom suite, engine 55, legacy 35/35.

**Tested with the real ACF (2026-11-07, prompts 150–152).**
- **Setup:** Advanced Custom Fields 6.8.11 is installed and active on this dev box, with a stored
  field group "Printess test: customer profile" on user profiles (Department, Customer number,
  Newsletter, Interests, Profile photo) to try the dropdown with.
- **A bug the real ACF found:** ACF answers `false` for "nothing" in several field types, not only
  in True / False. The first version turned every `false` into `0`; now only a `true_false` field
  does, and other `false` values are no value. Fields with nothing stored are not returned at all.
- **`global-form-fields-test.php`** (35) now runs against the real ACF when it is active. The test
  fields are registered in memory with `acf_add_local_field_group()`, so nothing is stored, and the
  values are real `update_field()` values. The stand-ins are only declared without ACF.
- **A trap in the test itself:** a global `$acf` in a test script at top level overwrites ACF's own
  instance (`acf()` returns `global $acf`).
- **`global-form-fields-e2e.mjs`** (9), in Chromium as the admin with the engine at v2. It picks the
  ACF field from the dropdown, types `Name` = `Alex`, saves, and checks:
  - the product page carries `Alex` and the ACF row as a variable, without the value;
  - the uncached endpoint answers the logged-in admin with the ACF value;
  - a guest gets nothing.
  The fixture puts the engine, the rows and the admin's ACF value back.
- **The settings tabs** are separate admin pages: `admin.php?page=printess-v2-editor`, not
  `&tab=editor`.

### W132. The order number for the dropshipper (2026-11-11).

**Symptom.** A v2 dropship order reached the dropshipper without the shop's order number: the email
dropshipper's mail had an empty order id, and Siteflow had only Printess's job ids to go by.

**Cause.** v2's `dropship` block sent `"data": {}`. Printess passes `data.shopOrderId` to the
dropshipper as the shop's order reference (the email dropshipper prints it, Siteflow stores it as
`sourceOrderId`); without it there is none.

**What v2 does now.** `Production_Service::dropship_block()` sends
`"data": {"shopOrderId": "<$order->get_order_number()>"}` (an empty object only if the number is
empty). A restart sends the same number again, on purpose: the merchant who needs a new number for
the dropshipper (Siteflow refuses one it has seen) duplicates the order from the reproduce dialog.

**Related, in the Printess backend.** The email dropshipper reads a **type-3** callback payload as
WooCommerce's and takes its numeric `orderId`; a payload without one gave `0`, which also blocked
the fallback to `data.shopOrderId` (seen on Shopware, which sends type 3 with a URL and a nonce
only). Fixed in `SendgridClient.cs` on 2026-11-11: the payload's id is only used when above 0. Until
that fix is deployed, a shop must not send type 3 without a numeric `orderId` if the mail is to
show the order number. Relevant if v2 ever moves to type 3 for tracking (see W121).

### W133. Version 1's checkboxes, and version 2's own `false` (2026-11-26).

**Symptom.** Three things that looked unrelated. A version 1 shop that had switched off "Add to cart
after customization" or "Show customize button on archive page" would have switched to version 2
with both on, and the pre-flight check said nothing about either. A version 1 shop that never
saved "Show prices inside editor" (so its editor showed no price) would have shown prices. And in
version 2 itself, unticking "Show the design instead of the product photo in order emails" saved,
but the next page load showed it ticked again.

**Cause.** One empty string, read two ways. WordPress stores an unchecked box of a registered
setting as `''`, and `update_option( $key, false )` stores `''` too. `V1_Importer::rows()`,
`Settings::legacy_value()` and the pre-flight's `$set()` all read `''` as "nothing stored", so
version 1's "off" fell through to version 2's default; and `Settings::get()` read version 2's own
stored `false` the same way, falling back to version 1's value and then to the default — on for
any default-on box. Version 1 read its boxes three different ways besides: `get_option( $o, true )`
then `if ( $v )` (unsaved means on), `'on' === get_option( $o, 'off' )` (unsaved means off), and
`'on' === get_option( $o, '' )`.

**What v2 does now.**
- `Settings::set()` stores a boolean as `'1'` or `'0'`. An `''` an earlier build stored still reads
  as unset; it only ever came from a box switched off, which re-saving the tab fixes.
- `V1_Importer::legacy_value()` is the one reading of version 1's options, used by the import, the
  Engine screen and `Settings::get()`. A definition says how version 1 read it:
  `legacy_shape` `checkbox_default_on` (absent: nothing to say; `''`: off) or
  `checkbox_default_off` (only `on` is on; absent means off on a shop with a version 1 token, and
  says nothing on a fresh install), and `legacy_default` for a text option whose version 1 default
  (`printess-customize-button`, `wpadminbar, page`) counts as not set.
- The reverse import writes `''` back for those checkboxes; for every other setting an empty
  string is still never written (unchanged).
- Pinned by `tools/harness/storefront-options-test.php`.

### W134. Shop pages, and "Add to cart after customization" off (2026-11-26).

**Shop and category pages.** Version 1's "Show customize button on archive page" off returned
nothing from `woocommerce_loop_add_to_cart_link`: no button at all for a personalizable product
(the pre-flight said version 1 "kept WooCommerce's buttons there", which was wrong). Version 2's
"Show a button on shop and category pages" (Storefront tab, `loop_button`, on by default) does the
same when off, through `Theme_Adapter::shows_loop_button()` and the filter
`printess_v2_show_loop_button`. WooCommerce's Product Button block applies the same filter, so
block and classic listings both follow it.

**Add to cart after the editor.** Version 1 off: the editor closed, its hidden fields held the
design and the shop's own button was enabled for the shopper. Version 2's "Add the design to the
cart when the shopper finishes it" (`add_to_cart_after_design`, filter
`printess_v2_add_to_cart_after_design`) off: `editor.js` stages the design as always, writes the
reference into the form instead of submitting it, marks the container `printess-design--designed`
and labels the design button "Edit design". The CSS rules that hide the shop's button skip a
`--designed` container (`:not(.printess-design--designed)`, rather than a second rule with
`display: revert`, which would throw away the theme's own `display`), and `applyState()`'s fallback
does the same. "Edit design" reopens the waiting design by its save token, never merged (P3).
Going back from the editor keeps the waiting design. Choosing another variation drops it: the
server refuses a design staged for a different variation (`design_matches()`), so keeping it would
only produce an error at add to cart. Only with the theme's form: the Store API and direct
transports exist where there is no form, so there is no button to give back and the design is
added straight away (logged). Pressing the shop's button goes through WooCommerce's normal add
and the plugin's normal "page after add to cart".

### W135. The design button's classes and id (2026-11-26).

Version 1 had "Additional customize button classes", "Customize button id" (default
`printess-customize-button`) and "Hide internal customize button classes". Version 2 has them on
the Storefront tab ("Design button"): `button_classes` joins the classes `Theme_Adapter` already
puts on (and the archive link, as in version 1); `button_plain` leaves out WooCommerce's (`button`,
`alt`, the theme's element class) and keeps only `printess-design__button`, which the layout rules
need; `button_id` goes on the first design button of the page only — an id must be unique, and a
page builder or quick view can render several. All three run before the existing
`printess_v2_button_classes` filter, and the id has its own, `printess_v2_button_id`, so a
developer keeps the last word. Version 1's default id is not taken over: it was always there, so
it says nothing about the merchant.

### W136. Page elements hidden while the editor is open (2026-11-26).

Version 1 opened the editor in a frame over the page and hid `wpadminbar` and `page` by default so
nothing showed through or scrolled behind it. Version 2's editor covers the page by itself, so the
lists are empty by default and version 1's default is not taken over; a merchant's own list is.
"While the editor is open" on the Storefront tab, filter `printess_v2_hide_while_editing`
(`{ids, classes}`). `core.editorSession()` adds `printess-hide` (`display: none !important`) on
open and removes it on close, only from elements it hid itself and never from the editor's own
nodes, on the product page and the cart edit page.

### W137. Price, product name and legal notice in the editor; leaving; the save reminder (2026-11-26).

**Price.** Version 1 hid the price by never answering the editor's price callback. Version 2 cannot
do that (P60: the editor shows the price as updating until it is answered). The panel UI has a
setting for it: `editor.ui.writeSetting( 'pricing', 'hide' )` draws the basket panel's price block
(price, product name, legal notice) hidden. `core.showPrice()` writes it before every answer when
"Show the price in the editor" is off, and still answers. Checked in the running editor
(`storefront-options-e2e.mjs`: `hide-pricing` on `bc-panel-basket-simple`, no price visible).
`writeSetting` is in the typings, but `pricing`'s values (`show`, `hide`) are only in the editor's
source (`BcPanelBasket.ts`). With the setting on, nothing is written, so a theme set to hide the
price in the Printess account still can.

**Product name.** The editor shows the template's title above the price unless the price carries a
`productName`. `Assets::price_for()` adds `name` (the parent's name for a variation, as version 1)
only when "Show the product name in the editor" is on, and `core.priceDisplay()` passes it on.

**Legal notice.** "Legal notice under the price" replaces WooCommerce's tax suffix in the editor
only (`config.editorPrice.legalNotice`, applied in `core.showPrice()`); SlimUi's price on the page
keeps WooCommerce's suffix.

**Leaving.** "Warn shoppers before they close or reload the page" registers `beforeunload` while the
editor is open, and only warns when `api.hasUnsavedChanges()` says so. `closed()` runs before every
navigation the plugin starts itself (add to cart, the login for a save, the cart edit page's
back), so the shop's own flow never asks.

**Save reminder.** Version 1's reminder opened its own dialog and saved through its own code.
Version 2 saves through the editor's Save button, whose dialog has no API (`BcButton.ts`,
`saveTemplateToShop()`), so the reminder cannot save for the shopper. After the configured minutes
without a save, and only with unsaved changes, it opens the editor's own `ui.openGenericDialog()`
asking the shopper to press Save; the clock restarts on every save and every reminder. Only where
saving is switched on (the field is hidden otherwise).

### W138. Version 1's image URL import for preset form fields (2026-11-26).

**What version 1 did.** After the editor loaded or was reused, every preset form field value
(user fields, ACF fields, product options) that was an `http(s)` address ending in png, jpg, gif,
webp, svg or heic was downloaded by the browser, uploaded with `api.uploadImage( file, null, false )`
and the form field set to the uploaded image's `name`. "Disable auto import of image urls in form
field values" (`printess_image_autoupload_disabled`, `on` = off) switched it off. Its bugs: every
image went to the **first** field's name, only file names with exactly one dot were recognised,
`.jpeg` was not, and it also ran when a saved design was opened, replacing the shopper's image.

**What version 2 does.** "Import image URLs from preset form fields into the editor" (Editor tab,
`import_image_urls`, on by default; `legacy_shape` `checkbox_inverted`, so version 1's `on` reads
as off and the switch back writes `on` for off). `core.importImages()` takes the form fields the
editor opened with, picks those whose value is an `http(s)` image address (the last dot counts;
`jpeg` and `heif` added), and imports them one after the other: the browser downloads the image and
`api.uploadImage()` uploads it (still in the running editor, though commented out of the typings;
checked live), and the form field gets the image's `name`. When the browser may not read the image
(another site without CORS), `api.importImageFromUrl( url, false )` is used instead: Printess's
backend fetches it (`v2/processing/image/url/import`), so the address has to be reachable from the
internet. A failure leaves the field with its address and is only logged. `editor.js` runs it on the
next task after the first load and after every reuse, and **only when the design starts from the
template**: a save token (a version 1 link, a waiting design, the cart edit page) keeps its images.

**ACF image and file fields** were left out of the preset values until now (an array, or a bare
attachment id in the "id" return format). `Preselected_Fields::acf_values()` now gives their URL in
every return format (array `url` or its `ID`, attachment id, URL); empty stays absent, so the row's
fallback applies. The test group's `profile_photo` uses the "array" format.

Pinned by `image-import-test.php` (22), `step04-editor.mjs` (W138, 11) and `image-import-e2e.mjs`
(the real editor on Wallpaper: the image arrives under its file name, with a thumbnail).

### W139. Circulation: a table whose rows say how often each is printed (2026-11-26).

**New for WooCommerce; v1 never used it.** Printess's editor counts a table form field's
`circulation` column (`priceChangeCallback`: `hasCirculationColumn`, `printedRecordsCount`), and the
shared v1 editor script passed the count to the shop as `circulationRecordCount`, but v1's
WooCommerce script never listened. Only Shopify's base integration used it (June 2025): line
quantity = the count, price × the count, a "N Records" text instead of the cart's quantity field.
**The renderer** (`backend/c/src/output/shared.cpp`) repeats every record `circulation` times when
the data source's first row has that column: the one output PDF already holds every print. So
Shopify's quantity = count would print count × count if production also sent it as copies.

**What version 2 does.** Product screen, Pricing card, box "Circulation": "Table form field"
(`_printess_v2_circulation_field`), a `printess-select` with `allow-custom` offering the template's
`dataType: table` fields. The column is always `circulation`, the only one the renderer repeats rows
for; the box says the table must have it. (A "Column with the print count" setting existed for a day
and was removed, merchant, prompt 175: another column changed the price but not the PDF.) Notes under
the box: no such table in the template, or its default rows have no `circulation` column.
- **The count** (`Cart\Circulation`): every row as often as its number says (floored), **not at all
  for 0 or less**, once for anything else (empty, text, missing). That is the renderer's rule; the
  editor's own `printedRecordsCount` counts 0 as 1, so for a `circulation` column with a 0 the two
  differ, and the shop follows what is printed. Capped at 99999.
- **Read on the server** from the saved design: `/template/formFields` with the save token as
  `templateName` (service token; returns the design's form fields with their current values; cached a
  day per token). Table found by name, then label, template fields before document fields. Only when
  Printess cannot answer (an expired token: 406 `c:202`) the editor page's count is used, logged.
  Runs in `Design_Session::validate()`, so the product page, the cart edit page, reorder and saved
  designs all count the same way.
- **The line:** `printess-circulation` = prints per item. Price = (product price + step 08
  surcharges) × prints, in `Cart_Pricing` (its bookkeeping now remembers the base price, not the
  surcharge, so recalculating never multiplies twice). The **quantity stays the shopper's**: 2 = two
  sets. Production `copies` = the quantity, unchanged. Cart, checkout, order, emails: "Prints: 16
  per item". Order key `_printess-circulation`, hidden.
- **With "record count is quantity" on as well,** circulation wins: no record count is stored, the
  quantity is not pinned, and the page gets `recordQuantity: false`.
- **The editor's price** (`core.circulationCount`, `core.priceQuantity`): read live with
  `api.getFormFieldValue( field )` (array, or the JSON string), the same rule as the server; without
  that method, the editor's `printedRecordsCount` when it reports a `circulation` column, else 0.
  The editor raises `priceChangeCallback` by itself when its own circulation total changes.
- **The check's columns** come from the table's **default rows** (`Catalog::table_columns()`):
  `/template/formFields/list` returns no column definitions (`tcs` is left out of `FormFieldsDto`). A
  table whose default is empty has none to check, so nothing is called missing.

**Not done:** the merchant editing an ordered design (step 12) does not recount the prints: the order
was paid for its count. Switching back to version 1 drops circulation (v1 has no such setting).

**Found on the way, W126 fixed:** the product screen never passed `record_quantity` to the Pricing
card, so "The record count is the quantity" always showed unticked and every save of the product
switched it off; on a product with version 1's `printess_use_record_count_as_quantity = yes` it could
not be switched off at all (an empty v2 value falls back to v1's). The card now gets the value, and
unticking stores `#none` over a v1 value (`write_over_v1`, as W128).

Pinned by `circulation-test.php` (53), `circulation-admin.mjs` (18), `step04-editor.mjs` (W139, 11)
and `step05-cart-edit.mjs` (W139, 3). Not yet tried with a real circulation template (the merchant is
making one).

### W140. "Build product options" threw away the product's unsaved changes (2026-11-26).

**Symptom (merchant, prompt 169).** Assign a template on the product screen, don't save, open "Build
product options from the template…", apply: the options were built, the page reloaded, and the
template assignment and every other unsaved change were gone. The dialog said so in a note at its
foot, which is easy to miss.

**Why.** Applying saves the options and variations on the server and then reloads the page, because
WooCommerce's attributes and variations panels only show what they were rendered with. The reload
discards the form. (The preview reads the template from the unsaved field, so the dialog worked
with a template the product did not have yet.)

**What version 2 does.** While the product has unsaved changes the button does not open the
dialog; a warning under it says to save the product first (`variant-sync.js`, `Unsaved`). The form
is judged from three sources:
- **the product form's named fields**, compared with a baseline taken at the merchant's **first
  trusted click or key press** (capture phase, so before that click changes anything). Change
  events alone would miss rows the Printess editors add or remove by script and hidden values they
  write; a baseline taken at load would count what scripts write while the screen sets itself up.
  Left out: names containing `nonce`, `_wp_http_referer`, `active_post_lock`, `auto_draft`
  (heartbeat and autosave rewrite them) and `content`/`excerpt` (TinyMCE rewrites the textareas);
- **WordPress's own `wp.autosave.server.postChanged()`** for title, description and short
  description, the check behind its own "leave page" warning;
- **WooCommerce's `.variation-needs-update`** marker: the variations panel is loaded and replaced by
  AJAX, so it is left out of the comparison. "Save attributes" (AJAX) replaces the attributes panel
  before firing `woocommerce_attributes_saved`, which takes a new baseline for that panel.

Pinned by `sync-unsaved.mjs` (Chromium, product 352, 7 checks: untouched screen opens after
visiting every tab and loading the variations; a ticked box, a changed template and an edited
variation block it; undone changes open it again). `step04-sync.mjs` 22 and `step04-admin.mjs` 32
unchanged. In skill as P95.

### W141. A colour field's colours are in the template, not in the form field list (2026-11-27).

`background` (label Color, `dataType: color`) offers the template's colours in its colour groups
(`cogr: ["Buyer Colors"]`). `/template/formFields/list` returns it with `entries: []`: the backend
builds entries from `lst` only. The internal `/template/load` has them (`colors`), but the plugin
does not use internal endpoints for this (merchant, prompt 174). So the sync dialog still needs the
option on the product; its message now says the list "cannot be retrieved from the template". Fix
belongs in the backend; to do in SESSION-STATE.

### W142. Variations built from the template had no price, and WooCommerce called the product "out of stock" (2026-11-27).

**Symptom (merchant, prompt 178).** The new Wallpaper (9649), variations built with "Build product
options from the template…", shows "This product is currently out of stock and unavailable" although
stock is not managed anywhere and every variation is "in stock".

**Cause.** None of the four variations had a price. A variation without a price is not purchasable,
and `single-product/add-to-cart/variable.php` prints that out-of-stock message whenever no variation
can be bought, whatever the reason. The sync copied a price only from the closest existing variation
or, when converting, from the simple product; a variable product from scratch has neither. A
variable product has **no price of its own** in WooCommerce: its data store blanks
`regular_price` on reading and the General tab hides the field.

**What version 2 does now.** A new variation's price: the closest variation's, else the product's
base price: a simple product's regular price, or for a variable product the `_regular_price` meta
it usually still holds from being simple (the read blanks it without marking a change, so saving
never removes it). The preview lists the price per new variation, and when some get none, a yellow
box says so before applying: for a simple product, enter a price on the General tab first; for a
variable one, add prices under Variations afterwards ("Set regular prices"). Pinned by
`sync-test.php` (6 new checks, 68 in all). In skill as P96.
