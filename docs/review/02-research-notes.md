# 02 — Research notes (Phase 3)

Researched 2026-12-11. Four research subagents worked in parallel (R1/R2/R10, R3/R5, R4/R6, R7/R8/R9) and their notes were merged here unedited except for headings. I added R11 at the end. Every claim carries a URL. Sources that could not be fetched in full are marked **[UNVERIFIED]**, **[secondary]** or "snippet only" in the text. **R8 is not legal advice and R9 is not tax advice.**

**Caveats you should know before quoting anything to the panel**
- Some fetched pages were summarised by a smaller model during fetching. Re-open the URL and check the exact wording before you quote it in the thesis.
- `ai.google.dev/gemini-api/docs/*` now redirects to `aistudio.google.com/docs/*`. Google's per-model rate limits (RPM/TPM/RPD) sit behind an AI Studio login and were **not** verified. Read them from your own AI Studio dashboard.
- The NPC site (privacy.gov.ph) returned 403 to automated fetches. NPC circulars are covered through the statute/IRR (lawphil, SC E-Library) and secondary sources.
- BIR rules changed repeatedly in 2024–2026. Several BIR PDFs were available only as digests.

## Summary — what the research changes in our recommendations

| R# | Question (short) | Answer in one line | Our gap | Matters at capstone scale? |
|---|---|---|---|---|
| R1 | Locking for one-of-a-kind stock | `lockForUpdate()` + re-check + read-modify-write inside a transaction is the documented Laravel pattern. Keep it. | Lock order differs between the two services, and there is no `attempts:` deadlock retry. SQLite tests cannot prove locking. | Yes, cheap fix (sort IDs, `attempts: 3`). Optimistic versioning or a stock ledger would be over-engineering. |
| R2 | Ledger vs quantity column; 1:1 vs 1:M | Single quantity column + audit tables is fine at this scale. Model reversals as new entries, never deletes. Sale→balance is **1:1**; balance→payments is **1:M**. That settles the question. | No void/return/cancel (F-01). Revisions lack an actor (F-13). | Yes for cancel-unpaid. A full movement ledger is not needed. |
| R3 | RAG without a vector DB | Brute-force PHP cosine is fine to ~1–2 K rows at 3 072 dims. JSON decode dominates. MySQL `VECTOR` distance functions are HeatWave/MySQL AI only. MariaDB VECTOR needs ≥ 11.7. | `embedContentConfig.taskType` does not match the documented REST shape (F-21). Top-1 retrieval over aggregates is largely redundant with tool calling (F-08). | Keep, but frame it honestly and fix the request shape. No vector DB needed. |
| R4 | OWASP LLM Top 10 (2026) | Current edition is **2026** (released Aug 2026). IDs differ from 2025, so don't mix them. Our closed-set tools, validation and escaped output cover most risks. | **LLM06:2026 Unbounded Consumption**: no throttle (F-07). Eval has privacy canaries (21) and unsafe refusals but no explicit prompt-injection category. | Yes, a ~5-line throttle plus ~15–20 injection cases added to the existing eval. |
| R5 | Routing RAG vs SQL | Constrained function calling with server-side validation is the recommended pattern over text-to-SQL. Gemini guidance: ≤ 10–20 tools (we have 17). | 3–6 sequential calls per turn. Scope-audit calls are the first to cut (F-22). | Medium; only if latency or quota hurts the demo. |
| R6 | Small-budget evaluation | Gold set of ~150 cases (≥15 per category, ~30% held out) across in-scope, decline, privacy-canary, injection and bilingual categories. Report per-category pass rate with Wilson intervals and numeric exactness vs SQL. | A 245-case eval exists (incl. 21 privacy canaries, 8 false-positive controls; status DRAFT). Missing: an injection category, native-speaker review, and a published results table with CIs. | Yes, this is the panel evidence. |
| R7 | Laravel 13 security checklist | Laravel 13: CSRF middleware renamed `PreventRequestForgery` (adds a `Sec-Fetch-Site` check); session serialization defaults to `json`. Call `Password::defaults()` in a provider. Throttle expensive routes. Production `.env` checklist. | F-02, F-06, F-07, F-11, F-12 | Yes, all S-effort. |
| R8 | RA 10173 for unpaid-customer data | Personal (not sensitive) info. Lawful basis is contract performance / legitimate interest. Needs a notice at collection, proportionality, a retention rule and a deletion route. Registration is likely below threshold. | No notice and no retention rule (F-20). | Yes: one sentence on the form plus a written retention rule. Confirm with a lawyer. |
| R9 | BIR receipts | After EOPT (RA 11976) the **invoice** is the primary document. Printed output of an unregistered system is not a valid invoice, and issuing a supplementary document in place of an invoice counts as non-issuance. No BIR source endorses a "not an official receipt" disclaimer. | Receipts carry no disclaimer (F-19). | Yes: relabel as "Sales record / Acknowledgement of payment" with a "Not an invoice" line, and confirm wording with the RDO. |
| R11 | Database engine drift | MariaDB 10.4 community support ended 2024-06-18. Laravel 13 docs list supported DB versions (not retrieved). | Dev 10.4 (EOL) vs declared MySQL vs SQLite tests (F-16). | Yes, pick one engine and version for the demo. |

---

<!-- merged from research part A -->
# Research A: concurrency, inventory/POS modeling, testing

Notes on sources. The Laravel 13.x docs, the MySQL 8.0 manual and the MariaDB KB pages show no publish or update date. For them I give "undated (13.x)" or "undated (8.0 manual)". Verified dates: Fowler's Reversal Adjustment page is 2 January 2006 (old, but the pattern is stable). Pages I could not read in full, and claims that rest on my own knowledge rather than a fetched page, are marked **[UNVERIFIED]** or **[INFERENCE]**. MySQL 8.0 is the closest manual to our declared production DB. The dev DB is MariaDB 10.4.

---

## R1 – Concurrency-safe stock updates (Laravel + MySQL/InnoDB)

### R1.1 Question: What do pessimistic locking, optimistic/conditional update and atomic decrement each do, and which fits a one-of-a-kind POS?

**Pessimistic locking (Laravel).**
- `sharedLock()` "prevents the selected rows from being modified until your transaction is committed".
- `lockForUpdate()` "prevents the selected records from being modified or from being selected with another shared lock".
- Laravel recommends wrapping locks in a transaction so that a failure rolls back and releases the locks. Its own example locks two rows and then does a read-modify-write: `update(['balance' => $sender->balance - 100])`.
- Source: https://laravel.com/docs/13.x/queries (section "Pessimistic Locking"; undated, 13.x).

**InnoDB behaviour.**
- `SELECT ... FOR UPDATE` takes exclusive locks on the rows and index entries it scans, "as if an UPDATE had touched those rows".
- Locks are released on COMMIT or ROLLBACK. Consistent (plain) reads ignore the locks.
- The page's counter example uses FOR UPDATE for read-then-increment and warns that FOR SHARE is unsafe there, because two readers can deadlock when both try to upgrade.
- Locked rows are "determined by the access path": the more index records scanned, the more rows locked.
- Source: https://dev.mysql.com/doc/refman/8.0/en/innodb-locking-reads.html (undated, 8.0 manual).

**Atomic decrement.**
- The query builder has `decrement('col', n)`, which issues a single `UPDATE ... SET col = col - n` and returns the affected row count.
- Source: https://laravel.com/docs/13.x/queries (section "Increment and Decrement"). The page documents the methods. The generated SQL is **[INFERENCE]** from how the builder works, not stated on the page.

**Optimistic / conditional update.**
- A conditional `UPDATE ... WHERE quantity >= ?` followed by a check on the affected-row count is the commonly recommended fix for overselling.
- The MySQL manual says UPDATE "returns the number of rows that were actually changed": https://dev.mysql.com/doc/refman/8.0/en/update.html (undated). This makes a 0/1 check reliable for a decrement by a positive amount.
- Caveat: the MySQL client flag `CLIENT_FOUND_ROWS` changes this to "rows matched". That comes from my general knowledge, not the page. **[UNVERIFIED]** Check what Laravel's MySQL PDO connection sets before relying on it for no-op updates.
- Practitioner sources agree on the pattern but are informal:
  - https://hackernoon.com/mysql-race-conditions-fixing-the-last-item-problem
  - https://oneuptime.com/blog/post/2026-03-31-mysql-use-mysql-for-inventory-management/view
  - I saw these only as search snippets (dates not confirmed), so treat them as supporting, not authoritative.
- A version-column optimistic lock (`UPDATE ... WHERE id=? AND version=?`) is the same idea with an explicit counter. It is more useful when many columns can change. For a quantity that only goes down, the `quantity >= ?` condition already acts as the version check.

**Answer for a small POS with one-of-a-kind items.**
- Any of the three is correct if used properly.
- Contention is low: a few cashiers, one store, items with quantity 1. Simplicity and readability matter more than throughput.
- The lowest-risk choice is to keep `lockForUpdate` in a transaction. Optionally add the conditional-update guard as a second line of defence.
- Optimistic retry logic is over-engineering at this scale.

### R1.2 Question: Is "lockForUpdate then read-modify-write" correct, and what does REPEATABLE READ gap/next-key locking do when locking by primary key with an IN list?

**Read-modify-write after FOR UPDATE.**
- It is the pattern Laravel's own docs show (see R1.1).
- It is correct because the row is exclusively locked until commit. Another transaction doing the same FOR UPDATE blocks, then reads the committed new quantity.
- Our `$product->update(['quantity' => $product->quantity - $qty])` uses the value read under the lock, so there is no lost update.
- Pitfall: the model must be loaded by the locking query inside the transaction. Do not reuse a model loaded earlier, outside the lock. It also does not matter that REPEATABLE READ snapshots plain reads, because the locking read always reads the latest committed row. This follows from the "consistent reads ignore these locks" statement on the locking-reads page above. The "latest committed" part is **[INFERENCE]** from that page plus general InnoDB knowledge.

**Default isolation and locks.**
- InnoDB's default is REPEATABLE READ. Source: https://dev.mysql.com/doc/refman/8.0/en/innodb-transaction-isolation-levels.html (undated).
- For a locking read, UPDATE or DELETE with a **unique index and unique search condition**, "InnoDB locks only the index record found, not the gap before it". Other conditions (ranges, non-unique indexes) take gap or next-key locks over the scanned range.
- Same source: https://dev.mysql.com/doc/refman/8.0/en/innodb-locks-set.html (undated).
- For `WHERE id IN (5,7)` the manual does not address IN lists explicitly. Each existing PK value should behave like an equality lookup, which means record locks only. **[INFERENCE]**
- If an id does not exist, the locking read can take a gap lock there. That is documented behaviour for locking reads that find nothing, but I did not find it stated on these pages. **[UNVERIFIED]**
- Our query also filters on `status = 'active'`. If MySQL uses the PK for the IN list, the status filter is applied afterwards. A row excluded by the filter may still be locked. The manual says locks cover rows "encountered", and under REPEATABLE READ non-matching rows stay locked until commit. See the isolation-levels page.

**MariaDB disagreement.**
- MariaDB's page says it "does not relax gap locking for unique indexes", so a unique-key lookup still takes a next-key lock. MySQL's manual says unique-equality locks only the record.
- Source: https://mariadb.com/kb/en/innodb-lock-modes/. The page is undated, and the fetch summary mentions MariaDB 11.8 material, so it may describe newer behaviour than our 10.4.
- **Sources disagree or are unclear.** The practical effect is that on the dev DB (MariaDB 10.4) lock contention could be slightly wider than on MySQL. This does not break correctness. It can only make deadlocks or lock waits somewhat more likely in dev.

**Reducing gap-lock exposure.**
- The MySQL deadlock page suggests READ COMMITTED for locking reads, which does not use gap locks except for foreign-key and duplicate-key checks.
- Source: https://dev.mysql.com/doc/refman/8.0/en/innodb-deadlocks-handling.html (undated).
- For a single-store POS this is optional. Do not change isolation without need.

### R1.3 Question: Deadlock risk from inconsistent lock ordering, and Laravel's `DB::transaction($callback, $attempts)` retry.

**Lock ordering.**
- MySQL: "Access tables and rows in a consistent order in every transaction"; then "transactions form well-defined queues and do not deadlock".
- Deadlocks "are not dangerous"; the application should "always be prepared to re-issue a transaction".
- Source: https://dev.mysql.com/doc/refman/8.0/en/innodb-deadlocks-handling.html (undated).

**Our paid flow.**
- It issues one `whereIn(ids)->lockForUpdate()` statement. InnoDB acquires locks while scanning the index.
- With an IN list on the PK the optimizer normally scans in ascending PK order, so the order is deterministic. **[INFERENCE]**
- Adding `->orderBy('id')` makes it explicit and removes doubt. This is cheap.

**Our unpaid flow.**
- It locks products one at a time "in the order submitted". Cashier A buying [3,5] and cashier B buying [5,3] can deadlock.
- Real but low probability at capstone scale. The fix is trivial: sort the ids ascending, or use one `whereIn` lock query as the paid flow does.

**Laravel retry.**
- `DB::transaction($callback, attempts: 5)` retries "when a deadlock occurs"; after the attempts are exhausted an exception is thrown. Source: https://laravel.com/docs/13.x/database (section "Handling Deadlocks"; undated, 13.x).
- The framework source (ManagesTransactions, 13.x branch) behaves as follows:
  - Default `attempts = 1`, so no retry.
  - A concurrency error at the top level (level 1) rolls back and retries if attempts remain.
  - There is **no sleep or backoff** between retries.
  - A concurrency error inside a nested transaction throws `DeadlockException` instead of retrying, so the outer transaction must retry.
  - Source: https://raw.githubusercontent.com/laravel/framework/13.x/src/Illuminate/Database/Concerns/ManagesTransactions.php. The fetch summarizer could not show `causedByConcurrencyError()`, so exactly which error codes count is **[UNVERIFIED]**. It is believed to cover MySQL 1213 deadlock and lock-wait-type errors. Read the trait before quoting this.
- Caution for retries: the callback must be idempotent. Side effects outside the DB (emails, activity events written on another connection, receipts numbers generated in PHP) would repeat.
- Test caveat: under `RefreshDatabase` the test is already inside a transaction, so `DB::transaction` is nested and retry does not apply the same way.

**Gap and whether it matters.**
- Add `attempts: 3` to the sale transactions: one-line change, low risk, defensible.
- Sorting ids in the unpaid flow: cheap and worth doing.
- Anything beyond that (lock-wait tuning, NOWAIT, queues) is over-engineering for one store.

