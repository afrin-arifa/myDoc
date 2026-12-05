# Route Map

All routes are in [routes/web.php](../routes/web.php). Generated from `php artisan route:list --except-vendor` (234 routes, including the `/up` health check). Regenerate this file when routes change.

- Every route also runs the `web` group: security headers, numbered-URL redirect, the one-time-password gate and session/password binding (except the payment gateway callbacks, which run without session and CSRF).
- Parameters such as `{appointment}` take the 7-letter URL code (old numeric ids still work); `{doctor}` on `/doctors/...` takes the doctor's slug.
- The assistant workspace repeats most doctor routes under `/assistant/doctors/{doctorProfile}/...` using the same controllers.

## Guest and authentication

| Method | URI | Name | Action | Middleware |
|---|---|---|---|---|
| POST | `/assistant/invitation` | assistant.invitation.accept | `Assistant\AssistantInvitationController@store` | guest, throttle:assistant-invitations |
| GET | `/assistant/invitation-accepted` | assistant.invitation.activated | `Assistant\AssistantInvitationController@activated` | guest |
| GET | `/assistant/invitation/{token}` | assistant.invitation.show | `Assistant\AssistantInvitationController@show` | guest, throttle:assistant-invitations |
| POST | `/doctor/invitation` | doctor.invitation.accept | `Doctor\DoctorInvitationController@store` | guest, throttle:doctor-invitations |
| GET | `/doctor/invitation-accepted` | doctor.invitation.activated | `Doctor\DoctorInvitationController@activated` | guest |
| GET | `/doctor/invitation/{token}` | doctor.invitation.show | `Doctor\DoctorInvitationController@show` | guest, throttle:doctor-invitations |
| GET | `/forgot-password` | password.request | `Auth\PasswordResetLinkController@create` | guest |
| POST | `/forgot-password` | password.email | `Auth\PasswordResetLinkController@store` | guest, throttle:password-reset |
| GET | `/login` | login | `Auth\AuthenticatedSessionController@create` | guest |
| POST | `/login` |  | `Auth\AuthenticatedSessionController@store` | guest |
| POST | `/logout` | logout | `Auth\AuthenticatedSessionController@destroy` | auth |
| GET | `/register` | register | `Auth\RegisteredUserController@create` | guest |
| POST | `/register` |  | `Auth\RegisteredUserController@store` | guest, throttle:registration |
| POST | `/reset-password` | password.update | `Auth\NewPasswordController@store` | guest, throttle:password-reset |
| GET | `/reset-password/{token}` | password.reset | `Auth\NewPasswordController@create` | guest |
| GET | `/set-password` | password.first | `Auth\FirstPasswordController@edit` | auth |
| PUT | `/set-password` | password.first.update | `Auth\FirstPasswordController@update` | auth |

## Payment gateway callbacks (no session, no CSRF; see FEATURES §22)

| Method | URI | Name | Action | Middleware |
|---|---|---|---|---|
| POST | `/payments/sslcommerz/ipn` | payments.gateway.ipn | `PaymentGatewayCallbackController@ipn` | throttle:60,1 |
| POST | `/payments/sslcommerz/{result}` | payments.gateway.return | `PaymentGatewayCallbackController@return` | throttle:60,1 |

## Shared (any signed-in role, checked by policies)

| Method | URI | Name | Action | Middleware |
|---|---|---|---|---|
| GET | `/` | home | `HomeController@index` | auth |
| POST | `/announcements/{announcement}/read` | announcements.read | `Doctor\DoctorAnnouncementController@markRead` | auth, role:doctor,assistant |
| DELETE | `/medical-documents/{document}` | medical-documents.destroy | `MedicalDocumentController@destroy` | auth |
| GET | `/medical-documents/{document}/download` | medical-documents.download | `MedicalDocumentController@download` | auth, throttle:60,1 |
| GET | `/medical-documents/{document}/preview` | medical-documents.preview | `MedicalDocumentController@preview` | auth, throttle:120,1 |
| PUT | `/profile/password` | profile.password.update | `ProfileController@updatePassword` | auth |
| GET | `/users/{user}/photo` | users.photo | `UserPhotoController@show` | auth |

## Patient and doctor directory

