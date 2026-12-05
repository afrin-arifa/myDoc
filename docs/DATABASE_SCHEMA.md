# Database Schema

MySQL 8, database `mydoc`. Generated from the live schema (54 migration files: 3 Laravel base + 51 app, last:
`2026_12_05_155704_add_doctor_tests_and_patient_arrival`). Every table has `id BIGINT UNSIGNED` primary
key unless noted. `created_at` / `updated_at` are Laravel timestamps.

**Rules for changing the schema**
- Add a new migration (`php artisan make:migration ... --no-interaction`). Never edit a migration that has run.
- Migrations must also run on SQLite (tests). Several migrations branch on `DB::getDriverName()`; enum changes on
  SQLite drop the `role` CHECK constraint, which is why some migrations restore it.
- Never run `migrate:fresh`, `migrate:refresh` or `db:wipe` against real data.
- Inspect the live schema with the Boost `database-schema` tool.

Legend: **PK** primary key, **FK** foreign key (`→ table`, on delete), **UQ** unique index, **IX** index,
`NULL` = nullable.

---

## Entity relationships

```mermaid
erDiagram
    users ||--o| doctor_profiles : "doctor has profile"
    doctor_profiles }o--o{ specialties : doctor_specialty
    doctor_profiles ||--o{ doctor_locations : has
    doctor_profiles ||--o{ doctor_availabilities : has
    doctor_locations ||--o{ doctor_availabilities : at
    doctor_profiles ||--o{ appointment_slots : has
    doctor_locations ||--o{ appointment_slots : at
    appointment_slots ||--o{ appointments : "booked as"
    users ||--o{ appointments : "patient"
    appointments ||--o{ appointments : "follow_up_of"
    appointments ||--o{ appointment_notifications : ledger
    appointments ||--o{ appointment_reschedule_histories : history
    appointments ||--o| appointment_google_calendar_events : synced
    doctor_profiles ||--o| google_calendar_connections : connects
    doctor_profiles }o--o{ users : "doctor_assistant (assistants)"
    users ||--o{ medical_documents : "patient owns"
    medical_documents ||--o{ medical_document_events : audit
    doctor_profiles ||--o{ waitlist_entries : has
    waitlist_entries ||--o{ waitlist_offers : gets
    appointment_slots ||--o{ waitlist_offers : held
    doctor_profiles ||--o| prescription_pads : prints
    appointments ||--o{ prescriptions : "written for"
    prescriptions ||--o{ prescription_items : lists
    prescriptions ||--o| prescriptions : "revision_of"
    doctor_profiles ||--o{ prescription_templates : saves
    doctor_profiles ||--o{ doctor_medicines : keeps
    doctor_profiles ||--o{ doctor_tests : keeps
    appointments ||--o{ payments : "paid by"
    doctor_profiles ||--o{ doctor_announcements : posts
    doctor_announcements ||--o{ doctor_announcement_dismissals : dismissed
    doctor_profiles ||--o{ doctor_workspace_events : audit
```

---

## Accounts

### `users`
All people: patients, doctors, assistants and admins.

| Column | Type | Notes |
|---|---|---|
| name | varchar(255) | |
| email | varchar(255) NULL, **UQ** | `NULL` only for walk-in patients |
| phone | varchar(30) NULL | New values stored as `8801XXXXXXXXX`; older free text kept |
| sms_notifications_enabled | bool, default 0 | Opt-in for SMS |
| address | text NULL | |
| allergies | text NULL | Kept current by the doctor or assistant; printed on prescriptions |
| chronic_conditions | text NULL | Long-term conditions; printed as "Hx" |
| photo_path | varchar(255) NULL | Private disk path (patients, admins, assistants) |
| role | enum `patient`,`doctor`,`admin`,`assistant`, default `patient`, **IX** | Set only by server code, never from input |
| patient_number | varchar(16) NULL, **UQ** | Patients only, e.g. `P-10458` (`id + 10000`). Assigned once when the account is saved (`User::booted()`), never changed |
| is_walk_in | bool, default 0 | Staff-created record with no email and unknown password |
| registered_by_doctor_profile_id | FK → doctor_profiles (set null), NULL | Practice that created the account at the clinic |
| registered_by | FK → users (set null), NULL | Staff user who created it |
| email_verified_at | timestamp NULL | |
| password | varchar(255) | Hashed |
| password_change_required | bool, default 0 | One-time password must be replaced at sign-in |
| temporary_password_expires_at | timestamp NULL | One-time password lifetime (48 h) |
| remember_token | varchar(100) NULL | |
| deactivated_at | timestamp NULL, **IX** | The single account-status flag. Non-null = cannot sign in |

