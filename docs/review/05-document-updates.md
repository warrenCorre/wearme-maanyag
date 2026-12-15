# 05 — Wording updates for the SRS, SDD and SPMP (after slices 0–5)

These are drafts for the team to paste into `WearMe_Maanyag_Final_SRS.docx`, `…_SDD.docx` and `…_SPMP.docx`. The Word files are not edited by the agent. Each item says where it goes, the suggested text, and why.

> **Status (2026-12-13):** applied to the three Word files as **tracked changes** by "Claude (review updates)", for the team to accept or reject in Word (Review → Accept/Reject). The original files are kept in `../Doc_Backups_before_review_updates_2026-12-13/`.
> - **SRS:** S1–S9, S11 and S12 applied, plus S2 includes the N-03 receipt decision. S11 (RDO wording) and S12 (`[N]` months) carry Word comments because they still need the Owner's input. **S10** was written fresh as requirement statements rather than copied from `03-srs-coverage.md` (a review snapshot with code notes): new tracked section **3.6 Requirements Traceability** with the UC-00–UC-09 mapping, FR-01–FR-34 and NFR-01–NFR-11, each with its source and the test class or recorded check that verifies it. The IDs differ from the review's working IDs in `03-srs-coverage.md`.
> - **SDD:** D1–D7 applied (enum values, three new `tbl_unpaid_payments` rows, indexes, `changed_by`, the reserved logs table, the embedding identity). D8–D10 were applied to the class-diagram descriptions; Figures 4.0, 5.0, 9.0 and 15.0 still need redrawing (Word comments mark them).
> - **SPMP:** P1–P4 applied with current results (929 tests, MySQL 8.0.46 run, last-unit concurrency, local restore test), plus Messenger and constrained tool calling for consistency with the SRS.

## SRS

| # | Where | Suggested text | Why |
|---|---|---|---|
| S1 | §3.1.2 Software Interfaces ("AI integration") and §3.4.1 Software Language | "A protected, server-side Google Gemini API integration answers store questions through **constrained tool calling**: Gemini selects one approved read-only skill, Laravel validates its arguments and computes the answer from verified MySQL records, and **retrieval-augmented generation** ranks approved aggregate store summaries (Gemini embeddings stored in MySQL) to ground the reply. Product-level and customer-level records are not embedded." | The code does constrained tool calling plus retrieval over aggregate summaries only. The current "RAG with approved store-data skills" invites "where is the vector search over products?" (review F-08, R3, R5). |
| S2 | §2.2 Product Functions, Cashier Functions → Sales Transactions | "Records walk-in and manually entered online sales from a single recording page. Online sales require the source platform (Facebook, TikTok or Messenger) and the customer's name, contact number and delivery address. After recording, the Cashier prints or downloads the receipt. The Cashier may view and reprint the receipt of any recent paid sale in the store, but does not see the store's sales list or totals." | Matches Fig. 22/23 and the implemented page (slice 2). The Owner accepted store-wide receipts on 2026-12-12 (review N-03). |
| S3 | §2.2 Cashier Functions → Unpaid Items | Keep the current sentence and add: "The Cashier sees pending balances with the customer's first name and last initial only, cannot open transaction history, settled receipts or cancelled sales, and cannot edit customer details." | Matches Fig. 24 and slice 1. |
| S4 | §2.2 Store Owner Functions → Unpaid Items Management (new sentence) | "The Store Owner may cancel an unpaid sale that has no payment received (for example a returned parcel, a customer cancellation or a recording mistake). Cancelling returns each item to stock through a recorded restock adjustment, removes the sale from all sales and unpaid totals, and keeps the record under a Cancelled view with the reason, the Owner and the time. Paid sales cannot be voided or returned." | New feature (slice 3); states the explicit limit on returns. |
| S5 | §2.4.2 Online Payment Processing / Product Functions → Online Store | Replace "Facebook and TikTok" with "Facebook, TikTok and Messenger". Add: "An online order paid in full through a third party is recorded as a sale; an order paid partly or paid on delivery is recorded as an unpaid sale." | Code allows Messenger; this is the Owner's stated workflow. |
| S6 | §2.2 AI-Powered Assistant | Add the store-signals skill: "When the Owner asks why sales may be low or how the store is doing, Maanyag compares recorded sales for the elapsed days of the current Philippine month with the same days of the previous month and current stock counts, without claiming a cause." | `store_signals` exists in code but not in the SRS (review 03, "present in code"). |
| S7 | §2.2 Natural-language intent target | "varied English, Cebuano or Taglish wording" | The evaluation set tests Taglish (18 cases). |
| S8 | §3.5.3 Security (new bullets) | "A deactivated or deleted account is signed out on its next request, and the Owner's deactivation or password change ends that Cashier's stored sessions." · "New passwords need at least 10 characters with letters and numbers (and are checked against known breaches in production)." · "The assistant accepts at most 10 questions per minute and 200 per day per Owner." | Slice 0 behaviour; closes review F-02, F-07, F-12. |
| S9 | §3.5.1 Reliability, backups | Keep the requirement and add: "The backup and restore procedure is documented in `docs/deployment.md` (nightly database dump and product-photo archive, at least seven off-server copies, and a recorded isolated restore test)." | Evidence for the acceptance item. |
| S10 | New subsection under §3.2 or an appendix | A numbered requirements table: copy `docs/review/03-srs-coverage.md` (UC-00…UC-09, FR-01…FR-35, NFR-01…NFR-11), renumbering FR-35 as implemented. | The SRS has no numbered requirements, so tests cannot be traced to them. |
| S11 | Receipts (Product Functions → Sales/Unpaid, and §3.4.2 GUI) | "Receipts are titled 'Sales Record' and state 'This is not an invoice and is not valid for claiming input tax.' The system is not a BIR-registered invoicing system; registering it (Permit to Use or CAS acknowledgement) is outside the project scope." | Review R9; confirm wording with the RDO. |
| S12 | Data privacy (§3.5.3 or new §3.5.6) | "Customer name, contact number and delivery address are collected only for online delivery and unpaid-balance follow-up. The recording forms show a short notice to read to the customer. Only the Owner sees contact numbers. Customer details are cleared [N] months after the balance is settled or the order is delivered." (Fill in N.) | Review R8; not legal advice. |

