# 03 — SRS coverage

Source: `../WearMe_Maanyag_Final_SRS.docx` (text extracted 2026-12-11). Status values: **Implemented** · **Partial** · **Missing** · **Differs** (from spec). "Verified" means traced in code and/or covered by a named test. No browser pass was done for this review.

> **Numbering caveat.** The SRS text has **no numbered functional-requirement list and no "UC-00…UC-09" labels**. The use cases exist only as ten diagrams (§3.2.1.1–§3.2.1.10, Figures 1–10). I mapped them to **UC-00…UC-09 in SRS order**. The requirement rows (FR-xx) are my decomposition of the SRS prose in §2.2 Product Functions, §2.3 User Characteristics, §2.4/2.5 constraints and assumptions, and §3.5 attributes. The Figure contents (images) were not machine-readable. If the diagrams contain sub-use-cases not described in the prose, add them here. A panel may ask "where are your numbered requirements?", so consider adding an FR table to the SRS (P3).

## Use cases

| UC | SRS § / Figure | Status | Implemented by | Notes |
|---|---|---|---|---|
| UC-00 Login | §3.2.1.1 / Fig 1 | **Partial** | `AuthController` login/logout/forgot/reset; `RoleMiddleware`; `config/auth.php` | Login, bcrypt, 5/60 s lockout and reset all work. "Reject inactive accounts" is enforced at login only; existing sessions survive (F-02). Reset email needs SMTP (F-24). |
| UC-01 Store Owner Dashboard | §3.2.1.2 / Fig 2 | **Implemented** | `DashboardController`, `DashboardService`, `dashboard.blade.php` | Sales/stock summaries, low stock, unpaid indicator, 7-day chart. |
| UC-02 Product Management | §3.2.1.3 / Fig 3 | **Implemented** | `ProductController`, `CategoryController`, `InventoryAdjustmentController/Service`, `ProductInventoryObserver` | Image required, collection date required (≤ today), archive/restore, permanent delete blocked by history, reasoned adjustments. Tested (`ProductControllerTest`, `InventoryAdjustmentControllerTest`, `ProductInventoryHistoryTest`). |
| UC-03 Sales Transaction Management (Owner) | §3.2.1.4 / Fig 4 | **Implemented** (no void/return; F-01) | `SalesTransactionController`, `SalesTransactionService` | Walk-in and manual online sales on shared stock, list with filters/search. The SRS does not require voids. |
| UC-04 Sales Transaction (Cashier) | §3.2.1.5 / Fig 5 | **Implemented** | same + `ReceiptController`, `ReceiptService` | Cashier records sales and generates and downloads receipts. The Cashier also sees store-wide totals (F-14). |
| UC-05 Unpaid Transactions Management | §3.2.1.6 / Fig 6 | **Implemented for Owner / Differs for Cashier** | `UnpaidPaymentController`, `UnpaidPaymentService`, `unpaid/*` views | Owner: record unpaid/partial sale, add items, apply payments, payment history ledger, settled history by settlement date, 58/80 mm print + PDF receipt. **Cashier has no access** (routes `role:store_owner`) although SRS §2.2, §2.3, §3.5.2 and Fig 24 give Cashiers unpaid functions (F-10). |
| UC-06 Reports | §3.2.1.7 / Fig 7 | **Implemented** | `ReportController`, `ReportService`, `ReportExportService`, `Exports/*`, `reports/*` | Daily/weekly/monthly/yearly (`ReportController.php:23`), PDF + Excel exports, inventory report with low stock, collection dates and adjustment history, Chart.js. |
| UC-07 AI-Powered Assistant | §3.2.1.8 / Fig 8 | **Implemented** (RAG claim thin; F-08) | `AssistantController`, `AssistantConversationController`, ~35 `Assistant*` services, `GeminiClient` | Owner-only, closed tool set, local fallback, saved chats with 30-day prune, signed 20-min PDF links (`AssistantToolRegistry.php:327,343,374`), historical snapshots. |
| UC-08 Profile Management | §3.2.1.9 / Fig 9 | **Implemented** | `ProfileController`, `profile/*` | Name, email and password, for both roles (as the SRS states). Phone/address are not self-editable, which is consistent with the SRS wording. |
| UC-09 Cashier Account Management | §3.2.1.10 / Fig 10 | **Implemented** | `CashierController`, `cashiers/*` | Create, view, update contact details, activate/deactivate, soft-delete only when inactive (history preserved). Deactivation does not end sessions (F-02). |

## Functional requirements (decomposed from the SRS prose)

