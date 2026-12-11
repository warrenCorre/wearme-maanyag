# 00 — Architecture map (as the code actually is)

Review date: 2026-12-11 · Branch `system-changes-wearme` · Laravel 13.30.1 · PHP 8.5.10 · Report-only; no application code, migration or `.env` was changed.

> **Read this first — four premises in the review brief no longer match the code.** They are listed here so the panel notes and your expectations match reality.
>
> | Brief says | Code actually does |
> |---|---|
> | `customer_name` / `customer_contact` live on `unpaid_payments` | They live on **`tbl_sales_transactions`** (`2026_11_05_145838_…`) and were **dropped** from `tbl_unpaid_payments` (`2026_11_05_160419_…`). The revised SDD (§3.1.5) agrees with the code. |
> | `unpaid_payments` 1:1 vs 1:M is an open question | Settled in code **and** SDD: **1:1** header per sale (`transaction_id` NOT NULL + UNIQUE) **plus** a 1:M append-only ledger `tbl_unpaid_payment_entries`. See R2. |
> | The assistant routes "aggregation → SQL, everything else → RAG over products" | It is a **closed-set tool-calling assistant**: Gemini picks one of 17 fixed read-only tools, Laravel validates the arguments and runs fixed aggregate queries. Embeddings exist but cover **only aggregate summary text** (no products/descriptions). There is **no product search at all**. |
> | `generateReceipt()` sits in each controller | There is **no `generateReceipt()`** anywhere. Receipts come from `ReceiptService` + three Blade views (see §5). |

---

## 1. Stack and runtime facts

| Item | Value | Source |
|---|---|---|
| Framework / PHP | Laravel `^13.17` (installed 13.30.1), PHP 8.5.10 (`composer.json` requires `^8.3`) | `composer.json:8-11` |
| Front end | Blade + Tailwind 4 + Vite 8, Chart.js 4, vanilla JS (`resources/js/{app,forms,ui}.js`) | `package.json` |
| PDF / Excel | `barryvdh/laravel-dompdf`, `maatwebsite/excel` 4 | `composer.json` |
| Dev DB (what the app is running against) | **MariaDB 10.4.32** via XAMPP, all tables InnoDB | `SELECT version()` (read-only) |
| Declared prod DB | MySQL (SRS §2.4.1, §3.1.2) | SRS |
| Test DB | SQLite `:memory:` | `phpunit.xml:21-22` |
| Session / cache / queue | `database` / `database` / `database` (queue unused – no `ShouldQueue`/`dispatch` in `app/`) | `.env`, grep |
| Mail | `log` driver in dev | `.env` |
| Scheduler | 2 tasks: `assistant:snapshot-daily` 00:05 Manila, `model:prune` for assistant conversations 00:20 | `routes/console.php:13-23` |
| Roles | `store_owner`, `cashier` (string enum on `tbl_users.role`) | migration `…_create_tbl_users_table` |

**Three database engines are in play** (MariaDB 10.4 dev, MySQL declared, SQLite tests). Raw SQL already branches on driver (`ReportService.php:280-285`). This matters for concurrency testing (SQLite ignores `FOR UPDATE`), see F-24.

---

## 2. Module map

