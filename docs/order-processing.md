# Order Processing Workflow — Architecture Notes

## 1. Current (Synchronous) Workflow

Order Created
→
Save Order
→
Send Email
→
Generate Invoice
→
Update Warehouse
→
Response

**Problems with doing everything synchronously:**
- SMTP server fail when sending email.
- Updating warehouse in wrong qty because of other process

---

## 2. Per-Operation Analysis

### Send Email

**Failure mode first:** What actually breaks?
SMTP server fail.

**Does the user need to wait for it?**
Argument for sync: The user wouldn't know immediately whether their confirmation email failed to send.
Argument for async: Yes because the order already exists and is valid the moment it's saved the email is a courtesy notification, not part of order validity.
→ Decision: async

**Can it be slow? What's the external dependency?**
→ Yes because of email smtp server.

**Does it need to happen "immediately"?**
→ No it can be sent within seconds to minutes after the order is saved, since it's not part of order validity.

**Can it safely be retried?**
→ Yes, because Messenger has no way to know the send already happened. It just re-runs the handler. Is that duplicate actually harmful, or just annoying? Annoying, not harmful. I'll accept the risk rather than add idempotency guarding for this operation.

---

### Generate Invoice

**Failure mode first:** What actually breaks?
→ Missing tax info or PDF generation issue

**Does the user need to wait for it?**
Argument for sync: The user wouldn't know immediately whether invoice failed to generate. 
Argument for async: Yes because the order already exists and is valid the moment, so the invoice not part of order validity.
→ Decision: async

**Can it be slow? What's the external dependency?**
→ Yes because of pdf generation.

**Does it need to happen "immediately"?**
→ → No it can be generate within seconds to minutes after the order is saved, since it's not part of order validity.

**Can it safely be retried?**
→ No, the risk is two invoice records with two different invoice numbers, both referencing the same order, which is a real compliance/accounting problem (not just annoying), since invoice numbers are expected to be sequential and traceable to one order. Mitigation: before generating, check whether an invoice already exists for this order ID and skip if so — full idempotency handling is Week 8.

---

### Update Warehouse

**Failure mode first:** What actually breaks?
→ stock quantity

**Does the user need to wait for it?**
Argument for sync: if two people order the last unit of a product at nearly the same time, and stock isn't decremented until an async worker gets around to it, both orders could succeed and you oversell. That's the actual failure mode sync-vs-async creates here.
Argument for async: warehouse update is just internal bookkeeping, the customer doesn't see it in the response, so in theory it could happen a few seconds later without the user noticing.
→ Decision: sync

**Can it be slow? What's the external dependency?**
→ Yes writing to db can be slow because of wrong indexing or heavy usage on db.

**Does it need to happen "immediately"?**
→ Yes, because stock is the most important part of products.

**Can it safely be retried?**
→ No , a double decrement or increment produces the wrong stock quantity. Mitigation: either check whether this order's stock has already been adjusted before applying it (idempotency check), or use an atomic conditional update (e.g. UPDATE ... WHERE stock >= quantity, checking rows affected) so a duplicate decrement fails instead of silently corrupting the count. Concurrent orders for the same product is a related but separate race-condition problem, not solved by idempotency alone, needs locking or atomic operations at the DB level.

---

## 3. Proposed Workflow (Sync vs Async Split)

POST /orders
→
Save Order
→
Update Warehouse
→
Dispatch OrderCreated
→
Response
→
[Messenger / Worker]
├── Send Email
└── Generate Invoice

**Why this split?**
→ Warehouse stays synchronous because stock accuracy has to be enforced before the response, to prevent overselling if two orders for the same product arrive close together unlike email and invoice, a stale stock count is a correctness problem the customer's next request could immediately expose.

---

## 4. Message Design

**Question:** One `OrderCreated` message that triggers everything, or separate
messages (`SendOrderConfirmationEmail`, `GenerateInvoice`)?

**Option A — Single message, fan-out handler(s):**
Pros: Just a single record and everything is in one message and handler.
Cons: Message depends on another one. If email send but invoice not generated the worker can't retry because email will be duplicate.

**Option B — Separate messages per side-effect:**
Pros: Everything is independent and don't have any side effect on each other.
Cons: There are two message and handler that can be hard to manage. More message classes and handler classes to maintain.

**Decision:**
→ Separate messages.

---

## 5. Failure Handling