| Method | URI | Name | Action | Middleware |
|---|---|---|---|---|
| POST | `/appointment-slots/{slot}/book` | appointment-slots.book | `AppointmentController@store` | auth, role:patient |
| GET | `/appointment-slots/{slot}/confirm` | appointment-slots.confirm | `AppointmentController@confirm` | auth, role:patient |
| POST | `/appointments/{appointment}/cancel` | appointments.cancel | `AppointmentController@cancel` | auth, role:patient |
| GET | `/doctors` | doctors.index | `DoctorDirectoryController@index` | auth, role:patient,admin |
| GET | `/doctors/{doctor}` | doctors.show | `DoctorDirectoryController@show` | auth, role:patient,admin |
| GET | `/doctors/{doctor}/photo` | doctors.photo | `DoctorPhotoController@show` | auth |
| POST | `/doctors/{doctor}/waitlist` | patient.waitlist.store | `PatientWaitlistController@store` | auth, role:patient, throttle:10,1 |
| DELETE | `/patient/account` | patient.account.deactivate | `ProfileController@deactivate` | auth, role:patient |
| POST | `/patient/announcements/{announcement}/dismiss` | patient.announcements.dismiss | `PatientAnnouncementController@dismiss` | auth, role:patient |
| GET | `/patient/appointments` | patient.appointments.index | `AppointmentController@index` | auth, role:patient |
| GET | `/patient/appointments/{appointment}` | patient.appointments.show | `AppointmentController@show` | auth, role:patient |
| POST | `/patient/appointments/{appointment}/pay` | patient.payments.start | `PatientPaymentController@start` | auth, role:patient, throttle:10,1 |
| GET | `/patient/dashboard` | patient.dashboard | `AppointmentController@index` | auth, role:patient |
| GET | `/patient/documents` | patient.documents.index | `MedicalDocumentController@index` | auth, role:patient |
| POST | `/patient/documents` | patient.documents.store | `MedicalDocumentController@store` | auth, role:patient, throttle:20,1 |
| GET | `/patient/notices` | patient.announcements.index | `PatientAnnouncementController@index` | auth, role:patient |
| GET | `/patient/payments/{payment}/receipt` | patient.payments.receipt | `PatientPaymentController@receipt` | auth, role:patient |
| GET | `/patient/prescriptions/{prescription}` | patient.prescriptions.show | `PatientPrescriptionController@show` | auth, role:patient |
| GET | `/patient/prescriptions/{prescription}/print` | patient.prescriptions.print | `PatientPrescriptionController@print` | auth, role:patient |
| GET | `/patient/profile` | patient.profile | `ProfileController@patient` | auth, role:patient |
| PUT | `/patient/profile` | patient.profile.update | `ProfileController@updatePatient` | auth, role:patient |
| GET | `/patient/waitlist` | patient.waitlist.index | `PatientWaitlistController@index` | auth, role:patient |
| GET | `/patient/waitlist/offers/{offer}` | patient.waitlist.offers.show | `PatientWaitlistController@showOffer` | auth, role:patient |
| POST | `/patient/waitlist/offers/{offer}/accept` | patient.waitlist.offers.accept | `PatientWaitlistController@accept` | auth, role:patient |
| POST | `/patient/waitlist/offers/{offer}/decline` | patient.waitlist.offers.decline | `PatientWaitlistController@decline` | auth, role:patient |
| DELETE | `/patient/waitlist/{entry}` | patient.waitlist.destroy | `PatientWaitlistController@destroy` | auth, role:patient |
| PATCH | `/patient/waitlist/{entry}/resume` | patient.waitlist.resume | `PatientWaitlistController@resume` | auth, role:patient |

## Doctor (`role:doctor`)

