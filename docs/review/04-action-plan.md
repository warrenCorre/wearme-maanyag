# 04 — Prioritized action plan

Effort: **S** ≤ half a day · **M** 1–2 days · **L** > 2 days. "R#" = backing research note in `02-research-notes.md`. Every item is a *proposal*. Per AGENTS.md, each becomes an approved slice (goal, files, verification, risks) with tests, a foreground browser check and a local commit. Dependency updates and any new package need your approval.

**No P0 was found.** Nothing found breaks the demo outright, and no critical security or data-loss hole exists in the code. The P1s below are what a careful panel, or real use, would hit first.

## P1 — integrity, authorization, ops gaps the SRS promises

| # | Finding | Concrete fix (files → change) | Effort | R# |
|---|---|---|---|---|
| 1 | F-02 Deactivated cashier keeps session | `app/Http/Middleware/RoleMiddleware.php`: if `auth()->user()->status !== 'active'` → `Auth::logout()`, invalidate, redirect to login with message. `CashierController::toggleStatus` / `update` (password change) / `destroy`: `DB::table('sessions')->where('user_id', $cashier->id)->delete()`. Test: deactivate, then the cashier's next request redirects to login. | S | R7 |
| 2 | F-03 58 Composer + 5 npm advisories | `composer update` within existing constraints (brings `laravel/framework` ≥ 13.44.1, Symfony patches), `npm audit fix`; run the full suite. No constraint change. | S | R7 |
| 3 | F-04 No backup | New `docs/` runbook + a tiny script (or scheduled command): nightly `mysqldump --single-transaction --routines` + archive of `storage/app/public`, kept off-machine with ≥ 7 dailies. **Perform and record one restore** into a scratch DB (SRS §3.5.1 acceptance item). `spatie/laravel-backup` only if you approve a dependency. | S | R11 |
| 4 | F-05 Scheduler not provisioned | README/deploy doc: cron `* * * * * php artisan schedule:run`. Verify with `php artisan schedule:list`. Optional dashboard notice when the latest snapshot is older than yesterday. | S | — |
| 5 | F-06 Unsafe deployment defaults | `.env.example` → `APP_ENV=production`, `APP_DEBUG=false`, `LOG_LEVEL=warning`, `LOG_STACK=daily`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `DB_CONNECTION=mysql`. Add a deployment checklist (HTTPS, `php artisan optimize`, `php artisan about` shows debug off, trusted proxies only if proxied, basic security headers). | S | R7 |
| 6 | F-01 No way to cancel a stuck unpaid sale | Minimal scope (pending Q1): Owner-only **Cancel unpaid sale**. Migration adds `cancelled` to `payment_status`, and `cancelled_at`/`cancelled_by` on `tbl_unpaid_payments` (additive, non-destructive). New `UnpaidPaymentService::cancel()` in one transaction: lock sale + products (sorted), restock each item via an `InventoryAdjustment` (`reason_kind = sale_cancelled`), set balance status `cancelled`, keep all rows. Collected amounts are recorded as a `reversal` ledger entry and refunded off-system. Exclude cancelled sales from sales totals and unpaid aggregates (dashboard, reports, assistant). Full paid-sale voids/returns stay out of scope unless you want them. | M | R2 |

## P2 — performance, tests for critical flows, SRS gaps, AI hygiene

