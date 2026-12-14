# 09 — Plan for the next full system review

Written 2026-12-14, for approval. The review itself changes no code. It checks the app again from the start, so it must not rely on the earlier reports being right.

**Compare against:** the 39 findings in `01-findings.md`, the re-review in `07-re-review.md`, the gaps in `08-feature-gap-research.md`, and the three Word documents as they stand on the day.

**Where:** a copy of the database for anything that writes, MySQL 8 for the final test run, and `http://127.0.0.1:8000` for reading screens. Fictional customers only.

**What each finding must contain:** an ID, where it is (file or screen), the steps to see it, what should happen, how bad it is (P0–P3), and the evidence. Each is marked confirmed, probable or not reproduced. Anything not checked is listed as not checked.

## The slices

| Slice | Covers | Main work | Done when |
|---|---|---|---|
| R0 Baseline | Everything | Record the commit, versions, full test run, `composer audit`, `npm audit`, build, Pint. List routes, tables, scheduled jobs and settings. | All results are saved with the date. Any failure is a finding, not skipped. |
| R1 Requirements | SRS, SDD, SPMP, functions | Trace every SRS statement to a screen, its code and a test. Compare tables and diagrams with the real database. | Each requirement is marked met, partly met, missing or different, with evidence. No "met" without a test or a recorded check. |
| R2 Data and money | Database design, business logic | Check keys, limits, rounding, time zone edges and locks. Recompute totals with separate SQL and compare them with the Dashboard, Reports, exports and Maanyag. | Every total matches to the centavo for at least five periods, including a month edge and a cancelled sale. Parallel sales of the last unit never oversell on MySQL. |
| R3 Access and security | Sign-in, roles, validation, privacy | Try every route as a guest, Cashier, Owner and deactivated user. Try other people's records, extra form fields, scripts in text, wrong files and expired links. Check the new current-password rule and device sign-out. | No route gives more than its role allows. Every high-risk check has a test. Customer details appear only where the SRS allows. |
| R4 Daily work | End-to-end use, errors and edge cases | As each role, do a full shop day: add stock, sell, sell online, unpaid sale, part payment, full payment, cancel, receipt, report, archive. Then break things: double-click, go back, two tabs, lost connection, expired session, empty shop, very long names. | Each step is recorded with its result. No error loses typed work or saves half a record. |
| R5 Screens | Consistency, small screens, accessibility | Every page at 375, 768, 1024, 1366, 1440 and 1920 wide, with normal and large text. Keyboard only, then a screen reader on five main pages. Contrast, focus, labels, reduced motion. Print on 58 mm and 80 mm paper. | Nothing scrolls sideways. All main tasks work by keyboard. Text meets WCAG 2.2 AA contrast. The Dashboard looks the same as the approved one. |
| R6 Maanyag | Assistant and retrieval | Run the fictional question set in groups, English, Cebuano and Taglish apart. Include tricks, private data, follow-ups, vague questions and Gemini being down. Compare figures with R2. Measure how many answers come from the local phrase list, and how long each kind takes. | Every store figure equals the database figure. No private detail leaves the computer. Results show counts and 95% ranges per group, and failures are listed. A native speaker has read the Cebuano and Taglish replies. |
| R7 Speed and reliability | Performance, deployment | Fill a copy with two years of fictional sales. Measure page times and query counts on a slow laptop. Follow `docs/deployment.md` word for word on a clean host, then restore a backup there. | Main pages answer in under one second on the test laptop, or the slow ones are findings. The restore works and is written down. The scheduler runs overnight. |
| R8 Code and tests | Maintainability, test coverage | Find the largest classes, duplicate logic, unused tables and untested branches. Break five important rules on purpose and see whether a test fails. | Each broken rule is caught by a test, or the missing test is a finding. |
| R9 Report and defense | Documents, readiness | Write findings, a requirements table, a roadmap, the demo script, and questions the panel may ask with honest answers. | The Owner can read the summary in ten minutes. Every claim points to evidence. |

## Order and effort

R0 comes first. R1, R2 and R3 come next, because they can change what the rest should check. R4 to R8 can then go in any order, and R9 is last. Expect about six to eight working days. R6 may take longer, because Gemini limits how many questions can be asked per minute.

## Known items to check first

| Item | Slice |
|---|---|
| The privacy note promises clearing customer details, but nothing does it (G-02) | R3 |
| Paid sales and wrong payments cannot be undone (G-03) | R1, R4 |
| Two people saving the same second could get the same transaction number (F-26) | R2 |
| The privacy filter reads every sale on each question (F-28) | R6, R7 |
| Receipt Generation shows only the latest 25 sales (G-09) | R4 |
| Two Maanyag pipelines and a 2,210-line class (F-23) | R8 |
| The local phrase list against the SRS's wording on exact phrases | R1, R6 |
| Settings, device sign-out and the new logout question are new | R3, R4, R5 |
| Receipts have never been printed on real paper | R5 |

## Roadmap after the review

| Step | Work | Accepted when |
|---|---|---|
| 1 | Fix every P0 | Each has a test or a recorded check, and the full suite passes |
| 2 | Host setup: backups, scheduler, mail (G-01, G-05) | One restore and one password reset are recorded on the host |
| 3 | Customer-detail clearing (G-02) | A report-only run matches expectations, then one real run is checked on a copy |
| 4 | Activity history page (G-04) | The Owner can answer "who changed this, and when?" without help |
| 5 | Returns and payment reversal (G-03) | Stock, sales, reports, exports and Maanyag agree before and after a return |
| 6 | Remaining P1, then the chosen P2 items | Agreed one by one with the Owner |
| 7 | Update the three Word documents and rehearse the defense | Documents match the app, and the demo runs twice without a fault |

**Decisions needed from the Owner:** the number of months to keep customer details, whether a return counts on the day of the return or of the sale, which host will be used, and the tax office's answer on receipt wording.