```
routes/web.php (58 routes)  ──►  middleware: auth  +  role:<roles>  (App\Http\Middleware\RoleMiddleware)
        │
        ▼
Controllers (app/Http/Controllers)               Services (app/Services)                 Models (app/Models)
 AuthController          login/reset/logout       StoreActivityRecorder                   User (SoftDeletes)
 DashboardController     owner dashboard          DashboardService                        Category
 ProductController       CRUD+archive/restore     —                                       Product (SoftDeletes) ◄─ ProductInventoryObserver
 CategoryController      CRUD                     —                                       SalesTransaction / SalesTransactionItem
 InventoryAdjustmentCtl  manual stock +/−         InventoryAdjustmentService              UnpaidPayment / UnpaidPaymentEntry
 SalesTransactionCtl     list + record paid sale  SalesTransactionService                 InventoryAdjustment
 UnpaidPaymentCtl        unpaid sale/payments     UnpaidPaymentService                    ProductInventoryRevision
 ReceiptController       cashier receipt list     ReceiptService                          StoreActivity
 ReportController        reports + exports        ReportService, ReportExportService,     Embedding / AssistantConversation /
                                                  ReportChartImage, Exports/*             AssistantMessage / AssistantDailySnapshot
 CashierController       owner manages cashiers   —                                       AIAssistantLog (unused)
 ProfileController       own profile              —                                       PasswordResetToken
 AssistantController(+Conversation)  AI chat      ~35 Assistant* services (12 k lines)
```

**Jobs / queues:** none. **Observers:** `ProductInventoryObserver` (writes a `product_inventory_revisions` row on create/update/delete/restore when tracked columns change — `AppServiceProvider.php:34`). **Console:** `assistant:snapshot-daily`, `assistant:eval`. **Policies/Gates:** none (authorization is route middleware only).

### Route × role matrix (from `routes/web.php`, cross-checked with `php artisan route:list`)

| Area | Routes | Middleware |
|---|---|---|
| Public | `/`, `/login`, `/forgot-password`, `/reset-password/{token}`, POST of each | none |
| Any signed-in user | `/logout`, `/profile`, `/profile/edit`, PATCH `/profile` | `auth` |
| **Owner only** | dashboard, categories, products (+archive/restore/permanent/adjust), reports (+exports), **all `/unpaid-transactions*`**, cashiers, **all `/assistant*`** | `auth, role:store_owner` (+ `signed:relative` on the 3 assistant file links) |
| Owner + Cashier | `/sales`, `/sales/create`, POST `/sales`, `/sales/{transaction}/receipt/download` | `auth, role:store_owner,cashier` |
| **Cashier only** | `/receipt-generation/{transaction?}` | `auth, role:cashier` |

No route reachable by a Cashier exposes an Owner-only module (CONFIRMED by reading all 58 routes). See F-14 (content shown on the shared Sales page) and F-10 (SRS mismatch on unpaid sales).

---

## 3. Request flow — Blade page → DB → back (worked example: recording a paid sale)

1. `GET /sales/create` → `SalesTransactionController::create` lists active products with `quantity > 0` → `sales/create.blade.php`.
2. `POST /sales` (web group: session, CSRF) → `auth` → `RoleMiddleware` (`owner|cashier`) → `SalesTransactionController::store` validates inline (`sale_type`, platform ∈ {TikTok,Facebook,Messenger}, `items.*.product_id` exists & active, `quantity` int ≥ 1).
3. `SalesTransactionService::createPaidSale` opens **one `DB::transaction`** (`SalesTransactionService.php:24`):
   `Product::whereIn(ids)->where(status active)->lockForUpdate()` → re-checks `quantity` under lock → computes totals in **integer cents** from the **server-side price** → inserts `tbl_sales_transactions` → for each item decrements stock, inserts `tbl_sales_transaction_items` → writes `tbl_store_activity_events`.
4. Product `updated` event fires `ProductInventoryObserver` → inserts a `product_inventory_revisions` snapshot (inside the same transaction).
5. Redirect to `/sales` with a flash message. Receipt is generated **afterwards**, on demand, by `ReceiptController` (`/receipt-generation` for cashiers, `/sales/{id}/receipt/download` for both roles) via `ReceiptService::paidTransaction()` → `receipts/download.blade.php` (HTML attachment). Receipt generation is therefore **not** inside the sale transaction (it is a read of committed data, which is fine).

Unpaid / partial sales (`UnpaidPaymentService`) follow the same pattern but additionally create `tbl_unpaid_payments` (balance header) and `tbl_unpaid_payment_entries` (ledger rows); later payments lock the sale and the header row.

