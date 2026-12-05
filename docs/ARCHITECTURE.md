# Architecture

## 1. Stack

| Layer | Technology |
|---|---|
| Language | PHP 8.5 |
| Framework | Laravel 13 (`laravel/framework ^13.17`) |
| Database | MySQL 8 in development and production (session time zone `+06:00`); SQLite in-memory for tests |
| Views | Blade templates and Blade components, server-rendered. No SPA framework, no API. |
| CSS / JS | Bootstrap 5.3, Font Awesome 7, one `resources/js/app.js`, one `resources/css/app.css`, built by Vite 8 |
| Queue | Laravel database queue (`jobs`, `failed_jobs`) |
| Cache / locks | Database cache store (`cache`, `cache_locks`) |
| Sessions | Database (`sessions`) |
| Files | Private `local` disk (`storage/app/private`) |
| External | SMTP mail, BulkSMSBD (SMS), Google Calendar API (`google/apiclient`, Calendar + OAuth2 services only) |
| Dev tooling | Laravel Boost (MCP), Pint, PHPUnit 12, Pail |

## 2. Directory map

```
app/
  Console/Commands/     mydoc:* artisan commands (admin creation, scheduled jobs, timezone report)
  Events/ Listeners/    AppointmentSlotReleased -> OfferReleasedSlotToWaitlist
  Http/
    Controllers/        Thin controllers, grouped by area: Admin/, Doctor/, Assistant/, Auth/, plus patient & shared
    Middleware/         role, works-for-doctor, password-change gate, security headers, numbered-URL redirect
    Requests/           Form Requests (validation + authorize) grouped by area
  Jobs/                 SendAppointmentNotification, SyncAppointmentToGoogleCalendar, OfferSlotToWaitlist
  Models/               Eloquent models; Concerns/HasUrlKey for letter-code URLs
  Notifications/        Mail notifications (appointment + account)
  Policies/             Per-model authorization
  Rules/                BangladeshiMobileNumber
  Services/             All business logic (booking, schedule, waitlist, documents, notifications, SMS, calendar)
    Sms/                SmsGateway interface + BulkSMSBD / log / null / fake drivers
config/
  booking.php           Booking limits, waiting-list timings, remote-consultation switch
  sms.php               SMS driver and provider settings
  services.php          Google Calendar OAuth settings
database/
  migrations/           Additive migrations (never rewrite applied ones)
  factories/ seeders/   UserFactory etc.; DemoUsersSeeder for local demo data
resources/views/
  layouts/app.blade.php Single layout (sidebar for staff, top bar for patients; Profile/Account and Settings live only in the account menu under the user's name)
  components/           Reusable Blade components (ui, forms, appointments, doctors, ...)
  admin/ doctor/ assistant/ patient/ doctors/ auth/ emails/ errors/
routes/
  web.php               All HTTP routes
  console.php           Scheduler
tests/Feature/          ~80 feature test classes (the main test suite)
```

## 3. Request flow

```
Browser
  -> web middleware group
       AddSecurityHeaders        X-Frame-Options DENY, nosniff, Referrer-Policy
       RedirectNumberedUrls      /appointments/123 -> /appointments/bcdfghj (GET, after the page authorizes)
       EnsurePasswordIsChanged   users with a one-time password may only reach /set-password or log out
       AuthenticateSession       other sessions die when the password changes
  -> route middleware
       auth
       role:patient|doctor|assistant|admin   (EnsureUserHasRole; also refuses deactivated accounts)
       works-for-doctor                       (assistant workspace only; checks the live assignment)
  -> Form Request (validate + authorize)
  -> Controller (thin)
  -> Policy check ($this->authorize / Gate)
  -> Service (transaction, row locks, re-checks ownership, writes audit event + notification ledger rows)
  -> after commit: queued jobs (email/SMS, Google Calendar), events (slot released -> waitlist)
  -> Blade view
```

Rule of thumb: **controllers never hold business rules**. A controller validates through a Form Request,
resolves the doctor context and calls one service method.

## 4. Key design decisions

### 4.1 Actor vs. doctor context
`App\Services\DoctorWorkspace` separates **who acts** (the signed-in user) from **whose workspace** is used (a
`DoctorProfile`). A doctor's context is their own profile. An assistant's context comes only from the
route-bound `{doctorProfile}` in `/assistant/doctors/{doctorProfile}/...`. A doctor id is never taken from a form
field.

`App\Services\DoctorAccess` decides every permission from the database on each call:
`DOCTOR_ABILITIES` and `ASSISTANT_ABILITIES` list what each may do. See
[ROLES_AND_PERMISSIONS.md](ROLES_AND_PERMISSIONS.md).

The doctor controllers serve both areas: the same `Doctor\DoctorAppointmentController` handles
`/doctor/appointments/...` and `/assistant/doctors/{doctorProfile}/appointments/...`; views switch wording via the
workspace.

### 4.2 Booking integrity
- `appointments.active_slot_id` is a **generated column**: the slot id while the appointment is
  booked/confirmed/completed, `NULL` when cancelled/rejected/expired. It has a **unique index**, so the database
  itself refuses a second active appointment on a slot.
- `appointment_slots (doctor_profile_id, starts_at)` is unique, so slot generation cannot create duplicates.
- `waitlist_offers.pending_slot_id` (generated, unique) allows one pending offer per slot.
- Lock order everywhere: **appointment → patient → slot(s)**; for schedule changes: **doctor profile →
  availability → slots** (`DoctorProfile::lockForScheduling`). Waiting list: **slot → offer → entry**.
