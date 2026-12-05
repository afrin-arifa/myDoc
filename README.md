# myDoc

**Doctor appointment booking for patients, doctors, front-desk assistants and administrators.**

myDoc lets many doctors run their practice on one site. Patients find a doctor, see open times at each chamber
and book. Doctors and their assistants manage weekly hours, confirm requests, book for walk-in patients and see
their patients' medical documents. Admins onboard doctors and keep the platform running. Patients get an email
(and optional SMS) for every change, and doctors can sync confirmed visits to Google Calendar.

Built for Bangladesh: Asia/Dhaka time, BDT fees, Bangladeshi mobile numbers.

| | |
|---|---|
| **Stack** | PHP 8.5 · Laravel 13 · MySQL 8 · Blade · Bootstrap 5.3 · Vite 8 |
| **Background** | Database queue + Laravel scheduler |
| **Integrations** | SMTP email · BulkSMSBD SMS · Google Calendar · SSLCommerz payments (optional) |
| **Tests** | PHPUnit 12, 830 feature tests on in-memory SQLite |

---

## Features

- **Doctor directory** — search and filter by specialty; profiles with fees, qualifications, chambers and open times.
- **Online booking** — patients book open slots; requests are confirmed by the clinic; double booking is
  impossible (database-enforced).
- **Appointment lifecycle** — confirm, reject, reschedule, cancel (with a staff-only reason), complete;
  unconfirmed requests expire automatically.
- **Schedules** — multiple chambers, weekly hours with a visit length per window, slot generation with preview,
  block/unblock.
- **Follow-ups and fees** — follow-up bookings linked to the original visit; the fee at booking time is stored.
- **Waiting list** — patients wait for a time; freed slots are held and offered automatically.
- **Doctor Assistants** — front-desk staff work in one or more doctors' workspaces with limited rights.
- **Staff-created patients** — accounts with a one-time password, or walk-in records without email.
- **Medical records** — patients (and assistants) upload PDFs and images; doctors see records of their own
  patients; full access log.
- **Prescriptions** — each doctor's own letterhead (or their pre-printed pad), a fast writer with quick doses, templates,
  "copy last prescription" and a medicine dropdown from each doctor's own medicine list; drafts, final versions and revisions; Bangla dose instructions;
  print or save as PDF; patients are told when it is ready.
- **Payments** — record fees paid at the counter (cash, bKash, Nagad, card, bank), optional online payment through
  SSLCommerz, money receipts, refunds and daily collection reports.
- **Patient IDs** — every patient has a permanent number like `P-10458`.
- **Announcements** — doctors post notices that their patients see on the dashboard.
- **Notifications** — reliable email and opt-in SMS with retry and an admin delivery-issues page; SMS reminders.
- **Google Calendar** — doctors sync confirmed appointments to their own calendar (no patient details).
- **Security** — no guest access, role middleware + policies + per-doctor data isolation, private file storage,
  rate limiting, security headers, URLs without database ids.

## Who uses it

| Role | Gets an account by | Works in |
|---|---|---|
| Patient | Registering at `/register`, or from clinic staff | `/patient/...`, `/doctors` |
| Doctor | Admin invitation email | `/doctor/...` |
| Doctor Assistant | Admin invitation email + assignment to doctors | `/assistant/...` |
| Admin | `php artisan mydoc:admin` | `/admin/...` |

Full permission matrix: [docs/ROLES_AND_PERMISSIONS.md](docs/ROLES_AND_PERMISSIONS.md).

---

## Quick start (local)

**Requirements:** PHP 8.5 (`pdo_mysql`, `pdo_sqlite`, `mbstring`, `fileinfo`), Composer, Node.js + npm, MySQL 8.