## SDD

| # | Where | Suggested change |
|---|---|---|
| D1 | §3.1.5 Sales Transactions, `payment_status` | enum (`paid`, `unpaid`, `partially_paid`, **`cancelled`**). Add: "Cancelled sales are excluded from every total through a model-level scope." |
| D2 | §3.1.7 Unpaid Payments | `status` enum (`pending`, `settled`, **`cancelled`**); new nullable fields `cancelled_at` (datetime), `cancelled_by` (int, FK `tbl_users.id`), `cancel_reason` (varchar 30: `returned_to_sender`, `customer_cancelled`, `recorded_by_mistake`). |
| D3 | Inventory adjustments table | `reason_kind` values: `damaged`, `other`, **`sale_cancelled`** (system-written restock when an unpaid sale is cancelled; excluded from "non-sales adjustment" totals). |
| D4 | Product inventory revisions table | New nullable `changed_by` (int): the signed-in user who caused the revision; null for system changes. |
| D5 | Indexes (data design) | `tbl_sales_transactions(transaction_date)`, `(payment_status, transaction_date)`; `tbl_products(status, deleted_at)`, `(collection_date)`; `tbl_unpaid_payments(status)`. |
| D6 | §3.1.8 AI-Assistant Logs (Table 9.0) | Either mark it "Reserved; not written by the current version. Saved chats are stored in `tbl_assistant_conversations` and `tbl_assistant_messages` (30-day retention)", or remove it and document those two tables. |
| D7 | §3.1.9 AI Embeddings | "`embedding_model` stores the model name plus the request version (for example `gemini-embedding-001#task-v2`); vectors made by an older request shape are treated as stale and re-embedded. The task type (`RETRIEVAL_DOCUMENT` / `RETRIEVAL_QUERY`) is sent at the top level of the REST request." |
| D8 | Class diagram, Unpaid Transactions | Add `UnpaidPaymentService::cancel()` and `UnpaidPaymentController::cancel()`; add the Owner-only route `PATCH /unpaid-transactions/{transaction}/cancel`. |
| D9 | Class diagram, Sales Transactions / User Management | `RoleMiddleware` also rejects inactive accounts; `CashierController` ends a Cashier's sessions on deactivation, password change and deletion. |
| D10 | Sequence diagram, Cashier sale | After "Record Transaction", show the return to the recording page with Print/Download Receipt (no sales list). |