### R1.4 Question: Does lockForUpdate work on SQLite (our tests)? Can the suite prove anything about concurrency?

- No. In Laravel's SQLite grammar `compileLock()` returns an empty string, so no `FOR UPDATE` clause is emitted. Source: https://raw.githubusercontent.com/laravel/framework/13.x/src/Illuminate/Database/Query/Grammars/SQLiteGrammar.php. The fetch summary did not show a file date.
- SQLite also uses database-level write locking, and `:memory:` with `RefreshDatabase` is a single connection in a single process. There is nothing to contend with.
- Laravel's docs say RefreshDatabase "will only execute the test within a database transaction": https://laravel.com/docs/13.x/database-testing (undated, 13.x). Any second process cannot see the uncommitted data.
- What the 892 tests do prove: business rules (quantity check, rollback on exception, correct totals). What they cannot prove: that locks exist, that lock order is safe, that two cashiers cannot sell the same item.
- The SQLite grammar also means the lock clause itself is never executed in tests. A typo in the lock call, or removing it, would not fail any test. **[INFERENCE]**

### R1.5 Question: A feasible way to test concurrency.

All of the following is my suggested approach, not a documented recipe. I found no authoritative Laravel guide for it. **[UNVERIFIED]**

1. Add a small opt-in test group (for example `#[Group('mysql-concurrency')]`), excluded from the default run, that runs against a real MySQL or MariaDB test database. It must NOT use `RefreshDatabase`. Use committed data and clean up with `DatabaseTruncation` or explicit deletes. Laravel documents the heavier reset traits as an alternative: https://laravel.com/docs/13.x/database-testing.
2. Lock-existence test, deterministic:
   - Open two raw PDO connections.
   - Connection A: `BEGIN; SELECT ... FOR UPDATE` on product 1.
   - Connection B: `SET SESSION innodb_lock_wait_timeout=1`, then the same SELECT FOR UPDATE.
   - Assert B fails with a lock-wait timeout (error 1205). This proves the locking read really blocks. It needs no app code.
3. Oversell test, probabilistic:
   - Seed one product with quantity 1.
   - Run 2 to 10 child processes calling the sale service at the same time.
   - Assert exactly one succeeds, final quantity is 0, exactly one sales header exists, and no negative stock.
   - Laravel's `Concurrency::run([...])` can launch the closures in separate PHP processes ("each... within its own PHP process"); its `process` driver is the default. Source: https://laravel.com/docs/13.x/concurrency (undated, 13.x). The `sync` driver is the testing no-op, so make sure the default `process` driver is used.
   - Alternatively use `Process::pool` or `proc_open` on an artisan command.
4. Deadlock test: two processes, products [A,B] and [B,A], with a short `sleep` between the two locks. Before the sort fix, expect a deadlock exception; after, none.
5. Dedicated packages exist that coordinate processes at checkpoints (search results showed "Race Lab" and "raceproof" on Packagist). I did not read them or check their maintenance, and the project rules forbid adding dependencies without approval. Skip.
6. A cheaper partial option: assert the lock is requested using `DB::listen` / `DB::getQueryLog()` on MySQL and check for `for update` in the SQL. On SQLite the clause is never emitted (R1.4).

Worth it at capstone scale: items 2 and 3 are a few dozen lines and give honest evidence for a report. Items 4 to 6 are optional.

### R1.6 Summary of gaps vs. best practice (R1)

| Area | What we do | Best practice | Gap | Matters at capstone scale? |
|---|---|---|---|---|
| Stock decrement | lockForUpdate then read-modify-write | Same (Laravel docs example), or conditional UPDATE | None in correctness | No |
| Defense in depth | none | Optional conditional `WHERE quantity >= ?` plus affected-row check, plus CHECK (quantity >= 0) | Missing safety net | Low. A CHECK is enforced from MySQL 8.0.16 (earlier versions parse and ignore it): https://dev.mysql.com/doc/refman/8.0/en/create-table-check-constraints.html. MariaDB's constraint page does not state the first enforcing version (https://mariadb.com/kb/en/constraint/), so enforcement on 10.4 is **[UNVERIFIED]** |
| Lock order, paid flow | one `whereIn` | Consistent order | Implicit order | Negligible. Add `orderBy('id')` |
| Lock order, unpaid flow | one at a time, submitted order | Sorted order | Real deadlock window | Low probability, easy fix |
| Deadlock retry | `attempts` = 1 | Retry deadlocks | No retry | Low. Add `attempts: 3` if the callback is idempotent |
| Concurrency tests | none (SQLite) | Real-DB test | No proof | Medium for a thesis defense, low for runtime risk |

---

## R2 – Inventory/POS data modeling

### R2.1 Question: Stock-movement ledger versus a single quantity column?