```bash
git clone https://github.com/afrin-arifa/myDoc.git
cd myDoc
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Create an empty MySQL database named `mydoc` and set `DB_USERNAME` / `DB_PASSWORD` in `.env`. Then:

```bash
php artisan migrate
php artisan db:seed --class=DemoUsersSeeder
npm run build
composer run dev
```

Open http://127.0.0.1:8000.

`composer run dev` starts the web server, queue worker, scheduler, log viewer and Vite together. The queue worker
matters: **emails, SMS and calendar updates are only sent while it runs.**

### Demo accounts

`DemoUsersSeeder` creates a demo admin, demo doctors with profiles and specialties, and demo patients. Their emails
and the shared demo password are at the top of
[database/seeders/DemoUsersSeeder.php](database/seeders/DemoUsersSeeder.php). **Local use only.**

To create a real admin instead: `php artisan mydoc:admin`.

### Emails in development

`.env.example` uses `MAIL_MAILER=log`, so every email — including doctor/assistant invitation links and
password-reset links — is written to `storage/logs/laravel.log`. Copy links from there.

---

## How to use it

### As an admin
1. **Specialties** — add the specialties doctors can choose.
2. **Doctors → Add doctor** — the doctor receives an invitation link (valid 72 h), sets a password and completes
   their profile.
3. **Doctor assistants → Add assistant** — they receive an invitation link; then assign them to one or more doctors.
4. Monitor **Appointments**, **Prescriptions**, **Payments** (including payments that need review), **Medical
   documents**, **Waiting lists** and **Notification delivery issues**.

### As a doctor (or assistant in the doctor's workspace)
1. **Schedule → Locations** — add each chamber.
2. **Schedule → Weekly availability** — add windows (day, time, location, visit length).
3. **Schedule → Generate slots** — preview and create bookable times.
4. **Appointments** — confirm or reject requests, reschedule, cancel (reason required), book for a patient
   (existing, new account, or walk-in). Doctors complete visits.
5. **Payment** on the appointment page — record what the patient paid; **Payments** shows the day's collection.
6. Doctors: **Write prescription** on a confirmed or completed appointment, then **Finalise** and **Print**. Set up
   your letterhead once under **Prescription pad**.
7. **Patients / Medical records / Announcements / Waiting list** as needed.
8. Doctors only: **Profile** (bio, fees, photo) and **Account settings** (SMS, Google Calendar).

### As a patient
1. **Find a doctor** → choose a chamber and time → confirm.
2. Wait for the clinic to confirm (you get an email/SMS). Cancel up to 24 h before if needed.
3. No suitable time? **Join the waiting list**.
4. Pay online from the appointment page (when the clinic has enabled it) and print your receipt.
5. View and print your prescription from the appointment page once the doctor finalises it.
6. Upload reports under **Medical records**; read **Notices** from your doctors.
7. Turn on SMS in **My profile** (Bangladeshi mobile number required).

---

## Running tests

```bash
php artisan test --compact
php artisan test --compact --filter=WaitlistTest
vendor/bin/pint --dirty --format agent
```

Tests use in-memory SQLite and fakes for mail, queue and SMS; they never touch MySQL or send anything. See
[docs/TESTING.md](docs/TESTING.md).

## Deploying

Short version: MySQL 8 with `DB_TIMEZONE=+06:00`, `QUEUE_CONNECTION=database` with a supervised `queue:work`,
the `schedule:run` cron entry, a shared `CACHE_STORE`, real SMTP, HTTPS, and `migrate --pretend` then `migrate`
before the code goes live. **Never run `migrate:fresh`, `migrate:refresh` or `db:wipe` on real data.**

Full checklist, Supervisor config, SMS and Google Calendar setup: [docs/OPERATIONS.md](docs/OPERATIONS.md).

---

## Documentation

| Document | Contents |
|---|---|
| [docs/PRD.md](docs/PRD.md) | Product requirements, scope, glossary |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Stack, folders, request flow, design decisions, status machines |
| [docs/DATABASE_SCHEMA.md](docs/DATABASE_SCHEMA.md) | All tables, columns, indexes, ER diagram |
| [docs/ROLES_AND_PERMISSIONS.md](docs/ROLES_AND_PERMISSIONS.md) | Who can do what |
| [docs/FEATURES.md](docs/FEATURES.md) | Business rules per feature |
| [docs/ROUTES.md](docs/ROUTES.md) | Every route |
| [docs/OPERATIONS.md](docs/OPERATIONS.md) | Setup, env vars, queue, scheduler, SMS, Google, deployment |
| [docs/TESTING.md](docs/TESTING.md) | Running and writing tests |
| [docs/TASKS.md](docs/TASKS.md) | Done, known limitations, backlog |
| [CLAUDE.md](CLAUDE.md) / [AGENTS.md](AGENTS.md) | Instructions for AI coding agents |

## Project layout

```
app/Services/      business logic (booking, schedule, waitlist, documents, notifications, SMS, calendar)
app/Http/          controllers (Admin/, Doctor/, Assistant/, Auth/), middleware, form requests
app/Models/        Eloquent models
app/Policies/      authorization
database/          migrations, factories, seeders
resources/views/   Blade pages and components
routes/web.php     all routes        routes/console.php   scheduler
tests/Feature/     feature tests
docs/              project documentation
```

## Security

Report vulnerabilities privately to the repository owner rather than in a public issue. Never commit `.env`,
API keys or real patient data.

## License

No license file is included; all rights reserved by the project owner.
