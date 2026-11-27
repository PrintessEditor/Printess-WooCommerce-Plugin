# Step 09 – Start production on order payment

## Goal
When an order is **paid**, every personalized line is sent to Printess for production. The print files (PDF and/or images) come back automatically. The merchant sees the status and download links on the order. They can optionally approve designs before production and restart production when needed.

## Prerequisites
- Step 03: the save token is on the order line.

## Settings and data introduced
- Global settings: **default print setting**, **approve designs before production** (default off).
- Product setting: **print setting** (override).
- Order line fields: `printessProductionStatus`, `printessProductionJobId`, `printessProductionResult`, `printessProductionError`. See [../reference/glossary-and-data-model.md](../reference/glossary-and-data-model.md).
- Endpoint shapes: [../reference/backend-api.md](../reference/backend-api.md).

## Build

### Back office: settings
- **Print setting picker**, global and per product:
  - Options are "No setting" plus the names from `/user/settings/read {"keys":["print-settings-list"]}` (double-encoded, P20).
  - Effective value: the product's (if non-empty), otherwise the global one, otherwise none.

### Server: trigger
- Hook into the shop's **"payment captured / order paid"** event, whichever marks money as received. **Never trigger on order creation**, because Printess production is billed.
  - For shops without a distinct paid event, use the status that follows successful payment, e.g. "processing".
- Load the order with its lines, products (with variant → parent fallback for product settings, P16), deliveries, shipping and billing addresses, and customer.
- For each line:
  - It **qualifies** only if `printessSaveToken` is non-empty **and** `printessProductionStatus` is empty. This is the idempotency guard (P21).
  - If approval is on: set the status to `awaiting_approval` and stop.
  - Otherwise: **produce** it.

### Server: produce
1. If the service token is missing, set the status to `error` with "The Printess service token is not configured."
2. Call `POST /production/produce` (or `/dropship/produce`, step 10) with:
   ```jsonc
   { "templateName": saveToken, "externalOrderId": orderId, "copies": lineQuantity,
     "meta": JSON.stringify({orderId, orderLineItemId}),
     "callbackUrl": "<shop base url>/<your callback route>",
     "origin": "<shop system> <shop base url>",
     "vdp": { "data": {orderId, orderLineItemId}, "form": {orderId, orderLineItemId} },
     "printSettingsTemplate": "<only if non-empty>" }
   ```
   Read product settings **at production time**, not at order time, so a restart uses the current settings.
3. Handle the response:
   - It contains `jobId`: store the job id, set the status to `in_production` and clear the error.
   - It contains `{c, m}` (402 or 406): set the status to `error` and store `m`.
   - Transport or JSON failure: `error` with the exception message.
   - No job id and no message: "Printess did not return a job id for this production request."
- There is no automatic retry; errors wait for the merchant.

### Server: results
- **Callback route** (public, no login, always answers `200 {"status":"ok"}`):
  1. Decode `meta` (a JSON string) to get `orderLineItemId`, and load that line.
  2. **Only accept it if `payload.jobId` equals the stored job id.** Otherwise silently ignore it. This is the endpoint's only security.
  3. Apply the status (below).
- **Manual status check** (admin endpoint):
  - Call `POST /production/status/get {jobId}` and apply the status.
  - With no job id or token, return the stored state.
- **Apply status**, one function for both payload shapes:
  - If `isFinalStatus` is present and `false`: still `in_production`; write nothing.
  - Success: `!isFailure` if that key exists, else `isSuccess` if that exists, else "a `result` is present".
  - Success → `completed`, and store the result as `{"documents": result.r, "pages": result.p}`.
  - Failure → `error`, with `failureDetails`, `errorDetails` or "Printess reported a production failure."
- No background polling is needed: the callback plus the manual check are enough.

### Back office: order view
For each line that has a save token, show:
- The design thumbnail (click to enlarge) and the save token, which step 12 turns into an editor link.
- The status, then:
  - `awaiting_approval`: an **"Approve and send to production"** button. It produces the line.
  - `in_production`: a **"Check status"** button.
  - `error`: the error text.
  - `completed`: a link per document (named by its key) and per page (`d` as the label, `u` as the URL).
- **"Restart production"** in every status: it clears the status, job id, result and error, then produces again. It is needed for redos and because output files expire.
- Approve, restart and check all return `{status, result, error, jobId}` so the view can update without a reload.

## Acceptance tests
Use a **real template name** from a configured product as the save token for live tests, not a fake string (P34).

1. Place an order with one personalized line (quantity 2) and one normal line, and leave it unpaid. **Nothing** is produced.
2. Mark it paid.
   - The personalized line becomes `in_production` with a job id.
   - The normal line has no Printess status.
   - The produce request contains `copies: 2`, the order id and the `meta` string.
3. The callback arrives, or click "Check status". The line becomes `completed` and the PDF links open the print files.
4. Fire the paid event again, e.g. with a second partial payment. **No second job.**
5. Set a product print setting. The produce request contains `printSettingsTemplate`. With none configured anywhere, the key is absent.
6. Enable approval and pay a new order. The line waits in `awaiting_approval`. "Approve" produces it.
7. Break the service token and restart. The status is `error` with a readable message. Fix the token and restart again: it succeeds.
8. POST a fake callback with a wrong job id. It is ignored.
9. A variant whose parent has the print setting: the parent's setting is used.

## Pitfalls
- P16: variant → parent fallback at production time.
- P17: send `printSettingsTemplate` only when non-empty.
- P21: status-based idempotency; payment events can repeat.
- P34: test with a real template name.
- P45: restore test-written settings from a shutdown handler, and record whether they existed.
- P49: if paying an order becomes slow, profile the whole request before suspecting the produce
  call; order email on a blocking transport is a common sixty-second culprit.
- P50: produce from a background job, never inside the request that triggered it.
- P51: records from an older integration have your new status field empty — do not read that as
  "never produced", or the first status change after a switch bills every order again.

## Hardening
- **Approve guard:** the reference approve endpoint doesn't re-check the status on the server. Accept "approve" only when the status is `awaiting_approval`, so a double click or direct call can't create a second job.
- **Save-token lifetime:** save tokens expire after 30 days by default. For orders that may be produced or restarted later, extend the token at payment time with `/savetoken/lifetime/extend {saveToken, expiresOn}`.
- **Result retention:** produced files are only available for a limited time. Download and archive them if the merchant needs them longer.
- Keep `result.zip` and the other result keys if they are useful to your merchant; the reference integration stores only `r` and `p`.

## Done when
- [ ] Payment, and only payment, triggers production of qualifying lines, exactly once.
- [ ] The print setting fallback works; results arrive via the callback and via the manual check.
- [ ] The order view shows status, results, errors and the approve, check and restart actions.
- [ ] The approval mode works.