| FR | Requirement (SRS wording, condensed) | SRS § | Status | Evidence / file(s) |
|---|---|---|---|---|
| FR-01 | Role-based access: Owner full; Cashier = Sales, Unpaid, Receipts, own Profile | §2.3, §3.5.2 | **Differs** | Cashier lacks Unpaid (F-10). Everything else matches `routes/web.php`. |
| FR-02 | Hashed passwords (bcrypt) | §3.5.3 | Implemented | `User` cast `hashed`; `BCRYPT_ROUNDS=12` |
| FR-03 | 5 failed logins per email+IP → 60 s limit | §2.5, §3.5.3 | Implemented | `AuthController.php:104-140`; `AuthControllerTest` |
| FR-04 | Inactive accounts cannot authenticate / are rejected | §2.5, §3.5.3 | **Partial** | Login yes; live session no (F-02) |
| FR-05 | Password reset via email | §2.5 (Dependencies) | Implemented (needs SMTP in deployment) | `AuthController` reset; `tbl_password_reset_tokens`, 60 min |
| FR-06 | Dashboard: sales/stock summaries, low stock, unpaid indicators | §2.2 | Implemented | `DashboardService` |
| FR-07 | Create/edit products and categories; image + required collection date | §2.2 | Implemented | `ProductController::validateProduct` |
| FR-08 | Archive/restore; permanent removal only without sale/adjustment history | §2.2 | Implemented | `ProductController::permanentDelete` |
| FR-09 | Reasoned, Owner-only non-sales stock adjustments with user and timestamp | §1 Defs, §2.2 | Implemented | `InventoryAdjustmentService` (lock, before/after, reason kind) |
| FR-10 | Walk-in and manually recorded online sales share inventory and deduct stock | §2.2 | Implemented | `SalesTransactionService` |
| FR-11 | Online channel recorded manually; no platform integration or online payment | §2.4.2 | Implemented | Platform enum TikTok/Facebook/**Messenger**. The SRS names only Facebook and TikTok (minor difference). |
| FR-12 | Unpaid balances attached to sales; payments against balances; settlement status | §2.2 | Implemented | `UnpaidPaymentService`; 1:1 header + ledger |
| FR-13 | Each payment kept in payment history | §2.2 | Implemented | `tbl_unpaid_payment_entries` (append-only) |
| FR-14 | Settled sales listed in history by settlement date | §2.2 | Implemented | `UnpaidPaymentController.php:22,45` (`SETTLED_AT_SQL`) |
| FR-15 | Settled sale view, print on 58/80 mm, PDF receipt | §2.2 | Implemented | `unpaid/receipt*.blade.php` |
| FR-16 | Cashier generates and prints receipts for valid transactions | §2.3 | Implemented | `ReceiptController` (paid sales only) |
| FR-17 | Sales reports daily/weekly/monthly/yearly; export PDF or Excel | §2.2, §2.4.2 | Implemented | `ReportController`, `SalesReportExport` |
| FR-18 | Inventory report: current, low stock, collection dates, adjustment history; PDF/Excel | §2.2 | Implemented | `InventoryReportExport`, `ReportService` |
| FR-19 | Assistant Owner-only, read-only skills from verified records; no invented facts | §2.2, §2.4.2 | Implemented | Tool registry, `AssistantResponseValidator`, `AssistantVerifiedFallback` |
| FR-20 | Assistant PDF of a sales period and store overview, signed link expiring after 20 min | §2.2 | Implemented | `AssistantToolRegistry.php:327-374`; `signed:relative` routes |
| FR-21 | Custom Owner-selected-section report PDF; historical inventory PDF after revision capture | §2.2 | Implemented | `assistant_report` tool, `AssistantReportService` |
| FR-22 | Historical inventory / unpaid only from final daily snapshot for one completed day | §2.2 | Implemented (**requires scheduler**, F-05) | `AssistantDailySnapshotService`, `assistant:snapshot-daily` |
| FR-23 | Daily snapshot rules (final/stale/invalid, bounded backfill, 00:00–00:35 unpaid window) | §2.2 | Implemented (operationally depends on cron) | `config/assistant.php:13-14`, snapshot service |
| FR-24 | Current-activity skill; event table recording subsequent changes (types, timestamps, references only) | §2.2 | Implemented | `tbl_store_activity_events`, `StoreActivityRecorder`, `AssistantCurrentActivityService` |
| FR-25 | Local privacy preflight: redact detected identifiers, block credentials, before any provider call | §2.2, §3.5.3 | Implemented | `AssistantPrivacyFilter`; eval `privacy.canary` ×21 |
| FR-26 | English or Cebuano wording | §2.2 | Implemented | Eval set en 199 / ceb 28 / **tl 18** (Taglish is tested but not named in the SRS; native-speaker review is pending per eval `meta.status`) |
| FR-27 | Gemini has no DB/SQL/write access; Laravel validates tool, scope, period, arguments | §2.2 | Implemented | `AssistantToolRegistry::validate/execute` |
| FR-28 | Only approved non-identifying aggregates leave the runtime; needs both switches + review | §2.2, §3.5.3 | Implemented | Five config switches (`config/assistant.php`, `services.gemini.*`) |
| FR-29 | "RAG with approved store-data skills" | §3.1.2, §3.4.1 | **Partial** | Embeddings + cosine exist but only re-rank aggregate summaries; top-1; largely redundant (F-08) |
| FR-30 | Saved chats: Owner-scoped, screened text only, rename/delete, auto-delete 30 days after last message | §1 Defs, §3.5.3 | Implemented (prune needs scheduler) | `AssistantSavedChatService`, `AssistantConversation` prunable, `routes/console.php:19-23` |
| FR-31 | Up to 40 screened public-chat exchanges; at 40 ask for New Chat | §1 Defs, §3.5.3 | Implemented | `AssistantAgenticTurnService.php:21,164,1130` |
| FR-32 | Low-stock and unpaid alerts shown in-app (no email alerts) | §2.5, §3.4.1 | Implemented | Sidebar attention counts (`layouts/app.blade.php:24-26`), dashboard |
| FR-33 | Profile: view/update own name, email, password (both roles) | §2.2 | Implemented | `ProfileController` |
| FR-34 | Cashier accounts: create/view/update contacts, (de)activate, soft-delete inactive | §2.2 | Implemented | `CashierController` |
| FR-35 | Cashier records unpaid sales and applies payments | §2.2 (Cashier functions) | **Missing** | F-10 |

## Non-functional requirements

| NFR | Requirement | SRS § | Status | Notes |
|---|---|---|---|---|
| NFR-01 | Coordinated transactions; failed operations leave no partial changes | §3.5.1 | Implemented | `DB::transaction` in every multi-record write. Rollback is tested for the unpaid path; no test exists for the paid path (F-17). |
| NFR-02 | **Backups of MySQL + product images; documented schedule; verified isolated restore before acceptance** | §3.5.1, §2.5 | **Missing** | F-04 |
| NFR-03 | Documented deployment and recovery procedure to restore service | §3.5.2 | **Missing** | README covers local setup only (F-05, F-06) |
| NFR-04 | Core transactions and local latest-sale answers work without Gemini | §3.5.2 | Implemented | Fallback paths; gated switches |
| NFR-05 | Production HTTPS; debugging disabled; secrets protected | §3.5.3 | **Partial** (deployment not yet done) | Key handling is sound. `.env.example` defaults are unsafe (F-06). |
| NFR-06 | Server-side validation, parameterized queries, safe output (SQLi/XSS) | §3.5.3 | Implemented | §C of findings |
| NFR-07 | Role permissions enforced on server requests | §3.5.3 | Implemented (status gap F-02) | Route middleware |
| NFR-08 | Responsive browser access (Chrome/Firefox/Safari/Edge) | §3.4.2 | Implemented (not re-verified in this review) | Viewport meta, responsive grids |
| NFR-09 | Maintainability: MVC, consistent practices, logs reviewed, configuration/backup docs current | §3.5.4 | **Partial** | Large assistant classes (F-23), duplicated logic (F-30), unrotated logs (F-33), no backup docs |
| NFR-10 | Technology: PHP ≥ 8.3, Laravel 13, Blade, Tailwind 4, MySQL, Chart.js 4 | §2.4.1, §3.1.2 | **Differs (environment)** | Dev DB is MariaDB 10.4 (EOL), tests on SQLite (F-16, R11) |
| NFR-11 | Broader language intake requires reviewed fictional cases, privacy canaries, false-positive controls and **independent Owner sign-off** | §3.5.3 | **Partial** | Cases exist (245); eval file marked DRAFT pending owner/native-speaker review |

## Present in code but not in the SRS (possible panel questions)

| Feature | Where | Comment |
|---|---|---|
| `store_signals` tool ("what may be behind low sales" — month-to-date vs previous month, stock counts) and `AssistantSalesComparisonService` | `AssistantToolRegistry.php:~38`, `AssistantStoreSignalsService` | Not named in the SRS (no "signal" in SRS/SDD). It is an analytic, near-advisory capability. Add it to the SRS or be ready to explain its "no causal claim" limit. |
| Messenger as an online platform | `SalesTransactionController` rule | SRS names Facebook and TikTok only. |
| Taglish (tl) evaluation cases | `tests/Fixtures/assistant_eval_set.json` | SRS says English or Cebuano. |
| Command palette (keyboard quick navigation) | `layouts/app.blade.php:287`, `resources/js/ui.js:165+` | UI nicety, not in the SRS. |
| Assistant persona, moods and avatar ("Maanyag"), sidebar nudges | `AssistantMoodService`, `components/maanyag-avatar` | UI/UX addition. The SDD mentions mood/avatar, the SRS does not. |
| `assistant:eval` command and evaluation service | `app/Console/Commands/AssistantEval.php`, `AssistantEvaluationService` | Good evidence tool. Mention it as the testing method (SPMP). |
| Branded error pages (403/404/419/429/500/503) | `resources/views/errors/*` | Harmless. |
| `tbl_ai_assistant_logs` | migration + model | The opposite case: in the SDD, but unused by code (F-31). |
