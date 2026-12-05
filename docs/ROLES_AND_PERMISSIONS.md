# Roles and Permissions

Four roles live in `users.role`: `patient`, `doctor`, `assistant`, `admin`. The role is always set by server
code (registration, onboarding services, `mydoc:admin`) and never from request input.

## How access is enforced (defence in depth)

1. **Route middleware** — every area is wrapped in `auth` + `role:<role>` (`EnsureUserHasRole`), which also
   refuses deactivated accounts on every request. The assistant workspace adds `works-for-doctor`
   (`EnsureWorksForDoctor`), which checks the live assignment after route-model binding.
2. **Form Requests** — `authorize()` + validation.
3. **Policies** — `AppointmentPolicy`, `AppointmentSlotPolicy`, `DoctorAvailabilityPolicy`, `DoctorProfilePolicy`,
   `MedicalDocumentPolicy`, `UserPolicy`, `WaitlistEntryPolicy`, `AssistantAssignmentPolicy`,
   `AppointmentNotificationPolicy`.
4. **Services** — re-check ownership inside the transaction, after taking row locks.
5. **`DoctorAccess`** — the single source of truth for what a doctor or assistant may do in a doctor's
   workspace. Database-backed on every call; nothing cached in the session.

Hiding a link in the navigation is never the access check.

IDs in URLs or forms never grant access. Another doctor's record returns 403 (or 404). Forged
`doctor_profile_id` / `user_id` fields are ignored.

## Workspace abilities (`App\Services\DoctorAccess`)

| Ability | Doctor | Assistant |
|---|:-:|:-:|
| `view_appointments` | ✅ | ✅ |
| `book_appointments` (for patients, incl. walk-ins) | ✅ | ✅ |
| `confirm_appointments` | ✅ | ✅ |
| `reject_appointments` | ✅ | ✅ |
| `reschedule_appointments` | ✅ | ✅ |
| `cancel_appointments` (reason required) | ✅ | ✅ |
| `start_appointments` | ✅ | ❌ |
| `complete_appointments` | ✅ | ❌ |
| `manage_schedule` (locations, availability windows) | ✅ | ✅ |
| `manage_slots` (generate, block, unblock, waiting list) | ✅ | ✅ |
| `view_patients` | ✅ | ✅ |
| `view_medical_documents` / `preview_` / `download_` | ✅ | ✅ |
| `upload_medical_documents` | ❌ | ✅ |
| `delete_medical_documents` | ❌ | ❌ |
| `register_patients` (create account with one-time password) | ✅ | ✅ |
| `manage_announcements` | ✅ | ✅ |
| `write_prescriptions` (write, finalise, revise, discard) | ✅ | ❌ |
| `view_prescriptions` (final ones; doctors also see their drafts) | ✅ | ✅ |
| `view_payments` (payments page, receipts) | ✅ | ✅ |
| `record_payments` (counter payments) | ✅ | ✅ |
| `refund_payments` | ✅ | ❌ |
| `manage_medicines` (the doctor's medicine list) | ✅ | ✅ |
| `manage_tests` (the doctor's test list) | ✅ | ✅ |
| `mark_arrivals` (mark today's patients arrived, undo) | ✅ | ✅ |
| `prepare_prescriptions` (age, sex, vitals, complaints, allergies, conditions on the draft) | ✅ | ✅ |
| `edit_doctor_profile` | ✅ | ❌ |
| `manage_google_calendar` | ✅ | ❌ |
| `manage_doctor_account` | ❌ (self-service elsewhere) | ❌ |

An assistant may act for a doctor only while **all** hold: the `doctor_assistant` row exists, the assistant is
active, and the doctor is active. Every action is recorded under the assistant's own user id, never as the doctor.

## Role summary

### Patient — `/patient/...`, `/doctors`, `/appointment-slots/...`
- Browse the doctor directory and doctor profiles (active, accepting doctors only).
- Book, view and cancel own appointments (cancel up to 24 h before start); book follow-ups.
- Join, leave and resume waiting lists; accept or decline offers.
- Upload, download and delete **own** medical documents.
- Read and dismiss notices from their doctors.
- View and print their own final prescriptions.
- Pay their own confirmed/completed appointments online (when enabled) and print their receipts.
- Edit profile (name, phone, address, photo, SMS opt-in), change password, deactivate own account.

### Doctor — `/doctor/...`
- Everything in the ability table above for their own profile only.
- Profile (bio, qualifications, specialties, fees, photo, accepting patients), account settings, Google Calendar.
- Prescription pad (letterhead, logo, signature, paper, print mode). Doctor only, own pad only.
- See their current assistants (read-only).

### Doctor Assistant — `/assistant/...`
- Dashboard of assigned doctors; each doctor's workspace at `/assistant/doctors/{doctorProfile}/...`.
- Abilities in the table above, per assigned doctor.
- *My account*: details and assignments read-only; can change password and photo.
- Cannot use doctor, patient or admin pages or change their own role, status or assignments.

### Admin — `/admin/...`
- Dashboard; users (search, edit, activate/deactivate — cannot assign or remove the `doctor` role).
- Doctors: add (sends invitation), edit, resend/cancel invitation, activate/deactivate.
- Assistants: invite, edit, set password, activate/deactivate, assign/unassign doctors.
- Specialties CRUD.
- All final prescriptions (read only), all payments (with receipts, review queue and marking refunds).
- All appointments (read-only — admins do not cancel), all medical documents (inspect, download, delete,
  activity log), waiting lists (read-only), notification delivery issues (retry exhausted).
- Own profile and photo. No password-change page — admins use *Forgot password?*.
- Admins never act inside a doctor's workspace and do not create workspace audit events.

## Medical document visibility

| Who | Can see documents of |
|---|---|
| Patient | Themself only |
| Doctor | Patients with at least one `booked`, `confirmed` or `completed` appointment with them (`MedicalDocument::CARE_STATUSES`). A document's appointment link alone never grants access. |
| Assistant | Same as the doctor, but only inside that doctor's workspace URL. The shared `/medical-documents/...` routes refuse assistants. |
| Admin | All |

## Photo visibility
- Doctor photos (`/doctors/{doctor}/photo`): listed doctors to users who may browse the directory; otherwise only
  the doctor, their assistants and admins.
- User photos (`/users/{user}/photo`): decided by `UserPolicy::viewPhoto`; anyone else gets 404.

## Guest pages
Without a session only these work: login, register, forgot/reset password, doctor and assistant invitation
acceptance, and `/up` (health check). Everything else redirects to login.

## Account states

| State | Meaning |
|---|---|
| Active | `deactivated_at IS NULL` |
| Deactivated | `deactivated_at` set — cannot sign in or be booked; doctors hidden from the directory |
| Invitation pending / expired | Doctor/assistant invited, derived from the invitation token table (account is deactivated until accepted) |
| Must change password | `password_change_required = 1` — only `/set-password` and logout are reachable; session ends when `temporary_password_expires_at` passes |
| Walk-in | `is_walk_in = 1`, no email; cannot sign in until an admin adds an email and the patient uses *Forgot password* |

## Tests that guard permissions
`RoleAccessMatrixTest`, `RoleAuthorizationTest`, `NavigationTest`, `DoctorDataIsolationTest`,
`DoctorAccessAuthorizationTest`, `AssistantWorkspaceTest`, `AssistantMedicalDocumentScopeTest`,
`StaffAppointmentCancellationTest`, `GuestAccessTest`. Update them whenever a permission changes.
