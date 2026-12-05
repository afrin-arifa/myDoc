# AGENTS.md — Guide for AI coding agents

This file tells an AI agent (Claude, Codex, Cursor, Copilot, Gemini …) everything it needs to work on myDoc
safely. Read it fully before changing code. Human-oriented docs are in [README.md](README.md) and
[docs/](docs/README.md).

## 1. What this project is

myDoc is a multi-doctor appointment booking web app for Bangladesh (Asia/Dhaka time, BDT, Bangladeshi mobile
numbers). Roles: **patient**, **doctor**, **assistant** (Doctor Assistant, front-desk staff for one or more
doctors) and **admin**. Server-rendered Laravel + Blade; no API, no SPA.

| | |
|---|---|
| PHP | 8.5 (`php` / `php8.5`) |
| Framework | Laravel 13 |
| DB | MySQL 8 (dev/prod, session time zone `+06:00`); SQLite in-memory for tests |
| Front end | Blade + Blade components, Bootstrap 5.3, Font Awesome 7, Vite 8 |
| Tests | PHPUnit 12 feature tests (`tests/Feature`) |
| Formatting | Laravel Pint |
| Queue / cache / sessions | database |
| External | SMTP, BulkSMSBD (SMS), Google Calendar API |

## 2. Read before you code

| Need | File |
|---|---|
| Product scope & glossary | [docs/PRD.md](docs/PRD.md) |
| Design decisions, locks, status machines | [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) |
| Tables and columns | [docs/DATABASE_SCHEMA.md](docs/DATABASE_SCHEMA.md) |
| Permissions | [docs/ROLES_AND_PERMISSIONS.md](docs/ROLES_AND_PERMISSIONS.md) |
| Business rules | [docs/FEATURES.md](docs/FEATURES.md) |
| Routes | [docs/ROUTES.md](docs/ROUTES.md) or `php artisan route:list --except-vendor` |
| Env, queue, scheduler, deploy | [docs/OPERATIONS.md](docs/OPERATIONS.md) |
| Tests | [docs/TESTING.md](docs/TESTING.md) |
| Backlog | [docs/TASKS.md](docs/TASKS.md) |

## 3. Commands

```bash
composer run dev                              # server + queue + scheduler + logs + Vite
php artisan test --compact                    # full suite (814 tests)
php artisan test --compact --filter=Name      # narrow run
vendor/bin/pint --dirty --format agent        # format changed PHP (required after PHP edits)
npm run build                                 # rebuild assets (needed if a view change "does not show")
php artisan route:list --except-vendor
php artisan migrate --pretend                 # preview migrations
php artisan make:<thing> --no-interaction     # create files the Laravel way
```

## 4. Where code goes

```
app/Services/          ALL business logic. One public method per use case, wrapped in DB::transaction.
app/Http/Controllers/  Thin: Form Request -> resolve doctor context -> call a service -> redirect/view.
  Admin/ Doctor/ Assistant/ Auth/   Doctor controllers also serve /assistant/doctors/{doctorProfile}/...
app/Http/Requests/     Validation + authorize(), grouped by area.
app/Policies/          Per-model authorization.
app/Models/            Eloquent; constants for statuses/labels; scopes; HasUrlKey for URL codes.
app/Jobs/              SendAppointmentNotification, SyncAppointmentToGoogleCalendar, OfferSlotToWaitlist.
app/Console/Commands/  mydoc:* commands; schedule in routes/console.php.
resources/views/       admin/ doctor/ assistant/ patient/ doctors/ auth/ emails/ + components/.
database/migrations/   Additive only.
tests/Feature/         One test class per feature area.
```

Before creating anything, look at a sibling file and copy its structure, naming and style. Reuse existing Blade
components in `resources/views/components/` before writing new markup.

## 5. Rules you must not break

### Data and safety
1. **Never** run `migrate:fresh`, `migrate:refresh`, `db:wipe` or destructive SQL against the MySQL database.
   Tests use SQLite automatically.
2. **Never edit an applied migration.** Add a new one. It must also run on SQLite (see existing migrations that
   branch on `DB::getDriverName()`; SQLite table rebuilds can drop the `users.role` CHECK — restore it).
3. Never commit `.env`, API keys, tokens or real patient data.
4. Do not add or upgrade dependencies (composer/npm) without the user's approval.
5. Do not create new top-level folders without approval.

