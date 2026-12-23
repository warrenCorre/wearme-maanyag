<div align="center">

# Wear Me Maanyag

**Intelligent Inventory and Sales Management System with AI-Powered Assistant for Wear Me Maanyag Thrift Store**

A web application for one thrift store: inventory, sales, refunds, receipts, unpaid balances, reports, and an Owner-only AI assistant.

![Status](https://img.shields.io/badge/status-active%20development-f59e0b)
![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.x-4479A1?logo=mysql&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4.x-06B6D4?logo=tailwindcss&logoColor=white)

</div>

> **Project status:** Active development. Sharing with Google Gemini is off in a new installation; the Store Owner's approval is needed before it is turned on. See [AI assistant](#ai-assistant).

## Contents

- [Overview](#overview)
- [Roles and access](#roles-and-access)
- [Features](#features)
- [AI assistant](#ai-assistant)
- [Tech stack](#tech-stack)
- [Architecture](#architecture)
- [Project structure](#project-structure)
- [Getting started](#getting-started)
- [Environment variables](#environment-variables)
- [Testing](#testing)
- [Security and data handling](#security-and-data-handling)
- [Known limitations](#known-limitations)
- [Project documentation](#project-documentation)

## Overview

Wear Me Maanyag replaces the paper records of a single thrift store. Products, stock, walk-in and online sales, unpaid balances, refunds, receipts and reports are kept in one place, so every total comes from the same records.

There are two roles:

- **Store Owner**: runs the store, sees all totals and reports, manages products and Cashier accounts, and uses the AI assistant.
- **Cashier**: records sales and payments and prepares receipts, without seeing the store's totals.

The assistant is called **Maanyag**. It reads store records to answer questions and make report files. It cannot add, change or delete store records.

## Roles and access

| Capability | Store Owner | Cashier |
| --- | :---: | :---: |
| Dashboard | Yes | No |
| Products, categories and stock adjustments | Yes | No |
| Record paid sales | Yes, plus the full sales list | Yes, on the recording page only |
| Refund items of a paid sale | Yes | No |
| Receipts of paid sales | View, print, download | Print, download |
| Record unpaid sales and payments | Yes | Yes, with short customer names |
| Unpaid sale history, customer details, cancelling | Yes | No |
| Reports and exports | Yes | No |
| Cashier accounts | Yes | No |
| Maanyag Assistant | Yes | No |
| Store settings and records backup | Yes | No |
| Own profile, photo and password | Yes | Yes |
| Activity page: who did what, and when | Yes | No |

Every route is assigned to a role, and a test fails when a new one is not. A deactivated account is signed out on its next request.

## Features

### Inventory

- Products with a code, name, category, description, collection date, price, quantity, low-stock level and photo.
- Archive and restore. Permanent removal is possible only when no sale, refund or stock adjustment refers to the product.
- Stock changes outside sales go through **Adjust Stock**, which keeps the reason, the quantities before and after, the person and the time.

### Sales and receipts

- Walk-in and online sales (Facebook, TikTok) share one inventory. Online sales are typed in by hand; the app is not connected to those platforms.
- Stock is checked and lowered in the same database transaction that saves the sale, so two people cannot sell the last piece twice.
- A form that is sent twice, for example after a lost connection, records one sale.
- If a price changed while the form was open, nothing is saved until the user has seen the new price.
- Every paid sale has a receipt to print or download. Receipts of settled unpaid sales also fit 58 mm and 80 mm paper.

### Refunds

- The Owner refunds all or some items of a paid sale, with a reason, and chooses whether they go back into stock.
- The sale keeps only what the customer kept, so every total follows. The refund stays in the history. The app records the refund; the Owner returns the money.

### Unpaid sales

- One sale has one balance. Each payment is kept in a payment history, and settled sales move to the transaction history.
- An unpaid sale with no payment yet can be cancelled. Its items return to stock and the record is kept with the reason.

### Dashboard and reports

- Today's sales, the last seven days, stock value, low stock and unpaid balances.
- Daily, weekly, monthly and yearly sales reports and an inventory report, exported as PDF or Excel.
- A records backup of one chosen month for the store's own files.

### Accounts and settings

- Password reset by email. Changing an email or password needs the current password and a six-digit code sent by email.
- A session that is not used for one hour ends, after a two-minute warning.
- Light, dark or device theme, text size and fewer animations, for each account.
- The Owner manages Cashier names, emails and access, and can have customer details on old finished sales erased automatically.
- A Policies page with the terms of use and privacy information, open to everyone.

## AI assistant

Maanyag understands English, Cebuano and Taglish.

| The Owner can ask | Example |
| --- | --- |
| Sales, stock, low stock, best sellers, unpaid totals | "How are sales this month?" |
| Advice based on store records | "What should I restock first?" |
| Report files in PDF, Excel or Word, changed by follow-up | "Make it Excel, for last month" |
| How to use the app | "How do I refund a sale?" |
| Everyday store writing and ideas | "Write a caption for denim jackets" |

Chats are saved for the Owner, can be renamed or deleted, and are erased 30 days after the last message. Report options can be saved and made again in one click.

### How an answer is made

```text
Question
  → privacy filter            private details are removed or the question stays on the server
  → quick answers             common questions are answered straight from the database, without Gemini
  → Gemini chooses a lookup   from a fixed list of read-only functions
  → Laravel runs it           checks the options, then reads the current records from MySQL
  → Gemini writes the reply   from those results only
  → figure check              every number must match the records or the chat, or the reply is rewritten or withheld
```

This is retrieval-augmented generation through function calling: facts are fetched from live records before the reply is written. Embeddings of store summaries (`tbl_ai_embeddings`) are a small supporting part, used only for questions about stock or unpaid totals on a past day.

Older question paths remain in the code. They answer the latest-unpaid-sale and past-day questions, and keep basic answers working when sharing with Gemini is off.

### What may reach Gemini

- Nothing in a new installation: every sharing switch is off by default.
- With the Owner's approval, screened questions and store totals.
- With a separate approval (`ASSISTANT_SHARE_PRODUCT_DETAILS`), also product names, categories, prices, stock and units sold.
- Never customer names, contacts or addresses, transaction numbers or single sales from the store records.
- Gemini has no access to the database and cannot run SQL.

The privacy filter recognizes patterns and known customer names. It can miss a private detail that is typed in an unusual way, so the Owner should not type customer details into the chat.

## Tech stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.3+, Laravel 13.x |
| Frontend | Blade, Tailwind CSS 4, plain JavaScript, Vite 8, Chart.js 4 |
| Database | MySQL 8 or MariaDB; in-memory SQLite for tests |
| PDF / Excel / Word | barryvdh/laravel-dompdf, maatwebsite/excel, phpoffice/phpword |
| AI | Google Gemini Interactions API |
| Testing | PHPUnit 12, Mockery |
| Formatting | Laravel Pint |

## Architecture

The application follows Laravel's MVC structure, with service classes for the business rules.

```text
Browser
  │
  ▼
routes/web.php            sign-in and role checks
  │
  ▼
Controllers               validate the form, choose the page
  │
  ▼
Services                  business rules, database transactions, locks
  │
  ▼
Eloquent models ──► MySQL
```

- `SalesTransactionService`, `UnpaidPaymentService` and `SaleRefundService` save each change as a whole or not at all.
- `SaleFormGuard` and `SaleLineChecks` stop repeated forms, changed prices and totals that are too large.
- `AssistantController` passes a question to the Assistant services. They only read store records.
- `RoleMiddleware` checks the role on every request, and `SecurityHeaders` adds the browser safety headers.

## Project structure

```text
wearme-maanyag/
├── app/
│   ├── Console/Commands/         # Daily snapshot, customer details cleanup, assistant checks
│   ├── Exports/                  # Excel report files
│   ├── Http/Controllers/         # One controller per area
│   ├── Http/Middleware/          # Role check and browser safety headers
│   ├── Models/
│   └── Services/                 # Business rules; Assistant/ holds the files of Maanyag
├── config/assistant.php          # Assistant switches and limits
├── database/migrations/          # tbl_* schema
├── docs/                         # Deployment guide and code reviews
├── resources/                    # Blade pages, styles and scripts
├── routes/web.php                # All web routes and role guards
├── routes/console.php            # Nightly tasks
└── tests/Feature/
```

### Core tables

| Table | Purpose |
| --- | --- |
| `tbl_users`, `tbl_password_reset_tokens` | Accounts and password resets |
| `tbl_categories`, `tbl_products` | Inventory |
| `tbl_inventory_adjustments`, `product_inventory_revisions` | Stock changes outside sales, and product history |
| `tbl_sales_transactions`, `tbl_sales_transaction_items` | Sales and their items |
| `tbl_unpaid_payments`, `tbl_unpaid_payment_entries` | One balance per unpaid sale, and each payment |
| `tbl_sale_refunds`, `tbl_sale_refund_items` | Refunds |
| `tbl_store_settings`, `tbl_store_activity_events` | Store settings and the activity record |
| `tbl_assistant_conversations`, `tbl_assistant_messages`, `tbl_assistant_saved_reports` | Saved chats and reports |
| `tbl_assistant_daily_snapshots`, `tbl_ai_embeddings` | Daily totals and summary embeddings |
| `tbl_ai_assistant_logs` | Reserved; the app does not write to it |

## Getting started

### Requirements

- PHP 8.3 or newer with PDO MySQL, mbstring, and the usual Laravel extensions
- Composer
- Node.js 20.19+ or 22.12+ (required by Vite 8)
- npm
- MySQL

### Installation

1. Install PHP dependencies:

   ```bash
   composer install
   ```

2. Create the environment file:

   ```bash
   cp .env.example .env
   ```

   On Windows PowerShell:

   ```powershell
   Copy-Item .env.example .env
   ```

3. Generate the application key:

   ```bash
   php artisan key:generate
   ```

4. Configure `.env` for MySQL and the store:

   ```dotenv
   APP_NAME="Wear Me Maanyag"
   APP_URL=http://localhost:8000

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=wearme_maanyag
   DB_USERNAME=your_database_user
   DB_PASSWORD=your_database_password
   ```

   `.env.example` starts with SQLite; switch it to MySQL as shown.

5. Create the database schema and seed development accounts:

   ```bash
   php artisan migrate --seed
   ```

   The seeder creates a Store Owner (`owner@wearmemaanyag.com`) and a Cashier (`cashier@wearmemaanyag.com`). Set `SEED_OWNER_PASSWORD` and `SEED_CASHIER_PASSWORD` in `.env` first, or leave them empty: the seeder then makes random passwords and shows them once in the terminal.

6. Create the public storage link for product images:

   ```bash
   php artisan storage:link
   ```

7. Install and build frontend assets:

   ```bash
   npm install
   npm run build
   ```

8. Start the application:

   ```bash
   php artisan serve
   ```

   Open `http://localhost:8000`.

For active development, `composer run dev` starts the server, the queue and Vite together.

## Environment variables

| Variable | Purpose | Notes |
| --- | --- | --- |
| `APP_NAME` | Application name | Set to `Wear Me Maanyag` |
| `APP_ENV` | Environment | `local` for development, `production` for deployment |
| `APP_KEY` | Encryption key | Generate with `php artisan key:generate` |
| `APP_URL` | Base URL | Match the local or deployed URL |
| `DB_CONNECTION` | Database driver | Set to `mysql` for this project |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | MySQL connection | Use local values; never commit them |
| `SESSION_DRIVER` | Session storage | Defaults to `database` |
| `CACHE_STORE` | Cache storage | Defaults to `database` |
| `QUEUE_CONNECTION` | Queue driver | Defaults to `database` |
| `MAIL_MAILER` | Mail transport | Defaults to `log`; configure SMTP for real password-reset emails |
| `MAIL_FROM_ADDRESS` | Sender address | Set a valid store address for production |
| `GEMINI_API_KEY` | Gemini API key | Leave blank until the Owner approves live AI use |
| `GEMINI_MODEL` | Text model | Defaults to `gemini-3.5-flash-lite` |
| `GEMINI_EMBEDDING_MODEL` | Embedding model | Defaults to `gemini-embedding-001` |
| `GEMINI_FALLBACK_MODEL` | Second text model | Used when the first one is slow or busy; may be empty |
| `GEMINI_ALLOW_CONVERSATION` | Share screened questions | `false` until the Owner approves |
| `GEMINI_ALLOW_STORE_DATA` | Share store results | `false` until the Owner approves |
| `ASSISTANT_SEND_STORE_RESULTS_TO_GEMINI` | Let Gemini word the store results | Needs the two switches above |
| `ASSISTANT_STORE_SHARING_REVIEWED` | The Owner has reviewed what is shared | Set `true` only after that review |
| `ASSISTANT_SHARE_PRODUCT_DETAILS` | Also share product names, prices and stock | Separate approval; turns on full store chats |
| `ASSISTANT_RAG_EMBEDDINGS` | Embeddings of store summaries | Needs all switches above except product details |
| `ASSISTANT_QUESTIONS_PER_MINUTE`, `ASSISTANT_QUESTIONS_PER_DAY` | Question limits for each Owner | 10 and 200 |
| `SEED_OWNER_PASSWORD`, `SEED_CASHIER_PASSWORD` | Passwords of the first accounts | Used only by the seeder; empty means random |

Never commit `.env` or real credentials. Use `.env.example` for placeholders only.

For a hosted install use `.env.production.example`, and follow [docs/deployment.md](docs/deployment.md) for the production checklist, the required scheduler cron entry, nightly backups and the restore test.

## Testing

Run the full suite:

```bash
php artisan test
```

Run the assistant tests only:

```bash
php artisan test --filter=Assistant
```

Format changed PHP files:

```bash
vendor/bin/pint --dirty
```

Notes:

- The suite has more than 1,300 tests and uses an in-memory SQLite database, so it does not need MySQL.
- Gemini replies and store data in the tests are made up.
- Row locking cannot be proven on SQLite. [docs/deployment.md](docs/deployment.md) has the test records from a real MySQL server.

## Security and data handling

- Only the login, password reset and Policies pages open without signing in.
- Roles, form values and prices are checked on the server. A price or total sent by a form is never used for the sale.
- Passwords are hashed. Five failed logins lock that email and address for 60 seconds, and a failed login does not show whether the email has an account.
- Every page is protected against cross-site requests and sends browser safety headers.
- Customer contact details are shown to the Owner only.
- `.env` is ignored by Git. No password of a first account is kept in the code.

## Known limitations

- **One store:** there are no branches and no public online shop.
- **Payments:** the app records payments. It does not collect or send money.
- **Partly paid sales:** an unpaid sale with some money received can be neither cancelled nor refunded until it is settled.
- **Receipts:** they are internal sales records ("This is not an invoice and is not valid for claiming input tax"). The app is not a BIR-registered invoicing system.
- **AI replies:** the figure check catches wrong numbers. It cannot catch every wrong description of a right number.
- **AI service:** the free tier of Gemini has limits and may use inputs to improve Google products. When it is unavailable, common questions still get an answer from the database.

## Project documentation

The project is guided by:

- **SRS** — functional and non-functional requirements.
- **SDD** — architecture, database design, and module design.
- **SPMP** — process, schedule, and testing expectations.
- **AI Assistant Implementation Plan** — assistant design and safety requirements.

These documents are kept outside this repository. They take precedence over this README when they differ. Code and security reviews are in [docs/review](docs/review).

---

<sub>Wear Me Maanyag Thrift Store — inventory and sales management with a guarded, Owner-only AI assistant.</sub>
