# myDoc — Product Requirements Document

> Status: **Release 1 built and in use.** This document describes what the product does today. Planned or
> missing features are in [TASKS.md](TASKS.md).

## 1. Summary

myDoc is a web application for booking doctor appointments in Bangladesh. One installation serves many
doctors. Each doctor has a private workspace for their schedule, appointments, patients and records. Patients
book online. Doctors and their **Doctor Assistants** (front-desk staff) manage the schedule and book for
patients who phone or walk in. An **administrator** runs the platform.

- **Time zone:** Asia/Dhaka (UTC+6) everywhere.
- **Currency:** BDT, shown as `BDT 1,500.00`.
- **Phone numbers:** Bangladeshi mobile numbers, stored as `8801XXXXXXXXX`.
- **Language:** English UI and messages.

## 2. Problem

Small practices and multi-chamber doctors take bookings by phone, keep paper registers and lose time to
no-shows and double bookings. Patients cannot see free times, do not know which chamber to go to and have no
place to keep their reports. myDoc gives every doctor an online calendar that patients can book against,
with staff tools for the front desk and a patient record area.

## 3. Users (roles)

| Role | How the account is created | What they need |
|---|---|---|
| **Patient** | Self-registration, or created by clinic staff (with a one-time password), or a *walk-in* record without an email | Find a doctor, book, cancel, see appointments, keep medical documents, read notices from their doctors |
| **Doctor** | Admin invites by email; doctor sets the password from the link | Set weekly hours and locations, generate slots, confirm/reject/reschedule/cancel, run consultations, see their patients and documents, connect Google Calendar |
| **Doctor Assistant** | Admin invites by email and assigns to one or more doctors | Do the doctor's front-desk work in each assigned doctor's workspace |
| **Admin** | `php artisan mydoc:admin` (CLI) | Onboard doctors and assistants, manage users and specialties, see all appointments, documents, waiting lists and delivery problems |

There is **no guest access**. Every page except sign-in, registration, password reset and invitation
acceptance requires a session.

## 4. Goals

1. A patient can find a doctor and book an open time in under a minute.
2. A slot can never be double-booked, even under concurrent requests.
3. A doctor's data is visible only to that doctor, their assigned assistants and admins.
4. Patients are told about every change to their appointment by email (and SMS if they opt in).
5. Every staff action in a doctor's workspace is attributable to the real person who did it.

## 5. Non-goals (Release 1)

- Online payment. Fees are shown and stored, not collected.
- Voice or video calls. The data model supports them (`consultation_type`) but they are switched off by
  `BOOKING_REMOTE_CONSULTATIONS=false` until a call provider exists (Release 2).
- Electronic health records, prescriptions written in the app, or lab integrations.
- A public API or mobile app. The app is server-rendered Blade only.
- Multi-language UI.

## 6. Functional requirements

Each area below has detailed business rules in [FEATURES.md](FEATURES.md).

### 6.1 Accounts and access
- FR-1 Patients register themselves with name, email and password (8+ characters). Phone, address and SMS
  preference are added later on *My profile*.
- FR-2 Admins invite doctors and assistants. Invitation links are single-use, hashed and valid for 72 hours.
  Accounts stay deactivated until the invitation is accepted.
- FR-3 Doctors and assistants can create a patient account at the clinic. The patient gets a one-time
  password (valid 48 hours) that must be replaced at first sign-in.
- FR-4 Staff can book for a *walk-in* patient who has no email. The record is matched by name and phone
  among that doctor's own patients only.
- FR-5 Everyone can reset a forgotten password (60-minute link). Responses never reveal whether an email
  exists. Changing a password signs out all other sessions.
- FR-6 Admins can deactivate and reactivate any account. Patients can deactivate their own account.
- FR-7 Users can upload a profile photo; doctors have a public profile photo.

### 6.2 Doctor directory
- FR-8 Signed-in patients and admins can browse active doctors who are accepting patients, search by name,
  title or specialty, filter by specialty, and open a doctor's profile (biography, qualifications, fees, locations, open times).
- FR-9 Doctor profile URLs use a readable slug (`/doctors/maya-bennett`). Other records use a 7-letter code
  instead of the numeric id; old numeric URLs redirect.

### 6.3 Schedule
- FR-10 A doctor has one or more **locations** (chambers).
- FR-11 A doctor sets **weekly availability windows** (day, start, end, location, visit length 1–120 minutes,
  default 10). Windows may not overlap, even across locations.
- FR-12 Staff **generate slots** from the windows for a date range (with a preview). Slots copy the window's
  location and length.
- FR-13 Staff can **block** and **unblock** a free future slot.