---

## 4. Data model (from migrations, current state)

```mermaid
erDiagram
    tbl_users ||--o{ tbl_products : "created_by / updated_by"
    tbl_users ||--o{ tbl_sales_transactions : "recorded_by"
    tbl_users ||--o{ tbl_unpaid_payments : "updated_by"
    tbl_users ||--o{ tbl_unpaid_payment_entries : "recorded_by"
    tbl_users ||--o{ tbl_inventory_adjustments : "adjusted_by"
    tbl_users ||--o{ tbl_store_activity_events : "actor_id"
    tbl_users ||--o{ tbl_assistant_conversations : "user_id (cascade)"
    tbl_users ||--o{ tbl_ai_assistant_logs : "user_id (UNUSED)"
    tbl_categories ||--o{ tbl_products : category_id
    tbl_products ||--o{ tbl_sales_transaction_items : product_id
    tbl_products ||--o{ tbl_inventory_adjustments : "product_id (restrict)"
    tbl_products ||..o{ product_inventory_revisions : "product_id (NO FK)"
    tbl_sales_transactions ||--|{ tbl_sales_transaction_items : transaction_id
    tbl_sales_transactions ||--o| tbl_unpaid_payments : "transaction_id UNIQUE (1:1)"
    tbl_unpaid_payments ||--o{ tbl_unpaid_payment_entries : "unpaid_payment_id (1:M ledger)"
    tbl_assistant_conversations ||--o{ tbl_assistant_messages : cascade
    tbl_ai_embeddings }o..o{ tbl_assistant_daily_snapshots : "source_key 'type:date' (logical, no FK)"

    tbl_users { int id PK; string email; string password; string phone; string address; enum role; enum status; datetime deleted_at }
    tbl_products { int id PK; string product_code UK; decimal_10_2 price; int quantity; int low_stock_threshold; date collection_date; enum status; datetime deleted_at }
    tbl_sales_transactions { int id PK; string transaction_no UK; enum sale_type; string online_platform; string customer_name; string customer_contact; string delivery_address; decimal_10_2 total_amount; enum payment_status; int recorded_by FK; datetime transaction_date }
    tbl_sales_transaction_items { int id PK; int transaction_id FK; int product_id FK; int quantity; decimal unit_price; decimal subtotal }
    tbl_unpaid_payments { int id PK; int transaction_id UK_FK; decimal amount_paid; decimal balance; datetime payment_date; enum status }
    tbl_unpaid_payment_entries { int id PK; decimal amount; decimal balance_after; enum entry_type; datetime created_at }
    tbl_ai_embeddings { int id PK; string source_type; string source_key; json embedding_vector; char content_hash; string embedding_model; smallint embedding_dimensions }
```

### Confirmations requested in the brief

| Question | Answer | Evidence |
|---|---|---|
| `unpaid_payments` FK nullability, 1:1 or 1:M? | `transaction_id` is **NOT NULL** and **UNIQUE** → strict **1:1** with the sale. (Originally nullable and per-product-line; reworked.) Payment history is a **separate 1:M** table. | `2026_11_05_160419_align_tbl_unpaid_payments_to_one_row_per_sale.php`; `2026_12_09_153646_create_tbl_unpaid_payment_entries_table.php` |
| customer name/contact location | On **`tbl_sales_transactions`** (nullable `customer_name` 150, `customer_contact` 20, `delivery_address` 255). **Not** on `unpaid_payments`. | `2026_11_05_145838_…` |
| `ai_embeddings` exists and is used? | Exists (JSON vector, unique `(source_type, source_key)`); **used** — 6 rows in the dev DB, all `gemini-embedding-001`, 3072 dims. Only aggregate summaries are embedded. | `AssistantEmbeddingIndexService.php:19-25`; DB read |
| Cashier soft-delete | Yes: `User` uses `SoftDeletes`; delete only allowed when inactive. | `CashierController.php:~158-176` |
| Profile phone/address | Columns exist (NOT NULL). Cashier form edits them (Owner-managed). **Profile page does not edit them** (only name/email/password) — matches SRS wording. | `ProfileController.php` validation |
| `online_platform` | Column exists, `varchar(50) NOT NULL`; walk-in sales store `''`. Allowed values hard-coded: TikTok, Facebook, Messenger. | `SalesTransactionService.php:~78`; controller rule |

