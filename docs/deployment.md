# Deployment, scheduler and backup runbook

This covers SRS §3.5.1 (backups and a verified restore), §3.5.2 (restoring service) and §3.5.3 (HTTPS, debugging off, protected secrets). Commands assume a Linux host with PHP 8.3+, Composer, Node, MySQL 8.x (or MariaDB 10.11+) and a web server pointing at `public/`.

## 1. First deployment

1. Clone the repository and install dependencies:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   ```
2. Copy `.env.production.example` to `.env`, fill in every blank, then:
   ```bash
   php artisan key:generate
   php artisan migrate --force
   php artisan storage:link
   ```
3. Create the first Store Owner account with a strong, unique password. **Do not run `UserSeeder` or the demo seeders in production**: they create demo accounts and fictional records.
4. Cache configuration and routes:
   ```bash
   php artisan optimize
   ```
5. Check the result: `php artisan about` must show **Environment: production** and **Debug Mode: OFF**.

### Production checklist

| Check | Expected |
|---|---|
| HTTPS | Certificate installed; HTTP redirects to HTTPS |
| `APP_DEBUG` | `false` (errors show the branded error pages, no stack traces) |
| `SESSION_SECURE_COOKIE`, `SESSION_ENCRYPT` | `true` |
| `LOG_STACK` / `LOG_LEVEL` | `daily` / `warning` |
| Mail | Real SMTP or Resend (Gmail steps are in `.env.production.example`); **Settings > Store email > Test** must arrive in the Owner's inbox. `APP_URL` must be the real address, because emailed links use it |
| Writable folders | Only `storage/` and `bootstrap/cache/` writable by the web server |
| Secrets | `.env` readable only by the app user; never committed |
| Behind a proxy or load balancer | Configure trusted proxies so the login limiter sees real client IPs |
| Security headers (web server) | `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`; add HSTS once HTTPS is stable |
| Gemini switches | Off unless the Owner has approved each one |
| Dependencies | `composer audit` and `npm audit` report no advisories |

## 2. Scheduler (required)

Maanyag's daily store snapshot runs at 00:05 Philippine time, and saved chats older than 30 days are pruned at 00:20. Without the scheduler, historical answers stop updating and old chats are never deleted. Add one cron entry for the app user:

```cron
* * * * * cd /path/to/wearme-maanyag && php artisan schedule:run >> /dev/null 2>&1
```

Check it with `php artisan schedule:list`. The next morning, ask Maanyag about yesterday's inventory: the answer should be marked as from a final snapshot. No queue worker is needed; the app dispatches no queued jobs.

## 3. Backups

Back up **both** the database and the uploaded product photos (`storage/app/public`).

Nightly script, for example `/usr/local/bin/wearme-backup.sh`:

```bash
#!/usr/bin/env bash
set -euo pipefail
STAMP=$(date +%F)
DEST=/var/backups/wearme
mkdir -p "$DEST"
mysqldump --single-transaction --routines --no-tablespaces -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" | gzip > "$DEST/db-$STAMP.sql.gz"
tar -czf "$DEST/photos-$STAMP.tar.gz" -C /path/to/wearme-maanyag/storage/app public
find "$DEST" -type f -mtime +14 -delete
```

Cron: `30 1 * * * /usr/local/bin/wearme-backup.sh`. Keep at least the last 7 daily copies **off the server** (for example, synced to cloud storage the Owner controls). Read database credentials from a protected file, not the command line, on shared hosts.

Local development (XAMPP on Windows) equivalent:

```powershell
& "C:\xampp\mysql\bin\mysqldump.exe" -uroot --single-transaction --routines wearme_maanyag_db > "storage\app\private\backups\wearme_maanyag_db-$(Get-Date -Format yyyy-MM-dd).sql"
```

`storage/app/private` is ignored by Git, so local dumps never get committed.

## 4. Restore (verify before acceptance)

SRS §3.5.1 requires one restore to be tested in an isolated environment before Owner acceptance. Record the date, the backup file used and the result.

```bash
mysql -u root -p -e "CREATE DATABASE wearme_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
gunzip -c /var/backups/wearme/db-YYYY-MM-DD.sql.gz | mysql -u root -p wearme_restore_test
mkdir -p /tmp/restore-photos && tar -xzf /var/backups/wearme/photos-YYYY-MM-DD.tar.gz -C /tmp/restore-photos
```

Then point a copy of the app at `wearme_restore_test` (set `DB_DATABASE` in a separate `.env`). Confirm that you can sign in, that the latest sale is present, and that product photos load. Delete the test database afterwards.

| Restore test | Date | Backup file | Result | Checked by |
|---|---|---|---|---|
| 1 | 2026-12-13 | `wearme_maanyag_db-2026-12-13.sql` and `photos-2026-12-13.tar.gz` (local XAMPP, MariaDB 10.4) | **Pass.** All 25 tables match the live database in row count and `CHECKSUM TABLE`; the 4 restored photo files are byte-identical; signed in as the Owner on a copy pointed at `wearme_restore_test` (check-only password set on that copy); the latest sale (`WM-DEMO2-SETTLED`, 2026-12-04) is listed; all 10 product photos load. Test database deleted afterwards. | Claude (agent), browser in the foreground at 1440×900; Owner sign-off pending |
| 2 | | Repeat on the real host once it is set up | | |

### MySQL compatibility check

| Check | Date | Server | Result | Checked by |
|---|---|---|---|---|
| 1 | 2026-12-13 | MySQL Community 8.0.46 (throwaway instance on port 3307, default strict `sql_mode` incl. `ONLY_FULL_GROUP_BY`) | **Pass.** Full suite 929/929 after three test-only fixes (two test sale numbers were longer than the 20-character column, which SQLite does not enforce; one test assumed JSON key order, which MySQL normalises). The 2026-12-13 MariaDB dump imported without errors, and all 27 migrations show as run. Owner sign-in worked and all 14 Owner pages returned 200. Sales reports (daily, weekly, monthly, yearly), quantities sold and stock were identical to MariaDB. Instance and data deleted afterwards. | Claude (agent), browser in the foreground at 1440×900; Owner sign-off pending |
| 2 | 2026-12-13 | MySQL Community 8.0.46 (throwaway instance, copy of the 2026-12-13 data) | **Pass, last-unit concurrency.** Separate PHP processes called the real sale services at the same instant: 2 paid sales on a 1-unit product gave 1 sale and 1 refusal; 10 paid sales on a 3-unit product gave exactly 3 sales and 7 refusals; 1 paid + 1 unpaid sale on a 1-unit product gave 1 sale and 1 refusal. Each refusal read "Not enough stock … Available quantity: 0."; the refused calls took longer because they waited on the row lock. Stock ended at 0 for every product and units sold equalled the starting stock, so nothing was oversold. Two-tab browser check: both tabs held the last unit of a product, tab 1 recorded the sale, and tab 2 was refused with the same message. Instance and data deleted afterwards. | Claude (agent), browser in the foreground at 1440×900; Owner sign-off pending |
| 3 | | Repeat on the host's MySQL version (8.4 LTS recommended) | | |

To repeat: run `php artisan test` with `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE` (an empty scratch database), `DB_USERNAME` and `DB_PASSWORD` set in the environment. `phpunit.xml` does not force SQLite, so these values win.

## 5. Restoring service after an interruption

1. Put the app in maintenance mode: `php artisan down`.
2. Restore the latest good database dump and photo archive (section 4, into the live database).
3. Run `php artisan migrate --force` (safe; it applies only missing migrations), then `php artisan optimize`.
4. Bring the app back: `php artisan up`. Sign in and check today's sales and the unpaid list.