### 6.4 Booking and appointment lifecycle
- FR-14 A patient books an open future slot. The new appointment is a pending request (`booked`).
- FR-15 A patient may hold at most `BOOKING_MAX_ACTIVE_APPOINTMENTS` (3) pending or confirmed future
  appointments and may not hold two overlapping appointments.
- FR-16 Staff confirm or reject pending requests. A request not confirmed before its start time expires.
- FR-17 Staff can reschedule to another open slot of the same doctor.
- FR-18 Patients can cancel their own booked/confirmed appointments up to 24 hours before the start. Staff can cancel
  any booked/confirmed appointment with a mandatory, staff-only reason.
- FR-19 The doctor starts and completes a consultation (assistants cannot).
- FR-20 A **follow-up** can be booked from a completed appointment with the same doctor.
- FR-21 Each appointment stores the fee that applied when it was booked (standard or follow-up fee).

### 6.5 Waiting list
- FR-22 A patient can join a doctor's waiting list for a date range of up to 14 days, optionally a time of
  day and location.
- FR-23 When a matching slot opens, it is held for the first eligible waiting patient for up to 45 minutes.
  The patient accepts (books it) or declines (offer goes to the next patient).
- FR-24 Staff see the queue, can offer a specific open slot, withdraw offers and switch the list off.

### 6.6 Medical records
- FR-25 Patients upload their own documents (PDF, JPG, PNG, WebP, up to 10 MB) in categories, optionally
  linked to an appointment, and can delete them.
- FR-26 Doctors and assistants see documents of patients in that doctor's care (a booked, confirmed or
  completed appointment). Assistants can upload documents (for example prescriptions) for those patients.
- FR-27 Admins can search, inspect, download and delete any document. Every upload, download and deletion is
  logged.

### 6.7 Announcements (notices)
- FR-28 Doctors and assistants post announcements for the doctor's patients, with an optional end date and an
  *important* flag.
- FR-29 Patients see active announcements from doctors they are in care with (or who registered them) on the
  dashboard and the *Notices* page, and can dismiss them.

### 6.8 Notifications
- FR-30 Appointment emails for every status change (see [OPERATIONS.md](OPERATIONS.md#notifications)).
- FR-31 Optional SMS (opt-in, BulkSMSBD) for the same events plus 24 h and 2 h reminders.
- FR-32 Admins see failed/exhausted deliveries and can retry exhausted ones.

### 6.9 Integrations
- FR-33 A doctor can connect their own Google Calendar. Confirmed appointments are synced as events titled
  `myDoc Appointment` with no patient details.

### 6.10 Administration
- FR-34 Admin dashboard with counts; lists of users, doctors, assistants, appointments, documents, waiting
  lists, specialties and delivery issues.
- FR-35 Admins assign and unassign assistants to doctors; every change is recorded.

## 7. Non-functional requirements

| Area | Requirement |
|---|---|
| Privacy | Patient data is scoped per doctor. Notifications and calendar events never contain notes, reasons, symptoms or documents. Cancellation reasons are staff-only. |
| Integrity | Unique indexes and row locks prevent double booking and duplicate offers. Every multi-step change runs in one transaction. |
| Auditability | Workspace actions are written to `doctor_workspace_events`; document access to `medical_document_events`; assistant assignments to `assistant_assignment_events`. |
| Reliability | All email, SMS and calendar work is queued, retried with back-off and recoverable by scheduled commands. No duplicate emails or SMS. |
| Security | Role middleware on every area, policies and services re-check access, private file storage, security headers, rate-limited login and password reset, hashed tokens. |
| Performance | Schedule week view ~130 ms on realistic data; dashboards use grouped counts. |
| Accessibility / UI | Bootstrap 5.3, responsive (desktop and phone widths checked). |

## 8. Success measures

- Zero double-booked slots.
- Every appointment change produces exactly one notification per channel and recipient.
- No cross-doctor data access in the permission test suite (`RoleAccessMatrixTest`, `DoctorDataIsolationTest`).

## 9. Glossary

| Term | Meaning |
|---|---|
| Slot | A bookable time of one doctor at one location (`appointment_slots`). |
| Availability window | A weekly recurring time range used to generate slots (`doctor_availabilities`). |
| Pending request | An appointment with status `booked`, waiting for staff to confirm. |
| Workspace | Everything that belongs to one doctor: schedule, appointments, patients, records. |
| Doctor context | The doctor whose workspace an action happens in (the doctor themself, or the doctor an assistant is working for). |
| Actor | The signed-in user who performs an action. |
| Walk-in patient | A patient record without email or usable password, created by staff. |
| Hold | A slot reserved for one waiting-list patient (`status = held`). |
| Ledger | `appointment_notifications`, one row per message to send. |
