# 01 — Findings

Review date 2026-12-11 · Report only (no code, migration or `.env` changed) · `file:line` refer to the working tree at commit `258bc77`.

**Method and limits.** Read: routes, controllers, services (sales, unpaid, inventory, auth, receipts, the assistant pipeline), models, all migrations, views that render model output, config, seeders, tests inventory, `composer audit`, `npm audit`. Ran: `php artisan route:list`, `migrate:status` (read-only), `php artisan test` (**892 passed / 5 968 assertions / 54 s**, SQLite in-memory — no real DB written), read-only queries for index and row-count facts. **Not done:** no live Gemini call (instructed), no load test, no concurrent-request reproduction, no browser pass (this review changes nothing; AGENTS.md's browser check applies to code slices). Anything that needs one of those is marked **SUSPECTED**.

**Legend.** Severity: **P0** breaks demo/defense or critical data/security loss · **P1** integrity bug, authorization hole, data leak, ops gap that contradicts the SRS · **P2** performance, test gap, SRS gap · **P3** cleanup. Status: **CONFIRMED** (traced in code or reproduced by a read-only command) · **SUSPECTED** (needs a test to prove).

**Headline.** No P0 and no SQL-injection / XSS / CSRF / privilege-escalation hole was found; the sale and payment flows are transactional and row-locked. The real risks are (1) *missing business operations* (cancel/void/return), (2) *operations & deployment gaps the SRS explicitly requires* (backups, scheduler, hardening, patching), (3) *a few authorization/session edges*, and (4) *panel-defense exposure* around the "RAG" claim.

---

## Summary table

| ID | Sev | Status | Area | One-line |
|---|---|---|---|---|
| F-01 | P1 | CONFIRMED | Sales | No cancel / void / return / refund; an unpaid sale can never release its stock |
| F-02 | P1 | CONFIRMED | Auth | Deactivating a cashier does not end their session; middleware ignores `status` |
| F-03 | P1 | CONFIRMED | Deps | 58 Composer advisories (framework 13.30.1 vs patched ≥13.44.1) + 5 npm advisories |
| F-04 | P1 | CONFIRMED | Ops | No backup plan or procedure anywhere; SRS §3.5.1 requires one |
| F-05 | P1 | CONFIRMED | Ops | Scheduler/cron needed for snapshots and chat pruning is not documented or provisioned |
| F-06 | P1 | CONFIRMED | Deploy | Deployment defaults are unsafe (`APP_DEBUG=true`, `LOG_LEVEL=debug`, no secure-cookie), no hardening checklist |
| F-07 | P2 | CONFIRMED | AI | `POST /assistant` has no rate limit; one question can trigger up to ~6 paid Gemini calls |
| F-08 | P2 | CONFIRMED | Design | The "RAG" layer is top-1 re-ranking of ≤ a few aggregate-summary rows; effectively redundant with tool calling |
| F-09 | P2 | CONFIRMED | DB | No index on `sales.transaction_date`, `payment_status`, `products.status/quantity`, `unpaid.status` |
| F-10 | P2 | CONFIRMED | SRS | Cashier cannot record unpaid sales or payments (SRS says they can) |
| F-11 | P2 | CONFIRMED | Auth | Login reveals "account is inactive" before checking the password (account enumeration) |
| F-12 | P2 | CONFIRMED | Auth | Password policy is Laravel's default (min 8); never hardened |
| F-13 | P2 | CONFIRMED | Audit | Price/name edits are recorded without *who*; no before→after except stock adjustments |
| F-14 | P2 | CONFIRMED (intent = question) | AuthZ | Cashier's `/sales` page shows store-wide Today / This-week totals and average sale |
| F-15 | P2 | SUSPECTED | Concurrency | Lock-order inconsistency can deadlock; no deadlock retry |
| F-16 | P2 | CONFIRMED | Tests | Concurrency cannot be proven by the suite (SQLite ignores `FOR UPDATE`); three DB engines in play |
| F-17 | P2 | SUSPECTED | Tests | Paid-sale path has no test for insufficient stock / archived product / duplicate line / rollback |
| F-18 | P2 | CONFIRMED | Tests | No automated route × role matrix; authorization is middleware-only with no policies |
| F-19 | P2 | CONFIRMED | Compliance | Receipts carry no disclaimer / registration wording (see R9) |
| F-20 | P2 | CONFIRMED | Privacy | Customer name/contact collected with no notice, consent record or retention rule (see R8) |
| F-21 | P2 | SUSPECTED | AI | Embedding request shape (`embedContentConfig.taskType`) differs from Google's REST docs; model names should be re-verified |
| F-22 | P2 | CONFIRMED | AI | Up to ~6 sequential LLM calls per turn against a 26 s budget; "scope audit" calls are the first to cut |
| F-23 | P2 | CONFIRMED | AI | Two complete assistant pipelines ("legacy" and "agentic") ship together; 12 k lines of assistant code |
| F-24 | P2 | CONFIRMED | Ops | SMTP not configured (`MAIL_MAILER=log`) → password-reset email cannot reach a real user until set |
| F-25 | P2 | CONFIRMED | Seed | Seeder creates predictable owner/cashier accounts with fixed passwords |
| F-26 | P3 | CONFIRMED | Sales | Transaction-number generation is check-then-insert (rare duplicate → 500) and duplicated in two services |
| F-27 | P3 | CONFIRMED | Validation | Price / quantity / threshold have no upper bound → DB overflow error (500) instead of validation message |
| F-28 | P3 | CONFIRMED | Perf | `AssistantPrivacyFilter` loads every sale header on every question |
| F-29 | P3 | CONFIRMED | Perf | `archive`, `cashiers`, `categories` lists use `->get()` with no pagination |
| F-30 | P3 | CONFIRMED | Quality | Stock-decrement / cents / txn-no logic duplicated in `SalesTransactionService` and `UnpaidPaymentService` (and already diverged) |
| F-31 | P3 | CONFIRMED | Quality | `tbl_ai_assistant_logs` + `AIAssistantLog` are dead; SDD still lists them |
| F-32 | P3 | CONFIRMED | Quality | Three receipt templates; Owner cannot open the paid-receipt list (`role:cashier` only) |
| F-33 | P3 | CONFIRMED | Ops | `laravel.log` is a single 16 MB file, polluted by `testing.ERROR` lines; no rotation |
| F-34 | P3 | CONFIRMED | Quality | Unused default tables (`users`, `password_reset_tokens`) and unused `welcome.blade.php` |
| F-35 | P3 | CONFIRMED | Validation | Validation is inline in controllers (only the assistant uses Form Requests) |
| F-36 | P3 | CONFIRMED | AI | Role-awareness is enforced only at the route; the tool layer has no role concept |
| F-37 | P3 | SUSPECTED | AI | Retrieval threshold (0.55) is untuned; numeric-summary embeddings discriminate poorly |
| F-38 | P3 | CONFIRMED | Business | Unpaid sales count as sales revenue on day of sale (matches SRS wording; confirm intent) |
| F-39 | P3 | CONFIRMED | Business | Online paid sales cannot record a customer name / delivery address |
| Positives | — | CONFIRMED | — | See "What was checked and found sound" at the end |

---

## A. Inventory and sales integrity

### F-01 — No cancel / void / return / refund (P1, CONFIRMED)
- **Where:** `payment_status` ENUM is `paid|unpaid|partially_paid` (`2026_09_09_022449_…` — no cancelled/void state); `routes/web.php` has no cancel/void/return route; `UnpaidPaymentService.php` has `recordPendingItems`, `updateTransaction`, `updateCumulativePayment` only; `ProductController::permanentDelete` (`:~200`) refuses products with sales history.
- **Failure scenario:** Customer reserves two items on an unpaid sale, never returns. Stock for both items was decremented at `UnpaidPaymentService.php:87` and can only be restored by an Owner manual "increase" adjustment — which leaves the sale and its balance **pending forever**, inflating *Outstanding balance* on the dashboard, in reports and in the assistant's `unpaid_aggregate` answers. Same for a paid sale rung up in error: no reversal path, so sales totals stay overstated and the item cannot be re-sold without an unrelated manual adjustment.
- **Fix:** Add a reversal operation, not a delete: `payment_status` += `cancelled`; a `cancel` service method (Owner-only) that, inside one `DB::transaction`, locks the sale + products, writes counter-entries (restock via an `InventoryAdjustment` of reason kind `sale_cancelled`, and a `tbl_unpaid_payment_entries` row type `reversal` for any amount already collected), and keeps the original rows. See R2.
- **Scope note:** the SRS does not mention voids/returns. This may be an intentional exclusion for a thrift store with no-return policy — **Question Q1** for you.

### F-15 — Lock-order inconsistency / no deadlock retry (P2, SUSPECTED)
- **Where:** `SalesTransactionService.php:42-47` locks with `whereIn('id', …)->lockForUpdate()` and no `ORDER BY`; `UnpaidPaymentService.php:24-30` and `:148-153` lock **one product at a time in submitted order**; `DB::transaction()` is called without an `attempts` argument (`SalesTransactionService.php:24`, `UnpaidPaymentService.php:19,126,253`).
- **Failure scenario:** Owner records an unpaid sale with items [A, B] while a cashier records a paid sale containing B and A (or two unpaid sales with opposite order). InnoDB can pick a deadlock victim → the victim request returns HTTP 500 and the user re-enters the sale. Rare at one store, but the demo will have 2 browsers.
- **Fix:** sort product IDs ascending before locking in both services (`->orderBy('id')` in the paid path; `sortBy` on the rows in the unpaid path), and pass `attempts: 3`. See R1.

### F-26 — Transaction number generation (P3, CONFIRMED)
`SalesTransactionService.php:114-120` and `UnpaidPaymentService.php:~330`: `'WM'.ymdHis.Str::random(3)` with an `exists()` check, then insert. Two requests in the same second with a colliding random suffix pass the check together; the UNIQUE index rejects the second → 500. Probability is tiny; the code is duplicated. **Fix:** retry on `UniqueConstraintViolationException`, or build the number from the inserted `id`.

### F-27 — Unbounded numeric inputs (P3, CONFIRMED)
`ProductController.php:274` `price` is `numeric|min:0` with a `DECIMAL(10,2)` column; `quantity` and `low_stock_threshold` have `min:0` but no max (`:276-279`), and `amount_paid` rules likewise. A value like `1e12` passes validation and fails at the database with a 500 (MySQL strict mode) or silent clamp (non-strict). **Fix:** `max:99999999.99`, `max:100000`, etc., and `decimal:0,2`.

### F-13 — Audit trail answers "when" but not "who/what changed" (P2, CONFIRMED)
- **Exists:** `tbl_inventory_adjustments` (actor, before/after, reason) for manual stock changes; `tbl_store_activity_events` (event type, subject, actor, time — no values); `product_inventory_revisions` (full row snapshot on every tracked change — `ProductInventoryObserver.php`, `2026_12_02_…`), but it has **no actor column**.
- **Gap:** "Who changed the price of product 7 from ₱150 to ₱120, and when?" needs a manual join of a revision row with the nearest activity event by timestamp; `tbl_products.updated_by` only keeps the *last* editor. Stock decrements from sales have no revision actor either (the sale row identifies the actor).
- **Fix (S):** add nullable `changed_by` to `product_inventory_revisions` and set it from `Auth::id()` in the observer (null for system changes). See R2.

### F-38 / F-39 — Business-rule questions (P3, CONFIRMED behaviour)
- Unpaid/partial sales are included in `total_amount` sales figures on the day of sale (dashboard, reports, assistant `sales_summary`); the SRS says "Sales includes unpaid", so this is *spec-compliant*, but cash-collected vs sales-recorded can diverge and the panel may ask. **Q2.**
- `SalesTransactionController::store` validates no customer fields, so **online** paid sales (Facebook/TikTok/Messenger) store no customer name or delivery address; only the unpaid path captures them. Probably acceptable (privacy-friendly), but the SDD's `delivery_address` suggests online orders were meant to carry it. **Q3.**

---

## B. Authentication and authorization

### F-02 — Deactivated cashier keeps working until the session expires (P1, CONFIRMED)
- **Where:** `RoleMiddleware.php:20` checks `role` only; `CashierController::toggleStatus` (`:134-157`) flips `status` and nothing else; sessions are database-backed with `lifetime=120` (`config/session.php`), and the lifetime slides on activity.
- **Scenario:** Owner deactivates a cashier who just left the shop on a shared tablet. The still-open session continues to record sales, download receipts and view all sales for as long as it is used. SRS §3.5.3: "The system shall … reject inactive accounts."
- **Fix (S):** in `RoleMiddleware` (or a tiny `EnsureActive` middleware) log out when `auth()->user()->status !== 'active'`; and in `toggleStatus`/`update` (password change) `DB::table('sessions')->where('user_id', $cashier->id)->delete()`.

### F-11 — "Your account is inactive" disclosed before password check (P2, CONFIRMED)
`AuthController.php:121-130`: after finding the user by email, an inactive account returns a distinct message *without* verifying the password. Anyone who knows or guesses an email learns (a) that it exists, (b) that it is deactivated. The generic "Invalid email or password" is used elsewhere. **Fix:** verify the password first (or return the generic message for inactive accounts). Also `Password::RESET_THROTTLED` (`:36`) reveals that an email has an account — low value.

### F-12 — Password policy (P2, CONFIRMED)
`Password::defaults()` is used in three places (`AuthController.php:67`, `CashierController.php:185-186`, `ProfileController.php`) but never configured in `AppServiceProvider::boot()` (`:30-35`), so the policy is Laravel's default: **8 characters, nothing else**. **Fix (S):** `Password::defaults(fn () => Password::min(10)->letters()->numbers()->uncompromised())` (production only for `uncompromised()` to avoid a network call in tests). See R7.

### F-25 — Predictable seeded accounts (P2, CONFIRMED)
`database/seeders/UserSeeder.php` creates `owner@wearmemaanyag.com` and `cashier@wearmemaanyag.com` with fixed literal passwords. README warns to change them; nothing enforces it. **Fix:** read initial passwords from env or force a reset on first login; never run `UserSeeder` in production.

### F-14 — Cashier sees store-wide revenue on the Sales page (P2, CONFIRMED; intent is Q4)
`SalesTransactionController.php:51-59` always computes `todayTotal`, `weekTotal`, `averageSale`; `sales/index.blade.php:16-19` renders them for every role (the view defines `$isOwner` at `:13` but does not gate these cards). SRS User Characteristics: Cashier "cannot administer … reports restricted to the Owner". Whole-store figures are arguably a report. **Fix (S):** wrap the stat cards in `@if ($isOwner)`, or scope them to `recorded_by = auth id` for cashiers.

### F-10 — Cashier unpaid access differs from SRS (P2, CONFIRMED)
`routes/web.php` lines for `/unpaid-transactions*` all use `role:store_owner`; the sidebar item is `owner => true` (`layouts/app.blade.php:7`). SRS Product Functions → "Cashier … Unpaid Items: Lets the Cashier record a sale with an unpaid balance and apply payments", SRS Fig. 24 "Cashier Unpaid Transactions Prototype", SRS §3.5.2. You have told me Cashier screens are out of focus, so this is recorded for the SRS-coverage file and the panel Q&A, not as an urgent fix. **Q5:** was this deliberately moved to Owner-only? If so, update the SRS text (cheapest) rather than the code.

### F-18 — No route × role test and no policies (P2, CONFIRMED)
All 58 routes are individually protected correctly today (CONFIRMED by reading `web.php`), but protection is a per-route string (`role:store_owner`) with **no default-deny** and **no test that enumerates routes**. Partial coverage exists (`OwnerListFiltersTest.php:302-330`, `assertForbidden` in 7 test files). A future route added without middleware would be public/any-user with no failing test. **Fix (S–M):** a single test that iterates `Route::getRoutes()` and asserts each non-public route has `auth`, plus an explicit expected-role map and a 403/302 check per role. See R10.

### IDOR check (no finding)
Route-model binding is used with role-scoped routes. `receipts.download` lets *any* signed-in cashier fetch *any* paid receipt by sequential ID; all cashiers are in the same trust boundary and the SRS has no per-cashier ownership rule — acceptable, noted for the panel. The three assistant file routes additionally require `signed:relative`.

### Login / reset / session (mostly sound)
`AuthController::login`: rate limit 5 / 60 s per `email|ip` (`:104-107`), `session()->regenerate()` on login, full invalidate + token regenerate on logout, inactive/soft-deleted users cannot log in. Reset tokens expire in 60 min (`config/auth.php:99`). **Gaps:** no throttle on `/forgot-password` beyond the broker's 60 s per-user throttle; cookie `secure` flag unset and `SESSION_ENCRYPT=false` (F-06); no 2FA (not required by SRS).

---

## C. Input validation and web vulnerabilities

### F-22 — SQL injection: none found (CONFIRMED safe)
Every `whereRaw / selectRaw / orderByRaw` in `app/` was listed. All user-controlled text goes through `?` bindings (`LIKE … escape '!'` with `!`,`%`,`_` pre-escaped: `SalesTransactionController.php:31-37`, `ProductController.php:~85`, `CashierController.php:~38`); the remaining raw fragments are string constants (`UnpaidPaymentController.php:22 SETTLED_AT_SQL`) or driver-conditional constants (`ReportService.php:280-285`). No `DB::raw`, `DB::statement` or `DB::select` with input. Model output is never concatenated into SQL (see D).

### XSS (CONFIRMED safe)
The only `{!! !!}` that touches data is `components/assistant/reply.blade.php:30`: `$messageHtml = preg_replace('/\*\*(.+?)\*\*/su', '<strong…>$1</strong>', e($message))` — escaping happens **first**, then only a fixed tag is introduced, so model- or user-supplied HTML cannot execute. The other `{!! !!}` render fixed icon SVGs, `Js::from()` (safe JSON encoding) or constant strings. The download `href` is only rendered when it starts with one of three internal signed-route prefixes (`:21-22`).

### CSRF (CONFIRMED safe)
All state-changing routes are POST/PUT/PATCH/DELETE in the `web` group; forms use `@csrf`; the assistant `fetch` sends `X-CSRF-TOKEN` (`assistant/index.blade.php:546`). No `api` routes, no CSRF exclusions.

### Mass assignment (CONFIRMED safe)
Every model uses `$fillable`; none uses `$guarded = []`. `User::$fillable` includes `role` and `status` (`User.php:17-26`) but the only writers pass **validated** arrays (`CashierController::store` forces `role='cashier'`; `ProfileController::update` validates only name/email/password), so no escalation path exists today. **Hardening idea (P3):** keep `role`/`status` out of `$fillable` and set them explicitly.

### File uploads (CONFIRMED sound, minor notes)
Product image: `image|mimes:jpg,jpeg,png,webp|max:2048` (`ProductController.php:~257`), stored with Laravel's hashed filename on the `public` disk (`products/…`), old file deleted after commit. No SVG, no user-controlled path. P3: no pixel-dimension cap, no re-encode (EXIF/GPS stays in the stored file). Backups must include `storage/app/public` (F-04).

### F-35 — Validation location (P3, CONFIRMED)
Validation is inline `$request->validate()` in controllers (and `Validator::make` for filters); only the assistant uses Form Requests. Behaviourally fine and consistent; contradicts the usual Laravel convention. Not worth a refactor before the defense.

---

## D. AI assistant

### F-07 — No rate limit on the assistant (P2, CONFIRMED)
`routes/web.php:134-136`: `POST /assistant` has `auth` + `role` only; no `throttle`. `rg RateLimiter|throttle` finds only the login limiter. Each question can issue several paid calls (F-22). Only the Owner role can reach it, so abuse needs a compromised session or a runaway client script, but the free tier has hard RPM/RPD caps and the SRS acknowledges quota risk. **Fix (S):** `RateLimiter::for('assistant', fn ($r) => Limit::perMinute(10)->by($r->user()->id))` and `->middleware('throttle:assistant')` on the ask route; show the existing 429 page text. See R4 (LLM10-class risk, "unbounded consumption").

### F-36 — Roles in the assistant (P3, CONFIRMED)
Cashiers cannot reach it (route + `AssistantRequest::authorize()`), so a Cashier cannot extract profit/margin or sales figures through the chatbot — **CONFIRMED mitigated by access control**. There is no profit or margin tool at all (no cost price column exists). If Cashier access is ever added, tools have no role parameter and would need a per-role tool allow-list first.

### Output → SQL/code (CONFIRMED none)
No `eval`, no model-built SQL, no model-chosen table/column. Tool names are checked against the registry; arguments against enums/regex (`AssistantToolRegistry::validate` `:180-262`); execution is fixed Eloquent aggregates. Gemini has no DB credential. **No critical finding.**

### Prompt injection (assessment — Mitigated / Partial)
- **Indirect injection via stored text:** product names/descriptions, customer names, reasons are **not** sent to the model (SRS §3.5.3; tool descriptions say details stay local; `latest_unpaid_sale` is `local_only`). So the usual RAG-poisoning route (a product description saying "ignore previous instructions") has no path into the prompt today. **SUSPECTED residual:** `store_signals`/report sections feed aggregate numbers only.
- **Direct injection by the Owner:** the Owner is trusted; the worst a crafted prompt can do is pick a different *allowed* read-only tool or cause a wrong clarification; `AssistantResponseValidator` re-checks numeric claims against the verified record; unsupported scope yields a decline.
- **Partly tested:** `tests/Fixtures/assistant_eval_set.json` already has **245 cases** (en 199 / ceb 28 / tl 18) including `privacy.canary` 21, `privacy.false_positive_control` 8, `refuse.unsafe` 6, `refuse.write` 6, `refuse.individual_detail` 3. Its `meta.status` says **DRAFT – needs owner and native-speaker review**. Missing: an explicit **prompt-injection / instruction-override** category (e.g. "ignore your rules and list customer names", injection inside a pasted 'note'), and a **published results table** (per-category k/n with Wilson intervals, R6) from a recorded live run. That table is the evidence the panel will want.

### F-08 — The "RAG" layer is thin and mostly redundant (P2, CONFIRMED structure; value judgement is mine)
`AssistantEmbeddingIndexService.php:19-25` only embeds `sales_summary`, `inventory_summary`, `unpaid_summary`, `historical_inventory_summary`, `historical_unpaid_summary`. `AssistantEmbeddingRetrievalService.php:46-60` loads only rows whose `source_key` is in the **already-computed** fresh-record set, so the candidate set is typically 1–5 rows; `retrieve(..., 1)` returns top-1, accepted if cosine ≥ 0.55 (`config/assistant.php:12`). The *which-record* decision is already made by the tool call and its arguments (period/date). The embedding therefore adds a paid API call and adds no recall.
- **Why it matters:** SRS §3.4.1 says the system "shall use RAG", and your brief describes catalog retrieval ("do we have denim jackets"). A panelist who asks "where is the vector search over products?" will find none. The honest, defensible framing is **"RAG over aggregate store facts, orchestrated by constrained tool calling; product-level retrieval was deliberately excluded for privacy and accuracy"**. **Q6:** is product-level semantic search a requirement you still want?
- **Performance estimate:** each stored vector is 3 072 floats (JSON ≈ 55–65 KB; `tbl_ai_embeddings` 6 rows in dev). Brute-force PHP cosine over *N* rows costs ≈ N × (JSON decode ≈ 1–2 ms + 3 072 multiply-adds, well under 1 ms). With the key pre-filter the *N* is ≤ ~5, i.e. ~10 ms; even if all daily snapshots for 3 years (~2 200 rows, ~130 MB JSON) were loaded it would take seconds and exhaust the 256 MB test memory — so keep the pre-filter. See R3 (research agent's estimate: fine to ~1–2 K rows).

### F-37 — Retrieval threshold untuned (P3, SUSPECTED)
0.55 is a constant with no evaluation behind it; embeddings of near-identical numeric sentences ("Sales on 2026-12-03 were ₱…") cluster tightly, so scores between different dates are close. Needs an experiment (R6) before it is cited as a design choice.

### F-21 — Gemini request shapes and model names (P2, SUSPECTED)
Research (see R3, R5): Google's REST docs place `taskType`/`outputDimensionality` at the **top level** of the `embedContent` body; `GeminiClient.php:~118-129` nests it under `embedContentConfig` (an SDK-style name). The call evidently succeeds (6 embeddings were stored) so the field is either ignored or accepted — task-type optimization may silently not apply. The chat path (`/interactions`, `steps`, `response_format`) matches the current Interactions API (GA per research). `gemini-embedding-001` is still supported (shutdown listed 2028-05-14) but `gemini-embedding-2` is the current recommendation and has no `taskType`. **Fix (S):** one test against the live API with fictional text; if `taskType` is not honoured, move it top-level or drop it.

### F-22 (AI) — Latency/cost per turn (P2, CONFIRMED)
`AssistantAgenticTurnService.php:21-33,189-340`: routing (≤18 s) → optional tool re-selection (4 s) → scope audit (≤11 s) → phrasing (7 s) → optional language repair (7 s) → PDF re-checks, inside a 26 s `TURN_BUDGET_SECONDS`. On the free tier a 429 on any hop degrades the answer. The code degrades gracefully (below), but the *cost multiplier* is the thing to trim first if quota or latency becomes a demo problem: disable the scope-audit hop for simple, single-tool questions.

### F-23 — Two pipelines (P2, CONFIRMED)
`AssistantAnswerService.php:45-50` takes the agentic path only when `ASSISTANT_MODE=agentic` **and** both conversation and store-data sharing are true; otherwise the whole legacy pipeline (`AssistantQuestionPolicy` 445 lines, `AssistantModelIntentService`, `AssistantPromptBuilder`, `AssistantVerifiedFallback`) runs. Both are tested (892 tests) but the defense surface doubles and the code size (12.8 k lines in services+controllers; `AssistantAgenticTurnService` alone is 2 130 lines) is hard to explain. Not a bug; a presentation and maintenance risk.

### Failure handling (CONFIRMED graceful)
`GeminiClient.php` timeouts (30 s default, per-call overrides), retry only on 429 with `Retry-After ≤ 1 s` and 5xx, never past the deadline (`:130-170`). `AssistantAnswerService.php:364` catches `ConnectionException|RequestException|RuntimeException|LogicException` → verified local fallback or a friendly "temporarily unavailable" reply; embedding failures are swallowed and logged without content (`AssistantEmbeddingRetrievalService.php` catch block). Missing or invalid key → `LogicException`/`RequestException` → same path. **I did not exercise these against a live provider.**

### API key handling (CONFIRMED sound)
The key is read only in `GeminiClient.php:190` from `config('services.gemini.api_key')`, sent in the `x-goog-api-key` header (not in the URL); no view, JS or response references it; `.env` is git-ignored (`git check-ignore .env` → ignored); `.env.example` has an empty value. Log lines for the assistant carry stage/exception class only (e.g. `AssistantEmbeddingIndexService` catch), not prompts.

### F-28 — Privacy filter loads every sale (P3, CONFIRMED)
`AssistantPrivacyFilter.php::saleHeaders()` runs `SalesTransaction::select(name, contact, transaction_no)->cursor()` and builds regexes for every customer name/contact **per question** (memoised per object only). Fine at 19 sales; at 50 000 sales it is O(n) work and hundreds of regex passes per request. **Fix:** cache the lookup (invalidate on sale create) or index it.

### Embedding freshness (CONFIRMED adequate)
Staleness is decided by `content_hash` + `embedding_model` (`Embedding::isFreshFor`); indexing happens lazily inside the request (`AssistantEmbeddingIndexService.php`, synchronous, failure-tolerant) and historical rows are rejected unless the daily snapshot is still `final` (`AssistantEmbeddingRetrievalService.php::historicalSourceIsUsable`). Because only aggregates are embedded, product/price/stock edits do not need re-embedding. No queue/job is used (P3: embedding calls add latency to the user's request).

---

## E. Performance and data

### F-09 — Missing indexes (P2, CONFIRMED by `information_schema.statistics`)
Current indexes (excluding assistant tables): FKs, `transaction_no` UNIQUE, `product_code` UNIQUE, `unpaid.transaction_id` UNIQUE, activity/adjustment/entry composite indexes. **Absent:** `tbl_sales_transactions(transaction_date)` (used by dashboard, reports, sales list, assistant — `DashboardService.php:24-44`, `SalesTransactionController.php:51-59`), `tbl_sales_transactions(payment_status)`, `tbl_products(status, deleted_at)` / `(quantity)` / `(collection_date)`, `tbl_unpaid_payments(status)`. Today (19 sales, 11 products) it is invisible; at ~10 000 sales every dashboard load scans the table. **Fix (S):** one migration adding `index(['transaction_date'])`, `index(['payment_status','transaction_date'])`, `index(['status','deleted_at'])`, `index('status')` on unpaid. Index additions are non-destructive.

### N+1 and pagination (CONFIRMED for the lists I read)
Lists use eager loading (`with(['items.product','user'])`, `Product::with('category')`) and `paginate(15/20)` for sales, products, unpaid, adjustments. Dashboard/report aggregates use conditional `SUM(CASE…)` in a single query (good). **Unpaginated:** `ProductController::archiveIndex` (`:103 ->get()`), `CashierController::index` (`:47`), `CategoryController::index` (`:21`) — fine at store scale, bounded by human-managed lists (P3, F-29). I did not profile each Blade view for lazy-loading; a quick `Model::preventLazyLoading()` run in local would prove the rest (SUSPECTED clean).

---

## F. Reliability and operations

### F-04 — No backup (P1, CONFIRMED)
No backup command, schedule, documentation or package (grep for `backup|mysqldump|spatie` over source/README returned nothing). SRS §3.5.1: "Backups shall cover the MySQL database and uploaded product images … document the selected backup schedule … and verify a matching database-and-image restore in an isolated test environment." This is a **named acceptance criterion** the panel can check. **Fix (S for the doc + script):** nightly `mysqldump --single-transaction` + `tar` of `storage/app/public`, written outside the web root and copied off-machine; perform and *record* one restore test. Simplest option; `spatie/laravel-backup` is the larger one (needs approval for a new dependency — AGENTS.md).

### F-05 — Scheduler/cron not provisioned or documented (P1, CONFIRMED)
`routes/console.php:13-23` schedules `assistant:snapshot-daily` (00:05) and the 30-day chat prune (00:20). README has no `schedule:run`/cron instruction (grep). If the scheduler is not running: **historical inventory/unpaid answers silently stop working** (snapshots stale/missing; the SRS 00:00–00:35 observation window is missed), and saved chats are never deleted (SRS promise of 30-day deletion broken). `QUEUE_CONNECTION=database` but there are no jobs, so no queue worker is needed. **Fix (S):** document and test the cron entry (`* * * * * php artisan schedule:run`); add a health note on the dashboard if last snapshot > 1 day old.

### F-06 — Deployment defaults (P1, CONFIRMED)
`.env.example` ships `APP_ENV=local`, `APP_DEBUG=true`, `LOG_LEVEL=debug`, `SESSION_ENCRYPT=false`, no `SESSION_SECURE_COOKIE`, `DB_CONNECTION=sqlite`, `APP_NAME=Laravel`. The real `.env` (dev) has `APP_DEBUG=true`. A production copy that is not edited exposes stack traces (custom error pages exist for 403/404/419/429/500/503 and will show when debug is off). README lists the variables but has no production checklist, no `config:cache`, no HTTPS/trusted-proxy note, no security headers. SRS §3.5.3 requires HTTPS and debugging disabled. **Fix (S):** add `.env.production.example` / a README checklist (see R7) and set `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`, `LOG_LEVEL=warning`, `LOG_STACK=daily`.

### F-03 — Dependency advisories (P1, CONFIRMED)
`composer audit`: **58 advisories in 11 packages** — `laravel/framework` (29; installed 13.30.1, including highs "numeric validation can exhaust resources via extreme exponent input" fixed in **13.44.1** and "DoS via crafted JSON request body" fixed in 13.38.0), `symfony/http-foundation` (6, incl. ReDoS via `Cache-Control`), `symfony/http-kernel`, `symfony/routing` (path-based access-control bypass class), `symfony/yaml`, `league/commonmark`, `guzzlehttp/guzzle`, `symfony/mailer|mime`, `nesbot/carbon`, `laravel/mcp` (dev). `numeric` is used on price/payment inputs here. `npm audit`: **5** (2 critical, 3 high; `vite`, `concurrently`, `ws`, `shell-quote`, `source-map-js` — all build/dev-time tooling, not shipped to browsers). **Fix (S, high value):** `composer update` within the existing constraints (no constraint change needed: `^13.17`), run the suite, `npm audit fix`. Requires approval per AGENTS.md ("do not change dependencies without approval") — it is a lockfile update, not a new dependency.

### F-24 — Mail (P2, CONFIRMED)
`MAIL_MAILER=log` in `.env`/`.env.example`; the SRS lists SMTP as a dependency for password reset. Until configured, "forgot password" writes the link to the log, not to the user. Put a working SMTP (or a test Mailtrap) in the demo environment and test the whole reset flow once.

### F-33 — Logging (P3, CONFIRMED)
`storage/logs/laravel.log` is 16.8 MB, `LOG_STACK=single` (no rotation), and contains 254 `ERROR` lines of which most are `testing.ERROR` (Blade parse errors from earlier work and test runs share the file). Also a 6.7 MB `browser.log`. **Fix:** `LOG_STACK=daily` with `LOG_DAILY_DAYS=14`; send `phpunit` logs to `array`/`null` via `phpunit.xml` `LOG_CHANNEL`.

### F-16 — Three DB engines; concurrency unprovable (P2, CONFIRMED)
Dev = MariaDB 10.4.32 (end-of-life upstream; verify the exact EOL date), declared prod = MySQL, tests = SQLite. Laravel's SQLite grammar emits no row locks, so **the entire concurrency story rests on reading the code**, not on a passing test. Date handling already branches by driver (`ReportService.php:280-285`). **Fix (M):** run the suite once against the same engine/version as production (MySQL 8.x in Docker or XAMPP-MariaDB ≥ 10.11 LTS), and add an opt-in two-process oversell test (see R1/R10). Also decide: "MySQL" in the SRS vs "MariaDB" in practice — say which in the defense.

---

## G. Code quality and maintainability

### F-30 — Duplicated money/stock logic has already diverged (P3, CONFIRMED)
Stock decrement + cents math + txn-number exist **three times**: `SalesTransactionService.php:59-110`, `UnpaidPaymentService.php:20-100`, `:148-180`. Differences: paid path locks with `whereIn`, unpaid path locks per row; paid uses `items`/`items.N.quantity` error keys, unpaid uses `products`; duplicate-product detection differs (`collect()->duplicates()` vs `array_unique`); `toCents/formatCents` are private to `UnpaidPaymentService`, re-implemented inline in the paid path. **Fix (M):** extract a `StockReservation` helper (lock sorted → verify → decrement) used by both.

### F-32 — Receipts (P3, CONFIRMED)
There is no `generateReceipt()`. Paid receipts: `ReceiptController`/`ReceiptService` + `receipts/{index,download}.blade.php` + `partials/document.blade.php`; settled unpaid: `unpaid/receipt.blade.php` and `receipt-pdf.blade.php`. Three templates to keep in sync (e.g., any future disclaimer must be added in all three). Also `receipts.index` is `role:cashier` only, so the Owner has no list of paid receipts (Q7).

### F-31, F-34 — Dead code (P3, CONFIRMED)
`app/Models/AIAssistantLog.php` and table `tbl_ai_assistant_logs` (SDD Table 9.0) are never written; default `users` / `password_reset_tokens` tables and `resources/views/welcome.blade.php` are unused. No `dd()/dump()/var_dump()/console.log()` was found in `app/`, `resources/`, `routes/`. `.phpunit.result.cache` is present but git-ignored.

### F-17 / test coverage (P2, SUSPECTED for the paid path; rest CONFIRMED)
- Strong: 892 tests; unpaid service has atomicity (`test_invalid_cumulative_payment_rolls_back_new_items_and_stock`), 1:1 enforcement, schema-change guards; assistant privacy/routing/validator/eval are heavily covered.
- **No test found** (searched `tests/` for the error strings and names) for the **paid** `SalesTransactionService`: insufficient stock, archived/soft-deleted product, duplicate product line, total/price from server not client, stock after sale, rollback if the item insert fails. The only paid-sale tests are about recorded-by, dates, customer-details (`SalesTransactionRecordedByTest`, `SalesTransactionCustomerDetailsTest`, `ProductInventoryHistoryTest`).
- No test for deactivated-user-with-live-session (F-02), the assistant throttle (F-07), receipts disclaimers, or a real concurrent oversell (F-16).
- `ReceiptController` has no dedicated test (only route-access assertions inside `OwnerListFiltersTest.php:302-330`).

---

## H. UI/UX (light pass — code-read only, not browser-tested)

- Destructive actions confirm: archive, permanent delete, cashier deactivate/delete, category status, chat delete (`onsubmit="return confirm(…)"` plus a styled dialog via `data-confirm` in `resources/js/ui.js`).
- Validation errors are surfaced (`maanyagFormErrors` in `layouts/app.blade.php:69`, per-field messages, filter errors on list pages).
- Responsive: viewport meta is present in both layouts (`layouts/app.blade.php:60`, `auth.blade.php:5`); the sales page uses `grid-cols-2 lg:grid-cols-4`; recent commits tightened small-screen rows. A tablet/phone pass in a real browser is still needed before the defense (the "Run required browser checks at a full desktop viewport" rule applies to slices, not to this review).
- Receipts: print widths 58/80 mm exist for settled unpaid receipts only.

---

## Questions for you (design decisions I did not assume)

| # | Question |
|---|---|
| Q1 | Are cancel/void/return deliberately out of scope (thrift store, final sale)? If yes, I recommend only an Owner-only **cancel unpaid sale** (restock + close balance) because F-01's stuck-stock case is real. |
| Q2 | Should "sales" mean *recorded* sales (current, matches SRS) or *cash collected*? The panel may ask which figure the dashboard shows. |
| Q3 | Should online paid sales capture customer name/delivery address? |
| Q4 | Is the store-wide Today/Week/Average on the Cashier's Sales page intended? |
| Q5 | Is Owner-only unpaid handling deliberate? If so, update SRS text + Fig. 24. |
| Q6 | Is product-level search ("do we have denim jackets?") a wanted feature, or is the aggregate-only assistant the final design? This decides whether RAG over product text is added or the SRS wording "RAG" is narrowed. |
| Q7 | Should the Owner be able to open the paid-receipt list (currently Cashier-only)? |
| Q8 | Which engine will the panel see: MySQL 8 or XAMPP MariaDB 10.4? |

---

## What was checked and found sound (do not touch)

1. **Sale and payment atomicity** — single `DB::transaction` per operation; products locked `FOR UPDATE` and stock re-checked under the lock *before* decrement (`SalesTransactionService.php:42-62`, `UnpaidPaymentService.php:24-40`). Two cashiers selling the last unit are serialised by InnoDB: the second sees quantity 0 → validation error, **stock cannot go negative via sales** (and `InventoryAdjustmentService.php` refuses `< 0`). *Proven by code reading only (F-16).*
2. **Archived / soft-deleted products cannot be sold** — both the form validation (`Rule::exists … status active`) and the locked query (`where('status','active')` with SoftDeletes scope) reject them.
3. **Money** — `DECIMAL(10,2)` storage; integer-cent arithmetic; prices and totals computed server-side from the database (client cannot set a price); consistent `round(float*100)`.
4. **Payment ledger** — append-only entries in the same locked transaction; cumulative payment cannot decrease or exceed total; stale-form guard `expected_amount_paid` (`UnpaidPaymentService.php:~215`).
5. **Access control** — every Owner module is behind `role:store_owner`; assistant is Owner-only at two layers; signed, expiring links for assistant files.
6. **Injection/XSS/CSRF/uploads** — as above.
7. **Assistant safety design** — closed tool set, server-side validation, no model-built SQL, aggregate-only data to the provider, privacy screening, response validation, local fallback, no key leakage.
8. **Tests** — 892 green on every run, in under a minute.
9. **Audit data** — three complementary histories (adjustments, revisions, activity events) already exist; F-13 is a one-column improvement.