### Access control
6. Every new page/action needs: route middleware (`auth`, `role:...`, and `works-for-doctor` for assistant
   workspace routes) **and** a policy or `DoctorAccess` check **and** a service-level ownership re-check.
   Hiding a link is not access control.
7. Never take a doctor id, user id or role from request input. The doctor context comes from the signed-in
   doctor's own profile or the route-bound `{doctorProfile}` (`DoctorWorkspace`). Use `DoctorAccess` abilities;
   if you add an ability, update `DOCTOR_ABILITIES` / `ASSISTANT_ABILITIES` and
   [docs/ROLES_AND_PERMISSIONS.md](docs/ROLES_AND_PERMISSIONS.md).
8. Doctors see only their own patients and data. Assistants see only assigned, active doctors. Admins never act
   inside a doctor workspace.

### Concurrency and integrity
9. State changes run in a single `DB::transaction` with row locks, and statuses are **re-checked after locking**.
   Lock order: appointment → patient → slot(s); schedule: doctor profile (`DoctorProfile::lockForScheduling`) →
   availability → slots; waiting list: slot → offer → entry.
10. Free a slot only through `AppointmentSlotRelease::release()`.
11. Do not remove the generated unique columns `appointments.active_slot_id` and `waitlist_offers.pending_slot_id`;
    they are the database guard against double booking/offers.

### Privacy
12. Emails, SMS and Google Calendar events must never contain notes, cancellation reasons, symptoms, documents or
    medical details. Calendar events never contain patient names or contacts.
13. `appointments.cancellation_reason` is staff-only.
14. Audit events go only through `DoctorWorkspaceEventService::record()` inside the transaction, with keys from
    `CONTEXT_KEYS` only.
15. Files (documents, photos) live on the private disk and are streamed only by authorized controller actions.

### Notifications
16. Record notifications with `AppointmentNotificationService` inside the transaction (ledger row in
    `appointment_notifications`); the job sends after commit. Never send appointment mail/SMS directly.
17. Invitation and password-reset emails are sent immediately (not queued) so raw tokens never enter `jobs`.

### Money
18a. Payment amounts always come from the appointment's stored `consultation_fee`, never from input. All payment
     changes go through `PaymentService`.
18b. Never trust a payment gateway callback. An online payment becomes paid only after the gateway's validation API
     confirms transaction id, amount and currency. The callback routes run without session/CSRF on purpose.
18c. Tests must use `FakePaymentGateway`; the container forces the `none` driver in tests.

### URLs
18. Generate links with `route()` and pass models (not ids) so `HasUrlKey` codes / doctor slugs are used.

## 6. Coding conventions

- PHP 8 constructor property promotion; no empty constructors.
- Explicit return types and parameter types everywhere.
- Always use curly braces for control structures.
- PHPDoc blocks (with array shapes) over inline comments; inline comments only for genuinely tricky logic.
- Enum keys in TitleCase. Descriptive names (`isAcceptingPatients`, not `accepting()`).
- Validation in Form Requests, not controllers.
- Eager-load to avoid N+1; prefer grouped counts in dashboards.
- Use `config()` (never `env()`) outside config files. Booking/waitlist limits are in `config/booking.php`.
- Times: app time zone `Asia/Dhaka`; datetimes stored in local time.
- UI text is plain English, short and friendly; assistant pages say "for Dr X".

## 7. Testing

- Create tests with `php artisan make:test --phpunit NameTest` (feature test).
- Method names: `test_snake_case_sentence`. Use factories and existing helper patterns from sibling tests.
- For every permission change, test both the allowed and the refused case.
- Run the narrowest tests first, then the full suite. Don't write ad-hoc verification scripts when a test can
  prove it.
- Mail, queue and SMS must be faked; tests never send anything real.

## 8. Definition of done

- [ ] Feature tests added/updated and passing (`php artisan test --compact`).
- [ ] `vendor/bin/pint --dirty --format agent` run.
- [ ] `npm run build` succeeds if views/assets changed.
- [ ] Matching file in `docs/` updated (schema, routes, features, permissions, tasks).
- [ ] No secrets, no destructive DB commands, no new dependencies without approval.
- [ ] Commit messages: short imperative summary line describing the user-visible change
      (e.g. "Let doctors choose the visit length for each availability window").
