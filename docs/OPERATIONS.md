# Operations: Setup, Configuration, Background Work and Deployment

Contents: [Local setup](#1-local-setup) · [Environment variables](#2-environment-variables) ·
[Notifications](#notifications) · [Queue worker](#4-queue-worker) · [Scheduler](#5-scheduler) ·
[Timeouts](#6-timeouts) · [SMS](#7-sms-bulksmsbd) · [Google Calendar](#8-google-calendar) ·
[Production checklist](#9-production-checklist) · [Artisan commands](#10-artisan-commands)

On this machine PHP 8.5 is both `php` and `php8.5`. Use `php8.5` on servers where several PHP versions exist.

## 1. Local setup

Requirements: PHP 8.5 (with `pdo_mysql`, `pdo_sqlite`, `mbstring`, `fileinfo`), Composer, Node.js + npm, MySQL 8.

```bash
git clone https://github.com/afrin-arifa/myDoc.git && cd myDoc
composer install
npm install
cp .env.example .env
php artisan key:generate
# create an empty MySQL database "mydoc", then set DB_USERNAME / DB_PASSWORD in .env
php artisan migrate
php artisan db:seed --class=DemoUsersSeeder   # optional demo data, local only
php artisan mydoc:admin                       # or use the demo admin
npm run build
composer run dev                              # server + queue + scheduler + logs + Vite
```

`composer run dev` runs `php artisan dev`, which starts the web server, a queue listener, `schedule:work`, Pail
(log viewer) and Vite together. Without it, run each in its own terminal:

```bash
php artisan serve           # http://127.0.0.1:8000
php artisan queue:work      # emails, SMS, Google Calendar, waiting-list offers
php artisan schedule:work   # expiry, reminders, recovery, waiting list
npm run dev                 # Vite with hot reload
```

With `MAIL_MAILER=log` (default in `.env.example`) every email — **including invitation and password-reset
links** — is written to `storage/logs/laravel.log`. Use that to accept invitations locally.

**Demo data** (`DemoUsersSeeder`, local only): one admin, two specialties, demo doctors with profiles, and demo
patients. Accounts and the shared demo password are defined at the top of
[database/seeders/DemoUsersSeeder.php](../database/seeders/DemoUsersSeeder.php). Never run it in production.

## 2. Environment variables

Never commit `.env` or real credentials. Full list with comments: [`.env.example`](../.env.example).

| Variable | Default | Purpose |
|---|---|---|
| `APP_KEY` | – | Encrypts sessions and Google tokens. Generate once; never change in production (rotate via `APP_PREVIOUS_KEYS`). |
| `APP_URL` | `http://localhost:8000` | Used to build links in emails and the Google redirect URI |
| `APP_ENV` / `APP_DEBUG` | `local` / `true` | Production: `production` / `false` |
| `DB_CONNECTION` … `DB_PASSWORD` | mysql / `mydoc` | |
| `DB_TIMEZONE` | `+06:00` | MySQL session time zone; must match `Asia/Dhaka`. Do not change. |
| `SESSION_DRIVER` | `database` | |
| `SESSION_SECURE_COOKIE` | – | `true` in production (HTTPS) |
| `QUEUE_CONNECTION` | `database` | Never `sync` in production |
| `DB_QUEUE_RETRY_AFTER` | `90` | Must exceed the longest job timeout (60 s) |
| `CACHE_STORE` | `database` | Must be shared by all servers (scheduler + calendar locks) |
| `MAIL_*` | `log` | SMTP settings; `MAIL_TIMEOUT` 20 s |
| `SMS_DRIVER` | `none` | `none`, `log`, `bulksmsbd` |
| `SMS_SENDER_ID`, `BULKSMSBD_API_KEY`, `BULKSMSBD_BASE_URL` | – | BulkSMSBD account |
| `SMS_TIMEOUT` / `SMS_CONNECT_TIMEOUT` | 10 / 5 | Seconds |
| `SMS_REMINDER_HOURS` | `24,2` | Reminder offsets before a confirmed appointment |
| `SMS_REMINDER_WINDOW_MINUTES` | `60` | Catch-up window for late confirmations |
| `GOOGLE_CALENDAR_CLIENT_ID` / `_SECRET` / `_REDIRECT_URI` | – | OAuth web client |
| `GOOGLE_CALENDAR_TIMEOUT` / `_CONNECT_TIMEOUT` | 10 / 5 | Seconds |
| `BOOKING_REMOTE_CONSULTATIONS` | `false` | Voice/video consultations (Release 2) |
| `PAYMENT_DRIVER` | `none` | `none` (counter payments only) or `sslcommerz` |
| `SSLCOMMERZ_STORE_ID` / `SSLCOMMERZ_STORE_PASSWORD` | – | SSLCommerz store credentials |
| `SSLCOMMERZ_SANDBOX` | `true` | `false` only with live credentials |
| `PAYMENT_TIMEOUT` / `PAYMENT_CONNECT_TIMEOUT` | 15 / 5 | Seconds |
| `BOOKING_MAX_ACTIVE_APPOINTMENTS` | `3` | Per patient |
| `WAITLIST_HOLD_MINUTES` | `45` | |
| `WAITLIST_CUTOFF_MINUTES` | `30` | Offer ends this long before the slot |
| `WAITLIST_MIN_OFFER_MINUTES` | `15` | Shorter possible holds are not offered |
| `WAITLIST_MAX_ACTIVE_ENTRIES` | `3` | Per patient |
| `WAITLIST_MAX_RANGE_DAYS` | `14` | |
| `WAITLIST_PAUSE_AFTER_EXPIRED_OFFERS` | `2` | |
| `FOLLOW_UP_REMINDER_DAYS_BEFORE` | `1` | Days before the follow-up date |
| `FOLLOW_UP_REMINDER_FROM` / `FOLLOW_UP_REMINDER_UNTIL` | `09:00` / `20:00` | Hours the reminder command runs |

After changing `.env` on a server: `php artisan config:clear` (or `config:cache`).

<a id="notifications"></a>
## 3. Notifications

Nothing is delivered unless a **queue worker** is running.

### 3.1 Emails

| Event | Recipient |
|---|---|
| Patient books | Doctor ("new appointment request") and patient ("request received") |
| Doctor/assistant books for a patient | Patient |
| Confirm / reject / reschedule | Patient |
| Patient cancels | Doctor, and patient (receipt) |
| Doctor/assistant cancels | Patient ("cancelled by the clinic", link to book again) and doctor |
| Pending request expires | Patient |
| Waiting-list offer | Patient |
| Invitations, account activated, password reset | The account holder (sent immediately, not queued) |

Emails contain scheduling details only (reference, doctor, patient name, date, time, location, type, fee) — never
notes, documents, medical information or the cancellation reason. Assistants never receive appointment emails.

### 3.2 SMS (opt-in)

| Event | SMS to |
|---|---|
| Patient books | Patient and doctor |
| Staff books for a patient | Patient |
| Confirm / reject / reschedule | Patient |
| Patient cancels | Doctor |
| Staff cancels | Patient and doctor (who cancelled, never the reason) |
| Pending request expires | Patient |
| Reminder 24 h and 2 h before (confirmed only) | Patient |
| Waiting-list offer | Patient |

- Everyone starts opted out (`users.sms_notifications_enabled = 0`). Enabling requires a Bangladeshi mobile number
  (`01XXXXXXXXX`, `+8801…`, `8801…`, `008801…` accepted; stored as `8801XXXXXXXXX`).
- Content: reference, doctor name, date, time (and short location). No notes, reasons, symptoms or links.

### 3.3 Delivery ledger

Each message is one row in `appointment_notifications` written **in the same transaction** as the change, then
sent by the `SendAppointmentNotification` job.

- Status: `pending → sending → sent`. A `sent` row is never sent again.
- Email failures retry with back-off 1, 5, 15, 30 min; after **5** delivery failures → `exhausted`.
- A worker that crashed mid-send leaves `sending`; after **10 minutes** another attempt may take it over (does not
  use up delivery attempts; ceiling 15 runs).
- `skipped`: recipient deactivated, invalid address/number, SMS disabled, or the appointment changed while queued.
- SMS has no idempotency at BulkSMSBD, so anything that *might* have been sent (timeout, unreadable response,
  error 1005, unknown code, crash) becomes **`unconfirmed`** and is never re-sent. Only confirmed non-acceptance
  (connection refused, HTTP 429/503, codes 1006, 1007, 1032) is retried. Configuration errors (1002, 1003,
  1011–1031) become **`undelivered`**.
- **Admin → Notification delivery issues** (`/admin/sms-issues`) lists failed/exhausted emails and problem SMS
  with metadata only. Admins can **Retry** `exhausted` rows (conditional, idempotent, logged). `unconfirmed` and
  `undelivered` cannot be retried. `queue:retry` on an exhausted job sends nothing.

## 4. Queue worker

```bash
php8.5 artisan queue:work database --sleep=3 --max-time=3600
```

Production must run it under Supervisor or systemd. Jobs set their own tries and timeouts, so no `--tries` or
`--timeout` is needed.

```ini
[program:mydoc-worker]
command=php8.5 /path-to-myDoc/artisan queue:work database --sleep=3 --max-time=3600
directory=/path-to-myDoc
user=www-data
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=75
redirect_stderr=true
stdout_logfile=/path-to-myDoc/storage/logs/worker.log
```

After every deploy: `php8.5 artisan queue:restart`.

## 5. Scheduler

Defined in [routes/console.php](../routes/console.php).

| Command | Every | Overlap lock | Purpose |
|---|---|---|---|
| `mydoc:expire-pending-appointments` | 1 min | 10 min | Expire pending requests whose start passed; notify patient |
| `mydoc:queue-appointment-reminders` | 5 min | 15 min | Queue 24 h / 2 h reminder SMS for confirmed appointments |
| `mydoc:requeue-pending-notifications` | 15 min | 30 min | Re-queue ledger rows `pending` > 30 min with no job |
| `mydoc:reconcile-google-calendar` | hourly | 55 min | Re-sync failed/missing events, remove stale ones |
| `mydoc:process-waitlist` | 1 min | 10 min | Expire offers, end past entries, offer open times |
| `mydoc:queue-follow-up-reminders` | hourly, 09:00–20:00 | 55 min | Remind patients of an unbooked follow-up the day before |

All are `onOneServer()->withoutOverlapping(n)`. Cron entry:

```cron
* * * * * cd /path-to-myDoc && php8.5 artisan schedule:run >> /dev/null 2>&1
```

Check with `php artisan schedule:list`.

## 6. Timeouts

| Setting | Value |
|---|---|
| SMTP socket (`MAIL_TIMEOUT`) | 20 s |
| Email/SMS job | 45 s |
| SMS request (`SMS_TIMEOUT` + `SMS_CONNECT_TIMEOUT`) | 10 s + 5 s |
| Google request (`GOOGLE_CALENDAR_TIMEOUT` + connect) | 10 s + 5 s |
| Google Calendar sync job | 60 s |
| Queue `retry_after` (`DB_QUEUE_RETRY_AFTER`) | 90 s |
| Stale `sending` claim | 10 min |

Keep the order: request timeouts < job timeouts < `retry_after` < stale-claim window.

## 7. SMS (BulkSMSBD)

1. Create a BulkSMSBD account, buy a package, note the **API key** and an approved **sender id**. Use a
   non-masking sender id (masking SMS must be Bengali — error 1012 — and these messages are English).
2. If IP whitelisting is on (error 1032), whitelist the server's public IP.
3. `.env`: `SMS_DRIVER=bulksmsbd`, `SMS_SENDER_ID=…`, `BULKSMSBD_API_KEY=…`.
4. `php artisan config:clear`; keep the worker and scheduler running.

`SMS_DRIVER=none` (default): nothing is sent, rows are `skipped`. `SMS_DRIVER=log`: a redacted log line instead of
sending. Tests always use `FakeSmsGateway`.

## 8. Google Calendar

- Each doctor connects their **own** primary calendar from *Account settings* (doctors only). OAuth `state` is
  checked; tokens are stored encrypted.
- **Synced**: confirmed appointments only. Confirm creates, reschedule moves, cancel/reject/expire removes;
  completed keeps the event. Title `myDoc Appointment` + consultation type + location — never patient details.
  Event ids are derived from the appointment, so retries update the same event.
- If Google refuses the refresh token or returns 401, the connection is marked **Reconnection needed** and syncing
  stops; reconnecting resumes it. A missing calendar permission is detected and shown.
- **Disconnect** revokes the token; existing Google events are not deleted.
- `mydoc:reconcile-google-calendar` (hourly) repairs missing/failed events for appointments that have not started;
  records changed in the last 30 minutes are left to their own jobs.

**Google Cloud setup**: OAuth client type *Web application*, enable the Calendar API, consent screen scopes
`calendar.events` and `userinfo.email`, redirect URI `${APP_URL}/doctor/google-calendar/callback`. Set the three
`GOOGLE_CALENDAR_*` variables, then `config:clear`. Publish the consent screen for production (in *Testing* mode
refresh tokens expire after 7 days).

## 8a. Online payments (SSLCommerz)

1. Create a sandbox store at developer.sslcommerz.com (test cards and wallets, no real money).
2. `.env`: `PAYMENT_DRIVER=sslcommerz`, `SSLCOMMERZ_STORE_ID`, `SSLCOMMERZ_STORE_PASSWORD`, `SSLCOMMERZ_SANDBOX=true`, then
   `php artisan config:clear`.
3. In the merchant panel set the IPN URL to `${APP_URL}/payments/sslcommerz/ipn`. The success, fail and cancel URLs are
   sent with every payment (`/payments/sslcommerz/success|fail|cancel`). `APP_URL` must be the public HTTPS address.
4. Pay a confirmed appointment as a patient in the sandbox and check it shows *Paid* and has a receipt.
5. For live: SSLCommerz live credentials and `SSLCOMMERZ_SANDBOX=false`.

The callback routes run without session or CSRF by design (see FEATURES §22). Refunds are made in the merchant panel and
then marked refunded in myDoc. Payments marked *Needs review* appear on *Admin → Payments*.

## 9. Production checklist

- `APP_ENV=production`, `APP_DEBUG=false`, real `APP_URL`, stable `APP_KEY`.
- HTTPS and `SESSION_SECURE_COOKIE=true`.
- MySQL 8, `DB_TIMEZONE=+06:00`. Run `php8.5 artisan migrate --pretend`, then `migrate`, **before or with** the
  code. Never `migrate:fresh`, `migrate:refresh` or `db:wipe` on real data.
- `QUEUE_CONNECTION=database`, supervised worker, `queue:restart` after deploys.
- Scheduler cron entry and a shared `CACHE_STORE`.
- Real SMTP (`MAIL_MAILER=smtp`), never `log`.
- PHP `upload_max_filesize = 12M`, `post_max_size = 16M` (and web server body size) for 10 MB documents.
- Optional: SMS, Google Calendar and SSLCommerz settings (§7, §8, §8a).
- After deploying: `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`,
  `php8.5 artisan migrate --force`, `config:cache`, `route:cache`, `view:cache`, `queue:restart`.
- Create the first admin: `php8.5 artisan mydoc:admin`.
- Health check: `GET /up`.

## 10. Artisan commands

| Command | Purpose |
|---|---|
| `mydoc:admin` | Create an administrator interactively |
| `mydoc:expire-pending-appointments` | Scheduled (see §5) |
| `mydoc:queue-appointment-reminders` | Scheduled |
| `mydoc:requeue-pending-notifications` | Scheduled |
| `mydoc:reconcile-google-calendar` | Scheduled |
| `mydoc:process-waitlist` | Scheduled |
| `mydoc:queue-follow-up-reminders` | Scheduled |
| `mydoc:timezone-report` | Read-only report of time zone settings and how stored datetimes are read |
| `php artisan dev` | Start all local dev processes (`composer run dev`) |
