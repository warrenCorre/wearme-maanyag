# 08 — Feature gap research (2026-12-14)

What comparable shop systems and current guidelines offer, compared with what this app does today. Everything here is a **proposal**. Nothing in this file has been built, and P0–P2 items change business rules, stored data or the approved documents, so each needs the Owner's yes first.

**How it was checked.** The "Today" lines come from the code and the running app on 2026-12-14. Sources marked **(read)** were opened and read. Sources marked **(summary)** were seen only as a search summary or a partly loaded page, so check them before quoting them in the defense.

**Levels.** P0: settle before real customers' data or real sales depend on it. P1: a real gap in daily work. P2: useful, can wait. P3: optional, probably after the project.

**Effort.** S: up to half a day. M: 1–2 days. L: more than 2 days.

## Summary

| ID | Gap | Level | Effort | Needs |
|---|---|---|---|---|
| G-01 | Automatic off-computer backups and the scheduler on the real host | P0 | S | The host |
| G-02 | Customer details are promised to be cleared, but nothing clears them | P0 | S–M | Owner picks the number of months |
| G-03 | No way to undo a paid sale or a wrong payment | P1 | M–L | Business rule, database, SRS and SDD |
| G-04 | Activity is recorded, but there is no page to read it | P1 | S–M | SRS and SDD |
| G-05 | Password reset emails need a real mail account | P1 | S | Mail credentials |
| G-06 | No payment method on a sale, so no end-of-day cash check | P2 | M | Business rule, database |
| G-07 | No guided stock count | P2 | M | SRS and SDD |
| G-08 | No discount on a sale | P2 | M | Business rule, database, receipts |
| G-09 | Receipts: no search on the Cashier's page, separate templates | P2 | S–M | — |
| G-10 | No item cost, so no profit figure | P2 | M | Business rule, database |
| G-11 | Low stock is shown only inside the app | P3 | S | G-05 first |
| G-12 | No barcode or tag printing | P3 | M | Printer and scanner |
| G-13 | No second step at Owner login | P3 | M | SRS |

## What is already in good shape