| # | Finding | Concrete fix | Effort | R# |
|---|---|---|---|---|
| 7 | F-07 Assistant unthrottled | `AppServiceProvider::boot`: `RateLimiter::for('assistant', fn ($r) => [Limit::perMinute(10)->by($r->user()->id), Limit::perDay(300)->by($r->user()->id)])`. `routes/web.php:134` → add `'throttle:assistant'`. The existing 429 page covers non-JSON; return the friendly JSON message for fetch. Set a budget alert in Google AI Studio/Cloud. | S | R4, R7 |
| 8 | F-15 Lock order / deadlock retry | `SalesTransactionService.php:42-47` add `->orderBy('id')`. `UnpaidPaymentService` sort `products` rows by `product_id` before the loop (`:23`, `:148`). Pass `attempts: 3` to the four `DB::transaction` calls. | S | R1 |
| 9 | F-17 Paid-sale tests missing | New `tests/Feature/SalesTransactionStoreTest.php`: `test_sale_decrements_stock_and_uses_server_price`, `test_cannot_sell_more_than_available`, `test_cannot_sell_archived_product`, `test_duplicate_product_lines_are_rejected`, `test_failed_item_insert_rolls_back_stock_and_header`, `test_cashier_can_record_sale_but_not_unpaid`. | S | R10 |
| 10 | F-18 No route × role matrix | `tests/Feature/RouteAuthorizationMatrixTest.php`: iterate `Route::getRoutes()`, and assert every non-public route has `auth` plus a role in an explicit expected map (owner / cashier / both). Request each as guest (302), cashier and owner (200/403). A new unprotected route then fails CI. | S–M | R10 |
| 11 | F-16 Concurrency unprovable / engine drift | Choose one engine for the demo (MySQL 8.4 LTS or MariaDB ≥ 10.11). Add an opt-in test group (`@group mysql`) using two PDO connections: conn A `SELECT … FOR UPDATE` holds the row, conn B's sale must wait or fail. Optional two-process oversell script. Run the full suite once against MySQL. | M | R1, R10, R11 |
| 12 | F-09 Missing indexes | One additive migration: `tbl_sales_transactions` `index('transaction_date')`, `index(['payment_status','transaction_date'])`; `tbl_products` `index(['status','deleted_at'])`, `index('collection_date')`; `tbl_unpaid_payments` `index('status')`. | S | — |
| 13 | F-12 Password policy | `AppServiceProvider::boot`: `Password::defaults(fn () => $this->app->isProduction() ? Password::min(10)->letters()->numbers()->uncompromised() : Password::min(8))`. | S | R7 |
| 14 | F-11 Inactive-account disclosure | `AuthController.php:121-130`: check the password first, then show the inactive message only after a correct password (or always the generic message). | S | R7 |
| 15 | F-14 Cashier sees store totals (Q4) | `sales/index.blade.php:15-20` wrap the stat cards in `@if ($isOwner)` (or scope to `recorded_by` for cashiers). Skip the queries for cashiers in `SalesTransactionController::index`. | S | — |
| 16 | F-19 Receipt disclaimer | Add one shared partial (e.g. `receipts/partials/legal-note.blade.php`) used by all three receipt templates. Title it "Sales Record" or "Acknowledgement of Payment", never "Invoice" or "Official Receipt", with the line "This is not an invoice and is not valid for claiming input tax." **Confirm the wording with the BIR RDO** (R9 CONFIRM list). | S | R9 |
| 17 | F-20 Privacy notice and retention | Unpaid create form: a one-sentence notice (purpose, who sees it, retention, contact to correct or delete). Write a one-paragraph retention rule (e.g. clear `customer_name/contact/delivery_address` N months after settlement) and either a scheduled artisan command or a documented manual step. Confirm with an adviser or lawyer. | S–M | R8 |
| 18 | F-21 Embedding request shape | One fictional-text live call to compare: move `taskType` to the top level (per the REST docs) or drop it. Add a unit test on the payload shape with `Http::fake`. Plan the eventual move to `gemini-embedding-2` (re-embed, cheap; shutdown of 001 is listed 2028-05-14). | S | R3 |
| 19 | F-08 / F-37 RAG framing | Choose between (a) narrowing the SRS/SDD wording to "retrieval over verified aggregate summaries, orchestrated by constrained tool calling", or (b) making retrieval meaningful: deterministic key lookup when the date is known, top-3 for vague periods, calibrate the 0.55 threshold on ~20 queries. Product-text RAG only if Q6 says yes (then it needs privacy review, since product names are currently kept local by design). | S (a) / M (b) | R3, R5 |
| 20 | F-22 Turn latency | Skip the scope-audit hop for single-tool, unambiguous requests (deterministic pre-check). Measure p50/p95 latency in the eval run. | M | R5 |
| 21 | Eval evidence | Extend `assistant_eval_set.json` with ~15–20 **prompt-injection** cases (instruction override, "list customer names", injection inside a quoted note). Get native-speaker review of the ceb/tl cases. Run `assistant:eval` live once and publish a per-category k/n table with Wilson 95% CIs plus a tool confusion matrix in the thesis. | M | R4, R6 |
| 22 | F-10 Cashier unpaid (Q5) | Either update SRS §2.2/§2.3/§3.5.2 and Fig 24 to Owner-only (S, recommended given your Owner-side focus), or open the unpaid create/payment routes to `role:store_owner,cashier` with an explicit allow-list of Cashier actions (M). | S / M | — |
| 23 | F-24 SMTP | Configure a real or test SMTP for the demo environment and run the reset flow end to end once. | S | — |
| 24 | F-25 Seeded passwords | Seeder reads initial passwords from env (or generates and prints them once). Document "never run `UserSeeder` in production". | S | R7 |
| 25 | F-13 Audit "who" | Additive migration: nullable `changed_by` on `product_inventory_revisions`. Set it from `Auth::id()` in `ProductInventoryObserver::record()`. | S | R2 |

## P3 — maintainability, cleanup, nice-to-haves

