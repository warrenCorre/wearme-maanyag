# 11 — Code quality review

Date: 2026-12-24. Code reviewed at `18160a3`; the review itself changed no code. The numbers and descriptions below are from that version. Security was covered in `10-security-user-behaviour-review.md`; this one asks whether the code is easy to read, explain and maintain.

**Outcome, same day:** steps 1 to 5 of the suggested order are done, each in its own commit. After the last one all 1,370 automated tests pass.

| Finding | Commit |
| --- | --- |
| C-01 README | `43ae4fd` |
| C-04, C-06 unused parts | `9abbb9a` |
| C-05 first point, sale helpers | `094fa13` |
| C-03 `AssistantController::ask` | `ef1a57c` |
| C-08 Assistant folder | `610617f` |

Left on purpose: C-02 until after the defense, C-07, and the smaller copies in C-05.

**How:** every PHP file was scanned for unused methods, classes, constants, views, routes, scripts and styles, for copied blocks of 7 lines or more, and for long methods. Each result below was then checked by reading the code. The Maanyag paths were also tested with 21 fictional questions against the local settings, through the routing helper only; nothing was sent to Gemini. The long Assistant files were read in part, not line by line.

**Size:** 23,893 lines in `app/`. Maanyag's services are 15,321 of them (64%). 913 methods; 44 are longer than 60 lines and 22 longer than 100, and 19 of those 22 belong to Maanyag.

## Findings, most useful first

### C-01 — README describes an older system · **FIXED 2026-12-24**
The repository is public, so this is the first page a panelist sees. Wrong today:
- "Paid sales cannot be voided or returned": refunds exist (`SaleRefundController`).
- "the only current full-suite failure" and "Stale example test": the test was corrected and the full suite passes.
- One section says embeddings are "not wired into the answer flow", another says they are.
- Product details are described as never sent to Gemini. With the Owner's separate approval they can be.
- Saved chats, report files, records backup, idle logout and the one-form-one-sale rule are not in the limitations or data-handling text.

### C-02 — Maanyag has three generations side by side · explain now, change later
| Layer | Main files | Lines | Runs when |
| --- | --- | --- | --- |
| 1. Oldest | `AssistantQuestionPolicy`, `AssistantModelIntentService`, `AssistantIntentRouter`, `AssistantPromptBuilder`, `AssistantConversationService`, most of `AssistantAnswerService` | about 1,600 | Only when sharing with Gemini is off in the settings, or `ASSISTANT_MODE` is not `agentic` |
| 2. Middle | `AssistantAgenticTurnService`, `AssistantScopeAuditService`, the embedding and retrieval services | about 3,650 | Latest unpaid sale, stock or unpaid totals on a past day, a pending question from this layer, or when product details are not approved |
| 3. Current | `AssistantStoreChatService`, `AssistantStoreChatTools`, `AssistantStoreFactsService`, the quick answers, `AssistantReportBuilder`, `AssistantFigureCheck` | about 5,170 | Everything else, with today's settings |

- In the test, 18 of 21 questions went to layer 3; the other three were "latest unpaid sale", "inventory yesterday" and "unpaid balance on December 10".
- **RAG:** retrieval through live, read-only lookups is what grounds the answers. The embedding part is reached only by layer 2. For the past-day questions it runs, but the answer comes straight from the record. The local database has 6 embedding rows, the newest from 2026-12-11.
- Layers 1 and 2 are not dead: they keep Maanyag useful when sharing is off, and SRS NFR-04 depends on that. But most Assistant tests cover them (133 + 44 for layer 2; 61 + 39 + 43 for layer 1) while the current layer has 38 + 42 plus the report tests.
- **Risk of removing them now:** high, close to a defense. **Risk of leaving them:** someone asks "what does this file do?".

### C-03 — A few methods are too long to explain on the spot · **`ask` FIXED 2026-12-24**, the others stay
| Method | Lines | Decision points |
| --- | --- | --- |
| `AssistantAgenticTurnService::answer` | 408 | 174 |
| `AssistantAnswerService::answer` | 349 | 132 |
| `AssistantController::ask` | 213 | 111 |
| `AssistantStoreChatService::reply` | 162 | 73 |