### Differences from the SDD ERD (SDD read from `WearMe_Maanyag_Final_SDD.docx`)

| # | Difference | Direction | Severity |
|---|---|---|---|
| D1 | **`tbl_ai_assistant_logs`** is in the SDD (§3.1.8, Table 9.0) and migrated, but **nothing writes to it** (`AIAssistantLog` model only referenced by `User`). Chat history actually lives in `tbl_assistant_conversations` / `tbl_assistant_messages`. | SDD ≠ code | Medium (panel-visible) |
| D2 | Tables in code but not in the SDD tables I found: `tbl_assistant_conversations`, `tbl_assistant_messages`, `tbl_assistant_daily_snapshots`, `product_inventory_revisions`, `tbl_store_activity_events`, `tbl_inventory_adjustments` (verify each against the SDD's table list before the defense — SRS text describes all of them, so SDD likely does too). | code ≥ SDD | Low |
| D3 | Leftover Laravel default tables `users`, `password_reset_tokens`, `cache`, `jobs`, `sessions`, … exist; `users` and `password_reset_tokens` are **never used** (the app uses `tbl_users`, `tbl_password_reset_tokens`). | code | Low |
| D4 | `product_inventory_revisions` has **no FK** to products and no actor column (by design: it must survive permanent deletion). | design note | Low |
| D5 | `tbl_sales_transactions.payment_status` ENUM(`paid`,`unpaid`,`partially_paid`) — **no `cancelled`/`void`/`refunded` state** exists. | gap | see F-01 |
| D6 | Table naming is inconsistent (`tbl_*` vs `product_inventory_revisions`, `users`). | cosmetic | Low |

---

## 5. Receipts

| Receipt | Route | Controller → view | Gate |
|---|---|---|---|
| Paid sale (cashier list + preview) | `receipts.index` | `ReceiptController@index` → `receipts/index.blade.php` + `partials/document.blade.php` | `role:cashier` **only** (Owner cannot open it) |
| Paid sale download (HTML attachment) | `receipts.download` | `ReceiptController@download` → `receipts/download.blade.php` | owner, cashier |
| Settled unpaid sale (screen / PDF) | `unpaid.receipt`, `unpaid.receipt.pdf` | `UnpaidPaymentController` → `unpaid/receipt.blade.php`, `unpaid/receipt-pdf.blade.php` | owner only |

Three separate templates for the same concept. **No view contains any "not an official receipt", TIN, or registration wording** (grep of `resources/views/receipts`, `unpaid/receipt*.blade.php` returned nothing) → see R9 and F-19.

---

## 6. AI assistant — end-to-end flow

Everything is **Owner-only**: route middleware (`web.php:131-160`) **and** `AssistantRequest::authorize()` (`app/Http/Requests/AssistantRequest.php`). Cashiers cannot reach it, so role-aware retrieval is currently unnecessary — but would be needed if that ever changes (F-36).

```
Browser (assistant/index.blade.php, fetch + X-CSRF-TOKEN line 546)
  │ POST /assistant   {question ≤500 chars, conversation?}
  ▼
AssistantController::ask  (AssistantController.php)
  │  rebuilds *trusted* follow-up context from session-cache entries owned by this user
  ▼
AssistantAnswerService::answer   (AssistantAnswerService.php:45)
  ├─ mode = 'agentic' AND allow_conversation AND allow_store_data ?
  │     YES ► AssistantAgenticTurnService::answer   (2130 lines)         ◄── primary path
  │     NO  ► LEGACY pipeline: AssistantQuestionPolicy (regex intents) → AssistantStoreTurnScreen /
  │           AssistantModelIntentService → AssistantContextService → AssistantPromptBuilder →
  │           GeminiClient::generateText → AssistantResponseValidator → AssistantVerifiedFallback
  ▼
Agentic path
  1. AssistantPrivacyFilter::screen  — regex redaction of emails, PH mobiles, long digits, sale refs,
     known customer names/contacts (loads *every* sale header, per request), blocks credential patterns
  2. AssistantSafeTurnScreen / AssistantStoreTurnScreen — deterministic turn classification
  3. GeminiClient::interactWithTools  (POST …/interactions, tool_choice auto)  — Gemini selects ONE of 17 tools
        declared by AssistantToolRegistry::declarations()
  4. AssistantToolRegistry::validate()  — enum periods, YYYY-MM-DD dates, argument allow-list;
     AssistantScopeAuditService — extra LLM calls to check "does this tool cover what the Owner asked?"
  5. AssistantToolRegistry::execute()   — FIXED Eloquent/SQL aggregates through
        AssistantContextService / AssistantSalesComparisonService / AssistantDailySnapshotService /
        AssistantHistorical*Service / AssistantCurrentActivityService / AssistantReportService …
        (no model-generated SQL anywhere)
  6. Optional RAG: AssistantEmbeddingRetrievalService  (only if rag_embeddings + 4 other switches ON)
        embedContent(query) → load stored vectors for the *already-computed* fresh records → cosine in PHP
        (AssistantRetrievalService) → top-1 above 0.55
  7. phraseVerifiedResult → Gemini phrases the verified record; AssistantResponseValidator re-checks numbers
  8. AssistantSavedChatService::record — stores privacy-screened Q/A (30-day retention via model:prune)
  ▼
JSON {result:{status,message,sources,download?,mood}}  →  components/assistant/reply.blade.php
     message is e()-escaped, then only **bold** → <strong>; download link must match 3 signed-URL prefixes
```

Time budget: `TURN_BUDGET_SECONDS = 26`, per-call timeouts 4–18 s (`AssistantAgenticTurnService.php:21-33`). A single question can cost **up to ~6 Gemini calls** (routing, scope audit, phrasing, language repair, PDF re-checks).

Safety switches (all must be true for the full path): `GEMINI_ALLOW_CONVERSATION`, `GEMINI_ALLOW_STORE_DATA`, `ASSISTANT_SEND_STORE_RESULTS_TO_GEMINI`, `ASSISTANT_STORE_SHARING_REVIEWED`, `ASSISTANT_RAG_EMBEDDINGS`. All five are `true` in the dev `.env`; all default to `false` in `.env.example` and `phpunit.xml`.

### The 17 tools (`AssistantToolRegistry::definitions()`, lines 31-57)

`sales_summary`, `historical_inventory_summary`, `historical_unpaid_summary`, `store_signals`, `sales_report_pdf`, `store_overview_pdf`, `assistant_report`, `inventory_summary`, `low_stock`, `best_sellers`, `collection_dates`, `unpaid_aggregate`, `recent_activity`, `adjustment_totals`, `latest_unpaid_sale` (local-only). None accepts a free-text filter, a product name or a customer name.

### What "RAG vs direct SQL" means here

There is no router that sends aggregation to SQL and *other* questions to a vector search. **Every** store answer is produced by a fixed SQL aggregate; the embedding step only re-ranks pre-computed summary strings. A question such as "do we have any denim jackets" has no matching tool, so it is declined (by design; SRS: customer/product search unsupported). Live Gemini was **not** called during this review (instruction: no real keys), so routing behaviour for sample questions is assessed from the tool descriptions and the 892 passing tests only — see F-08 and F-23.
