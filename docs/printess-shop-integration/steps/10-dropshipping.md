# Step 10 – Dropshipping

## Goal
Selected products are not only produced but also **printed and shipped by a dropshipper** connected to the Printess account. The customer's shipping address is sent along.

## Prerequisites
- Step 09.

## Settings and data introduced
- Global default and product override, with the same shape:
  ```json
  {"mode": "none" | "dropshipping" | "template", "productDefinitionId": 123 | null}
  ```
  Empty or null means none.
- **Consider a fourth product mode, `off`** ("No dropshipping" even when the global default dropships). Without it a product cannot opt out of a global default. If you are migrating from an integration whose global setting meant something else (one older integration applied it only to template-mode products, and its product "No dropshipping" did opt out), map the old values to what they did, or excluded products start shipping on the day of the switch.
- Order field `printessDropshipAddressIds`: a map from shop address id to `dropshipDataId`.
- Endpoints: `/productDefinitions/load`, `/dropshipData/save`, `/dropship/produce`. See [../reference/backend-api.md](../reference/backend-api.md).

## Build

### Back office
- A dropshipping picker (global and per product):
  - **Mode:** "No dropshipping", "Dropshipping with product definition", or "Use dropshipping settings of the template".
  - With "product definition": a searchable list from `/productDefinitions/load` with body `{}` (P19), grouped by dropshipper. Definitions are `{id, display, dropshipperId}`; dropshippers are `{id, display}`.
  - With "template": show a warning that the Printess template **must** have dropshipping configured inside Printess, otherwise production fails.

### Server: resolve at production time
- Effective config: the product's config if its mode is not `none`, otherwise the global default, otherwise none. Use variant → parent fallback (P16). With an `off` mode: `off` at any level stops there, with no dropshipping.
- Mapping to `productDefinitionId`:
  - `dropshipping` → the chosen id;
  - `template` → **`-1`**, meaning "use the template's own dropship settings";
  - none → a normal `/production/produce` without dropshipping.

### Server: address record
- Choose the address:
  1. the shipping address of the delivery that contains this line;
  2. otherwise the first delivery's;
  3. otherwise the billing address.
- If `printessDropshipAddressIds[addressId]` exists, reuse it. Otherwise call:
  ```jsonc
  POST /dropshipData/save
  { "userId": "<customer id or ''>", "type": "printess-shipping",
    "json": JSON.stringify({ companyName, firstName, lastName,
      address1 /* street */, address2 /* additional line */, city, zip,
      country /* ISO-2 */, countryState /* state short code */, phone,
      email /* order customer's email */, shipping /* shipping method name */,
      dispatchNotice /* customer's order comment */ }) }
  ```
  - The response is a **bare number** (P18). Also accept `{id}` or `{dropshipDataId}`.
  - Store it in the map on the order.
- Result: one record per **distinct** address per order. Split shipments to different addresses get separate records.
- If your shop has no address ids (one shipping address per order, as in WooCommerce), key the map by a hash of the address JSON you send: lines to the same address share a record, and an address corrected before a restart gets a new one.

### Server: produce
- Use `POST /dropship/produce` with the normal produce body plus:
  ```json
  "dropship": {"dropshipDataId": <id or null>, "productDefinitionId": <id or -1>, "callbackType": 0, "data": {"shopOrderId": "<order number>"}}
  ```
- Always send `data.shopOrderId`, the order number the merchant and customer know: the email dropshipper prints it, Siteflow uses it as its order reference (P90). Siteflow refuses a number it has seen before, so a resend needs either a suffix or a new order (step 09).
- Results, status and admin actions are exactly as in step 09.

### Linking lines into one shipment (optional, recommended)
- `DropshipProduceDataDto` also takes `linkedOrderLineItems` (how many lines are linked) and `linkedOrderLineItemsId` (their shared id), so the dropshipper can pack an order's lines together.
- Link the dropship lines **produced together** (P72): the paid order's lines in one run. A line approved or restarted on its own is a run of its own, and a shipment of its own.
- With an approval step (step 09), approving lines one by one makes each a run of its own. Offer an "approve all waiting lines" action that produces them as one run, and say on a waiting dropship line that approving it alone ships it separately.
- **Make the id new for every run**, for example `<shop host>-<order id>-<UTC timestamp with ms>`. The backend matches linked lines by this id; one seen before (a restart, a reorder, a second shop with the same order numbers) attaches the new lines to an old shipment with the wrong count.

