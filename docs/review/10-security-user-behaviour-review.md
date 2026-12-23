# 10 — Security and user-behaviour review (report only)

Date: 2026-12-23. Code reviewed at `87ade7f`; nothing was changed during the review. **Status: all six findings were fixed the same day and are live since `1b5a8bb`.** The "Seen" parts describe the app before the fixes. The live check was from outside, without signing in, so recording a sale there was not tested. This checks the app again after the 71 commits since the 2026-12-11 re-review (`07-re-review.md`): refunds, password reset, email codes, records backup, Maanyag report files, idle logout, Settings.

**How:** code reading of every route, controller and service; `composer audit` / `npm audit`; the live public pages (read only); and live request tests as a guest, two Cashiers and two Owners on a throwaway copy of the fictional check database (`wearme_maanyag_review`), with three servers running at once so "same moment" clicks are real. Fictional data only. The real-Gemini privacy check stays the Owner's to run on `:8000` per `AGENTS.md`.

## Findings, worst first

### A-01 — A retried or double-submitted sale is recorded twice · Medium · CONFIRMED · **FIXED 2026-12-23** (`SaleFormGuard`, `RepeatedSaleTest`)
- **Seen:** the same paid-sale request sent twice, back to back, created **two** sale rows and deducted stock **twice** (stock 3→1, sale rows +2). Unpaid-sale creation is the same.
- **Why:** sale creation has no server-side idempotency. The only guard is client JavaScript (`guardDoubleSubmit`), which does nothing when the connection drops and the Cashier presses Save again, when two tabs are open, or for any replayed request.
- **Impact:** double revenue counted and double stock removed for one real sale. In a sales system this is the most important gap here.
- **Note:** refunds and payments are **not** affected — they are protected by their stale-total / stale-balance checks (a concurrent triple refund gave 302 + 422 + 422).
- **Fix idea (later):** a one-time form token per recording page, or a short "same cashier + same items + same total within N seconds" guard inside the sale transaction.

### A-02 — Four unusual inputs cause a 500 error page instead of a polite message · Medium · CONFIRMED · **FIXED 2026-12-23** (`SaleLineChecks`, `InputBoundsAndRevisionActorTest`; the login one with A-05)
No data leaks (production runs with debug off, so only a generic 500 shows), but a panel tester can trip these, and one is easy to hit by accident.
1. **Login with the password sent as a list** (`password[]=`) → 500, but only when the email has an account. See A-05.
2. **Product description over ~64 KB** → SQL "data too long" 500. The `description` field has **no maximum length** in validation (the column is TEXT = 65,535 bytes). Easiest one to hit.
3. **Selling a product priced near the ₱99,999,999.99 maximum, quantity 2+** → the total passes `decimal(10,2)` and the insert fails → 500. Unrealistic price, but the product form allows it.
4. **Refund with `expected_total=1e999`** → "float INF cannot be cast to int" 500.
- **Fix idea (later):** add `max:5000` (or similar) to `description`; validate the login/refund fields are scalars and finite; cap price so quantity can't overflow the money column.

### A-03 — Package security advisories are back · Medium · CONFIRMED · **FIXED 2026-12-23** (both audits report none)
- `composer audit`: **29 advisories across 8 packages** (mostly `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mime`). `npm audit`: **1 high** (`es-toolkit` template injection).
- These were clean on 2026-12-11 (F-03); the CVEs are newer. Most do not apply to this app's setup, but the signed-URL one (`UriSigner`, used by Maanyag's PDF links) and the multipart `FileBag` one are worth closing.
- **Fix idea (later):** `composer update` within constraints and `npm audit fix`, then re-run both, the week of the defense. (Laravel 13.46→13.49 is available.)

### A-04 — A price change while a sale form is open is applied silently · Low · CONFIRMED · **FIXED 2026-12-23** (`SaleLineChecks`, `ChangedPriceTest`)
- The Owner changed a price (₱650→₱900) while a Cashier had the recording page open. On Save the sale used ₱900, with **no notice** that the price had changed since the form loaded. The customer may have been quoted the old price.
- Rare (the Owner seldom edits a price mid-sale), and the server using the current price is otherwise correct.

