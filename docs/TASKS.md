# Tasks and Roadmap

Status as of **2026-12-05** (last commit `5a65636`, 2026-12-02). Update this file when a task starts or finishes.

Legend: ✅ done · 🟡 partly done · ⬜ not started

## 1. Release 1 — done

| Date | Work |
|---|---|
| 2026-10-11 | Laravel project, roles (patient/doctor/admin), specialties, doctor profiles, availability, slots, appointments |
| 2026-11-02 | Google Calendar sync; schedule calendar and availability |
| 2026-11-04 | Appointment management (confirm, reject, reschedule, complete, history) |
| 2026-11-13 | Authorization policies; email notifications with ledger and queue recovery; doctor onboarding by invitation; password reset; patient list; slot blocking; doctor data isolation; directory access control; secure medical documents with previews; SMS notifications and delivery monitoring; role navigation |
| 2026-11-14 | Doctor Assistant role, invitations, assignments and workspace; staff cancellation with reason; workspace audit log |
| 2026-11-15 | Release 1 QA fixes |
| 2026-11-23 | Expiry of pending requests; practice locations; follow-ups; fee snapshots; waiting list |
| 2026-11-24 | Site-wide UI redesign; photos for all users; walk-in patients; readable URLs (slugs and letter codes); admin profile |
| 2026-11-26 | Faster schedule and dashboards; security headers; slimmer assets; assistant uploads and profiles; staff-created patient accounts with one-time passwords; announcements and patient notices; admin document cards |
| 2026-11-30 | Visit length per availability window (1–120 min) |
| 2026-12-02 | Password-reset privacy fixes; started pending requests shown as expired |
| 2026-12-05 | Full project documentation (`docs/`, README, CLAUDE.md, AGENTS.md) |
| 2026-12-05 | Prescriptions phase 1: patient numbers; prescription pad (letterhead or pre-printed, A4/A5/Letter, logo, signature, live preview, test print) |
| 2026-12-05 | Prescriptions phase 2: write, save draft, finalise, revise, discard and print from the appointment; assistants view/print; patients view/print |
| 2026-12-05 | Prescriptions phase 3 (templates, copy last, medicine autocomplete), prescription-ready email/SMS, admin read access; payments (counter, SSLCommerz online, refunds, receipts, staff and admin lists) |
| 2026-12-05 | Medicine dropdown in the writer and a per-doctor medicine list kept by the doctor and assistants |
| 2026-12-05 | Medicines with form, strength, company and generic name; 100 common medicines with remove-all / add-back |
| 2026-12-05 | Faster visits: assistant prepares the visit, Finish visit and print with one-click follow-up, patient summary with allergies and conditions |

## 2. Known limitations

| # | Limitation | Notes |
|---|---|---|
| L1 | No image re-encoding of uploaded photos/documents | PHP here has no GD extension; files are validated (type, size, dimensions) only |
| L2 | Admins have no change-password page | They use *Forgot password?* |
| L3 | No admin viewer for `doctor_workspace_events` | Data is recorded; no UI |
| L4 | No full manual cross-browser test pass | HTTP rendering tests + headless Chrome checks only |
| L5 | PHP upload limit 2 MB on the dev CLI | Raise `upload_max_filesize`/`post_max_size` for 10 MB documents |
| L6 | BulkSMSBD masking sender ids need Bengali text | Use a non-masking sender id until messages are translated |
| L7 | Walk-in patients cannot sign in until an admin adds an email | By design |
| L8 | Online payment needs the patient's email and Bangladeshi mobile number | SSLCommerz requires both |

## 3. Backlog (Release 2 and later)

| # | Task | Status | Notes |
|---|---|---|---|
| B1 | Voice and video consultations | 🟡 | Data model, `consultation_type`, start-window logic and `BOOKING_REMOTE_CONSULTATIONS` switch exist; needs a call provider and UI |
| B2 | Online payment of consultation fees | ✅ | SSLCommerz driver; must be tested with a sandbox store before going live (B11) |
| B3 | Admin audit-log viewer for workspace events | ⬜ | Table `doctor_workspace_events` is ready |
| B4 | Admin change-password page | ⬜ | Reuse `UpdatePasswordRequest` / `PUT /profile/password` |
| B5 | Bengali SMS (and UI) translations | ⬜ | Enables masking sender ids |
| B6 | Image re-encoding when GD/Imagick is available | ⬜ | Strip metadata, normalise uploads |
| B7 | Manual cross-browser QA pass | ⬜ | |
| B10 | QR / public verification link on printed prescriptions | ⬜ | Needs a decision: a public page conflicts with "no guest access"; QR needs a library |
| B11 | Run an end-to-end SSLCommerz sandbox payment, then switch to live credentials | ⬜ | Register `${APP_URL}/payments/sslcommerz/ipn` as the IPN URL in the merchant panel |
| B12 | Refunds through the SSLCommerz refund API (today refunds are done in the merchant panel and recorded in myDoc) | ⬜ | |
| B14 | Quick typing in the medicine field (`napa 1+1+1 5d af`), template suggested by diagnosis | ⬜ | Next ideas from the doctor-automation list |
| B15 | Automatic weekly slot generation, optional auto-confirm, daily brief for doctors | ⬜ | Follow-up reminders, today's queue, arrivals, medicine safety alerts and My tests are done (FEATURES §24) |
| B16 | Advice and complaint tick boxes learned from what the doctor writes | ✅ | Done: worked out from past final prescriptions plus specialty lists, no table (FEATURES §21) |
| B17 | Send the prescription link to the patient's phone after the visit | ⬜ | |
| B13 | Verify the 100 common medicines against a drug database (e.g. MedEx), or import a full one | ⬜ | Today's list is from general knowledge |

## 4. How to pick up a task

1. Read [PRD.md](PRD.md) for the goal and [FEATURES.md](FEATURES.md) for the rules of the area you touch.
2. Read [ARCHITECTURE.md](ARCHITECTURE.md) §4 (design decisions) — especially locks, the notification ledger and
   `DoctorAccess`.
3. Write or extend feature tests first ([TESTING.md](TESTING.md)).
4. Keep business logic in `app/Services`, thin controllers, Form Requests for validation, policies for access.
5. Add a migration for any schema change and update [DATABASE_SCHEMA.md](DATABASE_SCHEMA.md).
6. Run `vendor/bin/pint --dirty --format agent` and the tests, then update this file.