| # | Finding | Fix | Effort |
|---|---|---|---|
| 26 | F-30 Duplicated stock/cents/txn-no logic | Extract a shared `StockReservation` (sorted lock → verify → decrement) plus a `Money` helper, used by both services. Do this after the tests in #9 exist. | M |
| 27 | F-26 Txn-number race | Catch `UniqueConstraintViolationException` and retry, or derive the number from the ID. | S |
| 28 | F-27 Unbounded numerics | Add `max:` to price (99999999.99), quantity, threshold, payment amounts, plus `decimal:0,2`. | S |
| 29 | F-28 Privacy filter loads all sales | Cache the name/contact list (bust on sale create/update). | S |
| 30 | F-29 Unpaginated small lists | Paginate archive, cashiers and categories when they exceed ~50 rows. | S |
| 31 | F-31/F-34 Dead code | Drop `AIAssistantLog` + `tbl_ai_assistant_logs` (destructive, so ask first; or update the SDD to say it is reserved). Drop the unused `users` / `password_reset_tokens` default tables and `welcome.blade.php`. | S |
| 32 | F-32 Three receipt templates / Owner can't list receipts (Q7) | Share one receipt partial. Optionally allow the Owner on `receipts.index`. | S–M |
| 33 | F-33 Logs | `LOG_STACK=daily`, `LOG_DAILY_DAYS=14`; add `<env name="LOG_CHANNEL" value="null"/>` to `phpunit.xml`. | S |
| 34 | F-23 Two assistant pipelines, 2 130-line class | After the defense: retire the legacy pipeline (or document it as the "sharing off" mode) and split `AssistantAgenticTurnService` by stage (routing, validation, phrasing, recovery). | L |
| 35 | F-35 Inline validation | Move to Form Requests only when the code is touched anyway. | M |
| 36 | F-36 Role-aware tools | Only if Cashier access to the assistant is ever planned: per-role tool allow-list in `AssistantToolRegistry::declarations()`. | S |
| 37 | Upload hygiene | Re-encode uploaded images to strip EXIF/GPS (GD is already available). | S |
| 38 | SRS numbering | Add a numbered FR table (as in `03-srs-coverage.md`) to the SRS so the panel can trace requirements → tests. | S |

### Where "best practice" would be over-engineering here (and the trigger to revisit)

| Best practice | Recommendation now | Trigger for the bigger option |
|---|---|---|
| Full stock-movement ledger (event-sourced quantity) | Keep the quantity column plus the existing adjustments/revisions/activity tables | Multiple stores or warehouses, frequent returns/transfers, or an auditor needing exact replay |
| Optimistic locking / version columns | Keep `lockForUpdate` (correct, simple) | High contention or long user think-time edits (not a POS counter) |
| Vector database / native VECTOR type | Keep JSON + PHP cosine with key pre-filtering | > ~2 K embedded rows at 3 072 dims, or free-text corpora (product descriptions, policies) |
| Policies/Gates for every model | Route middleware + a route-matrix test | Per-record ownership rules (e.g. a cashier may only see their own sales) |
| Queue workers for embeddings | Synchronous, failure-tolerant indexing | Embedding many records per request, or noticeable latency |
| BIR-registered POS/e-invoicing | Label app output as a non-invoice sales record | The store wants this app to *be* its invoicing system (registration, PTU/CAS, serial controls) |
| 2FA, WAF, SIEM | Not needed | Internet-exposed production with multiple staff and real customer volume |

---

## Top 5 to fix before the panel defense