| Method | URI | Name | Action | Middleware |
|---|---|---|---|---|
| PUT | `/doctor/account` | doctor.account.update | `Doctor\DoctorProfileController@updateAccount` | auth, role:doctor |
| GET | `/doctor/announcements` | doctor.announcements.index | `Doctor\DoctorAnnouncementController@index` | auth, role:doctor |
| POST | `/doctor/announcements` | doctor.announcements.store | `Doctor\DoctorAnnouncementController@store` | auth, role:doctor, throttle:20,1 |
| DELETE | `/doctor/announcements/{announcement}` | doctor.announcements.destroy | `Doctor\DoctorAnnouncementController@destroy` | auth, role:doctor |
| GET | `/doctor/appointments` | doctor.appointments.index | `Doctor\DoctorAppointmentController@index` | auth, role:doctor |
| POST | `/doctor/appointments` | doctor.appointments.store | `Doctor\DoctorAppointmentController@store` | auth, role:doctor |
| GET | `/doctor/appointments/create` | doctor.appointments.create | `Doctor\DoctorAppointmentController@create` | auth, role:doctor |
| GET | `/doctor/appointments/{appointment}` | doctor.appointments.show | `Doctor\DoctorAppointmentController@show` | auth, role:doctor |
| POST | `/doctor/appointments/{appointment}/cancel` | doctor.appointments.cancel | `Doctor\DoctorAppointmentController@cancel` | auth, role:doctor |
| POST | `/doctor/appointments/{appointment}/complete` | doctor.appointments.complete | `Doctor\DoctorAppointmentController@complete` | auth, role:doctor |
| POST | `/doctor/appointments/{appointment}/confirm` | doctor.appointments.confirm | `Doctor\DoctorAppointmentController@confirm` | auth, role:doctor |
| POST | `/doctor/appointments/{appointment}/payments` | doctor.payments.store | `Doctor\DoctorPaymentController@store` | auth, role:doctor, throttle:30,1 |
| POST | `/doctor/appointments/{appointment}/prescription` | doctor.prescriptions.store | `Doctor\PrescriptionController@store` | auth, role:doctor, throttle:60,1 |
| GET | `/doctor/appointments/{appointment}/prescription/create` | doctor.prescriptions.create | `Doctor\PrescriptionController@create` | auth, role:doctor |
| POST | `/doctor/appointments/{appointment}/reject` | doctor.appointments.reject | `Doctor\DoctorAppointmentController@reject` | auth, role:doctor |
| GET | `/doctor/appointments/{appointment}/reschedule` | doctor.appointments.reschedule | `Doctor\DoctorAppointmentController@rescheduleForm` | auth, role:doctor |
| POST | `/doctor/appointments/{appointment}/reschedule` | doctor.appointments.reschedule.store | `Doctor\DoctorAppointmentController@reschedule` | auth, role:doctor |
| POST | `/doctor/appointments/{appointment}/start` | doctor.appointments.start | `Doctor\DoctorAppointmentController@start` | auth, role:doctor |
| GET | `/doctor/assistants` | doctor.assistants.index | `Doctor\DoctorAssistantController@index` | auth, role:doctor |
| GET | `/doctor/assistants/{assistant}` | doctor.assistants.show | `Doctor\DoctorAssistantController@show` | auth, role:doctor |
| POST | `/doctor/availability` | doctor.availability.store | `Doctor\DoctorAvailabilityController@store` | auth, role:doctor |
| PATCH | `/doctor/availability/{availability}` | doctor.availability.update | `Doctor\DoctorAvailabilityController@update` | auth, role:doctor |
| DELETE | `/doctor/availability/{availability}` | doctor.availability.destroy | `Doctor\DoctorAvailabilityController@destroy` | auth, role:doctor |
| GET | `/doctor/dashboard` | doctor.dashboard | `Doctor\DoctorProfileController@show` | auth, role:doctor |
| GET | `/doctor/google-calendar/callback` | doctor.google-calendar.callback | `Doctor\GoogleCalendarController@callback` | auth, role:doctor |
| GET | `/doctor/google-calendar/connect` | doctor.google-calendar.connect | `Doctor\GoogleCalendarController@connect` | auth, role:doctor |
| DELETE | `/doctor/google-calendar/disconnect` | doctor.google-calendar.disconnect | `Doctor\GoogleCalendarController@disconnect` | auth, role:doctor |
| POST | `/doctor/locations` | doctor.locations.store | `Doctor\DoctorLocationController@store` | auth, role:doctor |
| PATCH | `/doctor/locations/{location}` | doctor.locations.update | `Doctor\DoctorLocationController@update` | auth, role:doctor |
| DELETE | `/doctor/locations/{location}` | doctor.locations.destroy | `Doctor\DoctorLocationController@destroy` | auth, role:doctor |
| PATCH | `/doctor/locations/{location}/status` | doctor.locations.status | `Doctor\DoctorLocationController@updateStatus` | auth, role:doctor |
| GET | `/doctor/medical-records` | doctor.medical-records.index | `Doctor\DoctorMedicalRecordController@index` | auth, role:doctor |
| GET | `/doctor/patients` | doctor.patients.index | `Doctor\DoctorPatientController@index` | auth, role:doctor |
| POST | `/doctor/patients` | doctor.patients.store | `Doctor\DoctorPatientController@store` | auth, role:doctor, throttle:20,1 |
| GET | `/doctor/patients/create` | doctor.patients.create | `Doctor\DoctorPatientController@create` | auth, role:doctor |
| GET | `/doctor/patients/search` | doctor.patients.search | `Doctor\DoctorAppointmentController@searchPatients` | auth, role:doctor, throttle:60,1 |
| POST | `/doctor/patients/{patient}/one-time-password` | doctor.patients.password | `Doctor\DoctorPatientController@issuePassword` | auth, role:doctor, throttle:20,1 |
| GET | `/doctor/payments` | doctor.payments.index | `Doctor\DoctorPaymentController@index` | auth, role:doctor |
| GET | `/doctor/payments/{payment}/receipt` | doctor.payments.receipt | `Doctor\DoctorPaymentController@receipt` | auth, role:doctor |
| POST | `/doctor/payments/{payment}/refund` | doctor.payments.refund | `Doctor\DoctorPaymentController@refund` | auth, role:doctor, throttle:30,1 |
| GET | `/doctor/prescription-pad` | doctor.prescription-pad.edit | `Doctor\PrescriptionPadController@edit` | auth, role:doctor |
| PUT | `/doctor/prescription-pad` | doctor.prescription-pad.update | `Doctor\PrescriptionPadController@update` | auth, role:doctor |
| GET | `/doctor/prescription-pad/print` | doctor.prescription-pad.print | `Doctor\PrescriptionPadController@print` | auth, role:doctor |
| GET | `/doctor/prescription-templates` | doctor.prescription-templates.index | `Doctor\PrescriptionTemplateController@index` | auth, role:doctor |
| DELETE | `/doctor/prescription-templates/{template}` | doctor.prescription-templates.destroy | `Doctor\PrescriptionTemplateController@destroy` | auth, role:doctor |
| GET | `/doctor/prescriptions/{prescription}` | doctor.prescriptions.show | `Doctor\PrescriptionController@show` | auth, role:doctor |
| PUT | `/doctor/prescriptions/{prescription}` | doctor.prescriptions.update | `Doctor\PrescriptionController@update` | auth, role:doctor, throttle:60,1 |
| DELETE | `/doctor/prescriptions/{prescription}` | doctor.prescriptions.destroy | `Doctor\PrescriptionController@destroy` | auth, role:doctor |
| GET | `/doctor/prescriptions/{prescription}/edit` | doctor.prescriptions.edit | `Doctor\PrescriptionController@edit` | auth, role:doctor |
| GET | `/doctor/prescriptions/{prescription}/print` | doctor.prescriptions.print | `Doctor\PrescriptionController@print` | auth, role:doctor |
| POST | `/doctor/prescriptions/{prescription}/revise` | doctor.prescriptions.revise | `Doctor\PrescriptionController@revise` | auth, role:doctor |
| POST | `/doctor/prescriptions/{prescription}/template` | doctor.prescription-templates.store | `Doctor\PrescriptionTemplateController@store` | auth, role:doctor, throttle:20,1 |
| GET | `/doctor/profile` | doctor.profile | `Doctor\DoctorProfileController@profile` | auth, role:doctor |
| PUT | `/doctor/profile` | doctor.profile.update | `Doctor\DoctorProfileController@update` | auth, role:doctor |
| GET | `/doctor/schedule` | doctor.schedule | `Doctor\DoctorScheduleController@index` | auth, role:doctor |
| GET | `/doctor/settings` | doctor.settings | `Doctor\DoctorProfileController@settings` | auth, role:doctor |
| POST | `/doctor/slots/generate` | doctor.slots.generate | `Doctor\DoctorSlotController@store` | auth, role:doctor |
| POST | `/doctor/slots/preview` | doctor.slots.preview | `Doctor\DoctorSlotController@preview` | auth, role:doctor |
| POST | `/doctor/slots/{slot}/block` | doctor.slots.block | `Doctor\DoctorSlotController@block` | auth, role:doctor |
| DELETE | `/doctor/slots/{slot}/block` | doctor.slots.unblock | `Doctor\DoctorSlotController@unblock` | auth, role:doctor |
| POST | `/doctor/waitlist/entries/{entry}/offer` | doctor.waitlist.offer | `Doctor\DoctorWaitlistController@offer` | auth, role:doctor |
| POST | `/doctor/waitlist/offers/{offer}/withdraw` | doctor.waitlist.withdraw | `Doctor\DoctorWaitlistController@withdraw` | auth, role:doctor |
| PATCH | `/doctor/waitlist/settings` | doctor.waitlist.settings | `Doctor\DoctorWaitlistController@updateSettings` | auth, role:doctor |
| GET | `/doctor/medicines` | doctor.medicines.index | `Doctor\DoctorMedicineController@index` | auth, role:doctor |
| POST | `/doctor/medicines` | doctor.medicines.store | `Doctor\DoctorMedicineController@store` | auth, role:doctor, throttle:60,1 |
| PATCH | `/doctor/medicines/{medicine}` | doctor.medicines.update | `Doctor\DoctorMedicineController@update` | auth, role:doctor, throttle:60,1 |
| DELETE | `/doctor/medicines/{medicine}` | doctor.medicines.destroy | `Doctor\DoctorMedicineController@destroy` | auth, role:doctor |
| POST | `/doctor/medicines/common/remove` | doctor.medicines.common.remove | `Doctor\DoctorMedicineController@removeCommon` | auth, role:doctor, throttle:10,1 |
| POST | `/doctor/medicines/common/restore` | doctor.medicines.common.restore | `Doctor\DoctorMedicineController@restoreCommon` | auth, role:doctor, throttle:10,1 |
| GET | `/doctor/tests` | doctor.tests.index | `Doctor\DoctorTestController@index` | auth, role:doctor |
| POST | `/doctor/tests` | doctor.tests.store | `Doctor\DoctorTestController@store` | auth, role:doctor, throttle:60,1 |
| DELETE | `/doctor/tests/{test}` | doctor.tests.destroy | `Doctor\DoctorTestController@destroy` | auth, role:doctor |
| POST | `/doctor/tests/common/remove` | doctor.tests.common.remove | `Doctor\DoctorTestController@removeCommon` | auth, role:doctor, throttle:10,1 |
| POST | `/doctor/tests/common/restore` | doctor.tests.common.restore | `Doctor\DoctorTestController@restoreCommon` | auth, role:doctor, throttle:10,1 |
| GET | `/doctor/queue` | doctor.queue | `Doctor\DoctorQueueController@index` | auth, role:doctor |
| POST | `/doctor/appointments/{appointment}/arrived` | doctor.appointments.arrived | `Doctor\DoctorAppointmentController@markArrived` | auth, role:doctor, throttle:60,1 |
| DELETE | `/doctor/appointments/{appointment}/arrived` | doctor.appointments.arrived.undo | `Doctor\DoctorAppointmentController@undoArrived` | auth, role:doctor, throttle:60,1 |