- Statuses are re-checked after the lock is taken, so double clicks and concurrent staff actions change a record
  at most once.

### 4.3 One place per concern
| Concern | Single owner |
|---|---|
| Making a slot bookable again | `AppointmentSlotRelease::release()` (dispatches `AppointmentSlotReleased` after commit) |
| Writing workspace audit events | `DoctorWorkspaceEventService` (allow-listed context keys only) |
| Recording notifications | `AppointmentNotificationService` (writes ledger rows in the same transaction) |
| Patient booking limits | `PatientAppointmentRules` |
| Doctor/assistant permissions | `DoctorAccess` |
| Fee for a new appointment | `ConsultationFee` |
| Photo storage | `PhotoStorage` (+ `DoctorPhotoStorage`, `UserPhotoStorage`) |

### 4.4 Notifications: ledger + job
A state change writes rows to `appointment_notifications` (one per channel, recipient and transition) **inside
the transaction**. After commit a `SendAppointmentNotification` job claims the row atomically
(`pending → sending`), sends and marks it `sent`. A unique key
`(appointment_id, channel, type, transition_key)` makes duplicates impossible. A scheduled command re-queues rows
stuck in `pending`. Details in [OPERATIONS.md](OPERATIONS.md#notifications).

### 4.5 URLs without ids
Models using `Concerns\HasUrlKey` show a 7-letter consonant code (e.g. `/patient/appointments/kxmbtqz`) computed
from the id (not stored, not secret). Doctor profiles use a unique `slug` (`/doctors/maya-bennett`). Numeric URLs
still resolve and `RedirectNumberedUrls` redirects GET pages to the code URL **after** the page is authorized, so a
refusal never leaks the new address.

### 4.6 Files
Medical documents and photos are on the private disk under random names and are only streamed by authorized
controller actions with `nosniff`, `no-store` and a restrictive CSP. Uploaded files are checked by real content
type and extension. There is no GD extension, so images are validated but not re-encoded.

### 4.7 Time
`config/app.php` time zone is `Asia/Dhaka`; MySQL session time zone is `+06:00` (`DB_TIMEZONE`). Datetimes are
stored in local time. `php artisan mydoc:timezone-report` checks the settings (read-only).

## 5. Background work

| Mechanism | What |
|---|---|
| Queue jobs | `SendAppointmentNotification` (email + SMS, 45 s, back-off 1/5/15/30 min, 5 delivery failures), `SyncAppointmentToGoogleCalendar` (60 s), `OfferSlotToWaitlist` |
| Events | `AppointmentSlotReleased` → `OfferReleasedSlotToWaitlist` |
| Scheduler (`routes/console.php`) | `mydoc:expire-pending-appointments` (1 min), `mydoc:queue-appointment-reminders` (5 min), `mydoc:requeue-pending-notifications` (15 min), `mydoc:reconcile-google-calendar` (hourly), `mydoc:process-waitlist` (1 min). All `onOneServer()->withoutOverlapping(n)`. |
| Immediate (not queued) | Invitation and password-reset emails, so raw tokens never land in the `jobs` table. Password-reset emails are sent after the response to avoid a timing side channel. |

## 6. Domain model (overview)

```
User (role: patient | doctor | assistant | admin)
 ├─ 1:1  DoctorProfile (doctor only)
 │        ├─ N:M Specialty           (doctor_specialty)
 │        ├─ 1:N DoctorLocation
 │        ├─ 1:N DoctorAvailability  ── location
 │        ├─ 1:N AppointmentSlot     ── location
 │        │        └─ 1:N Appointment ── patient (User), follow_up_of (Appointment)
 │        │                 ├─ 1:N AppointmentNotification
 │        │                 ├─ 1:N AppointmentRescheduleHistory
 │        │                 └─ 1:1 AppointmentGoogleCalendarEvent
 │        ├─ 1:1 GoogleCalendarConnection
 │        ├─ N:M User(assistant)     (doctor_assistant) + AssistantAssignmentEvent
 │        ├─ 1:N DoctorAnnouncement  (+ dismissals)
 │        ├─ 1:N WaitlistEntry ── 1:N WaitlistOffer ── slot
 │        └─ 1:N DoctorWorkspaceEvent (audit)
 └─ 1:N  MedicalDocument (patient) ── 1:N MedicalDocumentEvent
```

Full column list: [DATABASE_SCHEMA.md](DATABASE_SCHEMA.md).

## 7. Status machines

**Appointment** (`appointments.status`)

```
          patient/staff books
                 │
                 ▼
             booked ──(staff rejects)──────────► rejected
     (pending)   │ ──(start time passes)────────► expired
                 │ ──(patient/staff cancels)────► cancelled
         (staff confirms)
                 ▼
            confirmed ──(cancel)────────────────► cancelled
                 │ (doctor starts → completes)
                 ▼
            completed
```
Reschedule keeps the status and moves the appointment to another slot. A `booked` request whose slot has started
is **shown** as expired at once, even before the expiry command runs.

**Slot** (`appointment_slots.status`): `available ⇄ booked`, `available ⇄ blocked`, `available ⇄ held`
(waiting-list offer).

**Waiting-list entry**: `waiting → offered → booked`; `offered → waiting` (declined/expired offer);
`→ paused` after 2 unanswered offers; `→ cancelled` (left) or `expired` (dates passed).

**Waiting-list offer**: `pending → accepted | declined | expired | withdrawn`.

**Notification**: `pending → sending → sent`; failures `failed → exhausted` (email) or
`unconfirmed | undelivered | exhausted` (SMS); `skipped` when no longer relevant.