## SPMP (testing section)

| # | Suggested text |
|---|---|
| P1 | "Automated tests: PHPUnit feature tests run on every change (921 at the end of the review follow-up). They include a route-by-role matrix that fails if any new route is not given an access level, paid-sale integrity tests (stock deduction, oversell, archived products, duplicate lines, rollback), unpaid payment and cancellation tests, and account-security tests." |
| P2 | "Assistant evaluation: `php artisan assistant:eval` replays a reviewed set of fictional questions (259 cases in English, Cebuano and Taglish, including 20 prompt-injection cases and 21 privacy canaries). Results are reported per category with Wilson 95% confidence intervals (see `docs/review/06-assistant-eval-results.md`)." |
| P3 | "Concurrency: SQLite test runs cannot prove row locking. A run against MySQL 8.4 (or MariaDB 10.11+) is required before acceptance." |
| P4 | "Deployment acceptance: follow `docs/deployment.md`, including one recorded restore test." |

## Added 2026-12-14: Settings, sign-in changes and logout

Not yet in the Word files. Drafts for the team to paste in.

| # | Where | Suggested text |
|---|---|---|
| S13 | SRS §2.2, Profile (both roles), Fig. 9 | "Each user may change personal settings: theme (Light, Dark, or Device, which follows the phone or computer's own setting), text size, fewer animations, and the list of devices where the account is logged in, with an option to log out the other devices after entering the current password. The Store Owner may also choose the period Reports opens on and may delete all saved chats." |
| S14 | SRS §2.2, Store Owner functions | "On the same Settings page, the Store Owner may set store-wide choices: the low-stock alert number filled in on new products, and the closing message on receipts. Cashiers do not see these and cannot change them." |
| S15 | SRS §3.5.3 Security | "Changing one's own email or password requires the current password and a six-digit code sent to the current email (a new email address also receives its own code). A code works for 10 minutes and up to five tries. The change logs out the account's other devices. Resetting a forgotten password logs the account out everywhere." |
| S16 | SRS §3.4.2 GUI | "Logging out and leaving a form with unsaved entries ask for confirmation first." |
| D11 | SDD data design, `tbl_users` | New nullable JSON field `preferences`: personal settings; null means the defaults. |
| D12 | SDD data design, new table `tbl_store_settings` | `id` (int, PK), `setting_key` (varchar 60, unique), `setting_value` (varchar 255, nullable), `updated_by` (int, FK `tbl_users.id`), `created_at`, `updated_at`. |
| D13 | SDD class diagram, Profile | Add `SettingsController`, `StoreSettingsService`, `AccountSessionService` and the `StoreSetting` model. Screen: Settings (both roles), with the store-wide fields shown only to the Owner. |
| P5 | SPMP testing | Update the automated test total to the latest run (1,032 on 2026-12-14). |
| S17 | SRS §2.2, Profile (both roles), Fig. 9 | "Each user may add, replace or remove their own profile photo (JPG, PNG or WEBP, up to 2 MB). The photo is framed as a square, shown in the menu and on the profile, and shown to the Store Owner in Cashier management. Any other information inside the original file, such as its location, is not kept." |
| D14 | SDD data design, `tbl_users.profile_image`; class diagram, Profile | Holds the path of the photo, or is empty. Add `ProfilePhotoController` and `ProfilePhotoService`. Photos are stored in `storage/app/public/profiles`, which the backup already covers. |
| S18 | SRS Profile, both roles | The profile shows the photo, name and role on a cloth header, with the contact details in one strip below it. The Store Owner can edit their own name, phone, address, photo, email and password. A Cashier can edit only their own phone, address, photo and password; the Store Owner changes a Cashier's name or email in Cashier management. Phone is for contact only. |