## Doctor Assistant (`role:assistant`; workspace routes add `works-for-doctor`)

| Method | URI | Name | Action | Middleware |
|---|---|---|---|---|
| GET | `/assistant/account` | assistant.account | `Assistant\AssistantAccountController@show` | auth, role:assistant |
| PUT | `/assistant/account/photo` | assistant.account.photo | `Assistant\AssistantAccountController@updatePhoto` | auth, role:assistant |
| GET | `/assistant/dashboard` | assistant.dashboard | `Assistant\AssistantDashboardController@dashboard` | auth, role:assistant |
| GET | `/assistant/doctors` | assistant.doctors.index | `Assistant\AssistantDashboardController@doctors` | auth, role:assistant |
| GET | `/assistant/doctors/{doctorProfile}` | assistant.workspace.show | `Assistant\AssistantDashboardController@workspace` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/announcements` | assistant.workspace.announcements.index | `Doctor\DoctorAnnouncementController@index` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/announcements` | assistant.workspace.announcements.store | `Doctor\DoctorAnnouncementController@store` | auth, role:assistant, works-for-doctor, throttle:20,1 |
| DELETE | `/assistant/doctors/{doctorProfile}/announcements/{announcement}` | assistant.workspace.announcements.destroy | `Doctor\DoctorAnnouncementController@destroy` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/appointments` | assistant.workspace.appointments.index | `Doctor\DoctorAppointmentController@index` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/appointments` | assistant.workspace.appointments.store | `Doctor\DoctorAppointmentController@store` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/appointments/create` | assistant.workspace.appointments.create | `Doctor\DoctorAppointmentController@create` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/appointments/{appointment}` | assistant.workspace.appointments.show | `Doctor\DoctorAppointmentController@show` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/appointments/{appointment}/cancel` | assistant.workspace.appointments.cancel | `Doctor\DoctorAppointmentController@cancel` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/appointments/{appointment}/confirm` | assistant.workspace.appointments.confirm | `Doctor\DoctorAppointmentController@confirm` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/appointments/{appointment}/payments` | assistant.workspace.payments.store | `Doctor\DoctorPaymentController@store` | auth, role:assistant, works-for-doctor, throttle:30,1 |
| POST | `/assistant/doctors/{doctorProfile}/appointments/{appointment}/reject` | assistant.workspace.appointments.reject | `Doctor\DoctorAppointmentController@reject` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/appointments/{appointment}/reschedule` | assistant.workspace.appointments.reschedule | `Doctor\DoctorAppointmentController@rescheduleForm` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/appointments/{appointment}/reschedule` | assistant.workspace.appointments.reschedule.store | `Doctor\DoctorAppointmentController@reschedule` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/availability` | assistant.workspace.availability.store | `Doctor\DoctorAvailabilityController@store` | auth, role:assistant, works-for-doctor |
| PATCH | `/assistant/doctors/{doctorProfile}/availability/{availability}` | assistant.workspace.availability.update | `Doctor\DoctorAvailabilityController@update` | auth, role:assistant, works-for-doctor |
| DELETE | `/assistant/doctors/{doctorProfile}/availability/{availability}` | assistant.workspace.availability.destroy | `Doctor\DoctorAvailabilityController@destroy` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/locations` | assistant.workspace.locations.store | `Doctor\DoctorLocationController@store` | auth, role:assistant, works-for-doctor |
| PATCH | `/assistant/doctors/{doctorProfile}/locations/{location}` | assistant.workspace.locations.update | `Doctor\DoctorLocationController@update` | auth, role:assistant, works-for-doctor |
| DELETE | `/assistant/doctors/{doctorProfile}/locations/{location}` | assistant.workspace.locations.destroy | `Doctor\DoctorLocationController@destroy` | auth, role:assistant, works-for-doctor |
| PATCH | `/assistant/doctors/{doctorProfile}/locations/{location}/status` | assistant.workspace.locations.status | `Doctor\DoctorLocationController@updateStatus` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/medical-documents/{document}/download` | assistant.workspace.medical-documents.download | `MedicalDocumentController@download` | auth, role:assistant, works-for-doctor, throttle:60,1 |
| GET | `/assistant/doctors/{doctorProfile}/medical-documents/{document}/preview` | assistant.workspace.medical-documents.preview | `MedicalDocumentController@preview` | auth, role:assistant, works-for-doctor, throttle:120,1 |
| GET | `/assistant/doctors/{doctorProfile}/medical-records` | assistant.workspace.medical-records.index | `Doctor\DoctorMedicalRecordController@index` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/medical-records` | assistant.workspace.medical-records.store | `Doctor\DoctorMedicalRecordController@store` | auth, role:assistant, works-for-doctor, throttle:20,1 |
| GET | `/assistant/doctors/{doctorProfile}/medical-records/patients` | assistant.workspace.medical-records.patients | `Doctor\DoctorMedicalRecordController@searchPatients` | auth, role:assistant, works-for-doctor, throttle:60,1 |
| GET | `/assistant/doctors/{doctorProfile}/patients` | assistant.workspace.patients.index | `Doctor\DoctorPatientController@index` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/patients` | assistant.workspace.patients.store | `Doctor\DoctorPatientController@store` | auth, role:assistant, works-for-doctor, throttle:20,1 |
| GET | `/assistant/doctors/{doctorProfile}/patients/create` | assistant.workspace.patients.create | `Doctor\DoctorPatientController@create` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/patients/search` | assistant.workspace.patients.search | `Doctor\DoctorAppointmentController@searchPatients` | auth, role:assistant, works-for-doctor, throttle:60,1 |
| POST | `/assistant/doctors/{doctorProfile}/patients/{patient}/one-time-password` | assistant.workspace.patients.password | `Doctor\DoctorPatientController@issuePassword` | auth, role:assistant, works-for-doctor, throttle:20,1 |
| GET | `/assistant/doctors/{doctorProfile}/payments` | assistant.workspace.payments.index | `Doctor\DoctorPaymentController@index` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/payments/{payment}/receipt` | assistant.workspace.payments.receipt | `Doctor\DoctorPaymentController@receipt` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/prescriptions/{prescription}` | assistant.workspace.prescriptions.show | `Doctor\PrescriptionController@show` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/prescriptions/{prescription}/print` | assistant.workspace.prescriptions.print | `Doctor\PrescriptionController@print` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/schedule` | assistant.workspace.schedule | `Doctor\DoctorScheduleController@index` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/slots/generate` | assistant.workspace.slots.generate | `Doctor\DoctorSlotController@store` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/slots/preview` | assistant.workspace.slots.preview | `Doctor\DoctorSlotController@preview` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/slots/{slot}/block` | assistant.workspace.slots.block | `Doctor\DoctorSlotController@block` | auth, role:assistant, works-for-doctor |
| DELETE | `/assistant/doctors/{doctorProfile}/slots/{slot}/block` | assistant.workspace.slots.unblock | `Doctor\DoctorSlotController@unblock` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/waitlist/entries/{entry}/offer` | assistant.workspace.waitlist.offer | `Doctor\DoctorWaitlistController@offer` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/waitlist/offers/{offer}/withdraw` | assistant.workspace.waitlist.withdraw | `Doctor\DoctorWaitlistController@withdraw` | auth, role:assistant, works-for-doctor |
| PATCH | `/assistant/doctors/{doctorProfile}/waitlist/settings` | assistant.workspace.waitlist.settings | `Doctor\DoctorWaitlistController@updateSettings` | auth, role:assistant, works-for-doctor |
| GET | `/assistant/doctors/{doctorProfile}/medicines` | assistant.workspace.medicines.index | `Doctor\DoctorMedicineController@index` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/medicines` | assistant.workspace.medicines.store | `Doctor\DoctorMedicineController@store` | auth, role:assistant, works-for-doctor, throttle:60,1 |
| PATCH | `/assistant/doctors/{doctorProfile}/medicines/{medicine}` | assistant.workspace.medicines.update | `Doctor\DoctorMedicineController@update` | auth, role:assistant, works-for-doctor, throttle:60,1 |
| DELETE | `/assistant/doctors/{doctorProfile}/medicines/{medicine}` | assistant.workspace.medicines.destroy | `Doctor\DoctorMedicineController@destroy` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/medicines/common/remove` | assistant.workspace.medicines.common.remove | `Doctor\DoctorMedicineController@removeCommon` | auth, role:assistant, works-for-doctor, throttle:10,1 |
| POST | `/assistant/doctors/{doctorProfile}/medicines/common/restore` | assistant.workspace.medicines.common.restore | `Doctor\DoctorMedicineController@restoreCommon` | auth, role:assistant, works-for-doctor, throttle:10,1 |
| GET | `/assistant/doctors/{doctorProfile}/tests` | assistant.workspace.tests.index | `Doctor\DoctorTestController@index` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/tests` | assistant.workspace.tests.store | `Doctor\DoctorTestController@store` | auth, role:assistant, works-for-doctor, throttle:60,1 |
| DELETE | `/assistant/doctors/{doctorProfile}/tests/{test}` | assistant.workspace.tests.destroy | `Doctor\DoctorTestController@destroy` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/tests/common/remove` | assistant.workspace.tests.common.remove | `Doctor\DoctorTestController@removeCommon` | auth, role:assistant, works-for-doctor, throttle:10,1 |
| POST | `/assistant/doctors/{doctorProfile}/tests/common/restore` | assistant.workspace.tests.common.restore | `Doctor\DoctorTestController@restoreCommon` | auth, role:assistant, works-for-doctor, throttle:10,1 |
| GET | `/assistant/doctors/{doctorProfile}/queue` | assistant.workspace.queue | `Doctor\DoctorQueueController@index` | auth, role:assistant, works-for-doctor |
| POST | `/assistant/doctors/{doctorProfile}/appointments/{appointment}/arrived` | assistant.workspace.appointments.arrived | `Doctor\DoctorAppointmentController@markArrived` | auth, role:assistant, works-for-doctor, throttle:60,1 |
| DELETE | `/assistant/doctors/{doctorProfile}/appointments/{appointment}/arrived` | assistant.workspace.appointments.arrived.undo | `Doctor\DoctorAppointmentController@undoArrived` | auth, role:assistant, works-for-doctor, throttle:60,1 |
| GET | `/assistant/doctors/{doctorProfile}/appointments/{appointment}/prepare` | assistant.workspace.appointments.prepare | `Doctor\PrescriptionIntakeController@edit` | auth, role:assistant, works-for-doctor |
| PUT | `/assistant/doctors/{doctorProfile}/appointments/{appointment}/prepare` | assistant.workspace.appointments.prepare.update | `Doctor\PrescriptionIntakeController@update` | auth, role:assistant, works-for-doctor, throttle:60,1 |