| Operation         | Failure Type                              | Retry? | Retry policy       | Why                                                                 |
|--------------------|--------------------------------------------|--------|----------------------|----------------------------------------------------------------------|
| Send Email         | Transient — SMTP server issue             | Yes    | Retry after 1 min    | Likely to succeed once the transient issue clears                   |
| Send Email         | Permanent — invalid email address         | No     | —                     | Retrying doesn't fix bad input; needs a data correction              |
| Generate Invoice   | Transient — PDF service failing           | Yes    | Retry after 30s       | Likely to succeed once the service recovers                          |
| Generate Invoice   | Permanent — wrong/missing invoice data (e.g. tax info) | No | — | Retrying doesn't fix bad data; needs manual correction                |
| Update Warehouse   | Transient — DB connection failed          | Yes    | Retry after 10s       | Likely to succeed once the DB connection is restored                 |
| Update Warehouse   | Permanent — insufficient stock            | No     | —                     | Retrying doesn't change stock levels; order should be rejected/flagged instead |
---

## 6. Duplicate Processing

**Question:** What happens if `OrderCreated` (or a downstream message) is
processed twice?

Scenario:
OrderCreated → Send Email → Worker crashes before ack → Message redelivered
→ Send Email AGAIN

**Is this harmful for each operation? Why or why not?**
- Send Email: Duplicate send is annoying but not harmful. Risk accepted no idempotency guard added.
- Generate Invoice: Duplicate processing creates two invoice records with two different invoice numbers for one order a real compliance/accounting problem, not just noise. Needs an "invoice already exists for this order" check before generating.
- Update Warehouse: Being synchronous rules out messenger redelivery duplication (it's not dispatched as a message, so there's no retry to duplicate). But it doesn't rule out concurrent requests two orders for the same product arriving at nearly the same time can still both read and decrement stock incorrectly. That's a race condition, not a redelivery problem, and needs a db layer guard (e.g. an atomic conditional update or row locking) rather than an idempotency check.

**Possible approaches (just document the concern — full solution is Week 8):**
→ Send Email and Generate Invoice are dispatched as async messages, so messenger's at least once delivery means redelivery (and therefore duplicate processing) is possible for both accepted for Email, guarded for Invoice via an existence check. Update Warehouse avoids the redelivery version of this problem by being synchronous, but still needs a db level concurrency guard to prevent two simultaneous requests from corrupting the stock count.

---

## 7. Operational Notes (fill in after hands-on Messenger work)

- Transport used: Doctrine (using the existing `messenger_messages` table, `failed` transport also Doctrine-backed)
- Worker lifecycle observations: The worker continuously polls the transport, processes one message at a time, retries in-place with a delay before re-attempting, and exits cleanly when told to stop (`messenger:stop-workers` or Ctrl+C).
- Retry configuration used (max retries, delay, backoff): 3 retries observed, with roughly 1s / 2s / 4s exponential backoff (multiplier: 2) plus jitter, matching `max_retries: 3` in `messenger.yaml`.
- What happened when a message exhausted retries: After the 3rd retry also failed, the message was removed from the `async` transport and routed to the `failed` transport instead of being retried indefinitely.
- How failed messages were inspected/retried: Used `messenger:failed:show` to list failed messages and `messenger:failed:show <id> -vv` to inspect one in detail (including stack trace). After fixing the underlying issue, used `messenger:failed:retry <id>` to reprocess it — confirmed successful on retry, and `messenger:failed:show` afterward showed no remaining failed messages.

---

## 8. Open Questions / Trade-offs

- How exactly does the "invoice already exists for this order" check get implemented — a DB unique constraint, an app-level check, or both? Still open — not yet implemented, deferred to Week 8.
- Retry/backoff config syntax and behavior — resolved through hands-on testing: `max_retries` + `multiplier` in `messenger.yaml`, observed as ~1s/2s/4s exponential backoff with jitter, exhausted retries route to a `failed` transport inspectable via `messenger:failed:show`.
- Full idempotency design (invoice dedup, warehouse concurrency guard) is Week 8 — this doc only flags where it's needed, not how.
- Save Order + Update Warehouse atomicity: currently two separate operations in sequence. If `reserveStock()` fails after `createOrder()` succeeds, the order exists without valid stock backing it — an inconsistent state. Not yet solved; likely needs both wrapped in a single DB transaction (commit/rollback together) rather than treated as independent steps.