`AssistantController::ask` is the best one to improve: it is on the current path, and most of it only decides what to remember for the next question. That part can move to its own service, leaving the controller to receive, answer and save, as the rest of the app does. *Done:* `AssistantTurnMemory` now decides what is remembered, and the controller went from 377 to 134 lines. Old and new gave the same result in 10,000 made-up situations. The store side is fine: its longest methods (`createPaidSale`, `recordPendingItems`, `updateTransaction`, 106 to 130 lines) read from top to bottom inside one transaction.

### C-04 — Two unpaid-sale features that no page uses · **FIXED 2026-12-24**
- `PATCH /unpaid-transactions/{unpaidPayment}/payment` with `updatePayment()` and `updateCumulativePayment()`: an older way to record a payment. No page or script calls it. *Correction:* besides tests, the two demo seeders called the service method; they now use `updateTransaction()`. The current window uses `updateTransaction()`.
- Adding products to an existing unpaid sale (`products` in `updateTransaction()`): no form has it, and the SDD says the items are read-only there.
- Both are open to signed-in users, so they are extra doors to keep safe. Removing them also removes a copied block. SDD Figure 5.0 lists `updatePayment`.

### C-05 — The same logic written twice
- `generateTransactionNumber()` is identical in the paid and unpaid services; `toCents()` exists three times and `formatCents()` twice. **FIXED 2026-12-24** (`Money`, `SalesTransaction::newNumber()`)
- `AssistantDamagedAdjustmentService` and `AssistantStockAdjustmentService` share 27 lines of period handling.
- `AssistantQuestionPolicy` has the same date block twice (12 lines, layer 1).
- `sales/create` and `unpaid/create` share the sale type and platform fields (27 lines).
- `validVector()` is identical in the two embedding services.

### C-06 — Small leftovers · **REMOVED 2026-12-24**, except `PasswordResetToken` and `AIAssistantLog`, which the SDD names
- Never used: `User::createdProducts`, `updatedProducts`, `unpaidPayments`, `aiAssistantLogs`; `Product::createdBy`; `AssistantDailySnapshot::isInvalid`, `hasVerifiedSales`; the model `PasswordResetToken`.
- `AIAssistantLog` and its table are reserved; the SDD says so. Keep, or be ready to explain.
- `welcome.blade.php` is the test page from Phase 1 ("Laravel Test") and no route shows it.
- No forgotten debug lines, TODO notes, backup files, unused routes in the menus, unused styles or settings read outside `config/` were found.

### C-07 — Page scripts inside Blade files
About 2,650 lines of JavaScript stand inside views, 1,032 of them in `assistant/index.blade.php` and 541 in `dashboard.blade.php`. It works and the page change depends on it. Moving it is only for tidiness and could break finished animations: leave it.

### C-08 — Folder structure · **Maanyag files MOVED 2026-12-24** to `app/Services/Assistant`
Normal Laravel. The one crowded place is `app/Services`: 49 of 76 files are Maanyag's. `app/Services/Assistant` would make it easier to browse. `'Asia/Manila'` is written 126 times in 46 files of `app/`; one constant would do, but nothing is wrong with it.

## What is good and worth showing
- Controllers check and pass on, services hold the rules, models hold relations: this holds everywhere on the store side.
- Every multi-record change runs in one database transaction with rows locked in a fixed order.
- Sales, payments and refunds are added up in whole cents, not in decimals.
- Every route has a role in `RouteAuthorizationMatrixTest`, which fails when a new route has none.
- 1,361 automated tests, one code style (Pint), and comments that say why.

## Suggested order (1 to 5 done)
1. **README** (C-01): documents only, no risk.
2. **Unused parts** (C-04, C-06): small, removes code; SDD 2.1.5 and Figure 5.0 change with it.
3. **Repeated sale helpers** (C-05, first point only): small, well tested.
4. **`AssistantController::ask`** (C-03): medium.
5. **Assistant folder** (C-08): many files, mechanical; after 4.
6. **After the defense:** joining the Maanyag layers (C-02).

Leave as they are: C-07, and the other copies in C-05.