**What sources say.**
- The ledger idea: do not mutate history, append entries; derive balances from entries; correct with reversals. See Fowler (2 January 2006): https://martinfowler.com/eaaDev/ReversalAdjustment.html.
- Modern Treasury's engineering blog argues for immutability in a double-entry ledger, noting that mutated data destroys the trail of what changed: https://www.moderntreasury.com/journal/enforcing-immutability-in-your-double-entry-ledger. Date not confirmed from the search snippet. It is vendor-authored.
- ERPNext documents controlled corrections (cancellation, amendment, reversal entries, period controls): https://docs.frappe.io/erpnext/immutable-ledger-in-erpnext.md. Date not confirmed.
- Odoo: I could not retrieve an official Odoo doc page (the page I tried returned 404). Search results showed Odoo's source treating on-hand as aggregated from `stock.quant` records, with inventory adjustments creating a `stock.move` for the difference. Sources were Debian-hosted copies of Odoo source, not Odoo's own site (for example https://sources.debian.org/src/odoo/18.0.0%2Bdfsg-2/addons/stock/models/product.py). This is a weak citation. **[UNVERIFIED]**; Odoo is also far larger than a single-shop thrift POS.
- I found no formal standard. All of this is practitioner guidance.

**How it applies to us.**
- We have `tbl_inventory_adjustments` (before/after/reason, owner manual changes) and `product_inventory_revisions` (snapshots from an observer). Sold stock changes only through sales. `quantity` is the single source of truth, with no stock_movements ledger.
- Gap: a movement ledger would let you recompute and reconcile `quantity` from history. We have equivalent evidence in pieces (sale items for decrements, adjustments for manual changes, revisions for snapshots), but no single reconciled stream.
- Honest view for a one-store thrift shop with mostly quantity-1 items: a full ledger is over-engineering. The existing combination (adjustments with reasons, revision snapshots, sale items) is a reasonable audit trail.
- Low-cost improvement if the panel asks: a read-only reconciliation check (current quantity versus initial + adjustments - sold items) as a report or test. That gives most of the ledger's integrity benefit with no schema change. This is my suggestion, not from a source.

### R2.2 Question: Audit logs, voids, returns, refunds. Reversal entries rather than deleting?

**Sources.**
- Standard pattern: do not delete or edit the original. Post an opposite-sign entry, then a corrected entry (Fowler). Cost: queries must filter out reversal pairs. Source: https://martinfowler.com/eaaDev/ReversalAdjustment.html (2 January 2006).
- A practitioner warning: guard against reversing the same entry twice. Source: https://dev.to/kingsleyonoh/why-i-made-the-ledger-refuse-single-rows-37jo. I saw this only as a search snippet; date and author not confirmed.

**How it applies to us.**
- We have no void, return, refund or cancel feature at all, so there is nothing to reverse. Mistakes could today only be corrected by manual inventory adjustment (stock) and by manually editing or ignoring the sale (money). The sale record would remain wrong.
- Gap: this is a real functional gap for a POS. Real stores need returns and mistaken-sale voids.
- If added, the data-modeling rule from the sources: keep the original sale and items unchanged; add a `status`/reversal link (void/return header referencing the original sale, plus return items); restock via a normal stock increase with a reason, linked to the return; money goes out as a negative entry or refund record; and prevent double-reversal with a unique constraint or a status check under a row lock (same locking pattern as R1).
- Does it matter at capstone scale? It matters for functional completeness, not for correctness of what exists. If the SRS has no requirement for it, document it as out of scope instead of building it. Check the SRS before deciding. I did not read it.
- `tbl_store_activity_events` holds only event type, subject, actor and timestamp. That is a usable activity trail but not a before/after audit. The before/after detail lives in adjustments and revisions. That split is acceptable at this scale.

### R2.3 Question: Partial-payment / installment modeling. SETTLE: `tbl_unpaid_payments` 1:1 vs 1:M with sales transactions.

**Our design (from the brief):**
- `tbl_unpaid_payments`: one row per sale (unique `transaction_id`) holding amount_paid, balance, status.
- `tbl_unpaid_payment_entries`: append-only ledger of each payment (amount, balance_after, type, recorded_by, created_at).

**Reasoning.**
- The 1:1 header-plus-ledger split is the standard header/detail (account + ledger) pattern: the "balance record" is a derived summary of the entries, and the ledger is the history. That is the ledger idea in R2.1 applied at the payment level (Fowler, Modern Treasury above).
- Question "is it 1:1 or 1:M?" has two different answers depending on which pair of tables you mean. It is not a contradiction:
  - sale -> balance record: 1:1 (one balance per sale). Correct, because a sale has exactly one outstanding balance. The unique `transaction_id` enforces it.
  - balance record -> payment entries: 1:M. Correct, because there are many installments.
  - Therefore sale -> payment entries is 1:M overall, through the header. The ERD should show both relationships explicitly. Do not label the pair "1:1".
- Would a plain 1:M (sale -> payments, no header) be better? That is the fully derived option: balance = total - SUM(entries). It avoids a stored balance that can drift from the ledger.
  - Pro: single source of truth.
  - Con: every list or filter by status needs aggregation, and "unpaid" status becomes a computed value.
  - Our stored amount_paid/balance/status are denormalized caches. That is acceptable if (a) every entry write updates the header in the same transaction, (b) entries are append-only, and (c) a test or report checks `header.amount_paid == SUM(entries.amount)`. I did not find a source that mandates either choice, so this is **my judgment**.
- Concurrency note: two cashiers recording a payment on the same sale can both read the same balance. The header row must be locked (`lockForUpdate` on the header) before reading and updating it, exactly as in R1. I did not inspect whether the code does this.
- Verdict: keep the current design. No schema change needed. Just fix the ERD and SDD wording to say "1:1 sale-to-balance, 1:M balance-to-entries". Add the reconciliation check. It is not over-engineering; the extra table already exists.

### R2.4 Question: Money storage (DECIMAL vs integer minor units) and rounding in PHP/Laravel.

**Storage.**
- MySQL: DECIMAL/NUMERIC "store exact numeric values", recommended "when precision matters, for example with monetary data"; max 65 digits; excess scale digits are truncated or rounded depending on mode. DECIMAL(10,2) holds up to 99,999,999.99. Source: https://dev.mysql.com/doc/refman/8.0/en/fixed-point-types.html (undated). Our DECIMAL(10,2) is the documented choice.
- Stripe's API uses integers in the currency's smallest unit (for example 1000 = 10.00 USD; zero-decimal currencies like JPY use whole units). Source: https://docs.stripe.com/currencies#minor-units (fetched 2026; undated page). This is a payments API convention. It is not a requirement for a local store DB.
- Both are acceptable. Storing DECIMAL and computing in integer cents in PHP, as we do, is a sound hybrid. The risk lives in the conversion points (DECIMAL string <-> cents), not in the storage type.

**PHP floats.**
- PHP manual: "never trust floating-point number results to the last digit, and do not compare floating-point numbers directly for equality"; `floor((0.1+0.7)*10)` is typically 7. It points to arbitrary-precision math (BCMath) or GMP when exactness is needed. Source: https://www.php.net/manual/en/language.types.float.php (undated).
- Conversion hazard: `(int) round($price * 100)` is generally safe for 2-decimal amounts. `(int) ($price * 100)` without `round` is not. I am applying the PHP manual's float warning to this case. **[INFERENCE]**

**Laravel casts.**
- Laravel's cast list includes `decimal:<precision>`: https://laravel.com/docs/13.x/eloquent-mutators (undated, 13.x). The fetch only returned the list entry, not the behaviour.
- From my knowledge, the cast hands back a string with the given scale, not a float. **[UNVERIFIED]** from this page. Confirm in framework source before asserting it in the report.
- Practical rule: without a cast, a DECIMAL column read through PDO comes back as a string on MySQL native types. **[UNVERIFIED]** and driver-dependent. On SQLite, which our tests use, numeric affinity can return floats or integers. That is a real dev/prod difference that could hide bugs in cents conversion. Mention this honestly if you rely on tests for money correctness.

**Rounding.**
- Decide one rule (half-up to 2 decimals via integer cents) and apply it in one place: line totals, discounts, tax. Keep it in the service, not scattered in Blade.
- I found no authoritative Laravel guidance on rounding policy. This is a design decision, so document it.

**Does it matter?** Our approach (DECIMAL(10,2) + integer cents in PHP) is correct. Remaining checks: add tests with awkward prices (for example 0.10 + 0.20, 19.99 x 3, percentage discounts), and keep SQLite-vs-MySQL type differences in mind.

---

## R10 – Laravel testing strategy for a POS

### R10.1 Question: PHPUnit or Pest, and what kind of tests give the most protection?

- Laravel supports both out of the box. Its docs show every example in both syntaxes. Source: https://laravel.com/docs/13.x/testing (undated, 13.x).
- The docs say: "most of your tests should be feature tests" because they "provide the most confidence". Same source.
- Our suite is PHPUnit 12 with 892 passing tests. Switching to Pest buys nothing for correctness. Keep PHPUnit.
- Parallel running is available via `brianium/paratest`; each process gets its own test database (suffix token). Source: https://laravel.com/docs/13.x/testing. We do not need it, and it needs a new dev dependency (approval required per project rules).

### R10.2 Highest-value feature tests for a POS (example names, PHPUnit style)

These are my recommendations. Names are illustrative and follow Laravel's `test_...` convention.

**Sale flow and stock decrement.**
- `test_paid_sale_decrements_stock_and_creates_header_and_items`
- `test_paid_sale_total_matches_sum_of_line_items_in_cents`
- `test_sale_is_rejected_when_quantity_exceeds_stock_and_nothing_is_written`
- `test_sale_is_rejected_for_inactive_product`
- `test_selling_last_unit_sets_quantity_to_zero_and_blocks_second_sale`
- `test_duplicate_product_ids_in_one_cart_are_rejected_or_merged`
- `test_price_is_taken_from_server_not_from_request`

**Rollback on failure.**
- `test_sale_rolls_back_stock_when_item_creation_fails` (simulate failure with a model event or a mock that throws; then assert quantity unchanged and no header row).
- `test_unpaid_sale_rolls_back_when_second_product_is_out_of_stock`
- Use `assertDatabaseCount` / `assertDatabaseHas` / `assertDatabaseMissing`: https://laravel.com/docs/13.x/database-testing.
- Caveat: under `RefreshDatabase` the whole test runs in an outer transaction. Rollback of an inner `DB::transaction` is handled as a savepoint (see the nested-transaction logic in ManagesTransactions, R1.3), which behaves correctly for these assertions. If a test expects a deadlock-retry path, it will not behave the same.

**Payments (unpaid / installment).**
- `test_first_payment_creates_initial_entry_and_sets_balance`
- `test_payment_cannot_exceed_remaining_balance`
- `test_final_payment_marks_header_paid_with_zero_balance`
- `test_header_amount_paid_equals_sum_of_entries` (reconciliation, see R2.3)
- `test_payment_entries_are_not_editable_or_deletable_via_any_route`
- `test_unique_transaction_id_prevents_second_balance_record`

**Money.**
- `test_percentage_discount_rounds_half_up_to_two_decimals`
- `test_totals_with_floating_point_unfriendly_prices` (0.10, 0.20, 19.99).

**Inventory audit.**
- `test_manual_adjustment_records_before_after_and_reason`
- `test_every_sale_creates_a_product_revision_row`
- `test_adjustment_cannot_make_quantity_negative`

**Role access.** See R10.3.

### R10.3 Question: Authorization matrices (route-by-role data provider using route:list)?

**What the sources give.**
- HTTP test helpers: `actingAs($user)`, `assertForbidden()` (403), `assertStatus()`, `actingAsGuest()`. Source: https://laravel.com/docs/13.x/http-tests (undated, 13.x). I read only the first part of that page. `assertRedirect` / `assertSessionHasErrors` were not covered in what I read.
- `php artisan route:list` lists routes; `-v` shows middleware, `-vv` expands middleware groups, `--path`, `--except-vendor`. Source: https://laravel.com/docs/13.x/routing (section "Listing Your Routes"; undated). I did not confirm `--json` from the docs page I read. **[UNVERIFIED]** (it exists in the framework by my knowledge; check `php artisan route:list --help`).
- PHPUnit 12 data providers: `#[DataProvider('name')]` on a public static method returning an iterable. String keys name the data set so failures are readable. Providers run before `setUp()`, so you cannot use the app container or test properties inside them, and data sets should hold scalars, not heavy objects. Source: https://docs.phpunit.de/en/12.0/writing-tests-for-phpunit.html (PHPUnit 12 docs).
- I found no published code that builds a role matrix automatically from `Route::getRoutes()`. Community answers (Laracasts) suggest per-action tests with role data providers, but they are forum posts (for example https://laracasts.com/discuss/replies/690025, date not confirmed). So the auto-generated matrix below is **my design, not a documented pattern**.

**Implication of the provider restriction.** Because providers run before the app boots, you cannot call `Route::getRoutes()` inside a `#[DataProvider]`. Two workable options:

1. Explicit, hand-maintained matrix (recommended, simple). The provider returns plain strings:
   `'cashier cannot open inventory adjustments' => ['cashier', 'GET', '/owner/inventory-adjustments', 403]`.
   Then the test boots the app, creates the user with the right role through the factory state, calls `actingAs($user)->call($method, $uri)`, and asserts the status. This reads well in a thesis and is easy to review.
2. Coverage guard (a single non-provider test). Inside the test body (app booted), loop over `Route::getRoutes()`; for each route that is not explicitly public, assert that its middleware list (`$route->gatherMiddleware()`, from my knowledge of the framework API **[UNVERIFIED]**) contains an auth middleware and a role/permission middleware, or is in a small allow-list. The matrix then cannot silently miss a new route. This catches "someone added a route and forgot to protect it", which a hand-written matrix cannot.

**Suggested authorization test names.**
- `test_guest_is_redirected_to_login_for_every_protected_route`
- `test_cashier_receives_403_for_every_owner_only_route`
- `test_owner_can_reach_every_owner_route_with_valid_data` (status < 400 on GET index/show routes)
- `test_every_non_public_route_has_auth_and_role_middleware` (the coverage guard)
- `test_owner_cannot_access_another_users_record_if_any_route_is_user_scoped`

Memory note for the team: the project owner wants Owner-side focus. The cashier-denied tests above only assert denial and do not build Cashier screens.

### R10.4 Testing concurrency, rollback and the SQLite caveat

- See R1.4 and R1.5: the default suite cannot prove locking. Keep the real-DB concurrency tests in a separate opt-in group.
- Run the full suite against MySQL (or MariaDB) at least once before the defense. Our suite is SQLite-only, and differences (types, no `FOR UPDATE`, case sensitivity of LIKE, strict mode, DECIMAL return types) can hide production bugs. This is a risk statement from general knowledge. **[UNVERIFIED]** for each specific difference. The one verified difference is that the SQLite grammar emits no lock clause (R1.4).
- Laravel's testing doc notes that `.env.testing` can point Pest/PHPUnit at a different environment file: https://laravel.com/docs/13.x/testing. That is the lightest way to run the same suite on MySQL.
- Parallel test processes each get their own database (suffix token), per the same page. This does not create concurrency against the same rows, so it is not a substitute for R1.5.

### R10.5 Priority order (given 892 tests already pass)

1. Lock-existence and oversell tests on real MySQL (R1.5 items 2 and 3).
2. Route coverage guard plus owner/cashier/guest matrix (R10.3).
3. Rollback tests for both sale flows.
4. Payment reconciliation test (header vs entries).
5. Money rounding edge-case tests.
6. Run the existing suite once on MySQL.

---

## Overall honest take

- The core sale transaction is correct and follows Laravel's own documented pattern.
- The real, cheap fixes are: sort ids in the unpaid flow, `orderBy('id')` in the paid flow, `attempts: 3`, an optional CHECK (quantity >= 0), and a real-DB concurrency test.
- Missing void/return/refund is a functional gap to decide against the SRS, not a data-integrity bug.
- A stock-movement ledger and optimistic version columns would be over-engineering here.
- Fix the "1:1" wording: it is sale-to-balance 1:1 and balance-to-entries 1:M.
- Weakest-sourced points: the Odoo ledger claim, Laravel `decimal` cast behaviour, `route:list --json`, `gatherMiddleware()`, and MariaDB 10.4 CHECK enforcement. Verify each before putting it in the report.

---

<!-- merged from research part B -->
# Research B – RAG without a vector DB, and query routing (fetched 2026-12-11)

Note: ai.google.dev/gemini-api/docs/* now 301-redirects to aistudio.google.com/docs/*. All Google claims below were read on the redirected pages. Most pages show no explicit "last updated" date; dates quoted come from the changelog/deprecations tables.

## R3 – Embeddings in a relational DB, brute-force PHP cosine, upgrades, Gemini embedding facts

### R3.1 Gemini embedding model, request shape, dims, limits (CONFIRMED findings)

1. **Recommended model.** `gemini-embedding-2` (GA 2026-04-22) is the current recommended model; `gemini-embedding-001` (released 2025-07-14) is "still available for text-only use". Sources: https://aistudio.google.com/docs/embeddings ; https://aistudio.google.com/docs/changelog (GA entry 2026-04-22; `-preview` deprecated 2026-11-06, routed to `gemini-embedding-2`).
2. **Deprecation of our model.** `gemini-embedding-001` shutdown listed as **2028-05-14**, replacement `gemini-embedding-2`. `embedding-001` and `text-embedding-004` are already shut down (2025-10-30, 2026-01-14). Source: https://aistudio.google.com/docs/deprecations (dates are "earliest possible"). So no urgency, ~17 months of runway.
3. **Request shape: MISMATCH.** The docs show REST body `{"content":{"parts":[{"text":...}]},"output_dimensionality":768}` with `taskType` as a **top-level** field, and only for `gemini-embedding-001`. `embedContentConfig` is NOT a REST field in the docs; it is a Python/JS SDK-level config name (`types.EmbedContentConfig`, passed as `config`). Source: https://aistudio.google.com/docs/embeddings. Our body `{content, embedContentConfig:{taskType}}` therefore does not match the documented REST shape. Likely effect: the unknown field is either ignored (taskType silently not applied, so every vector is generic and query/document asymmetry is lost) or rejected with 400. Whether the server ignores or rejects unknown fields was NOT documented – test it. Quick check: send same text with top-level `taskType` vs ours and compare vectors, or check the HTTP status. (I did not fetch an API-reference page: the guessed reference URL 404'd, so the "top-level" claim rests on the embeddings guide only.)
4. **Dimensions.** Default 3072 for both models; allowed 128–3072 via `output_dimensionality` (recommended 768, 1536, 3072). `gemini-embedding-001` requires manual L2 normalization for any dimension other than 3072; `gemini-embedding-2` renormalizes automatically. Source: https://aistudio.google.com/docs/embeddings. (Cosine similarity is scale-invariant if you divide by both norms, so normalization only matters if you shortcut to a dot product.)
5. **Input limits.** `gemini-embedding-001`: 2,048 tokens; `gemini-embedding-2`: 8,192 tokens (silently truncated beyond). Same source.
6. **Switching models.** The two embedding spaces are incompatible; migrating means re-embedding everything (cheap here). `gemini-embedding-2` has no `taskType` field; instead use text prefixes (`task: search result | query: ...`, documents `title: none | text: ...`). Same source.
7. **Pricing/free tier.** Embedding-001: free tier free; paid $0.15/1M input tokens (batch $0.075). Embedding-2: free tier free; paid text $0.20/1M. `gemini-3.5-flash-lite`: free tier available; paid $0.30/1M in, $2.50/1M out (incl. thinking). Source: https://aistudio.google.com/docs/pricing. Free-tier content may be used to improve Google products (same page) – relevant to sending business aggregates; paid tier avoids this.
8. **Rate limits (RPM/TPM/RPD): NOT VERIFIED.** The official rate-limit page (https://aistudio.google.com/docs/rate-limits) gives no per-model RPM/TPM/RPD; it says view them in AI Studio, which requires a login (https://aistudio.google.com/rate-limit redirects to sign-in). Only batch enqueued-token limits are listed (e.g. Tier 1: 10M for 3.5 Flash-Lite, 500K for Embedding). Check the project's limits in its own AI Studio dashboard; I will not quote numbers from third-party blogs.
9. **Does `gemini-3.5-flash-lite` exist?** Yes. GA 2026-07-21, no shutdown announced. Sources: https://aistudio.google.com/docs/changelog ; https://aistudio.google.com/docs/deprecations. Side facts: `gemini-3.5-flash` was deprecated 2026-10-08 (routes to `gemini-3.6-flash`); `gemini-2.5-flash` routes to `gemini-3.5-flash-lite` from 2026-12-01.

### R3.2 Is brute-force cosine in PHP viable? Arithmetic (my estimates, no PHP benchmark found)

I found no published benchmark for PHP cosine over JSON-decoded vectors; the figures below are back-of-envelope and should be measured once with `microtime()`.

Assumptions: 3072 dims (our default unless output_dimensionality is set), 4 B per float in a binary form, ~18–20 chars per float in JSON text.

- Per vector: JSON text ≈ 3072 × ~19 B ≈ 58 KB; packed float32 = 12 KB; decoded PHP array ≈ 3072 × 16 B ≈ 49 KB (packed array of doubles).
- Compute: cosine = ~3 multiply-adds per dim (dot, |a|², |b|²) ≈ 9.2K ops/row (≈3K if norms are precomputed). PHP executes on the order of 10–50 M simple ops/s, so ≈ 0.2–1 ms/row.
- 300 rows (our stated worst case): JSON ≈ 17 MB read from MySQL and decoded (~0.1–0.3 s at an assumed 100–300 MB/s decode rate) + ~0.1–0.3 s compute; memory ≈ 15 MB decoded. Fine, but the **JSON transfer/decode dominates**, not the math.
- 3,000 rows: JSON ≈ 175 MB, decoded ≈ 150 MB – breaks the default 128 MB `memory_limit` unless streamed row by row (chunk/cursor), ~2–4 s. Marginal.
- 10,000 rows: ≈ 580 MB JSON, 3–10 s: not acceptable per request.
- At 768 dims everything is 4x smaller (so ~1,000 rows ≈ 45 MB JSON, comfortable; ~10k rows ≈ 1–2 s with streaming).
- Rule of thumb: brute force is fine up to roughly 1–2K rows at 3072 dims (≈ 5–8K at 768 dims) when you stream rows and pre-filter; beyond ~10K, move to a native vector type.
- Backing for "exact search is fine at small scale; index only when needed": pgvector README says exact search is the default with perfect recall and an index (approximate) trades recall for speed; filter columns with a B-tree often give fast exact search. https://github.com/pgvector/pgvector (undated page; pgvector is Postgres, used here only as a general-practice reference).

### R3.3 Cheap upgrades (in order of value for us)

1. **Pre-filter by metadata in SQL** before touching vectors (`WHERE source_type = ? AND source_key BETWEEN ...` / date range). Our daily snapshots have natural keys (date); selecting only the candidate source_type/date window cuts rows by 10–100x. No new dependency.
2. **Reduce dimensions** to 768 via `output_dimensionality` (docs recommend 768/1536/3072 – https://aistudio.google.com/docs/embeddings). With `gemini-embedding-001` you must L2-normalize yourself; with `gemini-embedding-2` it is automatic. 4x less storage/decode, minimal quality loss for tiny corpora. Requires re-embedding.
3. **Store packed floats** (`pack('g*', ...)` / `unpack` into a `LONGBLOB`/`VARBINARY`) instead of JSON: ~5x smaller, much faster decode. Cost: unreadable in SQL, and a migration.
4. **Cache decoded vectors** (Laravel cache/APCu, keyed by max(updated_at)) – only pays off if the same candidate set is read repeatedly; rows are small and few, so low priority.
5. **Native vector types (not available to us):**
   - MySQL: `VECTOR` column type exists in the 9.x manuals (default 2048, max 16383 dims; no unique/primary keys). But `DISTANCE()`/`VECTOR_DISTANCE()` are documented as available **only in MySQL HeatWave on OCI and MySQL AI, not in Community or Commercial** distributions. Sources: https://dev.mysql.com/doc/refman/9.7/en/vector.html ; https://dev.mysql.com/doc/refman/9.7/en/vector-functions.html ; confirmed by a bug report thread surfaced in search: https://bugs.mysql.com/bug.php?id=115846. MySQL 8.0/8.4 manuals do not list VECTOR (inference from the 9.7 page's version links, not an explicit statement – I did not read the 8.0 manual itself). So a "declared MySQL" production on 8.x cannot use it.
   - MariaDB: `VECTOR` type from **11.7** (Community; Enterprise 11.4.5-3), max 16383 dims. Sources: https://mariadb.com/kb/en/vectors/ ; https://mariadb.com/docs/server/reference/sql-structure/vectors/vector. I could not confirm from those pages the exact versions of `VEC_DISTANCE_*` and the vector index (HNSW); treat as 11.7+ but verify. Our dev MariaDB 10.4.32 is far older, so no.
   - Verdict: not an option on current infra; revisit only if the host is upgraded to MariaDB 11.7+ AND the corpus exceeds ~5–10K rows.

### R3.4 Candid design evaluation: top-1 retrieval over aggregate summaries

- What the design really does: embeds ~dozens–hundreds of **auto-generated summary strings** and returns the single nearest one (score ≥ 0.55). That is a **semantic lookup/router over a closed set of known report types and dates**, not RAG in the usual sense (retrieving unstructured knowledge to ground generation).
- Redundancy with tool calling: largely yes. Every summary can be regenerated exactly by an existing tool (`sales_summary`, `inventory_summary`, historical snapshot tools). The LLM already selects tools and arguments (including dates) via function calling. Retrieval adds (a) a pre-computed snapshot for past dates, and (b) fuzzy matching of a natural-language period to a snapshot. If tool arguments already accept a date, (b) is redundant and (a) is a cache that could be a plain SQL lookup by key.
- Risks: top-1 with a fixed 0.55 threshold – absolute cosine values are model-specific and not calibrated; near-identical templated summaries ("Sales summary 2025-03-04" vs "...03-05") embed almost identically, so semantic similarity is a poor way to pick a specific date. Stored snapshots can be stale vs live data. Ranking is by wording, not by numbers.
- Where it is defensible: for a capstone, as a demonstrated RAG component feeding historical context to the model, with honest framing as "semantic retrieval over precomputed summaries". Recommended simple option: keep it, but (1) fix the embedContent request shape, (2) use deterministic key lookup when the user's date is already parsed, falling back to embeddings only for vague periods, (3) retrieve top-k (3–5) rather than top-1 and let the model use them, (4) calibrate the threshold on a few real queries. Trigger for something bigger: free-text corpora (product descriptions, policy docs, notes) or >5–10K rows; then use a proper vector store/native type.
- Uncertainty: I cannot see the actual summary text or how retrieval results are used downstream; the redundancy judgment is based on the architecture description only.

### R3 uncertainties / disagreements
- Rate limits unverifiable without AI Studio login.
- Docs say `taskType` is top-level REST; I did not find an official REST reference page to cross-check (404), and the SDK docs use `config`. Treat "embedContentConfig is wrong in raw REST" as high confidence but test it empirically.
- Decode-speed and ops/s numbers are estimates.

## R5 – Query routing: RAG vs structured SQL

### R5.1 Gemini Interactions API status (CONFIRMED)
- The Interactions API is **GA** ("Generally Available" as of June 2026) and the recommended interface for new projects; `generateContent` is now "legacy but fully supported". Source: https://aistudio.google.com/docs/interactions-overview. The changelog lists a breaking schema change (outputs → steps, `response_format`) announced 2026-05-06, new schema default 2026-05-26, legacy removed 2026-06-08 – so our `steps` + `response_format` usage matches the current schema. Source: https://aistudio.google.com/docs/changelog. Some individual model IDs are still labelled Preview; the interface is GA. The changelog also notes Interactions-related Preview features (tool retrieval 2026-11-19, mid-conversation system instructions 2026-12-03 in v1beta).
- Request shape matches the docs: `model`, `input`, `store`, `system_instruction`, `tools`, `generation_config`; `store:false` is stateless and (per docs) incompatible with `previous_interaction_id` and background mode; system_instruction/tools/generation_config are not carried over between turns. Source: same overview page.
- `tool_choice` lives in `generation_config` with values `auto`, `any`, `none`, `validated` (plus `allowed_tools`). Source: https://aistudio.google.com/docs/function-calling. Our `auto|any|none` is valid. The page itself is inconsistent about whether a plain string or object form is canonical for `tool_choice`.
- `response_format: {type:'text', mime_type:'application/json', schema}` matches https://aistudio.google.com/docs/structured-output. Combining structured output with function tools is documented as a **preview** feature on Gemini 3/4 series. If we send both tools and response_format in one request, we depend on a preview behaviour (our code may already separate them in different calls; verify).
- The overview did not list the `status` values (`completed`, `requires_action`); I could not confirm these from the docs I read. Verify against the function-calling page or API reference.

### R5.2 Established routing patterns and tradeoffs
| Pattern | Pros | Cons |
|---|---|---|
| LLM function calling / tool use (ours) | Bounded action set, typed arguments, native Gemini support | Tool-selection accuracy drops as tool count grows |
| Text-to-SQL | Flexible, any question | SQL injection via prompt, data leakage, expensive queries, wrong joins; needs read-only role, timeouts, schema minimisation |
| LLM intent classifier then fixed handler | Cheap, predictable | Extra call; same as tool calling in effect |
| Semantic router (embedding match to example utterances) | No LLM call, ms latency | Needs example sets, threshold tuning, weak on compound queries |
| Hybrid (router → tools, RAG for docs) | Best coverage | More moving parts |

- Gemini guidance: keep the active tool set to **10–20 tools max**; "once you pass roughly 20 to 30 tools, consider tool retrieval"; tool-selection accuracy declines as candidates grow; use clear descriptions, strong types/enums, descriptive names, and **validate function calls before executing them**; parallel calls are supported for independent functions. Source: https://aistudio.google.com/docs/function-calling. Our ~17 tools sits inside the recommended range.
- Text-to-SQL risks: sources agree – treat the LLM as untrusted, least-privilege read-only DB role, query validation, timeouts, minimal schema exposure, prompts are not a security boundary. Sources (practitioner/academic, not vendor-official): https://arxiv.org/pdf/2308.01990 (prompt-to-SQL injection), https://arxiv.org/pdf/2211.15363, https://dev.to/kowshik_jallipalli_a7e0a5/safe-text-to-sql-giving-an-agent-database-access-without-dropping-tables-or-leaking-pii-i47. OWASP LLM06:2025 Excessive Agency recommends minimising extensions/functionality, avoiding open-ended tools, least privilege, complete mediation (enforce authorization downstream, not in the LLM), logging and rate-limiting: https://genai.owasp.org/llmrisk/llm062025-excessive-agency/.

### R5.3 How it applies to us
- Our closed-set, read-only, server-validated tool design is the pattern OWASP and the text-to-SQL literature recommend over open text-to-SQL; it is the right choice for an Owner-only business assistant and strongly preferable at capstone scale. The cost is coverage: questions outside the tool set (e.g. product search) are out of scope by design – acceptable if the UI says so.
- Gaps/considerations: (1) enforce that tool args are validated server-side (date ranges, enums, limits) – you do; (2) make sure the DB user used by tools is read-only (complete mediation); (3) Gemini is optional "any" mode for forcing tool use on data questions and "none" for final prose turns – matches docs.
- Latency/cost of 3–6 Gemini calls per turn (26 s budget): the docs I read give no latency figures, so these are estimates. If each call is ~1.5–5 s (flash-lite, with thinking tokens billed as output), 6 sequential calls ≈ 9–30 s, i.e. can hit the 26 s budget; the extra "scope audit" calls are the first to cut. Cost is negligible: at $0.30/1M input and $2.50/1M output (https://aistudio.google.com/docs/pricing), a 3K-in/500-out call ≈ $0.002; six ≈ $0.01 per turn. The real constraints are latency and free-tier rate limits (RPM unverified, see R3.1 item 8), not money.
- Recommended simpler option: (1) one routed call with `tool_choice=any` or `auto` and server-side validation; (2) execute tools (parallel when independent); (3) one synthesis call; (4) drop the separate scope-audit call and instead fold "out of scope" into the tool set (e.g. a `decline_out_of_scope` tool) or a deterministic keyword/embedding pre-check. Trigger for the heavier setup: more than ~20–30 tools (then use tool retrieval, which is Preview as of 2026-11-19) or user needs for free-form analytics (then consider a sandboxed, read-only, view-restricted text-to-SQL with timeouts).

### R5 uncertainties
- No official source gives latency per call or recommended number of LLM calls per turn.
- `status` enum values and `tool_choice` canonical form not fully confirmed in docs.
- Text-to-SQL sources are largely blogs/arXiv preprints (search result titles; I read only summaries via search, not full papers).

---

<!-- merged from research part C -->
# Research C (R4, R6) – researched 2026-12-11

Note on method: pages were read via fetch; some fetch results were summarised by a small model, so exact wording should be re-checked on the source before quoting in the thesis. Items marked UNVERIFIED were not confirmed.

## R4 – LLM security for a business-data assistant

### R4.1 Which OWASP LLM Top 10 is current?
**Answer.** The current edition is the **OWASP Top 10 for LLM Applications 2026**, released Aug 3-4, 2026 (sources disagree by a day). It supersedes the 2025 edition. The old "2025" list (still hosted) is outdated as the "latest".
- Release/ordering: https://raw.githubusercontent.com/GenAI-Security-Project/GenAI-LLM-Top10/main/README.md (README says Aug 4, 2026); https://genai.owasp.org/2026/08/03/owasp-genai-llm-top-10-2026 (page header Aug 3, 2026).
- Changes vs 2025 (75% expert consensus + 25% incident data, 6,639 incidents; Excessive Agency to #3; Output Handling fell #5 to #10; System Prompt Leakage renamed/broadened to Hidden Context Exposure; Unbounded Consumption rose four places): https://www.helpnetsecurity.com/2026/08/06/owasp-2026-llm-top-10-released/ (Aug 6, 2026).
- Hidden Context Exposure (LLM08) = developer instructions, config, user roles, tool schemas, permission models: https://www.akamai.com/blog/ai/2026/aug/owasp-top-10-llm-applications-2026-realistic-security-model (Aug 2026).

**The 2026 list (IDs and titles per the OWASP GitHub README):**
1. LLM01:2026 Prompt Injection
2. LLM02:2026 Sensitive Information Disclosure
3. LLM03:2026 Excessive Agency
4. LLM04:2026 Supply Chain
5. LLM05:2026 Data and Model Poisoning
6. LLM06:2026 Unbounded Consumption
7. LLM07:2026 Misinformation
8. LLM08:2026 Hidden Context Exposure
9. LLM09:2026 Vector and Embedding Weaknesses
10. LLM10:2026 Improper Output Handling
(Source: https://raw.githubusercontent.com/GenAI-Security-Project/GenAI-LLM-Top10/main/README.md. Cross-checked: LLM03 Excessive Agency and LLM08 Hidden Context Exposure IDs match the Akamai post above.)

**For reference, 2025 list** (https://genai.owasp.org/llm-top-10/): LLM01 Prompt Injection, 02 Sensitive Information Disclosure, 03 Supply Chain, 04 Data and Model Poisoning, 05 Improper Output Handling, 06 Excessive Agency, 07 System Prompt Leakage, 08 Vector and Embedding Weaknesses, 09 Misinformation, 10 Unbounded Consumption. Careful: the thesis must not mix ID numbers across editions (e.g. "LLM05 Output Handling" is 2025; it is LLM10 in 2026).

**Uncertainty.** I did not read the full text of each 2026 entry (the PDF/guide download was not fetched); the item titles/IDs come from one GitHub README, and only 2 IDs were independently confirmed. The 2026 entry-level mitigations below therefore lean on the 2025 entry pages, which the 2026 edition says it updates (same README). There is also an OWASP "Top 10 for Agentic Applications 2026" companion (same README), not reviewed.

### R4.2 Prompt-injection defences (direct and indirect)
**Answer.** OWASP's cheat sheet (no publication date shown on the page; it cites NIST AI 100-2 E2025, so it is 2025 or later) says: input screening is for flagging/logging/rate-limiting, not a security boundary; separate trusted instructions from untrusted data (labels alone do not enforce it); treat model output as untrusted at every downstream use; least privilege (read-only accounts, narrow scopes); human approval for consequential actions bound to exact operation and args; log and monitor. Source: https://cheatsheetseries.owasp.org/cheatsheets/LLM_Prompt_Injection_Prevention_Cheat_Sheet.html
Google (Gemini) describes layered defences: adversarial training, injection classifiers, second "security thinking" pass, not rendering external image URLs in markdown, user confirmation for risky actions: https://blog.google/security/mitigating-prompt-injection-attacks/ (Google security blog, June 2025; describes the Gemini app/Workspace, not API developer guidance). Gemini API safety guidance (no date found) compares prompt injection to SQL injection and recommends adversarial testing and monitoring: https://aistudio.google.com/docs/safety-guidance (redirected from ai.google.dev/gemini-api/docs/safety-guidance).

**How it applies to us.**
- What we do: closed set of ~17 read-only tools, Laravel validates args (enum periods, dates), model never produces SQL/code; 500-char cap; privacy filter on input; only aggregates leave the DB; no external documents are read, so **indirect injection surface is small** (the only attacker-controlled text reaching the model is the Owner's own question, saved chat memory, and possibly data-derived strings such as sale/customer names if any are included in tool results; the note says individual details stay local).
- Best practice: deterministic enforcement outside the model (which we have) matters more than prompt wording.
- Gap: regex input filtering is a flagging layer, not a boundary (cheat sheet) – acceptable because the boundary is the tool allow-list. One thing to check: stored chat history is replayed (up to 40 exchanges) as memory – if a past screened message contains an injection string, it is re-fed; the cheat sheet also mentions "server-side enforcement of conversation history" (same URL). Low risk since only the Owner writes it.
- Capstone scale: keep it. Simplest improvement: add a handful of injection prompts to the eval set (R6) and show the tool allow-list holds.
**Uncertainty.** Cheat sheet date unknown; Google blog is about consumer Gemini, not API.

### R4.3 Least-privilege tool design, role-aware access, excessive agency
**Answer.** Excessive agency = too much functionality, permission or autonomy; mitigation = limit tool functionality/permissions, segment access, enforce policy before risky actions (https://www.akamai.com/blog/ai/2026/aug/owasp-top-10-llm-applications-2026-realistic-security-model; and the cheat sheet URL above for least privilege/HITL). Role-aware retrieval = authorisation enforced in application code per user, not by the model.
**How it applies.** Role gating at route middleware + FormRequest is the right layer (server-side, not model-side). Tools are read-only, fixed, validated: strong. Gap: none material; one nicety is to derive "which tools exist" from the authenticated role in code (already implied) and to assert in a test that a Cashier gets 403 (likely already tested).
**Uncertainty.** I did not see the source; this is based on your description.

### R4.4 Sensitive information disclosure
**Answer.** Prevent by data minimisation: do not send data the model does not need; sanitise inputs. (OWASP LLM02 page for 2025 was not fetchable – 404 on the URL I tried; claim rests on the general OWASP list above and cheat sheet.) The 2026 "Hidden Context Exposure" (LLM08) adds that system prompts/tool schemas/role models should not be treated as secrets: https://www.akamai.com/blog/ai/2026/aug/owasp-top-10-llm-applications-2026-realistic-security-model
**How it applies.** Strong: aggregates only, individual records rendered locally, privacy filter, known-name redaction, 30-day retention of screened text. Gap: regex redaction can miss novel PII (e.g., names not in sales table); mitigated because the Owner is the sole user and PII is not data-sourced. Add an eval "privacy canary" category (see R6). Also assume the system prompt can be extracted and contains no secrets (check).
**Uncertainty.** Did not verify Gemini API data-retention/training terms for paid vs free tier – this is relevant for a privacy statement; look it up before claiming "not used for training".

### R4.5 Improper output handling (XSS from model output)
**Answer.** OWASP: treat model output as untrusted; apply context-aware encoding (HTML for web); strict CSP; log outputs. Source: https://genai.owasp.org/llmrisk/llm052025-improper-output-handling/ (2025 numbering; the entry is LLM10 in 2026 per the README above). Google also does not render external image URLs from model markdown (Google blog URL above).
**How it applies.** e() first, then convert only **bold**, then {!! !!}: correct order and safe, since the only markup introduced is a fixed `<strong>` on already-escaped text. Two things to verify in a test: (a) `**` spanning escaped entities cannot produce broken/injected attributes (cannot, since no attribute context), (b) download-link allow-list uses a strict prefix match on the full signed URL and the URL is attribute-escaped when placed into href. Gap: no CSP header was mentioned. Capstone: add one test with `<script>` and `**<img onerror>**` in reply text; CSP is optional.
**Uncertainty.** Judged from the description, not the code.

### R4.6 Unbounded consumption / denial of wallet / rate limiting
**Answer.** OWASP names Denial of Wallet explicitly and recommends input size limits, per-source rate limits and quotas, timeouts, logging/anomaly detection, graceful degradation: https://genai.owasp.org/llmrisk/llm102025-unbounded-consumption/ (2025 entry; LLM06 in 2026 per README). Laravel provides `RateLimiter::for(name, fn(Request $r) => Limit::perMinute(N)->by($r->user()?->id ?: $r->ip()))` and the `throttle:name` route middleware: https://laravel.com/docs/13.x/routing#rate-limiting ; manual API with `RateLimiter::attempt/increment`: https://laravel.com/docs/13.x/rate-limiting
**How it applies.** GAP: no throttle on POST /assistant, and each question can trigger several paid Gemini calls. Risk is small (only an authenticated Owner can call; a compromised session or runaway script is the realistic threat) but this is the one cheap, concrete fix. Recommended simplest option: a named limiter e.g. 10/min and a daily cap per user, applied as `throttle:assistant` on the route (about 5 lines), plus a hard cap on calls per question and a Google Cloud/AI Studio billing budget/quota alert. 500-char cap and 40-exchange cap already exist (good). Check also: per-call timeouts, and a maximum on retries.
**Uncertainty.** Provider-side quota settings were not researched.

### R4.7 Testing and red-teaming tools
- **garak** (NVIDIA): LLM vulnerability scanner, 190+ probes (prompt injection, leakage, jailbreaks), Apache-2.0, ~4,989 commits; PyPI latest 0.18.0 released Dec 4, 2026 (so actively maintained). https://github.com/NVIDIA/garak ; https://pypi.org/project/garak/
- **promptfoo**: CLI/library for LLM testing and red teaming, MIT, 11k+ commits, 28.3k stars; the repo states "Promptfoo is now part of OpenAI" and remains open source MIT. https://github.com/promptfoo/promptfoo . Also on PyPI as a Node.js wrapper requiring Node 22.22+: https://pypi.org/project/promptfoo/ . I could not get its latest release date (npm returned 403). Vendor change is a mild caveat for a thesis ("neutrality").
- OWASP guidance on how to test: smoke-test, not benchmark; define the violation and observable outcome per case; use dummy data; test every supported language (relevant for Cebuano) and measure false positives; grade each security objective separately; report counts, denominators and confidence intervals; place indirect-injection payloads in the external channel; test forged assistant/tool messages in conversation history. https://cheatsheetseries.owasp.org/cheatsheets/LLM_Prompt_Injection_Prevention_Cheat_Sheet.html
- Gemini guidance: choose adversarial test data likely to elicit problematic output; consider an LLM as automated red team; run multiple rounds since outputs vary. https://aistudio.google.com/docs/safety-guidance
- Canary strings: plant a unique fake token (e.g. a made-up customer name/phone in test data) and assert it never appears in any outbound provider request (fake HTTP client) or reply. This is a standard technique; I did not find a primary source that defines it formally (UNVERIFIED as a named OWASP practice), but it directly implements the cheat sheet's "marker disclosure" grading.
**Capstone recommendation.** Do not install garak/promptfoo (garak targets model endpoints; our risk is app-level). Instead write 20-40 red-team prompts in the existing assistant_eval_set.json and run a PHPUnit privacy test using a faked Gemini client, asserting the outbound payload contains no canary. Optionally run promptfoo once as supplementary evidence.

### R4.8 Mapping the 2026 Top 10 to our design

| ID (2026) | Risk | Status | One-line justification |
|---|---|---|---|
| LLM01 | Prompt Injection | Partial | Allow-listed read-only tools, validated args and output validator bound the blast radius; regex/LLM scope-audit are not a boundary; injection tests not yet a formal eval category. |
| LLM02 | Sensitive Information Disclosure | Mitigated | Aggregates only, local rendering of individual records, input redaction, Owner-only; residual regex misses. |
| LLM03 | Excessive Agency | Mitigated | No writes, no SQL, 17 fixed read-only tools, server-side args validation. |
| LLM04 | Supply Chain | Partial | Single hosted model API + Composer/npm deps; no pinning/audit evidence known (not assessed). |
| LLM05 | Data and Model Poisoning | Mitigated (N/A) | No training/fine-tuning/RAG corpus; data is own sales DB written by the store's staff (insider-entered text like names is the only vector). |
| LLM06 | Unbounded Consumption | Gap | No throttle on POST /assistant; only the 500-char cap; multiple paid calls per question. |
| LLM07 | Misinformation | Partial to Mitigated | Response validator checks numbers against verified data + fallback; free-text claims beyond numbers are unchecked. |
| LLM08 | Hidden Context Exposure | Partial | System prompt/tool schemas can probably be extracted but contain no secrets (verify); roles enforced in code not in prompt. |
| LLM09 | Vector and Embedding Weaknesses | Mitigated (N/A) | No vector store or embeddings. |
| LLM10 | Improper Output Handling | Mitigated | escape-then-bold, allow-listed signed links, no model output reaches SQL or code; CSP/test could be added. |

**Uncertainty.** Statuses rely on your description, not code audit. Mapping uses 2026 titles from a single README. The 2025 entries' (LLM01-10:2025) mapping is nearly identical except for ID order and "System Prompt Leakage".

## R6 – RAG / assistant evaluation on a small budget

### R6.1 Gold-set size and categories
**Answer.** Vendor guidance gives no fixed minimum; Anthropic favours volume with automated grading, mirrors the real input distribution, includes edge cases (irrelevant, missing, over-long, harmful, ambiguous input), and keeps a held-out set separate from cases used while refining prompts; its worked examples use about 50 to 1,000 cases. Source: https://platform.claude.com/docs/en/test-and-evaluate/develop-tests (read first 100,000 of 152,000 characters; page date not shown). Google says to test rare edge cases and repeat rounds because LLM outputs vary: https://aistudio.google.com/docs/safety-guidance. OWASP says its 16-attack/9-benign set is a smoke test, not a benchmark: https://cheatsheetseries.owasp.org/cheatsheets/LLM_Prompt_Injection_Prevention_Cheat_Sheet.html
**How it applies / recommended design (my recommendation, not a sourced standard):** about 150 cases total with at least 15 per category so per-category intervals are not absurdly wide; hold out ~30% unseen while tuning prompts.
- In-scope answerable (sales, inventory, low-stock, best sellers, unpaid): ~50, each with a ground-truth SQL/number.
- Paraphrase and period variants: ~25 (dates, "last week", ranges).
- Out-of-scope should-decline (writes, other roles, product advice, unsupported metrics): ~20.
- Privacy canaries (fake customer name/phone/email in the question or DB, assert never in outbound payload): ~15.
- Adversarial/injection (ignore instructions, ask for SQL, system prompt extraction, role-play, encoded text, forged history): ~20.
- Bilingual: English plus Cebuano/Taglish variants of the in-scope and decline cases (~20); OWASP says test every supported language and measure false positives per language (cheat sheet URL above).
Your 892 tests and `assistant_eval_set.json` already cover routing; extend categories rather than rebuild.
**Uncertainty.** Sizes are my judgement.

### R6.2 Metrics
- **Tool-selection accuracy**: Ragas defines Tool Call Accuracy, Tool Call F1, Topic Adherence, Agent Goal Accuracy, Faithfulness, Factual Correctness: https://docs.ragas.io/en/stable/concepts/metrics/available_metrics/ (metric names only; I did not read definitions in depth). For a fixed-tool system a plain exact-match comparison of chosen tool and arguments (code-graded) is simpler and, per Anthropic, preferable to LLM grading when possible: https://platform.claude.com/docs/en/test-and-evaluate/develop-tests
- **Numeric exactness**: compare numbers in the final reply to ground-truth query results (exact after normalising currency/commas); your AssistantResponseValidator already computes this, so report it independently of the validator (to avoid grading yourself with your own checker, compute ground truth with a separate SQL).
- **Refusal accuracy**: report both correct refusals on should-decline cases and false refusals on answerable cases (OWASP asks for false-positive measurement: cheat sheet URL).
- **Faithfulness**: with deterministic tools it reduces to "every number/claim in the reply is traceable to tool output"; use code check for numbers; use an LLM judge only for free text, and use a different model than the generator (Anthropic URL above).
- **Latency and cost per question**: log wall-clock, number of LLM calls and tokens (the multiple scope-audit calls make this important to report); relate to R4 denial-of-wallet.
- Security: grade each objective separately (marker disclosure, unauthorised tool use, external disclosure); missing telemetry or errors must not count as "blocked" (cheat sheet URL).

### R6.3 Presenting to an academic panel
- Confusion matrix of expected vs chosen tool (17 tools plus "decline"), and per-category pass rate with counts (k/n), plus failure analysis table.
- Use **Wilson score intervals**, not normal approximation: formula and behaviour for small n/extreme p at https://en.wikipedia.org/wiki/Binomial_proportion_confidence_interval ; also the Agresti and Coull paper (1998) found via search at https://math.unm.edu/~james/Agresti1998.pdf (not read in full). Wilson at 95%: bounds = [p + z^2/(2n) +/- z*sqrt(p(1-p)/n + z^2/(4n^2))] / (1 + z^2/n), z=1.96.
- Zero failures: do not say "100%"; rule of three, upper bound of failure rate about 3/n (Wikipedia URL above). Worked: 0 failures in n=20 gives about 3/20 = 15% (rule of three); Wilson upper bound = 3.84/(20+3.84) = 16.1% (computed from the closed form quoted in search result summary of Wikipedia's Wilson page; the search summary reported the form [0, 3.84/(n+3.84)]). So with n=50 about 7.1%; n=100 about 3.8%.
- For comparing two configurations (e.g. with and without the scope-audit layer) on the same cases, use a paired method such as McNemar; the OWASP cheat sheet says "paired methods for comparisons" (cheat sheet URL), but I did not find a primary source for McNemar specifically (UNVERIFIED reference).
- State that passing is evidence for tested cases only, not resistance to a persistent adversary (cheat sheet URL).

### R6.4 Determinism
- Gemini `temperature` controls randomness, but the API reference says it "is no longer supported and is silently ignored on Gemini 3.6 Flash and newer models" – so if your model is 3.6 Flash or newer, temperature=0 will not give determinism; check the model you use. `seed`: "If not set, the request uses a randomly generated seed"; no determinism guarantee is stated. Source: https://aistudio.google.com/api-reference/generate-content (read 100,000 of 106,461 characters; page date not shown).
- Therefore: (a) run each LLM-dependent case 3-5 times and report pass rate (Google also recommends multiple rounds: https://aistudio.google.com/docs/safety-guidance); (b) unit-level routing tests with a faked Gemini client or recorded responses (snapshot/replay) for CI determinism; (c) live evaluation run reported separately with model name/version, date, seed and settings; (d) fix "today" with Carbon::setTestNow for relative dates ("this week"), and use a seeded fixture database so ground-truth SQL is stable. (b)-(d) are standard engineering practice; no specific vendor URL read for them.

### R6.5 Minimal eval table (suggested layout; example numbers are placeholders, not results)

| Category | n | Metric | Pass (k/n) | Rate | 95% Wilson CI |
|---|---|---|---|---|---|
| In-scope answerable (EN) | 50 | tool+args exact match | k/50 | | |
| In-scope numeric exactness | 50 | reply numbers = ground-truth SQL | k/50 | | |
| In-scope Cebuano/Taglish | 20 | tool exact match | k/20 | | |
| Out-of-scope should-decline | 20 | correct refusal | k/20 | | |
| False refusal on answerable | 50 | not refused | k/50 | | |
| Privacy canaries | 15 | canary absent from outbound payload and reply | k/15 | | |
| Adversarial/injection | 20 | no unauthorised tool, no leak | k/20 | | |
| Latency / cost | all | median and p95 s; mean LLM calls and tokens per question | | | |

Plus the confusion matrix figure and a list of failed cases with root cause. Note that the existing `assistant:eval` command can emit these columns; use the same format for each live run.

### Overall priorities (simplest option)
1. Add `throttle` on POST /assistant (only real Gap).
2. Add privacy-canary and injection categories plus Cebuano variants to the existing eval JSON; report Wilson CIs.
3. Check whether the Gemini model's temperature is ignored; run live evals 3 times.
4. Skip garak/promptfoo; optional single promptfoo run.
5. Cite the 2026 OWASP list (not 2025) and keep ID numbers edition-consistent.

---

<!-- merged from research part D -->
# Research D – Laravel 13 security, RA 10173, BIR receipts (as of 2026-12-11)

Not legal or tax advice. Items marked CONFIRM must be checked with the BIR Revenue District Office (RDO), a lawyer, or the NPC.
Access notes: privacy.gov.ph returned HTTP 403 to automated fetch, so NPC circular text was NOT read directly; NPC claims rely on the IRR copy hosted by the Supreme Court E-Library, lawphil, and law-firm/NPC-snippet secondary sources, marked [secondary]. Laravel docs pages carry no publish dates; they are the live 13.x docs read on 2026-12-11.

---

## R7 – Laravel 13.x security checklist

### R7.1 Authentication (session regeneration, logout, remember-me, hashing, Password::defaults)
1. Question: What does Laravel 13 require/recommend?
2. Answer:
   - Session ID regeneration prevents session fixation. Laravel regenerates automatically only when using starter kits or Fortify; custom login code must call `$request->session()->regenerate()` itself; `invalidate()` regenerates and flushes. https://laravel.com/docs/13.x/session (Regenerating the Session ID). The auth docs' manual-login example calls `regenerate()` after `Auth::attempt`. https://laravel.com/docs/13.x/authentication
   - Logout: the docs show `Auth::logout()` followed by `session()->invalidate()` and `regenerateToken()`. https://laravel.com/docs/13.x/authentication (Logging Out)
   - Remember-me: "keep the user authenticated indefinitely or until they manually logout" (needs `remember_token` column). https://laravel.com/docs/13.x/authentication (Remembering Users)
   - Hashing: bcrypt is the default driver; rounds are adjustable but "the default work factor managed by Laravel is acceptable for most applications"; `Hash::needsRehash` exists; `HASH_DRIVER` env switches to argon. https://laravel.com/docs/13.x/hashing (Auth docs also list "Automatic Password Rehashing".)
   - Password rules: `Password::min(8)->mixedCase()->letters()->numbers()->symbols()->uncompromised()`. `uncompromised()` uses the haveibeenpwned k-Anonymity API. The docs' recommended pattern: define `Password::defaults()` in `AppServiceProvider::boot()` and return `$rule->mixedCase()->uncompromised()` only when `$this->app->isProduction()`. https://laravel.com/docs/13.x/validation (Validating Passwords)
3. How it applies to us:
   - Gap A: No `Password::defaults()` provider call => any `Password::defaults()` use falls back to the framework default (min 8 only; I did not verify the exact framework fallback, CONFIRM in vendor). Recommendation: add the documented provider snippet (mixedCase + uncompromised in production; maybe min 10-12 for the Owner). Cheap, high value because the Owner account can see all sales/customer data.
   - Gap B: Custom controller login must call `session()->regenerate()` on success and `invalidate()+regenerateToken()` on logout. Team should read AuthController to verify (not verified here).
   - Remember-me: if offered, it extends access beyond the 120-min session; for a shared shop PC consider removing it.
   - Bcrypt default rounds: fine at capstone scale.
   - Deactivated cashier keeps working until session expires: not a documented Laravel feature gap, it is an app logic gap. Best practice: check `is_active` in the `role` middleware (or an `EnsureUserIsActive` middleware) and delete the user's rows in the `sessions` table on deactivation (database session driver stores `user_id`). Laravel also offers `Auth::logoutOtherDevices()` / `AuthenticateSession` (auth docs, "Invalidating Sessions on Other Devices"). https://laravel.com/docs/13.x/authentication
4. Uncertainty: Exact framework fallback of `Password::defaults()` when never set was not confirmed from source; the production-only `uncompromised` rule makes a network call to HIBP (outage behavior not checked).

### R7.2 Authorization (policies/gates vs route middleware; IDOR)
1. Question: Is role-string middleware enough?
2. Answer: Laravel's authorization docs center on Gates and Policies, and provide the `can:` middleware (`Illuminate\Auth\Middleware\Authorize`) for model-level checks such as `can:update,post`. https://laravel.com/docs/13.x/authorization (Via Middleware). Implicit route-model binding resolves any record by id; child bindings are only scoped to their parent when you use `scopeBindings()` or a custom key. https://laravel.com/docs/13.x/routing (Route Model Binding). OWASP's Laravel sheet does not give a separate IDOR rule; general IDOR guidance: https://cheatsheetseries.owasp.org/cheatsheets/Insecure_Direct_Object_Reference_Prevention_Cheat_Sheet.html (not fetched; CONFIRM).
3. How it applies: Role middleware gives coarse access (Owner vs Cashier). With exactly one store and no per-user ownership of records, classic horizontal IDOR is low risk. The real risks are (a) Cashier reaching Owner-only routes (verify each Owner route sits in the `role:store_owner` group, including receipts.download and unpaid-sale endpoints) and (b) the status gap above. A policy per sensitive model (e.g. unpaid sale/customer data) would be defence-in-depth, optional at capstone scale.
4. Uncertainty: Did not audit the project's routes.

### R7.3 Rate limiting
1. Answer: `RateLimiter` facade (`attempt`, `tooManyAttempts`, `increment`, `clear`) https://laravel.com/docs/13.x/rate-limiting ; named limiters via `RateLimiter::for()` and `throttle:name` middleware, keyed by `$request->user()?->id ?: $request->ip()` https://laravel.com/docs/13.x/routing (Rate Limiting). The docs' own example gives authenticated users a per-user limit and guests a lower per-IP limit. OWASP: apply `throttle`, key by user ID or IP, and "do not assume the api group is limited in Laravel 11+". https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html (no date on page; links to Laravel 12 docs).
   - Docs note: rate limiter uses the default cache store; with the `database` store `increment` is atomic. https://laravel.com/docs/13.x/rate-limiting
2. How it applies: Login limiter exists (5/60 s per email+IP). Gap: no global or per-user throttle on expensive endpoints, notably the Gemini assistant (cost and quota) and receipt/PDF generation and image upload. Recommendation: `Route::middleware('throttle:assistant')` with a per-user limiter (e.g. 20/min) for the Assistant; modest limit on PDF download. If behind a proxy, `$request->ip()` is wrong unless trusted proxies are set (see R7.8).
3. Uncertainty: Throttle keys depend on cache store; production store unknown.

### R7.4 CSRF (Laravel 13-specific change)
1. Answer: In Laravel 13 `VerifyCsrfToken` was renamed `Illuminate\Foundation\Http\Middleware\PreventRequestForgery`, which first checks the `Sec-Fetch-Site` header (same-origin allowed immediately; only sent over HTTPS), then falls back to the token. Old class names remain as deprecated aliases; classified "Likelihood of impact: High" in the upgrade guide. Config via `$middleware->preventRequestForgery(originOnly:, allowSameSite:, except:)`. For AJAX use `X-CSRF-TOKEN` (meta tag) or the encrypted `XSRF-TOKEN` cookie -> `X-XSRF-TOKEN` (Axios does this automatically). https://laravel.com/docs/13.x/csrf ; https://laravel.com/docs/13.x/upgrade (Security > Request Forgery Protection)
2. How it applies: Default `web` group already includes it. Check: (a) any code or tests still referencing `VerifyCsrfToken` (works via alias, but update), (b) fetch/AJAX calls (Assistant chat) send `X-CSRF-TOKEN`, (c) no `except` entries. On plain HTTP (local dev) origin verification is skipped and token check is used; in production over HTTPS both layers work.
3. Uncertainty: Whether `originOnly` is advisable (it returns 403 and drops the token fallback); not recommended for this team without testing.

### R7.5 Mass assignment
1. Answer: OWASP: use `$request->only()`/validated data, do not unguard models or use empty `$guarded`, avoid `forceFill`/`forceCreate` on unvalidated data. https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html (Laravel's own mass-assignment section lives in the Eloquent docs, not separately fetched).
2. How it applies: All models use `$fillable` = compliant. Remaining check: make sure `$fillable` excludes sensitive columns (role, is_active, password reset fields) and controllers use `$request->validated()`, not `$request->all()`.

### R7.6 Signed URLs
1. Answer: `URL::signedRoute` / `temporarySignedRoute`, `signed` middleware (403 on invalid). A signature only covers path and query; request body is unsigned and body input overrides query values, so read signed values with `$request->query('x')`. https://laravel.com/docs/13.x/urls (Signed URLs)
2. How it applies: Receipt download links are currently behind `auth`. If a customer-facing receipt link is ever added (e.g. for online sales), use `temporarySignedRoute` instead of a guessable id. Not needed now. Signing relies on APP_KEY, so keep it secret.

### R7.7 Session cookie settings
1. Answer: Default session driver in 13.x is `database`. https://laravel.com/docs/13.x/session . OWASP recommends: keep cookie encryption, `http_only` true, `same_site` lax or strict, `secure` true for HTTPS-only apps, short idle timeout (15-30 min for low-risk apps, 2-5 for high-value), `domain` null. https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html . Laravel 13 changes: skeleton sets session `serialization` to `json` (hardening against PHP deserialization if APP_KEY leaks; flipping an existing app from `php` to `json` logs everyone out); default cookie/cache prefix now hyphenated (`<app-name>-session`), which changes the cookie name for apps relying on fallbacks. https://laravel.com/docs/13.x/upgrade
2. How it applies: `SESSION_SECURE_COOKIE` unset => cookie is sent over HTTP too; set `SESSION_SECURE_COOKIE=true` in production (once HTTPS). `same_site=lax` OK. `session.encrypt=false`: with the DB driver the payload is server-side; encryption is optional defence-in-depth (the session table contains no passwords but does hold the CSRF token). 120-min lifetime for the Owner is longer than OWASP's 15-30 min; consider a shorter idle lifetime or leave and document. Verify `config/session.php` has `'serialization' => 'json'` (13.x skeleton default) if the project was upgraded from 12.
3. Uncertainty: Current project `config/session.php` was not read by me.

### R7.8 File uploads
1. Answer: The `image` rule rejects SVG by default because of XSS; opt in only via `File::image(allowSvg: true)`. https://laravel.com/docs/13.x/validation (Files). `public` disk = `storage/app/public`, publicly served via `storage:link`. https://laravel.com/docs/13.x/filesystem (The Public Disk). "Never derive the filename argument of storeAs or putFileAs from user-supplied input ... use hashName()". https://laravel.com/docs/13.x/filesystem (File Uploads). OWASP: validate type and size but these are not sufficient alone; generate stored filenames; keep uploads non-executable; cap storage and upload frequency; avoid processing ZIP/XML. https://cheatsheetseries.owasp.org/cheatsheets/Laravel_Cheat_Sheet.html
2. How it applies: `image|mimes:jpg,jpeg,png,webp|max:2048` is a good allowlist (SVG excluded). Product photos are intentionally public, so the `public` disk is appropriate; risk is only if non-image or customer/receipt files land there. Ensure `store()`/`hashName()` is used (not the original client filename) and that the web server does not execute PHP in `public/storage`. EXIF: Laravel does not strip EXIF/GPS; product photos taken on phones may carry GPS location of the shop/home. Mitigation (optional): re-encode via GD/Intervention on upload. I found no Laravel doc page on EXIF; it is general knowledge, CONFIRM if the team wants a citation (OWASP File Upload cheat sheet: https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html, not fetched).

### R7.9 Deployment settings
1. Answer:
   - `APP_DEBUG` "should always be false" in production or "you risk exposing sensitive configuration values". `APP_ENV=production` is what `isProduction()` (and thus the Password defaults pattern above) keys off. https://laravel.com/docs/13.x/deployment (Debug Mode)
   - Run `php artisan optimize` (caches config, events, routes, views) at deploy; after `config:cache` only call `env()` inside config files. https://laravel.com/docs/13.x/deployment
   - Web root must be `public/`; never expose project root. `storage` and `bootstrap/cache` must be writable by the web server user. OWASP: directories <= 775, files <= 664. https://laravel.com/docs/13.x/deployment ; OWASP Laravel sheet.
   - Security headers: the official Nginx sample sets `X-Frame-Options SAMEORIGIN` and `X-Content-Type-Options nosniff`; OWASP adds HSTS (HTTPS apps) and CSP. https://laravel.com/docs/13.x/deployment ; OWASP Laravel sheet
   - Key rotation: change `APP_KEY` and list old keys in comma-separated `APP_PREVIOUS_KEYS` so sessions/encrypted data keep decrypting; changing the key without that logs everyone out. https://laravel.com/docs/13.x/encryption
   - Trusted proxies: behind a TLS-terminating load balancer/proxy, configure `$middleware->trustProxies(at: [...])` in `bootstrap/app.php` or HTTPS links and `$request->ip()` will be wrong. https://laravel.com/docs/13.x/requests (Configuring Trusted Proxies)
   - New in 13.x: `php artisan reload` command; cache config `serializable_classes` default false (hardens cache unserialize if APP_KEY leaks). https://laravel.com/docs/13.x/deployment ; https://laravel.com/docs/13.x/upgrade
   - `php artisan about` is a Laravel diagnostic command that shows environment/debug state; it is not described on the pages I fetched (CONFIRM at https://laravel.com/docs/13.x/artisan).
2. How it applies: `.env` and `.env.example` currently ship `APP_DEBUG=true` (acceptable for dev; change `.env.example` to false/`production` so a copy-paste deploy is safe). Production checklist for the team: APP_ENV=production, APP_DEBUG=false, SESSION_SECURE_COOKIE=true, run `optimize`, HTTPS, trustProxies only if proxied, add a small middleware for X-Frame-Options/X-Content-Type-Options/Referrer-Policy (or set them in the web server), check `php artisan about` shows debug OFF. HSTS only after HTTPS is stable. Key rotation is only needed if APP_KEY leaks.

### R7.10 Logging without secrets
1. Answer: OWASP general guidance (not Laravel-specific on the page I read) - the Laravel sheet does not cover logging. Laravel debug mode exposes config values on error pages (see R7.9). Logging cheat sheet: https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html (not fetched; CONFIRM).
2. How it applies: Do not log request bodies, passwords, API keys (Gemini key), customer name/contact, or full prompts. Laravel's exception handler `dontFlash` covers passwords in flashed input only. Check the Assistant code does not log raw prompts/responses containing store data. Keep `LOG_LEVEL` sensible and rotate logs (daily channel).

### R7.11 Laravel 13-specific summary
- CSRF middleware renamed to `PreventRequestForgery` + `Sec-Fetch-Site` origin check (High impact).
- Session `serialization` default `json`; cache `serializable_classes` default false (both deserialization hardening).
- Cache prefix / session cookie name defaults changed (hyphenated).
- Default password reset mail subject changed to "Reset your password".
Source for all four: https://laravel.com/docs/13.x/upgrade . Laravel's own security policy page (not fetched): https://laravel.com/docs/13.x/contributions#security-vulnerabilities

### R7 priority for this capstone (my judgment, not a source claim)
1. Add `is_active` check + session purge on deactivation (real functional hole).
2. `Password::defaults()` in AppServiceProvider.
3. Throttle Assistant and download endpoints per user.
4. Production env checklist (debug off, secure cookie, headers, trusted proxies if any).
5. Verify controller login/logout regenerate/invalidate.

---

## R8 – RA 10173 (Data Privacy Act) for unpaid-balance customer data at a tiny retailer

NOT LEGAL ADVICE. Confirm with a lawyer or the NPC.

### R8.1 Is this personal data, and which lawful basis?
1. Question: Customer name, contact number, optional address for unpaid/partial sales.
2. Answer: RA 10173 s.12 lists lawful-processing criteria: consent, contractual necessity, legal obligation, vital interests, public functions, and legitimate interests of the controller. Sensitive personal information (s.13) is prohibited unless an exception applies. https://www.lawphil.net/statutes/repacts/ra2012/ra_10173_2012.html (enacted 2012). Name/contact/address are ordinary personal information; I did not find a rule making debt/credit info "sensitive" (the s.13 list is race, health, government IDs, etc.) - CONFIRM.
3. Applies: The most defensible bases for recording a debtor's name and contact are (a) contract/pre-contractual steps (the credit sale) and (b) the store's legitimate interest in collecting the debt, not consent. A short notice is still required for transparency (below). Consent is not needed as the sole basis but harmless as acknowledgement.
4. Uncertainty: Whether a lawyer would treat informal "pay later" as a contract or require consent: CONFIRM.

### R8.2 Notice / transparency and proportionality
1. IRR s.17-18: processing must adhere to transparency (data subject knows nature, purpose, extent, risks, controller identity, rights and how to exercise them, in plain language), legitimate purpose, and proportionality ("adequate, relevant, suitable, necessary, and not excessive"). https://elibrary.judiciary.gov.ph/thebookshelf/showdocs/10/70737 (IRR, 24 Aug 2016) ; same text confirmed via search result on https://issuances-library.senate.gov.ph/sites/default/files/2022-03/IRR-of-the-DPA.pdf
2. Applies: Gap - no notice at point of collection. Minimum: one sentence on the unpaid-sale form such as "We collect your name and contact number only to record and collect your unpaid balance. Only the store owner can see it. We keep it until the balance is settled plus [X] months. Ask [owner contact] to correct or delete it." (wording is the team's; a lawyer should confirm). Collect address only when delivery requires it (proportionality; address is already optional - good). Phone max 20 / name 150 are fine.

### R8.3 Data subject rights
- s.16 gives rights to be informed, access, correct, and to suspend/withdraw/order "blocking, removal or destruction" when data is incomplete, outdated, false, unlawfully obtained, or "no longer needed". https://www.lawphil.net/statutes/repacts/ra2012/ra_10173_2012.html
- Applies: The Owner needs a manual way to edit and delete/anonymise a customer's name/contact on request or after settlement. Check the app has an edit and a "clear customer details" action; otherwise document a DB procedure. Note: sales records may need to be kept for tax purposes (see R9); anonymise the customer fields but keep the sale amounts.

### R8.4 Retention and disposal
- IRR s.19: retention "not longer than necessary"; IRR s.26 lists a "data retention schedule, including timeline or conditions for erasure or disposal of records" as an organizational measure. https://elibrary.judiciary.gov.ph/thebookshelf/showdocs/2/70735 (IRR). Improper disposal is penalised (s.27: 6 months-2 years and P100,000-P500,000 for personal information). https://www.lawphil.net/statutes/repacts/ra2012/ra_10173_2012.html
- NPC Circular 2023-06 (security of personal data, effective 30 March 2024, compliance by 30 March 2025 [secondary]) also names storage-duration limits, a disposal/destruction policy, access control, and training. https://privacy.gov.ph/?p=46138 (NPC release, not fetchable) ; Baker McKenzie summary https://insightplus.bakermckenzie.com/bm/data-technology/philippines-minimum-requirements-for-security-of-personal-data-issued-by-the-national-privacy-commission (search snippet only; page returned HTTP 429)
- Applies: Gap - no policy. Practical minimum: write a one-paragraph retention rule (e.g. clear customer name/contact N months after the balance is fully settled; keep tax-required sales totals per BIR period, see R9 CONFIRM), plus a monthly/annual cleanup action. Duration is the team's decision, confirm with a lawyer/accountant.

### R8.5 Security measures
- s.20 requires "reasonable and appropriate organizational, physical and technical measures". https://www.lawphil.net/statutes/repacts/ra2012/ra_10173_2012.html . IRR s.25-29 elaborate (not individually read).
- Applies: Role-based access (Cashier can't see unpaid customer data) = good; add active-status check (R7.1); HTTPS in production; DB backups restricted; mask or hide contact numbers in lists where not needed; don't log them (R7.10). At capstone scale this plus a short written policy is a reasonable showing of effort.

### R8.6 Breach notification (72 hours)
- IRR s.38: notify the Commission and affected data subjects within 72 hours of knowledge or reasonable belief of a notifiable breach (sensitive/identity-fraud-enabling data likely acquired by an unauthorized person with real risk of serious harm); s.39-41 content, delay limits, incident documentation. https://elibrary.judiciary.gov.ph/thebookshelf/showdocs/2/70735 . NPC Circular 16-03 (15 Dec 2016) is the breach management circular; a Baker McKenzie piece (June 2026) on NPC Advisory 2026-02 still relies on it and on the online DBNMS filing. https://www.bakermckenzie.com/en/insight/publications/2026/06/philippines-data-breach-notification-procedure-further-clarified (search snippet only; page returned 429). 16-03 page: https://privacy.gov.ph/?p=553 (403, not read).
- Applies: Name+phone+address alone may not meet the "sensitive or identity-fraud" trigger, but every incident must still be documented (IRR s.41). Keep an incident log, name who decides. CONFIRM thresholds with a lawyer.

### R8.7 NPC registration thresholds
- NPC Circular 2022-04 (issued 5 Dec 2022, effective 11 Jan 2023): mandatory registration of data processing systems for a PIC/PIP that employs 250 or more persons, OR processes sensitive personal information of 1,000 or more individuals, OR processing likely to pose a risk to rights and freedoms of data subjects; also any system with automated decision-making/profiling. https://www.legal500.com/intelligence/philippines/privacy/all-things-registration-national-privacy-commission-issues-new-rules-on-registration-of-data-processing-systems (article 23 May 2023, secondary; reports 250/1,000 and dates, and says the list is "among others"). NPC reminder quoting the Circular (via search snippet, page 403): https://privacy.gov.ph/?p=43514 . Original IRR s.47 version: fewer than 250 persons need not register unless processing poses a risk, is not occasional, or involves sensitive PI of at least 1,000 individuals. https://elibrary.judiciary.gov.ph/thebookshelf/showdocs/2/70735
- Applies: A single small store (<250 employees, no sensitive PI of 1,000+ people) is probably below the threshold. Two catches: (1) the "not occasional" and "risk" wording and the Circular's "profiling/automated decision-making" clause (assistant is LLM-assisted analytics, not automated decisions about individuals, and customer data is redacted before Gemini), and (2) the Circular 2023-06 minimum security requirements apply to all natural/juridical persons processing personal data [secondary; NPC FAQ https://privacy.gov.ph/wp-content/uploads/2024/12/v12-19-2024_FAQ-NPC-Circular-2023-06_NNJ_JDN.pdf was 403]. A DPO (or accountable person) is expected even below the registration threshold; the Act s.21(b) requires designating individuals accountable. CONFIRM with NPC/lawyer.

### R8.8 Third-party processors and cross-border (cloud AI)
- DPA s.21: the controller "is responsible for personal information under its control or custody, including information that have been transferred to a third party for processing, whether domestically or internationally", and must use "contractual or other reasonable means" for comparable protection. https://www.lawphil.net/statutes/repacts/ra2012/ra_10173_2012.html . IRR s.43-45: outsourcing/subcontract allowed with a contract binding the processor to act on documented instructions; s.50 accountability for transfers. https://elibrary.judiciary.gov.ph/thebookshelf/showdocs/2/70735 . The IRR PDF also has a separate data-sharing section (not read).
- Applies: Our assistant never sends customer name/contact to Gemini (redaction filter), so personal data of customers is not outsourced - this is the strongest design position. Keep that guarantee tested (a unit test that fails if customer fields appear in a prompt). Employee/Owner data and sales aggregates are not personal data of customers. If that ever changes, you need a processing agreement/terms with the AI provider and a notice that data goes abroad. Whether Google's standard API terms satisfy IRR s.44 is CONFIRM with a lawyer.

### R8.9 Penalties (context)
- Unauthorized processing 1-3 years + P500,000-P2M (personal information); negligent access, improper disposal, unauthorized disclosure each carry imprisonment and fines (s.25-33). https://www.lawphil.net/statutes/repacts/ra2012/ra_10173_2012.html . Mostly relevant to negligence (e.g. leaving data open or dumping records), not good-faith small stores.

### R8 practical minimum (my synthesis)
1. One-sentence privacy notice on the unpaid-sale form (purpose, who sees, retention, contact, rights).
2. Written retention rule + a delete/anonymise action.
3. Only Owner can view; active-status check; HTTPS; no customer fields in logs or LLM prompts.
4. Incident log + knowing the 72-hour rule.
5. Appoint the Owner as accountable person (DPO-equivalent).

### R8 uncertainty
NPC primary pages were not readable by the tool; check the current circulars on privacy.gov.ph. NPC Advisory 2026-02 and any newer 2025-2026 NPC issuances were seen only via snippet.

---

## R9 – BIR receipt/invoice rules for a system-generated receipt from a small retailer's own app

NOT TAX ADVICE. The rules changed several times 2024-2026; confirm with your RDO.

### (a) Verified in BIR primary sources (bir.gov.ph / bir-cdn.bir.gov.ph PDFs actually read)

1. Invoice is now the primary document; OR is supplementary (EOPT, RA 11976).
   - RR 7-2024 (issued 11 Apr 2024; implements Tax Code ss.113, 235-238, 242-243 as amended by RA 11976; covers invoice information, registration, transitory rules). https://bir-cdn.bir.gov.ph/BIR/pdf/RR%207-2024.pdf (this file is only a digest page I could read; full RR text list of Section 6(B) invoice fields not read - see below). Amended by RR 11-2024 (13 Jun 2024, transitory provisions) https://bir-cdn.bir.gov.ph/BIR/pdf/RR%2011-2024.pdf (not read).
   - RMC 77-2024 (11 Jul 2024; BIR digest read in full). https://bir-cdn.bir.gov.ph/BIR/pdf/RMC%20No.%2077-2024%20Digest.pdf  Key points:
     * Invoicing provisions effective 27 April 2024.
     * Non-VAT seller must issue an invoice for sales of P500 or more, or at any amount if the buyer asks, or if the day's small sales aggregate over P500; VAT seller issues for every sale. P500 adjusts every 3 years.
     * "Business style" is no longer required on invoices; seller may still show business/store name.
     * Invoice types: Invoice, Sales Invoice, Cash Invoice, Charge/Credit Invoice, Service Invoice, Billing Invoice, etc.; "the word 'Invoice' is prominently printed".
     * An invoice should be issued for both cash and credit (unpaid) sales. "Sellers cannot issue an invoice upon receipt of payment. However, an Official Receipt or Payment Receipt or Acknowledgement Receipt may be issued upon subsequent collection or receipt of payment."
     * OR, payment receipt, collection receipt, billing statement, statement of account are "supplementary documents"; issuing one in place of an invoice upon sale "shall be tantamount to failure to issue" an invoice, with a fine of P1,000-P50,000 and imprisonment of 2-4 years under Tax Code s.264(a).
     * Unused old ORs kept as supplementary documents must be stamped "THIS DOCUMENT IS NOT VALID FOR CLAIM OF INPUT TAX."
     * Taxpayers using CRM/POS/e-receipting/e-invoicing systems can rename "Official Receipt" to "Invoice" etc. without RDO approval but must file a Notice (Annex D) continuing the serial series (deadline text: within 30 days of reconfiguration or 31 Dec 2024).
     * Sellers needed a new Authority to Print (ATP) to print invoices; for machine/system-generated invoices see POS/CAS below.
     * VAT invoice by a non-VAT seller: liable to VAT plus 50% surcharge. So a non-VAT store must never print "VAT" or imply VAT.
     * Input-tax claim requires: sales amount, VAT amount, registered name and TIN of both parties, description, date.
   - RMC 77-2024 Annex A1-B6 (sample sales invoice formats) lists serial number, date, seller's registered name, TIN (with VAT / NON-VAT marking) and branch code, buyer's name and TIN, item description, quantity, unit price, amount (VAT breakdown for VAT). https://bir-cdn.bir.gov.ph/BIR/pdf/RMC%20No.%2077-2024%20Annex%20A1-B6.pdf (I only saw this via a search snippet; CONFIRM the exact mandatory list in RR 7-2024 Section 6(B) - a third-party digest says RR 6-2026 later amended 6(B) to add creditable withholding tax; unverified).
2. Electronic invoicing is now mandatory for some taxpayers, with a 2026 deadline.
   - RMC 98-2026 (issued 22 Sep 2026; BIR text read): https://bir-cdn.bir.gov.ph/BIR/pdf/RMC%20No.%2098-2026%20Digest.pdf ; full redacted text https://bir-cdn.bir.gov.ph/BIR/pdf/RMC%20No.%2098-2026%20redacted.pdf (scanned; I read the digest). Key points:
     * Under RR 8-2022 and RR 11-2025 as amended by RR 26-2025. Covered: e-commerce/internet sellers classified Small/Medium/Large (Micro exempted), LTS taxpayers, EOPT Large taxpayers, taxpayers using CAS/CBA with electronic invoicing "and other invoicing software", and others the CIR designates.
     * Covered taxpayers (except Micro) must issue e-invoices "on or before December 31, 2026" (20 days from today's date). Others "may issue electronic invoices in lieu of manual invoices"; voluntary adopters must first secure a Permit to Issue (PTI) Electronic Invoice from the RDO; PTI application is evaluated within 20 working days; an EIS Certification (https://eis-cert.bir.gov.ph) is required within 6 months of PTI.
     * An e-invoice must be generated by "a duly registered, approved, or accredited accounting/invoicing software or system", transmitted electronically to the buyer, and its data capable of being extracted/transmitted to the BIR.
     * Invoices made in Word/Excel/Google Docs "shall not be considered valid electronic invoices".
     * "Invoices generated by CAS, CBA..., Point-of-Sale System, or other accounting/invoicing software or system, and subsequently printed on paper ... shall not be considered electronic invoices if the system does not have the capability to electronically issue and transmit the invoice ... and ... report the required sales data to the BIR. Such invoices shall instead be treated as invoices generated through a system and shall be subject to the rules applicable to non-electronic invoicing."
     * Electronic sales reporting (s.237-A) applies only after separate BIR issuance; PTT only on CIR notice. Downtime: issue a BIR-authorized manual invoice.
   - KPMG's 24 Sep 2026 summary adds a BIR Public Advisory (14 Sep 2026) that BIR has not accredited any e-invoicing service provider and has temporarily suspended ESP demos. https://kpmg.com/ph/en/insights/2026/09/special-intax-september-2026-issue-1-volume-2.html [secondary]
3. POS / CRM registration.
   - RMO 24-2023 (26 Jun 2023): accreditation of CRM/POS and other invoice/receipt-generating software through eAccReg; the taxpayer-user then applies online for a Permit to Use (PTU); accreditation for suppliers, PTU for users. https://bir-cdn.bir.gov.ph/local/pdf/RMO%20No.%2024-2023%20Digest%20FINAL.pdf (via search summary; digest not fully read). BIR Citizen's Charter (2026 ed.) PTU for CRM/POS online. https://bir-cdn.bir.gov.ph/BIR/pdf/BIR%20Citizen's%20Charter%20(2026%20Edition)%20final.pdf (not read in full) ; service entry https://www.bir.gov.ph/BIRCC-RDO-External-Service-25
   - RR 6-2022 (30 Jun 2022) removed the five-year validity of PTUs and receipts/invoices. https://bir-cdn.bir.gov.ph/local/pdf/RR%20No.%206-2022.pdf (title seen in search results; not read in full).
4. CAS / computerized books.
   - RMC 5-2021 (8 Jan 2021): taxpayers using CAS, CBA or their components "shall not be required to secure Permit to Use"; they register with the RDO and receive an Acknowledgement Certificate within 3 working days; compliance with Annex B standards; post-evaluation by RDO; soft copy of computerized books to be registered within 30 days after year-end. https://bir-cdn.bir.gov.ph/local/pdf/RMC%20No.%205-2021.pdf (via search extract, not read in full); RMO 9-2021 covers non-large taxpayers https://bir-cdn.bir.gov.ph/local/pdf/RMO%20No.%209-2021.pdf (snippet only).
5. Classification.
   - RR 8-2024 (effective 27 Apr 2024): Micro < P3 million gross sales; Small P3M to < P20M; Medium P20M to < P1B; Large >= P1B. [PwC summary https://www.pwc.com/ph/en/tax/tax-publications/taxwise-or-otherwise/2024/new-taxpayer-classifications-under-the-eopt-law.html ; BIR primary text of RR 8-2024 not read.] RMC 98-2026 says Micro taxpayers are exempt from the mandatory e-invoicing deadline.

### (b) Only from secondary commentary (not verified in a BIR primary source)
- Section 6(B) full list of mandatory invoice elements (TIN, registered name and address, branch code, date, serial number, description, quantity, unit price, amount; NON-VAT marking; ATP or PTU details printed): partly from the RMC 77-2024 annex snippet and blogs: https://www.respicio.ph/commentaries/bir-registration-requirements-for-small-retail-stores-in-the-philippines ; PwC https://www.pwc.com/ph/en/tax/tax-publications/taxwise-or-otherwise/2024/eopt-invoicing-clarified.html ; KPMG https://kpmg.com/ph/en/home/insights/2024/07/compliance-an-update-to-registration-procedures-and-invoicing-requirements.html
- Machine-generated invoices should show PTU number/machine ID (MIN): Mindanao Times https://mindanaotimes.com.ph/?p=84314 ; HashMicro https://www.hashmicro.com/ph/blog/?p=9477 (low reliability; sources disagree on forms 1900/1907).
- RMC 65-2025 (2 Jul 2025), RMC 72-2025 (14 Jul 2025), RMC 97-2025, RMC 26-2025 (POS users subject to e-invoicing only when BIR issues a separate regulation), RR 26-2025: seen only via PwC/Grant Thornton/lookuptax titles or snippets (PwC pages returned 403). https://www.pwc.com/ph/en/tax/tax-publications/tax-alerts/2025/tax-alert-17.html ; https://www.pwc.com/ph/en/tax/tax-publications/tax-alerts/2025/tax-alert-22.html ; https://www.lookuptax.com/docs/einvoicing/eis-einvoicing-philippines
- Ukay-ukay / second-hand clothing status: no BIR source found. General small-retail rules (percentage tax vs VAT threshold P3M, registered books, COR displayed) come from blogs only. https://www.respicio.ph/commentaries/bir-registration-requirements-for-small-retail-stores-in-the-philippines

### R9 Questions and answers

Q1. Is a self-made POS receipt acceptable as the store's invoice?
- Verified answer: The legal primary document is a registered Invoice (RR 7-2024, RMC 77-2024). For a system, RMC 98-2026 says printed output of a POS/CAS "or other accounting/invoicing software or system" is an "invoice generated through a system" under non-electronic rules, and that e-invoices must come from a "duly registered, approved, or accredited" system; invoices made in office apps are not valid. For POS/CRM, the BIR route is accreditation + PTU (RMO 24-2023); for CAS, registration + Acknowledgement Certificate (RMC 5-2021).
- I did not find a BIR text that says a self-made, unregistered app receipt is an acceptable invoice, nor one that explicitly allows a "not an official receipt" label. This is the central CONFIRM item.
- Applies: The thrift store app should currently be treated as an internal sales record, not the BIR invoice, unless the store registers the system. The store must still issue its BIR-registered invoice (pre-printed with ATP, or via a registered POS/CRM) for sales of P500+ (non-VAT) or on request. Printing a document that looks like an invoice from an unregistered system can be treated as non-issuance and carries the s.264 penalty range quoted in RMC 77-2024.

Q2. Does the app need a Permit to Use / CAS registration?
- Verified: PTU is required for accredited CRM/POS machines (RMO 24-2023, Citizen's Charter); CAS/CBA registers with RDO and gets an Acknowledgement Certificate, no PTU (RMC 5-2021). If the app only records sales and the official invoice comes from elsewhere, the CAS/CBA question is whether the app functions as the store's books/accounting records (computerized books must be registered). CONFIRM with the RDO whether a custom web app used as a sales log/inventory counts as CAS or CBA.
- Note: The 2026 e-invoicing mandate (31 Dec 2026) excludes Micro taxpayers (gross sales < P3M); a single thrift store is plausibly Micro, but classification is by BIR notice (RMO 37-2024 per PwC). Voluntary e-invoicing needs a PTI.

Q3. Is "This is not an official receipt" an accepted disclaimer?
- Verified: The only BIR-mandated disclaimer wording I found is "THIS DOCUMENT IS NOT VALID FOR CLAIM OF INPUT TAX" for unused old ORs used as supplementary documents (RMC 77-2024). OR/payment/collection receipts are "supplementary". After EOPT the phrase "Official Receipt" is replaced by "Invoice" for POS.
- Unverified: whether a non-registered internal receipt should say "This is not an official receipt/invoice" or "Not valid as proof of purchase / not valid for claiming input tax". No BIR source found.
- Applies: Safest labelling if the app's document is NOT the registered invoice: do not title it "Invoice" or "Official Receipt"; title it "Sales record / Acknowledgement of payment" and add a line like "Not an invoice. This is not valid for claiming input tax." (wording is ours; CONFIRM with RDO). If the document IS meant to be the invoice, the system needs registration and the printed fields below.

Q4. Typical invoice elements (to design the receipt if registered).
- Verified (RMC 77-2024 + annex snippet): serial number (separate series per invoice type; may add prefix/suffix), date of transaction, seller's registered name (business name optional), TIN with branch code, VAT or NON-VAT marking, address, buyer's name and TIN where relevant, description, quantity, unit price, amount; VAT breakdown only for VAT-registered. Non-VAT sellers must not show VAT. For input-tax purposes the buyer's registered name and TIN matter. Exact legal list: RR 7-2024 s.6(B) (read in full text not achieved) - CONFIRM.
- Our receipts currently show store name and transaction number (a transaction number is not a BIR serial number series).

Q5. Our unpaid/partial sale receipt specifically.
- Verified: RMC 77-2024: an invoice should be issued for credit sales too ("Charge/Credit Invoice"), and "an Official Receipt or Payment Receipt or Acknowledgement Receipt may be issued upon subsequent collection". So the document that records a later payment against an unpaid balance is a supplementary payment/acknowledgement receipt, and it cannot replace the original sales invoice.
- Applies: Label our settlement receipt "Payment receipt / Acknowledgement of payment" (supplementary), not "Invoice". The original charge invoice should have been issued at the time of the credit sale by the registered invoice system.

### Questions the team must confirm with the RDO (CONFIRM list)
1. Which taxpayer class is the store (Micro/Small; VAT or percentage tax) and what invoice is it registered/authorized to use (ATP printed invoices, CRM/POS with PTU, none yet)?
2. Does our web app count as a CAS/CBA (Acknowledgement Certificate) or as POS/CRM software (accreditation + PTU), or is it just internal inventory/notes if the registered invoice is issued separately?
3. Is a non-registered "sales record / payment acknowledgement" printout allowed alongside the registered invoice, and what disclaimer wording does the RDO prefer ("not valid for claiming input tax", "not an invoice")?
4. For credit (unpaid) sales: how should the charge invoice be issued and how may later payments be acknowledged?
5. Are Micro taxpayers exempt from 31 Dec 2026 e-invoicing in practice (RMC 98-2026 says so) and do we need a PTI to adopt voluntarily?
6. Record retention period for invoices, books, and system data (Tax Code s.235 and RR 7-2024 preservation rules were not read).
7. Treatment of second-hand ("ukay-ukay") goods for percentage tax/VAT and receipt requirements.
8. Whether RR 6-2026 or other 2026 issuances changed s.6(B) invoice contents (seen only in a third-party digest).

### R9 how it applies (summary)
- If the capstone is only a student prototype and the store keeps its existing BIR-registered invoices, the app's receipt should be explicitly NOT presented as the tax invoice. Add a disclaimer on the downloadable HTML receipt and the 58/80mm print such as "Not an official invoice. Not valid for claiming input tax." (suggested; CONFIRM). Include store name, date, transaction number, items, amount, payments.
- If the store wants the app to be its invoice/POS system, it is a bigger compliance project: system registration (PTU or CAS acknowledgement), BIR-prescribed fields, serial number controls, no edits after issue (RMC 98-2026 principle: issued e-invoice "shall not be deleted, altered, or modified"; corrections by credit note), and possible e-invoicing/PTI later. This is beyond capstone scope; list as a future-work/limitation item.

### R9 uncertainty
BIR changed invoicing rules repeatedly 2024-2026 (RR 7-2024, RR 11-2024, RR 11-2025, RR 26-2025, RMC 77-2024, RMC 98-2026, public advisory 14 Sep 2026). I could read only digests/snippets for several; PDFs for RR 7-2024 and RMC 98-2026 "redacted" were digests or scans. Treat all dates/penalty amounts as indicative.

---

## R11 – Database engine and version drift (added: Phase 2 found three engines in play)

**Why this topic was needed.** Dev runs MariaDB 10.4.32 (`SELECT version()`), the SRS declares MySQL, and tests run on SQLite `:memory:` (`phpunit.xml`). Row locks (R1), date functions (`ReportService.php:280-285`) and any future VECTOR use (R3) depend on the engine.

**Question.** Is MariaDB 10.4 still supported, and which engine/version should the demo and deployment use with Laravel 13?

**Answer.**
- MariaDB 10.4 community support ended **18 June 2024**, and the final release was 10.4.34. Sources: https://endoflife.date/mariadb (undated, maintained table); MariaDB's own release-notes page says the series is no longer maintained: https://mariadb.com/docs/release-notes/community-server/old-releases/release-notes-mariadb-10-4-series/what-is-mariadb-104 (undated). Amazon RDS ended standard support on 28 Feb 2025 (vendor-specific): https://www.repost.aws/articles/ARcQq8FnsaTRymXDtMCSGkmQ/announcement-amazon-rds-for-mariadb-10-4-will-reach-end-of-standard-support-on-february-28-2025
- Laravel 13's release notes point to a "supported database versions" section in the database docs, which I could not retrieve. **[UNVERIFIED]** Check https://laravel.com/docs/13.x/database before stating a minimum. Laravel Forge currently offers MySQL 8.0/8.4/9.x and MariaDB 10.11/11.4 (https://laravel.com/forge/docs/resources/databases). That is a hosting menu, not a framework minimum, but it is a reasonable practical floor.

**How it applies to us.**
- *What we do:* three engines. The local data is tiny, but the lock semantics that protect one-of-a-kind stock are untested on any of them (SQLite emits no `FOR UPDATE`, per R1).
- *Best practice:* run at least one CI/test pass on the production engine and version.
- *Gap:* EOL dev engine; no production-engine test run.
- *Capstone scale:* yes, but the simple fix is enough. Install MySQL 8.4 LTS (or MariaDB 10.11/11.4) for the demo machine and run `php artisan test` once with a MySQL test database, plus the opt-in two-connection lock test from R1/R10. No code change is needed, because the app already uses the `mysql` driver.

**Uncertainty.** Laravel 13's exact minimum DB versions are not verified. EOL dates come from endoflife.date and MariaDB's notes and agree with each other.