## Admin (`role:admin`)

| Method | URI | Name | Action | Middleware |
|---|---|---|---|---|
| GET | `/admin/appointments` | admin.appointments.index | `Admin\AdminAppointmentController@index` | auth, role:admin |
| GET | `/admin/appointments/{appointment}` | admin.appointments.show | `Admin\AdminAppointmentController@show` | auth, role:admin |
| GET | `/admin/assistants` | admin.assistants.index | `Admin\AdminAssistantController@index` | auth, role:admin |
| POST | `/admin/assistants` | admin.assistants.store | `Admin\AdminAssistantController@store` | auth, role:admin |
| GET | `/admin/assistants/create` | admin.assistants.create | `Admin\AdminAssistantController@create` | auth, role:admin |
| GET | `/admin/assistants/{assistant}` | admin.assistants.show | `Admin\AdminAssistantController@show` | auth, role:admin |
| PATCH | `/admin/assistants/{assistant}` | admin.assistants.update | `Admin\AdminAssistantController@update` | auth, role:admin |
| POST | `/admin/assistants/{assistant}/assignments` | admin.assistants.assignments.store | `Admin\AdminAssistantController@storeAssignments` | auth, role:admin |
| DELETE | `/admin/assistants/{assistant}/assignments/{doctor}` | admin.assistants.assignments.destroy | `Admin\AdminAssistantController@destroyAssignment` | auth, role:admin |
| GET | `/admin/assistants/{assistant}/edit` | admin.assistants.edit | `Admin\AdminAssistantController@edit` | auth, role:admin |
| POST | `/admin/assistants/{assistant}/invitation` | admin.assistants.invitation | `Admin\AdminAssistantController@resendInvitation` | auth, role:admin, throttle:10,1 |
| PUT | `/admin/assistants/{assistant}/password` | admin.assistants.password | `Admin\AdminAssistantController@updatePassword` | auth, role:admin |
| PATCH | `/admin/assistants/{assistant}/status` | admin.assistants.status | `Admin\AdminAssistantController@updateStatus` | auth, role:admin |
| GET | `/admin/dashboard` | admin.dashboard | `Admin\AdminDashboardController@index` | auth, role:admin |
| GET | `/admin/doctors` | admin.doctors.index | `Admin\AdminDoctorController@index` | auth, role:admin |
| POST | `/admin/doctors` | admin.doctors.store | `Admin\AdminDoctorController@store` | auth, role:admin |
| GET | `/admin/doctors/create` | admin.doctors.create | `Admin\AdminDoctorController@create` | auth, role:admin |
| GET | `/admin/doctors/{doctor}` | admin.doctors.show | `Admin\AdminDoctorController@show` | auth, role:admin |
| PATCH | `/admin/doctors/{doctor}` | admin.doctors.update | `Admin\AdminDoctorController@update` | auth, role:admin |
| POST | `/admin/doctors/{doctor}/invitation` | admin.doctors.invitation | `Admin\AdminDoctorController@resendInvitation` | auth, role:admin, throttle:10,1 |
| PATCH | `/admin/doctors/{doctor}/status` | admin.doctors.status | `Admin\AdminDoctorController@updateStatus` | auth, role:admin |
| GET | `/admin/medical-documents` | admin.medical-documents.index | `Admin\AdminMedicalDocumentController@index` | auth, role:admin |
| GET | `/admin/medical-documents/{document}` | admin.medical-documents.show | `Admin\AdminMedicalDocumentController@show` | auth, role:admin |
| GET | `/admin/payments` | admin.payments.index | `Admin\AdminPaymentController@index` | auth, role:admin |
| GET | `/admin/payments/{payment}/receipt` | admin.payments.receipt | `Admin\AdminPaymentController@receipt` | auth, role:admin |
| POST | `/admin/payments/{payment}/refund` | admin.payments.refund | `Admin\AdminPaymentController@refund` | auth, role:admin, throttle:30,1 |
| GET | `/admin/prescriptions` | admin.prescriptions.index | `Admin\AdminPrescriptionController@index` | auth, role:admin |
| GET | `/admin/prescriptions/{prescription}` | admin.prescriptions.show | `Admin\AdminPrescriptionController@show` | auth, role:admin |
| GET | `/admin/prescriptions/{prescription}/print` | admin.prescriptions.print | `Admin\AdminPrescriptionController@print` | auth, role:admin |
| GET | `/admin/profile` | admin.profile | `ProfileController@admin` | auth, role:admin |
| PUT | `/admin/profile` | admin.profile.update | `ProfileController@updateAdmin` | auth, role:admin |
| GET | `/admin/sms-issues` | admin.sms-issues.index | `Admin\AdminSmsIssueController@index` | auth, role:admin |
| POST | `/admin/sms-issues/{notification}/retry` | admin.sms-issues.retry | `Admin\AdminSmsIssueController@retry` | auth, role:admin, throttle:30,1 |
| GET | `/admin/specialties` | admin.specialties.index | `Admin\AdminSpecialtyController@index` | auth, role:admin |
| POST | `/admin/specialties` | admin.specialties.store | `Admin\AdminSpecialtyController@store` | auth, role:admin |
| PATCH | `/admin/specialties/{specialty}` | admin.specialties.update | `Admin\AdminSpecialtyController@update` | auth, role:admin |
| DELETE | `/admin/specialties/{specialty}` | admin.specialties.destroy | `Admin\AdminSpecialtyController@destroy` | auth, role:admin |
| GET | `/admin/users` | admin.users.index | `Admin\AdminUserController@index` | auth, role:admin |
| GET | `/admin/users/{user}` | admin.users.show | `Admin\AdminUserController@show` | auth, role:admin |
| PATCH | `/admin/users/{user}` | admin.users.update | `Admin\AdminUserController@update` | auth, role:admin |
| GET | `/admin/waitlist` | admin.waitlist.index | `Admin\AdminWaitlistController@index` | auth, role:admin |