### `password_reset_tokens`, `doctor_invitation_tokens`, `assistant_invitation_tokens`
Laravel password-broker token tables. Columns: `email`, `token` (hash), `created_at`. Reset tokens last 60 min;
invitation tokens 72 h. Raw tokens exist only in the email.

### `sessions`
Laravel database sessions (`id` varchar PK, `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity`).

---

## Doctors

### `specialties`
| Column | Type | Notes |
|---|---|---|
| name | varchar(255) **UQ** | |
| description | text NULL | |
| is_active | bool, default 1 | |

### `doctor_profiles`
One per doctor user.

| Column | Type | Notes |
|---|---|---|
| user_id | FK → users (cascade), **UQ** | |
| slug | varchar(255) NULL **UQ** | URL key, e.g. `maya-bennett`, `maya-bennett-b` on clash |
| professional_title | varchar(255) | |
| bio | text NULL | |
| qualifications | varchar(500) NULL | |
| photo_path | varchar(255) NULL | Private disk |
| license_number | varchar(255) **UQ** | |
| consultation_fee | decimal(10,2) | BDT |
| follow_up_fee | decimal(10,2) NULL | ≤ consultation_fee; NULL = same as consultation fee |
| years_of_experience | smallint NULL | |
| is_accepting_patients | bool, default 1 | Hidden from directory when 0 |
| waitlist_enabled | bool, default 1 | |

### `doctor_specialty` (pivot, no id)
`doctor_profile_id` FK → doctor_profiles (cascade), `specialty_id` FK → specialties (cascade).

### `doctor_locations` (chambers)
| Column | Type | Notes |
|---|---|---|
| doctor_profile_id | FK → doctor_profiles (cascade) | |
| name | varchar(120) | **UQ** (doctor_profile_id, name) |
| address | varchar(255) NULL | |
| area | varchar(100) NULL | |
| phone | varchar(20) NULL | |
| directions | varchar(500) NULL | |
| is_active | bool, default 1 | 0 = archived; IX (doctor_profile_id, is_active) |

### `doctor_assistant` (assignments)
| Column | Type | Notes |
|---|---|---|
| doctor_profile_id | FK → doctor_profiles (cascade) | **UQ** (doctor_profile_id, assistant_id) |
| assistant_id | FK → users (cascade) | |
| assigned_by | FK → users (set null), NULL | Admin who assigned |

### `assistant_assignment_events` (append-only)
`assistant_id` FK → users (restrict), `doctor_profile_id` FK → doctor_profiles (restrict), `action`
(`assigned`/`removed`), `actor_id` FK → users (set null), `created_at`.

### `google_calendar_connections`
| Column | Type | Notes |
|---|---|---|
| doctor_profile_id | FK (cascade) **UQ** | One per doctor |
| google_account_email | varchar NULL | |
| access_token | text | Encrypted with `APP_KEY` |
| refresh_token | text NULL | Encrypted |
| token_expires_at | timestamp NULL | |
| calendar_id | varchar, default `primary` | |
| is_connected | bool, default 1 | 0 = "Reconnection needed" |
| last_synced_at | timestamp NULL | |

### `prescription_pads`
One per doctor: the letterhead around every printed prescription.