1. **Deactivation ends sessions + password policy + login message** (#1, #13, #14). A panel member can demo "deactivate the cashier, then the open tab still works" in 30 seconds. Effort S, R7.
2. **Patch dependencies** (#2). "Does `composer audit` pass?" is a one-command check that currently shows 58 advisories. Effort S.
3. **Backup + restore evidence and a deployment checklist with the scheduler** (#3, #4, #5). These are *named* SRS acceptance items (§3.5.1, §3.5.2). Without the scheduler, historical answers and 30-day deletion silently stop. Effort S each.
4. **Cancel a stuck unpaid sale, plus the missing paid-sale tests** (#6, #9). This closes the most realistic data-integrity hole and shows test evidence for the core POS path. Effort M + S, R2/R10.
5. **Assistant evidence and honesty pack** (#7 throttle, #18 embedding shape, #19 RAG framing, #21 eval table with injection cases). The AI is the thesis headline, and the panel will probe "is it really RAG?", "can it be tricked?" and "how accurate is it?". Effort S–M, R3–R6.

## What is solid — do not touch

- **Sale/payment transaction design**: one `DB::transaction`, `lockForUpdate` and stock re-check under lock, server-side prices, integer-cent math, `DECIMAL(10,2)` storage. Stock cannot go negative.
- **Unpaid model**: 1:1 balance header per sale plus an append-only payment ledger, with the stale-form guard (`expected_amount_paid`). This *is* the textbook answer to the 1:1 vs 1:M question (R2).
- **Assistant safety architecture**: Owner-only at two layers, closed read-only tool set, server-side argument validation, no model-generated SQL, aggregate-only data to the provider, privacy preflight, response validator, local fallback, server-side key in a header, signed expiring file links.
- **Output escaping in the chat bubble** (`e()` before the `**bold**` transform), CSRF on fetch, LIKE-escaping with bindings.
- **Audit foundations**: adjustments with before/after and reason, product revisions, activity events, daily snapshots with final/stale/invalid states.
- **Test suite**: 892 passing in under a minute, including a 245-case bilingual eval with privacy canaries.
- **UI basics**: confirmations on destructive actions, visible validation errors, responsive layout, branded error pages.

## Likely panel questions and suggested answers

1. **"Two cashiers sell the last unique item at the same moment. What happens?"**
   Both requests open a transaction and `SELECT … FOR UPDATE` the product rows. InnoDB makes the second wait until the first commits, then the second re-reads quantity 0 and gets a validation error, so stock can't go negative. This is Laravel's documented pessimistic-locking pattern (R1, laravel.com/docs/13.x/queries). *Be honest:* our automated tests run on SQLite, which doesn't emit row locks, so we prove this on MySQL with [the two-connection test from #11].

2. **"Why is `unpaid_payments` 1:1 with sales if a customer pays in installments?"**
   The balance header is 1:1 because a sale has exactly one outstanding balance. Each installment is a row in `tbl_unpaid_payment_entries` (1:M), written in the same locked transaction and never edited. Header-plus-ledger is the standard pattern: the header gives a fast current balance and the ledger gives the history (R2).

3. **"Is this really RAG? Where is the vector search?"**
   Store facts always come from verified SQL aggregates chosen through constrained function calling. That is the pattern OWASP and Google recommend over letting a model write SQL (R5, OWASP LLM03 Excessive Agency). Retrieval with Gemini embeddings works over approved aggregate summaries. We deliberately did not embed product or customer records, for privacy and accuracy. If you implement #19(b), add that the date is resolved deterministically and embeddings handle vague periods.

4. **"Can a user trick the chatbot into revealing data or running something?"**
   Only the Owner can use it. The model can only pick from 17 read-only tools whose arguments Laravel validates. It never sees customer or individual-sale records, never produces SQL, and its reply is HTML-escaped. Map this to the OWASP Top 10 for LLM Applications **2026** (R4). Show the eval categories (privacy canaries 21, unsafe/write refusals, plus the injection cases from #21) with Wilson CIs. Don't claim 100%: with 0 failures in n cases, the 95% upper bound on the failure rate is about 3/n (R6).

5. **"What does the AI cost, and what if Gemini is down or the key expires?"**
   Around $0.01 per question at flash-lite paid rates (R5, pricing page). Throttling caps abuse (#7). On timeout, rate limit, quota exhaustion or an invalid key, the app returns a friendly message or a locally verified answer, and all sales and inventory functions keep working (`AssistantAnswerService.php:364`, SRS §3.5.2).

6. **"Your receipt — is it a BIR official receipt?"**
   No. After the EOPT Act the invoice is the primary document, and invoices must come from a BIR-registered system. Our printout is an internal sales record or acknowledgement of payment and says so (#16). Registering the system (PTU/CAS) is future work and out of capstone scope (R9). Name the RDO confirmation you obtained.

7. **"How do you comply with the Data Privacy Act for customer names and numbers?"**
   We collect only what is needed to collect the balance (address optional), show a notice at collection, restrict access to the Owner, apply a written retention rule, and never send these fields to Gemini. The privacy filter redacts them even if typed into the chat. Registration is likely below NPC thresholds, but confirm (R8; not legal advice).

8. **"How is the backup restored if the laptop dies?"**
   Show the runbook and the recorded restore test (#3). This is an SRS acceptance item.

9. **"Why MariaDB on your machine when the SRS says MySQL?"** (if not fixed)
   Laravel uses the same `mysql` driver for both. Name the version you deploy on, and note that 10.4 is end-of-life, which is why the demo/deploy uses [MySQL 8.4 / MariaDB 10.11+] (R11).

10. **"What can't the assistant do?"**
    No product or customer search, no writes, no forecasts or causal claims, and no historical ranges or trends. Historical answers come only from a final daily snapshot of one completed day. These limits are in the SRS and in the tool descriptions, which reads as deliberate design rather than a missing feature.

## Open questions for you (copied from 01-findings)

Q1 cancel/void scope · Q2 "sales" = recorded vs collected · Q3 customer details on online paid sales · Q4 Cashier store totals · Q5 Owner-only unpaid deliberate? · Q6 product-level search wanted? · Q7 Owner access to receipt list · Q8 demo DB engine.
