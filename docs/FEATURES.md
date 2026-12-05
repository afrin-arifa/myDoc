# Features and Business Rules

The detailed rules behind each feature. When code and this file disagree, the code (and its tests) win; update
this file in the same change.

Contents: [Accounts](#1-accounts) · [Doctor onboarding](#2-doctor-onboarding) ·
[Assistants](#3-doctor-assistants) · [Patients created by staff](#4-patients-created-by-staff) ·
[Directory and URLs](#5-doctor-directory-and-urls) · [Locations](#6-practice-locations-chambers) ·
[Availability and slots](#7-availability-and-slots) · [Booking](#8-booking) ·
[Appointment lifecycle](#9-appointment-lifecycle) · [Cancellation](#10-cancellation) ·
[Follow-ups](#11-follow-up-appointments) · [Fees](#12-consultation-fees) · [Waiting list](#13-waiting-list) ·
[Medical records](#14-medical-records) · [Announcements](#15-announcements-notices) · [Photos](#16-photos) ·
[Audit log](#17-workspace-audit-log) · [Data isolation](#18-doctor-data-isolation) ·
[Patient numbers](#19-patient-numbers) · [Prescription pad](#20-prescription-pad) ·
[Prescriptions](#21-prescriptions) · [Payments](#22-payments) ·
[Faster visits](#23-faster-visits)

---

## 1. Accounts

- **Patient self-registration** (`/register`): name, email, password (8+ chars). Phone, address, photo and SMS
  opt-in are set on *My profile*.
- **Admins** are created on the server: `php artisan mydoc:admin` (interactive).
- **Password reset** (`/forgot-password`): Laravel password broker, hashed tokens in `password_reset_tokens`, valid
  60 minutes, single use, at most one email per account per minute. Rate limited (5/min per email+IP, 20/min per
  IP). The response is always the same whether the email exists or not, and the email is sent **after** the
  response so timing does not reveal accounts. Deactivated accounts never receive reset emails. Any password change
  cancels unused reset links. The reset and one-time-password pages are sent with no-cache headers.
- **Change password** (`PUT /profile/password`): current password required. Staff (doctor, assistant, admin)
  passwords need 8+ chars with upper case, lower case and a number; patients need 8+ chars.
- **Sessions are bound to the password** (`AuthenticateSession`): after a reset or change, every other session and
  remember-me cookie of that user is signed out; the current one stays.
- **Deactivation**: `users.deactivated_at` is the only status flag. Admins deactivate/activate anyone (doctors
  through the onboarding service). Patients can deactivate their own account (`DELETE /patient/account`).
- **No guest access**: see [ROLES_AND_PERMISSIONS.md](ROLES_AND_PERMISSIONS.md#guest-pages). A signed-in user
  opening `/` goes to their role's dashboard.

## 2. Doctor onboarding

1. **Admin → Doctors → Add doctor**: name, email, phone, professional details. No password field — the account
   gets a random unknown password, role `doctor`, and starts **deactivated**.
2. An **invitation email** is sent immediately (not queued). Link valid **72 hours**, **single use**; only a hash
   is stored in `doctor_invitation_tokens`.
3. The doctor sets a password (staff strength). The account becomes active, the token is deleted, the email is
   marked verified and a confirmation email is queued.
4. The doctor completes **Profile**: bio, qualifications, specialties, fees, photo (JPG/PNG/WebP ≤ 2 MB).

| Status (admin doctor list) | Meaning | Admin actions |
|---|---|---|
| Invitation pending | Link still valid | Resend (replaces the link; at most once a minute), cancel |
| Invitation expired | Link expired | Resend, cancel |
| Active | Can sign in; listed if accepting patients | Deactivate |
| Deactivated | Cannot sign in or be booked; hidden | Activate |

- An account still waiting for its invitation cannot be activated by an admin.
- *Admin → Users* cannot assign or remove the `doctor` role. Changing the email of a doctor with a pending
  invitation destroys the old invitation and sends a new one.
- Deactivating keeps appointments, schedules and Google Calendar records.
- If the invitation email fails, the account still exists; use *Resend invitation*.

## 3. Doctor Assistants

- **Invite**: *Admin → Doctor assistants → Add assistant* (can assign doctors on creation). Same mechanism as
  doctors but a separate token table (`assistant_invitation_tokens`). Admins can resend, edit, set a password,
  deactivate and reactivate.
- **Assignment**: an admin assigns an assistant to one or more doctors (`doctor_assistant`). Every change is
  written to `assistant_assignment_events` with the admin as actor. **Deactivating an assistant removes all their
  assignments**; reactivation does not restore them.
- **Workspace**: `/assistant/doctors/{doctorProfile}/...` reuses the doctor pages, worded for the assistant
  ("Appointments for Dr X") with a *Working for Dr X* banner and a **Switch doctor** control. Access is re-checked
  on every request.
- **Permissions**: see the ability table in [ROLES_AND_PERMISSIONS.md](ROLES_AND_PERMISSIONS.md). Assistants
  cannot start/complete consultations, edit the doctor's profile/account/Google Calendar or delete documents.
  They **can upload** documents (e.g. prescriptions) for patients in the doctor's care; these show "Added by".
- Doctors can open the profile page of their current assistants (`/doctor/assistants`).
- *My account*: details and assignments read-only; change password and photo.

## 4. Patients created by staff

### 4.1 Registered patients (with email)
`PatientRegistrationService`. Doctors and assistants create an account (*Patients → Add patient*) with name,
email and optional phone.
- A **one-time password** is generated (10 chars, `Kp7mR-x3QwZ` style, no look-alike characters), shown to staff
  **once**, stored only as a hash, valid **48 hours**.
- `password_change_required = 1`: after signing in the patient can only reach `/set-password` (or log out) until
  they choose their own password (`EnsurePasswordIsChanged`). If it expires, the session ends with a message.
- Until the patient sets their own password, staff of the **same doctor** can issue a new one-time password.
  After that, never.
- The account records `registered_by_doctor_profile_id` and `registered_by`. Audit events
  `patient_registered` and `patient_password_reset` are written.

### 4.2 Walk-in patients (no email)
`WalkInPatientService`. When staff book for someone without an account, they enter name and mobile number.
- The record is matched **only among that doctor's existing patients** (same phone and same normalised name), so
  a name and number cannot reach another practice's patient. Otherwise a new user is created with
  `is_walk_in = 1`, no email and a random unknown password.
- Created inside the booking transaction (a refused booking leaves no record) under the doctor's scheduling lock
  (no duplicates on double click).
- Nobody can sign in with it. Once an admin adds an email, the patient can claim it via *Forgot password*.

## 5. Doctor directory and URLs

- `/doctors`: signed-in active patients and admins. Shows active doctors who accept patients. Search by name,
  title or specialty; filter by specialty.
- `/doctors/{slug}`: profile, fees, locations, open times grouped by location (location filter when several),
  *Join waiting list*, *Book a follow-up* context.
- **Readable URLs**: doctor profiles use `doctor_profiles.slug` (name without "Dr", e.g. `maya-bennett`, then
  `-b`, `-c` … on clashes). Other models use `HasUrlKey`: a 7-letter consonant code derived from the id (different
  per table). Numeric ids still work; `RedirectNumberedUrls` redirects GET pages to the code URL **after**
  authorization.

## 6. Practice locations (chambers)

Managed in *Schedule → Locations* (name, address, area, phone, directions) by the doctor or assistant.
- Every availability window belongs to one of the doctor's **active** locations (checked under the schedule lock).
  Windows cannot overlap across locations; back-to-back is allowed.
- **Slots keep their location** forever. Moving a window to another location blocks its open future slots; booked,
  confirmed and past slots are untouched. Rescheduling moves the appointment to the new slot's location.
- Patients see the location before booking (profile and confirmation page). Appointment pages, timetable, emails
  (old and new location on reschedule), patient SMS (name ≤ 30 chars) and Google Calendar events show it.
- A location used by any window or slot cannot be deleted, only **archived**; archiving is refused while an active
  window uses it. Edits apply everywhere, including past appointments.
- Pre-location data shows "Location not specified". The backfill migration gave every existing doctor a
  "Main chamber".

## 7. Availability and slots

- **Weekly windows** (`doctor_availabilities`): day of week, start, end, location, **visit length** (1–120 whole
  minutes, default 10; suggestions 5, 10, 15, 20, 30, 45, 60) and active flag. Omitted length: a new window uses 10,
  an edited one keeps its own. Existing windows were normalised to 10 minutes (what they already used).
- Window changes and slot generation take `DoctorProfile::lockForScheduling()` and run one at a time per doctor.
- **Generate slots** (*Schedule*, with **preview**): for a date range and weekdays, each window produces slots of
  its own length at its location. Existing slots (including blocked ones) are kept; `(doctor, starts_at)` is unique.
- **Block / unblock** a free future slot from the calendar. Booked/confirmed, past and other doctors' slots cannot
  be changed. Blocked slots cannot be booked and have their own calendar filter.
- The schedule calendar has day/week/month views and tick-box filters. Passed open times are hidden; appointments
  stay. Held (waiting-list) slots are purple.

## 8. Booking

Entry points: patient (`/appointment-slots/{slot}/confirm` → `POST .../book`), staff
(*Appointments → Book* in the workspace), waiting-list acceptance. All go through `AppointmentBookingService`.

Rules (`PatientAppointmentRules`), whoever books:
- The slot must be the doctor's, `available` (or `held` for the accepting waiting-list patient), in the future.
- At most **3** pending or confirmed appointments that have not ended (`BOOKING_MAX_ACTIVE_APPOINTMENTS`).
- No two pending/confirmed appointments that overlap, with any doctor (back-to-back allowed).
- Only `physical` consultations while `BOOKING_REMOTE_CONSULTATIONS=false`.
- Lock order: patient row → slot row. The generated unique `active_slot_id` is the final guard against double
  booking.
- Staff can find existing patients of that doctor by search; a first-time patient is found only by exact email,
  or created as a registered or walk-in patient.
- The fee is read from the database inside the transaction and stored on the appointment (§12).

## 9. Appointment lifecycle

| Action | Who | From → To | Notes |
|---|---|---|---|
| Book | patient, doctor, assistant | – → `booked` | Pending request |
| Confirm | doctor, assistant | `booked` → `confirmed` | Creates Google Calendar event |
| Reject | doctor, assistant | `booked` → `rejected` | Releases slot |
| Expire | system (every minute) | `booked` → `expired` | When the slot start passes unconfirmed; patient notified, doctor not |
| Reschedule | doctor, assistant | keeps status | New open slot of the same doctor; history row; calendar event moved |
| Cancel | patient (≥ 24 h before), doctor, assistant | `booked`/`confirmed` → `cancelled` | Staff need a reason |
| Start | doctor | `confirmed` | Only for remote types (disabled in Release 1) |
| Complete | doctor | `confirmed` → `completed` | Calendar event kept |

- A `booked` request whose slot has started is **shown** as expired everywhere (lists, counts, approve buttons)
  even before the expiry command runs.
- Every slot release goes through `AppointmentSlotRelease`, which only re-opens a `booked` slot with no other
  active appointment (a blocked slot stays blocked) and then triggers the waiting list.

## 10. Cancellation

- **Patients** cancel their own `booked`/`confirmed` appointments up to **24 hours** before start
  (`Appointment::PATIENT_CANCELLATION_NOTICE_HOURS`). The doctor is notified; the patient gets a receipt.
- **Doctors and assistants** cancel any `booked`/`confirmed` appointment of that doctor at any time. A **reason is
  required** (1–1000 chars, not whitespace). Admins do not cancel.
- The reason is stored only in `appointments.cancellation_reason`, shown only on the staff appointment page
  ("staff only"), never sent to the patient, never in audit logs.
- The slot is released in the same transaction. A second or concurrent cancellation is refused after re-checking
  under the row lock (no second notification or audit event).

## 11. Follow-up appointments

- `appointments.follow_up_of_id` → the patient's **completed** appointment with the **same doctor**.
- Patients: *Book a follow-up* on a completed appointment. Staff: *Book follow-up* on its page.
- Checked inside the booking transaction under the patient lock. An original may have at most one pending or
  confirmed follow-up at a time. A forged/ineligible link is refused, never silently dropped.
- The link never changes. A completed follow-up can itself be followed up.

## 12. Consultation fees

- `consultation_fee` and optional `follow_up_fee` (≤ consultation fee; empty = consultation fee). 0 to
  99,999,999.99, two decimals. Shown as `BDT 1,500.00`. Set by the doctor or an admin.
- **Every new appointment stores the fee that applied** (`consultation_fee`, `fee_type` = `standard` |
  `follow_up`). Submitted fees are ignored; it is never recalculated. Old appointments show "Not recorded".
- Payment collection is not part of Release 1.

## 13. Waiting list

- A patient joins from the doctor's profile: date range ≤ **14 days**, optional time of day (morning/afternoon/
  evening), location and follow-up original. Limits: **3** open entries per patient, **one per doctor**.
- **Offers**: when a matching time opens (cancellation, rejection, expiry, reschedule, unblock, new slots), the
  slot is **held** (`status = held`) for the first eligible waiting patient (not at the booking limit, no overlap,
  active), first come first served. Email + SMS (if opted in).
- Hold lasts `WAITLIST_HOLD_MINUTES` (45) but ends `WAITLIST_CUTOFF_MINUTES` (30) before the slot; if it cannot be
  held for `WAITLIST_MIN_OFFER_MINUTES` (15) it stays open for normal booking.
- **Accept** books through the normal booking service (a pending request). **Decline**/expiry passes it to the next
  patient; the same time is never offered twice to the same entry. After **2** unanswered offers the entry is
  **paused** until the patient resumes it. Entries end when booked, left or past.
- **Staff** (*Schedule → Waiting list*): queue, current offers (*Withdraw*), *Offer this time*, on/off switch
  (turning off withdraws open offers). **Admins**: read-only overview.
- Lock order: slot → offer → entry. One pending offer per slot (unique generated `pending_slot_id`).
- `mydoc:process-waitlist` (every minute) expires offers, ends past entries and offers open times.

## 14. Medical records

- **Patients** upload for themselves (categories: prescription, laboratory report, diagnostic report, imaging
  report, medical certificate, other), optionally linked to one of their appointments; download and delete.
  Drag-and-drop upload area.
- **Doctors** view, preview and download (never upload or delete) documents of patients in their care (a
  `booked`, `confirmed` or `completed` appointment with them).
- **Assistants**: same read access **inside one doctor's workspace** (`/assistant/doctors/{doctor}/medical-documents/
  {document}/download|preview`) and can **upload** for patients in that doctor's care (patient search, not a
  dropdown). The shared `/medical-documents/...` routes refuse assistants.
- **Admins**: search, filter, inspect (card view), download and delete everything; each document shows its activity.
- Storage: private disk `storage/app/private/medical-documents/{patient}/` under random names. Served only by the
  authorized routes with `nosniff`, `no-store` and a restrictive CSP. PDF/JPG/PNG/WebP ≤ 10 MB, checked by real
  content and matching extension. Preview only for images whose stored type still matches.
- **PHP limits**: the CLI here allows 2 MB uploads. For 10 MB set `upload_max_filesize = 12M` and
  `post_max_size = 16M` in the web server's PHP config. Locally:
  ```bash
  cd public && php -d upload_max_filesize=12M -d post_max_size=16M -S 127.0.0.1:8000 \
      ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
  ```
  Until then the form shows the lower effective limit and rejects larger files in the browser.

## 15. Announcements (notices)

- Doctors and assistants post in *Announcements*: title (≤ 120), body (≤ 1000), optional end date, *important*
  flag. They can remove them. Audit: `announcement_posted`, `announcement_removed`.
- Patients see active announcements of doctors they are in care with (`booked`/`confirmed`/`completed`
  appointment) or who registered them — on the dashboard and on *Notices* (`/patient/notices`). Important ones
  first. Patients can dismiss them.
- Staff see a notice when the other side (doctor ↔ assistant) posts, and mark it read
  (`POST /announcements/{announcement}/read`).

## 16. Photos

- Doctors: profile photo, JPG/PNG/WebP ≤ 2 MB, served by `/doctors/{doctor}/photo`.
- Patients, admins and assistants: profile photo served by `/users/{user}/photo` (`UserPolicy::viewPhoto`;
  others get 404, same as "no photo").
- Private disk, never cached by shared caches. Validated (type, size, dimensions) but not re-encoded (no GD).

## 17. Workspace audit log

`doctor_workspace_events` is append-only, written only by `DoctorWorkspaceEventService` inside the operation's
transaction (a rolled-back action leaves no event). Stores the real actor and their role at that moment (or
`system`), the doctor, the record, status change and an allow-listed context. Context never contains notes,
reasons, contact details, documents or tokens; patient-registration events store the patient's id and name, and
announcement events the title. Action list: [DATABASE_SCHEMA.md](DATABASE_SCHEMA.md#doctor_workspace_events-append-only).
There is no admin viewer yet.

## 18. Doctor data isolation

- Dashboard, appointments, schedule, availability, slots, patient search, patients, records and Google Calendar
  are always scoped to one doctor context.
- The patient list (`/doctor/patients`) includes only patients with at least one appointment with that doctor (or
  registered by that doctor); counts and last-visit dates are per doctor.
- Admins have platform-wide read access but never act inside a workspace.

## 19. Patient numbers

- Every patient (self-registered, staff-created or walk-in) has a stored `users.patient_number`, e.g. `P-10458`
  (`User::patientNumberFor()` = `id + 10000`). It is assigned once, when the account is first saved, and never
  changes, because it is printed on paper. Existing patients were numbered by the migration. Staff have none.
- Shown on the patient's *My profile* and on the staff patient list. Staff can search the patient list by it;
  `User::normalizePatientNumber()` accepts `P-10458`, `p10458`, `10458`. Search stays within the doctor's own
  patients.

## 20. Prescription pad

Phase 1 of prescriptions. *Doctor → Prescription pad* (`/doctor/prescription-pad`), doctors only (assistants,
patients and admins get 403).

- **Print mode**: *Full letterhead* prints everything on plain paper: the English block on the left, the optional
  Bangla block on the right (first line of each large), an optional logo in the middle, the chamber line, a footer
  note and the signature. *Pre-printed pad* prints only the patient line, body and signature inside margins (mm) the
  doctor measures on their own pad; the header, chamber and footer note are left to the paper.
- **Paper**: A4, A5 or Letter. The page is laid out in real millimetres and `@page` sets the paper size with no
  printer margins.
- **Defaults**: until the doctor saves, the pad is built from their profile (name, qualifications, title,
  `BMDC Reg. No.` + licence number).
- **Images**: logo and signature are PNG/JPG/WebP ≤ 1 MB on the private disk, embedded in the page as data URIs,
  never available by URL. Replacing or removing deletes the old file after commit.
- **Preview and test print**: the settings page shows a live, scaled preview built from the same Blade component
  (`x-prescriptions.sheet`) as the print page, with sample content. *Print test page* opens a standalone page with
  sample content marked "Test print, not a prescription", for checking alignment on real paper (scale 100%, no
  browser headers/footers).
- Real prescriptions (§21) print on the same sheet, with the pad copied into each finalised prescription.

## 21. Prescriptions

`PrescriptionService`, `Doctor\PrescriptionController`, `PatientPrescriptionController`.

- **Who**: only the doctor writes, finalises, revises and discards (`DoctorAccess::WRITE_PRESCRIPTIONS`).
  Assistants view and print the doctor's **final** prescriptions inside the workspace
  (`VIEW_PRESCRIPTIONS`); they never see drafts. Patients view and print their own final prescriptions. Admins have
  no access yet.
- **Where**: the appointment page has a *Prescription* panel: *Write prescription* (confirmed or completed
  appointments only), *Continue writing* for a draft, or *View* / *Print* for the final one. Patients see
  *Your prescription* on their appointment page.
- **Writing**: age and sex (pre-filled from the patient's last prescription with this doctor), vitals (BP, pulse,
  temperature, weight, SpO₂), complaints (C/C), examination (O/E), diagnosis (Dx), investigations (Inv), medicines,
  advice and next visit. Medicine lines: name as written, dose (morning+noon+night, with one-tap quick doses),
  when (after/before/with meal, empty stomach, bedtime, when needed), duration (days/weeks/months or "continue")
  and a note. Empty lines are dropped. The patient's instruction line prints in Bangla, e.g.
  `১+০+১ · খাবারের পর · ৫ দিন`.
- **Draft → final**: *Save draft* keeps everything editable (one open draft per appointment). *Finalise* needs at
  least one medicine or some advice; it assigns `RX-{yymm}-{id}`, records the doctor, copies the pad (and its logo
  and signature files) into the prescription and writes the audit event `prescription_finalised`. Final
  prescriptions cannot be edited or deleted.
- **Revise**: on the current final prescription, starts a new draft (version + 1) with the same content. The
  current version stays valid until the revision is finalised; then the old one is marked superseded, the patient
  sees the new number, and opening the old one shows "Your doctor has corrected this prescription".
- **Printing**: `/…/prescriptions/{prescription}/print` is a standalone page on the pad's paper size; drafts cannot
  be printed (the on-screen preview shows a DRAFT watermark). Patients can choose "Save as PDF" in the print dialog.
- **Templates**: on a prescription page the doctor can *Save as template* (diagnosis, investigations, advice, next
  visit and medicines only, never patient findings). In the writer, *Template → Apply* fills those fields and adds the
  template's medicines after any already written. *Manage templates* lists and deletes them. Private to the doctor.
- **Copy last prescription**: on a new prescription, copies the treatment part (medicines, diagnosis, investigations,
  advice, next visit) of the patient's latest prescription with this doctor; this visit's complaints, findings and
  vitals stay empty.
- **Test tick boxes** (under *Investigations*): ticking a test adds it to the investigations field on its own line,
  unticking removes it, and the boxes follow what the doctor types (or a template fills). The boxes come from the
  doctor's own test list (see *My tests* in §24): *You often order* (up to 10 tests on the list ordered most in the
  doctor's last 200 final prescriptions) then the rest of the list. A search box filters them; a name not on the list
  shows *Add "…"*, which saves it to the list and ticks it. A test removed from the list is never suggested again.
  The field stays free text and prints one test per line.
- **Complaint and advice tick boxes** (under *Chief complaints* and *Advice*, and under complaints when an assistant
  prepares the visit): ticking adds the line to the field, unticking removes it, and the boxes follow what is typed. A
  line counts as ticked when it starts with the phrase, so *Fever for 3 days* ticks *Fever*. First come the doctor's
  own lines (*You often write* / *Your usual advice*: up to 10 lines written at least twice in their last 200 final
  prescriptions; complaints are counted without their duration and may be split by commas, advice only by lines),
  then up to 16 common lines for the doctor's specialty followed by general ones (`CommonPhrases`, matched by keyword
  like the test lists). Nothing is stored: the boxes are worked out from past prescriptions each time.
- **Medicine dropdown**: the medicine field is a searchable dropdown of the doctor's medicine list showing the printed
  name with generic name and company (type a brand, generic or company to filter; arrow keys and Enter to pick). Picking a medicine fills its usual dose, timing and duration into empty fields. A name
  that is not on the list shows *+ Add "…" to the medicine list*, which saves it (doctor only, from the writer) and
  picks it. Free text is still accepted, so nothing blocks writing a prescription.
- **My medicines** (`/doctor/medicines`, and *Medicines* in the assistant workspace): the doctor and their assistants
  add, edit, search (by name, generic or company) and remove medicines (`DoctorAccess::MANAGE_MEDICINES`). Each
  medicine has a form (Tablet, Capsule, Syrup, Suspension, Injection, Drops, Cream, Ointment, Gel, Lotion, Inhaler,
  Spray, Suppository, Sachet, Powder), name, strength, company, optional generic name, and an optional usual dose,
  timing and duration. The printed name is built from them ("Tab. Napa 500 mg", shown live as "Prints as").
  The list belongs to the doctor; another doctor's list is never visible.
- **Common medicines**: every doctor starts with 100 common medicines (`CommonMedicines::LIST`, marked *Common*): 55
  widely used Bangladeshi brands with strength, generic and manufacturer, and 45 generics without a manufacturer. *Remove all common medicines* deletes the unedited ones in one step; *Add the (missing) common
  medicines* puts them back. Editing a common medicine makes it the doctor's own. The list was written from general
  knowledge, not a drug database: doctors should check it against their practice.
- **Prescription ready**: finalising records a `prescription_ready` email (and SMS if opted in) to the patient in the
  same transaction. It says where to find the prescription and never contains medicines, diagnosis or advice. It is
  skipped if a newer version replaced the prescription before sending, and for walk-in patients without email.
- **Admins** see every final prescription (read only) under *Prescriptions*, searchable by Rx number, patient, patient
  ID or doctor.
- Not yet: a QR or public verification link on the printout (it would need a public page, against the "no guest
  access" rule, and a QR library).

## 22. Payments

`PaymentService`, `Doctor\DoctorPaymentController`, `PatientPaymentController`, `PaymentGatewayCallbackController`,
`Admin\AdminPaymentController`. Pays the consultation fee stored on the appointment.

- **Rules**: only `confirmed` or `completed` appointments; the amount is always the stored `consultation_fee` (a
  submitted amount is ignored); a missing fee or a fee of 0 has nothing to pay; at most one payment counts as paid per
  appointment (generated unique `paid_appointment_id`). A refunded payment no longer counts, so the patient can pay
  again.
- **At the counter** (doctor or assistant, `RECORD_PAYMENTS`): the appointment page's *Payment* panel → *Record
  payment*: method (cash, bKash, Nagad, card, bank transfer), optional transaction id and note. Paid at once, audit
  event `payment_recorded`.
- **Online** (patient): when `PAYMENT_DRIVER=sslcommerz` is configured, a confirmed or completed unpaid appointment shows
  *Pay BDT … online*. The patient needs an email and a Bangladeshi mobile number on their profile. myDoc creates a
  `pending` payment with a unique `transaction_id`, opens an SSLCommerz session and redirects to its hosted page (bKash,
  Nagad, Rocket, cards, internet banking). Starting again cancels the previous open attempt.
- **Gateway callbacks** (`POST /payments/sslcommerz/{success|fail|cancel}` and `/ipn`): run **without session or CSRF**
  (the gateway posts cross-site; a new session would replace the patient's login cookie) and trust nothing they
  receive. A success is completed only after the validation API (`val_id`) answers `VALID`/`VALIDATED` with the same
  `tran_id`; then amount and currency must match and the gateway must not flag it as risky. Otherwise the payment
  becomes `needs_review`, as does a second payment for an appointment that is already paid. Completion is idempotent
  (browser return and IPN can both arrive) and writes the system audit event `payment_received`. Fail and cancel mark
  only an open attempt; a later validated success still completes it. The patient lands back on their appointment,
  which shows the stored result.
- **Refunds**: the doctor (`REFUND_PAYMENTS`, not assistants) marks a paid payment refunded with a reason (audit event
  `payment_refunded`). Admins can mark `paid` or `needs_review` payments refunded. For online payments the money itself
  must be returned in the SSLCommerz merchant panel; myDoc records it.
- **Receipts**: printable A5 money receipt `MR-{yymm}-{id}` for staff (workspace), the patient (own) and admins; shows
  "Refunded" when refunded.
- **Lists**: *Payments* in the doctor and assistant workspace (today's collection by default, date range and method
  filters, totals per method); *Admin → Payments* (all payments, totals per status, filters, review queue).
- Prescriptions and appointments never depend on payment.

## 23. Faster visits

Three changes that cut the doctor's work per patient.

- **Assistant prepares the visit** (`PrescriptionIntakeController`, `PrescriptionService::saveIntake()`,
  `DoctorAccess::PREPARE_PRESCRIPTIONS`): on a confirmed or completed appointment the assistant's *Prescription* panel
  shows *Prepare visit*. They enter age, sex, vitals, chief complaints, allergies and long-term conditions; this creates
  (or updates) the appointment's draft and records `prepared_by` / `prepared_at` and the audit event
  `prescription_prepared`. Nothing else is touched: diagnosis, medicines and advice stay the doctor's, assistants never
  see the draft itself, and only the doctor finalises. The doctor's appointment page and writer show *Prepared by
  Asha at 10:05*. Not possible once the prescription is final.
- **Finish visit and print** (writer, intent `finish`): finalises the prescription, marks a confirmed appointment
  completed (audit `completed`) and opens the print page, which starts the print dialog by itself. *Finalise only*
  remains for finalising without these steps. Next visit has one-tap choices (3, 7, 14 days, 1 or 3 months) that fill
  the printed text and the follow-up date (`next_visit_on`, at most a year ahead). The prescription page then offers
  *Book follow-up for Mon, Dec 12*, opening the booking form for that day as a follow-up of this visit (doctor or
  assistant), until a follow-up is booked.
- **Patient summary and alerts**: the writer starts with an *Alerts* panel (allergies, long-term conditions) and a
  *Patient history* panel (last 5 prescriptions from this doctor with diagnosis and medicines, latest 5 reports with
  download links). Allergies and conditions are saved on the patient's record (`users.allergies`,
  `users.chronic_conditions`) so every later prescription starts with them, and copied onto the prescription, which
  prints them: a boxed **Allergy** line and **Hx** in the notes column.

## 24. Clinic day tools

- **My tests** (`/doctor/tests`, and *Tests* in the assistant workspace; `DoctorAccess::MANAGE_TESTS`, doctor and
  assistant): the doctor's test list (`doctor_tests`) used by the writer's tick boxes. Add a test, remove one (×),
  *Remove all common tests*, *Add the missing common tests*. Common tests come from `App\Services\CommonInvestigations`,
  matched by keyword in the doctor's specialty names ("cardio", "gyn", "ortho", "ent" as a whole word…; the general
  list when nothing matches) and are marked `is_common`. New doctors start with the list for their specialties at
  creation (usually the general list, since specialties are chosen later); existing doctors started with their
  specialty list plus every test they had already ordered. Names are unique per doctor ignoring case; at most 500.
- **Today's queue** (`/doctor/queue`, and *Today's queue* in the assistant workspace; `VIEW_APPOINTMENTS`): today's
  confirmed and completed appointments in time order with counts (visits, waiting, not arrived, done). Each row shows
  the stage: *Expected*, *Not arrived* (slot ended), *Waiting* (arrived), *Ready for doctor* (assistant prepared the
  visit), *With doctor* (the doctor has saved the draft), *Done* (final prescription or completed). The first patient
  waiting is marked *Next*. Rows also show paid / not paid (with `VIEW_PAYMENTS`) and the patient's allergy and
  conditions. Actions: *Arrived* / *Undo arrival*, *Prepare* (assistant), *Write* / *Continue* (doctor), the
  prescription number once final. The page reloads itself every minute unless the user is typing.
- **Patient arrived** (`DoctorAppointmentService::markArrived()` / `undoArrived()`; `DoctorAccess::MARK_ARRIVALS`,
  doctor and assistant): only for today's confirmed appointments. Sets `appointments.arrived_at` / `arrived_by` (marking
  again keeps the first time) and records `patient_arrived` / `arrival_undone` audit events. Also on the appointment
  page (*Patient arrived*, *Arrived 10:05 · marked by Asha*, *Undo arrival*).
- **Medicine safety alerts** (`App\Services\MedicineSafety`): warns when a medicine matches the patient's allergy by
  name, generic name (from the doctor's medicine list) or drug group (`ALLERGY_GROUPS`: penicillin catches amoxicillin,
  sulfa catches co-trimoxazole, NSAID/aspirin catches ibuprofen and diclofenac, and so on), when the same medicine is
  written twice, or when two medicines share an ingredient (Napa and Napa Extra both contain Paracetamol). "None",
  "nil" and "no known allergy" are ignored. The writer shows the warnings live above the buttons. Finalising (and
  *Finish visit*) stops with the warnings until the doctor ticks *I have checked these warnings*; saving a draft is
  never blocked. The `prescription_finalised` audit event records `safety_warnings` (how many were confirmed). It is
  a reminder, not a drug-interaction database.
- **Follow-up reminders** (`mydoc:queue-follow-up-reminders`, hourly 09:00–20:00): the day before the follow-up date
  (`prescriptions.next_visit_on`, `FOLLOW_UP_REMINDER_DAYS_BEFORE`), a `follow_up_reminder` email and SMS (if opted
  in) tells the patient "Dr X asked to see you again on Sat 12 Dec. Book your visit on myDoc." with a link to the
  doctor's booking page. Only for the current final prescription, an active patient, and no other booked, confirmed
  or completed visit with that doctor since the prescription day; delivery checks all of this again. Keyed by
  prescription and date, so it is sent once. Never includes the diagnosis, medicines or advice.