### A-05 — Login can reveal which emails have accounts · Medium · CONFIRMED · **FIXED 2026-12-23** (`LoginPrivacyTest`)
- **Seen:** a password sent as a list gives a 500 for an email with an account and a normal redirect for any other. Twelve such requests in a row were never limited, because the crash comes before the attempt is counted.
- **Also seen:** a wrong password took about 290 ms for an existing email and about 48 ms for an unknown one, because an unknown email skips the password check.
- **Impact:** a stranger can learn the sign-in emails. It does not let them in.
- **Fix idea (later):** require the password to be a string, and do the same amount of work for unknown emails.

### A-06 — Pages on the live site have no browser safety headers · Medium · CONFIRMED · **FIXED 2026-12-23** (`SecurityHeaders`, `SecurityHeadersTest`; seen on the live site)
- **Seen:** `/login` on the live site sends no `X-Frame-Options`, `Content-Security-Policy`, `X-Content-Type-Options`, `Strict-Transport-Security` or `Referrer-Policy`. Another site could show it inside a frame. `docs/deployment.md` asks for these headers, but nothing in the app sets them.
- **Fix idea (later):** set them in one small middleware.

### Minor notes (not findings)
- Login throttling is per **email + IP**. 40 different emails from one address were all allowed, because each pair is its own counter. For a two-account store this is low risk, but there is no per-IP cap.
- While an Owner's login is locked (5 wrong tries), the **real** Owner is also blocked for 60 s from the same address. Standard, minor.

## What was tried and held up (confirmed solid)

- **Roles:** every Owner-only route returns 403 to a Cashier; every Owner-only action (refund, cancel, backup, adjust, Cashier management, email change) is 403. History, settled receipts and the Cancelled tab are Owner-only.
- **CSRF:** every write is protected (it even blocked a replay with a stale token).
- **No escalation:** a Cashier cannot set `role`, rename themselves, change their own email, spoof `recorded_by`, or write store-wide settings — all ignored or rejected.
- **Sale integrity:** price, total and recorder come from the database; injected `unit_price`, `total_amount`, `recorded_by` are ignored. Bad quantity (negative, zero, decimal, text, over-stock, duplicate product, unlisted platform) is all rejected.
- **Concurrency:** two Cashiers buying the last unit → one succeeds, one gets a clear error; no overselling. A concurrent triple refund of one sale → only one goes through.
- **Deactivation:** a Cashier deactivated mid-sale loses the session at once and cannot save.
- **Password / email change:** current password required; the code is tied to its purpose and session; reusing it from another tab is rejected; a password code cannot be used for an email change; it stops after 5 wrong tries; the stored password never changed under any of these attempts.
- **Forgot password:** the link is single-use, tied to its own email (it cannot reset another account). After a reset, every signed-in device of that account is logged out.
- **Sessions:** logout invalidates the cookie; signed-in pages are sent `no-cache, private`.
- **Photo upload:** every image is redrawn through GD into a 512-px WebP, which strips location data and defuses the Symfony multipart advisory; a PHP file renamed `.png`, an SVG with script, and fake file-entry tricks were all rejected or harmlessly re-encoded.
- **Public URLs:** `/.env`, `/storage`, `/telescope`, `/_ignition`, `/composer.json` all 404; cookies are secure + httponly + samesite (secure and httponly on the session cookie). Safety headers were missing: see A-06.
- **Files:** Excel cells are written as explicit text, so a product named `=1+1` cannot run as a formula; a product name with `<script>` shows escaped on every page. dompdf has PHP and remote access off with a chroot.
- **Maanyag:** Owner-only; refuses "who owes the most" and customer-detail questions in English and Cebuano; refuses local prompt-injection attempts; rate-limited to 10/min and 200/day.

## Still the Owner's to run (per the rules)
- The **live-Gemini** privacy check on `:8000` with fictional prompts (this review looked only at the replies, not at what was sent). Gemini sharing was on during the test, so the fictional questions may have reached Gemini.
- Printing a receipt on real 58 mm / 80 mm paper.

## Corrections (same day)
The first version of this report had errors. It said an extreme stock adjustment was accepted; the limit works and the request was refused. It said the live pages have safety headers; they do not. It left out A-05, and said Gemini was off during the Maanyag test.

**Not proven here:** whether a forged `Host` header can change a reset link (the test received no email; `StoreEmailTest` covers the production setting), and whether the reply to "How are my unpaid sales?" named a customer (the automatic check matched the word "DEMO", which product names also contain).