### Producing a dropship line again (restart, or start after a merchant edit)
A dropship line is not simply restarted. Ask the merchant two things first, on **every** restart of a dropship line, and on an approval of one that has been sent before (record that it was sent: the `dropship` block written onto the line before the produce call is a good marker, kept through every reset). Don't make the restart question depend on "sent before": the merchant cannot see it, and a dialog that appears on one restart and not on the next looks broken.

- **Which line items:** **only this one** (name it: the dialog is an overlay, and nothing else on it says which line item was clicked); **all dropship line items** of the order, produced as one run and so linked into one new shipment; or **all personalized line items**, dropshipped or not, in case the customer wants the others produced again too. Always ask this, even when the order has a single dropship line item; offer "all personalized" only when some design is not dropshipped.
- **Which order number:** the same, or a **free copy** of the order with a new number (P74). Some dropshippers refuse an order number they have already received.
  - The copy holds either **the line items selected for production** or **all line items of the order**, including those without a design, because the dropshipper may also ship stock items from it. Word both options so they stand on their own ("Only the line items to be produced" / "All line items of this order, including items without a design"): "only the lines produced again" read as wrong to the merchant, and "the line items selected above" pointed at nothing when the line item question was hidden.
  - Keep the real prices on the copied lines and add one discount line that brings the total, **tax included**, to zero. Item values stay visible, for invoices and customs papers.
  - The copy appears in the customer's order list, so it carries a **notice for the customer** explaining why. Offer a default in the settings (with a placeholder for the original order number), and let the merchant reword it in the dialog before the copy is made.
  - Don't email the customer about the copy: suppress the shop's order emails for it, and add the notice without the "note added" email.
  - Copy the addresses and the shipping method (its name goes to the dropshipper), not the production state. Copied personalized lines that are not produced again wait for approval, so nothing in the copy is produced without the merchant choosing it.
  - Produce the copy's lines **before** giving the copy a paid status, so the automatic production of step 09 finds them already claimed.
  - Write a note on both orders naming the other.
- The same question replaces the plain "Start production now?" of step 12 when the edited line was sent before.

## Acceptance tests
Don't live-test with a real product definition unless you intend to ship (P34). Use a test dropshipper or check the request bodies with debug or request logging.

1. The product definitions list loads and is grouped by dropshipper; search works.
2. A product with dropshipping plus a definition, then a paid order: `/dropshipData/save` is called once, and `/dropship/produce` is sent with that `dropshipDataId` and the definition id.
3. Two dropship lines to the same address: **one** address record, reused.
4. Mode "template": `productDefinitionId` is `-1`.
5. Global default set, product set to "none": the global default is used. The product's own non-`none` mode wins over the global.
6. A variant with an empty setting and a parent with dropshipping: dropshipped (P16).
7. A product without dropshipping in the same order: normal `/production/produce`.
8. The address JSON contains the ISO-2 country, state short code, email, shipping method name and customer comment.
9. Restart a dropship line, produced before or never: the merchant is asked which line items (this one by name, all dropship — also with only one — and all personalized when some design is not dropshipped) and "same order number or a copy". All dropship line items: one new linked shipment.
10. Choose a copy: a new order with a new number, the chosen lines (or all), real prices, a discount line, total 0 including tax; the customer notice is visible on it and no email went out; `externalOrderId` and the linked id carry the copy's number; the original order is unchanged.

## Pitfalls
- P16: variant inheritance (this bug happened exactly here).
- P72: a reused linked id joins an old shipment.
- P74: a dropshipper refuses an order number it has seen before.
- P18: bare-number response.
- P19: `{}` body.
- P34: be careful with live dropship tests.

## Hardening
- If saving the address fails, the reference still sends `dropshipDataId: null`. Consider setting the line to `error` instead, so the merchant fixes the address before a shipment goes out without one (the WooCommerce plugin does).
- The reference sends one job per line, unlinked. See "Linking lines into one shipment" above.

## Done when
- [ ] Dropshipping can be configured globally and per product, with a definition picker and template mode.
- [ ] Paid dropship lines create or reuse one address record per distinct address and are produced via `/dropship/produce`.