- **Accounts:** two roles, with a test that fails if a route has no access level. Deactivating a Cashier ends their sessions ([ASVS 5.0, 7.4.2](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x16-V7-Session-Management.md) (read)).
- **Sign-in changes (new today):** a new password needs the current one ([ASVS 5.0, 6.2.3](https://github.com/OWASP/ASVS/blob/master/5.0/en/0x15-V6-Authentication.md) (read)). Other devices are signed out, and people can see and end their own sessions (ASVS 7.4.3 and 7.5.2).
- **Stock safety:** stock is locked while a sale is saved, and parallel sales of the last unit never oversold in the MySQL test.
- **Confirmations (new today):** logout, unsaved work and permanent deletions ask first; routine saves do not. This follows [Nielsen Norman Group](https://www.nngroup.com/articles/confirmation-dialog/) (read): ask too often and people stop reading the question.
- **Reports:** four periods, PDF and Excel export, and stock adjustment history.

## P0 — before real use

### G-01 Automatic backups and the scheduler

- **Today:** `docs/deployment.md` explains a nightly backup and the cron entry, and one local restore worked on 2026-12-13. Nothing runs by itself yet: backups so far were made by hand, on the same computer.
- **Missing:** the nightly job and the scheduler on the real host, a copy somewhere else, and a restore test there.
- **Why it matters:** one broken laptop loses the store's records. Without the scheduler, Maanyag's daily snapshots stop and old chats are never deleted.
- **Recommendation:** follow the runbook on the host and keep at least seven nightly copies, one of them off the machine. CISA advises three copies and regular restore tests ([Back up business data](https://www.cisa.gov/back-business-data) (read)).
- **Benefit:** a lost computer costs a day of work, not the business. It is also an SRS acceptance item (§3.5.1).
- **Risk:** backups hold customer details, so protect and encrypt them.
- **Documents:** none; record the result in `docs/deployment.md`.

### G-02 Clearing customer details

- **Today:** the unpaid-sale form tells the Cashier to say "we clear them after the balance is settled and no longer needed". No code clears anything.
- **Missing:** a period, and a job that applies it.
- **Why it matters:** the app makes a promise to customers that it does not keep. Philippine law says personal data may be kept only as long as its purpose needs ([RA 10173, Section 11(e)](https://www.privacy.gov.ph/data-privacy-act/) (summary)).
- **Recommendation:** the Owner picks a number of months. A scheduled job then clears the name, contact number and address from settled, delivered and cancelled sales older than that. The sale, its items and its totals stay. Start with a report-only run.
- **Benefit:** less private data to lose, and a true statement on the form.
- **Risk:** clearing cannot be undone, and tax or bookkeeping rules may need some records longer. Ask an adviser before turning it on.
- **Documents:** SRS §3.5 (wording S12 already drafted), SDD data design.

## P1 — daily work

### G-03 Undo a paid sale or a wrong payment

- **Today:** the Owner can cancel an **unpaid** sale with no payment. A paid sale, a partly paid sale or a mistyped payment cannot be corrected. Staff would have to adjust stock by hand, and the sales total would stay wrong.
- **Missing:** "return or void this sale", full or by item, and "reverse this payment".
- **Why it matters:** customers change their minds and cashiers mistype. Today the books cannot be made right.
- **Others:** [Square](https://squareup.com/help/us/en/article/5060) (read) offers full, partial and itemized refunds and asks for a reason. [Shopify POS](https://changelog.shopify.com/posts/cancel-orders-and-void-transactions-on-pos) (read) allows cancelling a completed order within 15 minutes, with manager approval for staff who lack permission.
- **Recommendation:** Owner only, with a required reason. Write a **new return record** linked to the sale, and never edit or delete the original. The Owner chooses whether each item goes back to stock. Show returns as their own line in reports. Start with whole-sale returns and payment reversal, then add single items.
- **Benefit:** correct sales, stock and cash figures.
- **Risks:** it touches sales totals, reports, exports, the Dashboard and Maanyag's figures together, so it needs careful tests. Decide how a return counts: on the day of the return (recommended) or on the day of the sale.
- **Documents:** SRS use cases and §2.2, SDD tables and class diagram, SPMP test list.

### G-04 Activity history page

- **Today:** edits, payments, account changes and, from today, store settings are saved in `tbl_store_activity_events` with who and when. The only way to see them is to ask Maanyag about today, and she shows the last five.
- **Missing:** an Owner page with dates, the person and the action.
- **Why it matters:** with more than one person at the counter, "who changed this?" needs an answer.
- **Others:** [Shopify POS](https://help.shopify.com/en/manual/sell-in-person/shopify-pos/staff-management/pos-activity-log) (read) lists voids, refunds and similar actions by staff member and keeps them for a year. OWASP says a log should record when, where, who and what, and lists changes to user accounts as worth logging ([Logging Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html) (read)).
- **Recommendation:** a read-only page with filters for date, person and type, using the data that already exists. Link each row to its product or sale. Show no customer details.
- **Benefit:** accountability at low cost, and strong evidence for the defense.
- **Risks:** low. It shows that something was edited, not the old and new values; add those later only for prices and stock numbers.
- **Documents:** SRS §2.2 (Owner functions), SDD interface design.

### G-05 Password reset email

- **Today:** the forgot-password pages work, but a real mail account must be set on the host (earlier finding F-24). Changing your own email or password in My profile now also needs it, because a code is emailed first.
- **Why it matters:** an Owner who forgets the password cannot get back in without a developer, and until mail works nobody can change their own email or password.
- **Recommendation:** set up one mail account on the host and test one reset from a phone.
- **Risk:** keep the mail password only in the host's `.env`.

## P2 — useful, can wait

### G-06 Payment method and end-of-day cash check

- **Today:** a sale has a total and a paid or unpaid status. It does not say whether the money was cash, GCash or a bank transfer.
- **Others:** Shopify's guidance is to compare counted cash with the expected amount at closing, and to count **before** seeing the expected figure ([Balancing a cash drawer](https://www.shopify.com/blog/balancing-a-cash-drawer) (read)).
- **Recommendation:** first add a payment method to sales and to unpaid payments. If that is used well, add a simple day close: expected cash, counted cash, difference, note.
- **Risks:** older sales have no method and must read "Not recorded". One more choice per sale slows the counter, so make Cash the default.
- **Documents:** SRS, SDD.

### G-07 Guided stock count

- **Today:** stock is corrected one product at a time with a reason.
- **Others:** [Loyverse](https://help.loyverse.com/help/how-work-inventory-count) (read) lists items, takes counted numbers and updates the stock of the counted items once confirmed.
- **Recommendation:** choose a category, type the counts, review the differences, confirm. Save each difference as a normal stock adjustment with the reason "Stock count".
- **Risk:** a sale during the count must not be overwritten. Apply the difference, not the typed number, and warn if stock moved.

### G-08 Discount on a sale

- **Today:** every item sells at its saved price. To give a lower price, the Owner has to edit the product, which changes it for everyone.
- **Why it may matter:** bargaining and marking down slow stock are common in second-hand retail. This is our judgement about the shop, so **ask the Owner how often it happens** before building.
- **Recommendation:** an Owner-set limit and one peso discount per sale, shown on the receipt and in reports.
- **Risk:** it changes how totals are computed everywhere.

### G-09 Receipts

- **Today:** Receipt Generation lists the latest 25 paid sales with no search, so a Cashier cannot find an older one. There are separate templates for the paid, unpaid and PDF receipts.
- **Recommendation:** add a search by receipt number, build all receipts from one template, and keep the store's usual paper width in Store settings.
- **Also:** tax wording is not settled. Our receipts say they are not an invoice. Secondary sources say e-invoicing for covered taxpayers is due by 31 December 2026 and that micro taxpayers are exempt ([Sovos](https://sovos.com/vat/tax-rules/philippines-e-invoicing/) (summary)). The store should ask its Revenue District Office which group it belongs to. This app is not a registered invoicing system.

### G-10 Item cost and profit

- **Today:** reports show sales, not profit, because items have no cost.
- **Others:** [Square](https://squareup.com/help/us/en/article/8522) (summary) reports cost, profit and margin, and leaves items without a cost out of those figures.
- **Recommendation:** only if the Owner knows the cost per item. Thrift stock is often bought by the bale, so a cost per collection date may fit better.
- **Risk:** cost is sensitive. Hide it from Cashiers, and decide separately whether Maanyag may use it.

## P3 — optional

- **G-11 Low-stock email.** Loyverse emails the owner once a day when items run low ([help page](https://help.loyverse.com/help/low-stocks) (read in part)). The SRS says alerts appear inside the app and not by email, so this would change the SRS. The Dashboard, the menu badge and Maanyag already show low stock. One-of-a-kind pieces are also *meant* to sell out, so many alerts would be noise.
- **G-12 Barcode tags.** Guides for thrift shops suggest unique tags for valuable pieces and category tags for the rest ([Shopify](https://www.shopify.com/blog/thrift-store-inventory-management) (summary)). It needs a label printer and a scanner.
- **G-13 Second step at Owner login.** Good practice for an account that sees customer contacts. Current-password checks, login limits and device sign-out already lower the risk.

## Not recommended for this project

Loyalty points, several branches, online checkout, payroll, supplier orders and gift cards. Common in commercial systems, but the SRS does not ask for them, and each adds data to protect and screens to maintain.

## Maanyag

**What is good:** Gemini chooses from a closed list of read-only tools, Laravel checks the request and computes every figure, customer details are screened before anything leaves the computer, and 259 fictional test questions exist.

**An honest problem.** To get fast answers when Gemini was slow or failing, a local path was added (`AssistantQuickIntentParser`, `AssistantQuickAnswerService`, `AssistantQuickReplyWriter`: about 2,200 lines). It recognizes questions with long lists of English, Cebuano and Taglish phrases. It is safe, because any unknown word sends the question to Gemini. It is still a phrase list, and the SRS says understanding should not depend on exact phrases. It will keep growing if nothing changes.

| Option | Good | Bad |
|---|---|---|
| A. Keep adding phrases | Fast; works when Gemini is down | Never finished; against the SRS's direction |
| **B. Freeze it (recommended now)** | No more growth; speed stays | Unusual wording still waits for Gemini |
| C. Let one small Gemini call choose the tool, and keep only a tiny local fallback | Understands free wording; less code | Every question needs the network; must be measured first |

**Recommendation:** choose B today. After the defense, measure C against the current setup with `php artisan assistant:eval` for correctness, speed and failures per language. Switch only if C is at least as correct.

**Smaller items:**
- The main service is 2,210 lines and there are two pipelines (F-23).
- The privacy filter reads every sale on each question (F-28).
- The Cebuano and Taglish wording has not been read by a native speaker.

## Suggested order

1. G-01 and G-05 on the real host.
2. G-02, once the Owner gives the number of months.
3. G-04: small, safe and useful for the defense.
4. G-03, as two slices: whole-sale return with payment reversal, then single items.
5. G-09, then ask the Owner about G-06, G-08 and G-10 together, because all three change how a sale is recorded.