| Column | Type | Notes |
|---|---|---|
| doctor_profile_id | FK (cascade) **UQ** | |
| print_mode | varchar(16), default `letterhead` | `letterhead` (myDoc prints the header) or `preprinted` (body only, onto the doctor's own pad) |
| paper_size | varchar(8), default `a4` | `a4`, `a5`, `letter` |
| header_left | text NULL | English block, one item per line; first line printed large. Required for `letterhead` |
| header_right | text NULL | Bangla block, same format |
| footer_note | varchar(200) NULL | Letterhead mode only |
| logo_path / signature_path | varchar NULL | Private disk `prescription-pads/`; embedded as data URIs, never served by URL |
| margin_top_mm / margin_bottom_mm | tinyint, default 45 / 25 | Pre-printed mode only (0–120) |
| margin_left_mm / margin_right_mm | tinyint, default 15 / 15 | Pre-printed mode only (0–60) |

A doctor without a row uses `PrescriptionPad::defaultFor()`: a letterhead built from their name, qualifications,
title and licence number.

### `prescriptions`
A prescription for one appointment. Drafts can change; finals never do.

| Column | Type | Notes |
|---|---|---|
| appointment_id | FK (restrict) | Appointment must be `confirmed` or `completed` |
| doctor_profile_id | FK (restrict) | |
| patient_id | FK → users (restrict) | |
| doctor_location_id | FK (set null), NULL | Chamber printed in the header (from the slot) |
| author_id | FK → users (set null), NULL | Doctor who wrote / finalised it |
| status | varchar(16), default `draft` | `draft` or `final` |
| number | varchar(24) NULL **UQ** | Set on finalise: `RX-{yymm}-{id, 5 digits}` |
| version | smallint, default 1 | 2, 3 … for revisions |
| revision_of_id | FK → prescriptions (restrict), NULL | The final version this draft corrects |
| superseded_at | timestamp NULL | Set when a newer version is finalised |
| patient_age / patient_sex | varchar(20) / varchar(10) NULL | As printed; sex `male`, `female`, `other` |
| vitals | json NULL | Keys `bp`, `pulse`, `temperature`, `weight`, `spo2` |
| allergies / chronic_conditions | text NULL | Copy of the patient's record when written; never changes after finalising |
| prepared_by / prepared_at | FK → users (set null) / timestamp NULL | Who entered age, sex, vitals and complaints before the visit |
| complaints, examination, diagnosis, investigations, advice | text NULL | |
| next_visit | varchar(100) NULL | Printed text, e.g. "After 7 days" |
| next_visit_on | date NULL | Follow-up date, used by *Book follow-up* |
| pad | json NULL | Copy of the prescription pad when finalised (images copied to `prescription-pads/prescriptions/`) |
| finalised_at | timestamp NULL | |
| open_draft_appointment_id | **generated** NULL **UQ** | `appointment_id` while `draft` → one open draft per appointment |
| current_final_appointment_id | **generated** NULL **UQ** | `appointment_id` while `final` and not superseded → one current final per appointment |

Indexes: (patient_id, status, finalised_at), (doctor_profile_id, status, finalised_at).

### `prescription_items`
| Column | Type | Notes |
|---|---|---|
| prescription_id | FK (cascade) | IX (prescription_id, position) |
| position | smallint | 1-based order |
| medicine | varchar(150) | As written, e.g. `Tab. Napa 500 mg` |
| dose | varchar(30) NULL | Morning+noon+night, e.g. `1+0+1`; printed with Bangla digits |
| timing | varchar(20) NULL | `after_meal`, `before_meal`, `with_meal`, `empty_stomach`, `bedtime`, `as_needed` |
| duration_value / duration_unit | smallint / varchar(10) NULL | Unit `days`, `weeks`, `months`, `continue` (no number) |
| instructions | varchar(150) NULL | Extra note |

### `prescription_templates`
A doctor's saved prescription sets. `doctor_profile_id` FK (cascade), `name` varchar(80) (**UQ** per doctor),
`content` json: `diagnosis`, `investigations`, `advice`, `next_visit`, `items[]` (medicine lines). Never stores
complaints, findings or vitals. At most 100 per doctor.

### `doctor_medicines`
A doctor's own medicine list (shared with their assistants), offered in the prescription writer's dropdown.

| Column | Type | Notes |
|---|---|---|
| doctor_profile_id | FK (cascade) | **UQ** (doctor_profile_id, label); labels are also checked case-insensitively |
| form | varchar(20) NULL | `tablet`, `capsule`, `syrup`, `suspension`, `injection`, `drops`, `cream`, `ointment`, `gel`, `lotion`, `inhaler`, `spray`, `suppository`, `sachet`, `powder` |
| name | varchar(150) | Brand or generic name, e.g. `Napa` (older entries hold the whole printed text) |
| strength | varchar(50) NULL | e.g. `500 mg`, `120 mg/5 ml` |
| generic_name | varchar(150) NULL | e.g. `Paracetamol` |
| company | varchar(100) NULL | Manufacturer |
| label | varchar(220) | Printed name built on save: form abbreviation + name + strength, e.g. `Tab. Napa 500 mg` |
| is_common | bool, default 0 | From the starter list (`App\Services\CommonMedicines`); set to 0 when edited |
| default_dose / default_timing | varchar(30) / varchar(20) NULL | Filled into the line when picked (if empty) |
| default_duration_value / default_duration_unit | smallint / varchar(10) NULL | Same units as prescription items |
| created_by | FK → users (set null), NULL | Doctor or assistant who added it |

Each doctor's list was filled from the medicines they had already prescribed or saved in templates, and every doctor
(existing and new) gets the 100 common medicines.
Prescriptions keep the medicine name as text, so editing or deleting a list entry never changes them. At most 2000
per doctor.

### `doctor_tests`
A doctor's own test (investigation) list, shared with their assistants, offered as tick boxes in the writer.

| Column | Type | Notes |
|---|---|---|
| doctor_profile_id | FK (cascade) | **UQ** (doctor_profile_id, name); names are also checked case-insensitively |
| name | varchar(100) | e.g. `CBC`, `USG of whole abdomen` (no commas or semicolons: they separate tests) |
| is_common | bool, default 0 | From the specialty starter list (`App\Services\CommonInvestigations`) |
| created_by | FK → users (set null), NULL | Doctor or assistant who added it |

Existing doctors started with their specialty's common tests plus every test from their final prescriptions. At most
500 per doctor. Prescriptions keep investigations as text.

### `payments`
Consultation fee payments. Every column is set by `PaymentService`.

| Column | Type | Notes |
|---|---|---|
| appointment_id | FK (restrict) | |
| doctor_profile_id | FK (restrict) | |
| patient_id | FK → users (restrict) | |
| amount | decimal(10,2) | Always the appointment's stored `consultation_fee` |
| currency | char(3), default `BDT` | |
| method | varchar(16) | Counter: `cash`, `bkash`, `nagad`, `card`, `bank`; or `online` |
| status | varchar(16), default `pending` | `pending`, `paid`, `failed`, `cancelled`, `refunded`, `needs_review` |
| reference | varchar(100) NULL | bKash/Nagad/card transaction id typed by staff, or the gateway's bank transaction id |
| note | varchar(255) NULL | Staff note |
| gateway | varchar(20) NULL | `sslcommerz` for online payments |
| transaction_id | varchar(40) NULL **UQ** | Our `tran_id` sent to the gateway (`MD` + ULID) |
| gateway_validation_id / gateway_card_type / gateway_message | varchar NULL | From the validation API; message explains failed / review states |
| recorded_by | FK → users (set null), NULL | Staff who recorded it, or the patient for online payments |
| paid_at | timestamp NULL | Receipt number `MR-{yymm}-{id}` is derived from it |
| refunded_at / refunded_by / refund_reason | NULL | Set when marked refunded (doctor or admin) |
| paid_appointment_id | **generated** NULL **UQ** | `appointment_id` while `paid` → one paid payment per appointment |

Indexes: (doctor_profile_id, status, paid_at), (patient_id, created_at), (status, created_at).

### `doctor_announcements`
| Column | Type | Notes |
|---|---|---|
| doctor_profile_id | FK (cascade) | IX (doctor_profile_id, expires_at) |
| author_id | FK → users (set null), NULL | Doctor or assistant |
| title | varchar(120) | |
| body | text | Max 1000 chars (validation) |
| is_important | bool, default 0 | Shown first |
| expires_at | timestamp NULL | NULL = no end |

### `doctor_announcement_dismissals`
`doctor_announcement_id` FK (cascade), `user_id` FK (cascade), `created_at`. **UQ** (announcement, user).
Used for patient dismissals and staff "mark read".

---

## Schedule and appointments

### `doctor_availabilities` (weekly windows)
| Column | Type | Notes |
|---|---|---|
| doctor_profile_id | FK (cascade) | IX (doctor_profile_id, day_of_week, is_active, start_time) |
| doctor_location_id | FK → doctor_locations (restrict), NULL | NULL only for pre-location data |
| day_of_week | tinyint | 0 = Sunday … 6 = Saturday |
| start_time / end_time | time | end > start; windows of one doctor may not overlap |
| slot_duration_minutes | smallint | 1–120, default 10 (`DoctorAvailability::DEFAULT_SLOT_DURATION_MINUTES`) |
| is_active | bool, default 1 | |

### `appointment_slots`
| Column | Type | Notes |
|---|---|---|
| doctor_profile_id | FK (cascade) | **UQ** (doctor_profile_id, starts_at) |
| doctor_location_id | FK → doctor_locations (restrict), NULL | Copied from the window; never changes |
| starts_at / ends_at | datetime | Asia/Dhaka local time |
| status | enum `available`,`booked`,`blocked`,`held`, default `available` | `held` = reserved for a waiting-list offer |

Indexes: IX (doctor_profile_id, status, starts_at), IX (starts_at, status).

### `appointments`
| Column | Type | Notes |
|---|---|---|
| appointment_slot_id | FK → appointment_slots (restrict) | |
| patient_id | FK → users (restrict) | IX (patient_id, status, created_at) |
| follow_up_of_id | FK → appointments (restrict), NULL | Completed original with the same doctor |
| status | enum `booked`,`confirmed`,`completed`,`cancelled`,`rejected`,`expired`, default `booked` | `booked` = pending request |
| consultation_type | enum `physical`,`voice`,`video`, default `physical` | voice/video disabled in Release 1 |
| consultation_fee | decimal(10,2) NULL | Snapshot at booking; NULL = "Not recorded" (old data) |
| fee_type | varchar(16) NULL | `standard` or `follow_up` |
| patient_notes | text NULL | |
| provider_notes | text NULL | |
| booked_at | timestamp, default now | |
| cancelled_at | timestamp NULL | |
| cancellation_reason | text NULL | Staff only — never sent to the patient or logged |
| arrived_at | timestamp NULL | When the front desk marked the patient arrived (today's queue) |
| arrived_by | FK → users (set null; no constraint on SQLite), NULL | Who marked it |
| active_slot_id | **generated** bigint NULL, **UQ** | `CASE WHEN status IN ('cancelled','rejected','expired') THEN NULL ELSE appointment_slot_id END` — guarantees one active appointment per slot |

### `appointment_reschedule_histories`
`appointment_id` FK (cascade), `previous_slot_id` / `new_slot_id` FK → slots (restrict), `performed_by` FK → users
(restrict), `previous_starts_at`, `new_starts_at`, `reason` text NULL.

### `appointment_notifications` (delivery ledger)
| Column | Type | Notes |
|---|---|---|
| appointment_id | FK (cascade), NULL | |
| waitlist_offer_id | FK → waitlist_offers (cascade), NULL | Waiting-list offer messages |
| channel | varchar(8), default `email` | `email` or `sms` |
| type | varchar(32) | `booked`, `confirmed`, `rejected`, `cancelled`, `staff_cancelled`, `rescheduled`, `expired`, `reminder`, `waitlist_offer`, `prescription_ready`, `follow_up_reminder` |
| transition_key | varchar(64) | Makes each transition unique (e.g. includes slot/start time/audience) |
| recipient_id | FK → users (set null), NULL | |
| status | varchar(16), default `pending` | `pending`,`sending`,`sent`,`failed`,`skipped`,`exhausted`,`unconfirmed`,`undelivered` |
| context | json NULL | Non-sensitive metadata (e.g. audience) |
| attempts | smallint, default 0 | |
| last_error | varchar(255) NULL | Generic reason only |
| sent_at, provider_requested_at | timestamp NULL | |
| provider_reference | varchar(64) NULL | SMS provider id/code |

**UQ** (appointment_id, channel, type, transition_key), **UQ** (waitlist_offer_id, channel, type,
transition_key), IX (status, updated_at).

### `appointment_google_calendar_events`
`appointment_id` FK (cascade) **UQ**, `google_calendar_connection_id` FK (set null), `google_event_id`, `status`
(default `pending`), `last_error`, `synced_at`.

---

## Waiting list

### `waitlist_entries`
| Column | Type | Notes |
|---|---|---|
| patient_id | FK → users (restrict) | IX (patient_id, status) |
| doctor_profile_id | FK (cascade) | IX (doctor_profile_id, status, created_at) |
| doctor_location_id | FK (set null), NULL | Optional preferred location |
| date_from / date_to | date | ≤ 14 days |
| time_of_day | varchar(16) NULL | `morning`, `afternoon`, `evening` |
| consultation_type | varchar(16) | |
| follow_up_of_id | FK → appointments (set null), NULL | |
| status | varchar(16), default `waiting` | `waiting`,`offered`,`booked`,`cancelled`,`expired`,`paused` |
| expired_offer_count | tinyint, default 0 | Paused at 2 |
| booked_appointment_id | FK → appointments (set null), NULL | |

### `waitlist_offers`
| Column | Type | Notes |
|---|---|---|
| waitlist_entry_id | FK (cascade) | |
| appointment_slot_id | FK (cascade) | |
| status | varchar(16), default `pending` | `pending`,`accepted`,`declined`,`expired`,`withdrawn` |
| expires_at | datetime | IX (status, expires_at) |
| responded_at | timestamp NULL | |
| offered_by | FK → users (set null), NULL | NULL = automatic offer |
| pending_slot_id | **generated** NULL, **UQ** | Slot id while pending → one pending offer per slot |

---

## Medical records

### `medical_documents`
| Column | Type | Notes |
|---|---|---|
| patient_id | FK → users (restrict) | IX (patient_id, created_at) |
| uploaded_by | FK → users (set null), NULL | Patient or assistant ("Added by") |
| appointment_id | FK (set null), NULL | Optional link; never grants access by itself |
| category | varchar(32) | `prescription`, `laboratory_report`, `diagnostic_report`, `imaging_report`, `medical_certificate`, `other` |
| title | varchar(150) NULL | |
| description | text NULL | |
| original_name | varchar(255) | |
| storage_path | varchar(255) **UQ** | `medical-documents/{patient}/{random}` on the private disk |
| mime_type | varchar(100) | PDF, JPEG, PNG, WebP |
| size | bigint | bytes, ≤ 10 MB |

### `medical_document_events` (append-only)
`medical_document_id` FK (set null), `patient_id` FK (restrict), `actor_id` FK (set null), `action`
(`uploaded`,`downloaded`,`deleted`), `ip_address`, `created_at`.

---

## Audit

### `doctor_workspace_events` (append-only)
| Column | Type | Notes |
|---|---|---|
| doctor_profile_id | FK (restrict) | |
| actor_id | FK → users (set null), NULL | NULL for system events |
| actor_role | varchar(16) | Role at the time, or `system` |
| action | varchar(32) | See list below |
| appointment_id | FK (set null), NULL | |
| subject_type / subject_id | varchar(32) / bigint NULL | e.g. slot, availability, location |
| from_status / to_status | varchar(16) NULL | |
| context | json NULL | Only keys in `DoctorWorkspaceEventService::CONTEXT_KEYS` |
| ip_address | varchar(45) NULL | |
| created_at | timestamp | |

Actions: `booked`, `confirmed`, `rejected`, `rescheduled`, `cancelled`, `started`, `completed`, `expired`,
`slot_blocked`, `slot_unblocked`, `slots_generated`, `availability_created`, `availability_updated`,
`availability_deleted`, `location_created`, `location_updated`, `location_deleted`, `waitlist_offered`,
`waitlist_declined`, `waitlist_offer_expired`, `waitlist_withdrawn`, `waitlist_settings`, `document_uploaded`,
`patient_registered`, `patient_password_reset`, `announcement_posted`, `announcement_removed`,
`prescription_finalised`, `prescription_prepared`, `payment_recorded`, `payment_received` (system), `payment_refunded`.

---

## Framework tables
`migrations`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` — standard Laravel. The cache tables
also hold scheduler overlap locks and Google Calendar sync locks, so `CACHE_STORE` must be shared between servers.
