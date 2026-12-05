# Testing

## Setup

- **PHPUnit 12**, feature tests only in practice (`tests/Feature`, ~91 classes, 834 tests). `tests/Unit` holds only
  the example test.
- Tests run on **in-memory SQLite** (`phpunit.xml`: `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`). They never
  touch the MySQL database. PHP 8.5 must have `pdo_sqlite`.
- Mail, queue, notifications and the SMS gateway (`FakeSmsGateway`) are faked where needed. Nothing real is sent.
- Almost every test class uses `RefreshDatabase`, so all migrations must run on SQLite too. The queue is `sync`, cache and mail are `array` in tests.

## Commands

```bash
php artisan test --compact                                  # whole suite
php artisan test --compact tests/Feature/WaitlistTest.php   # one file
php artisan test --compact --filter=test_patient_cannot_book_overlapping_appointments
vendor/bin/pint --dirty --format agent                      # format changed PHP files
npm run build                                               # make sure assets compile
```

`composer test` clears the config cache and runs the suite.

## Conventions

- Create tests with `php artisan make:test --phpunit SomethingTest` (feature test by default).
- Test method names are snake_case sentences: `test_assistant_cannot_complete_appointment`.
- Build data with factories (`UserFactory`, `DoctorLocationFactory`, `WaitlistEntryFactory`,
  `WaitlistOfferFactory`) and check for existing states before setting attributes by hand. Many tests build doctors,
  slots and appointments with small helper methods inside the test class — reuse the pattern of a sibling test.
- Assert behaviour through HTTP (`$this->actingAs($user)->post(route(...))`) and the database
  (`assertDatabaseHas`), not internal calls, unless testing a service directly.
- For every permission change, add both the allowed and the refused case (403/404/redirect).
- Run the narrowest set of tests that covers a change, then the full suite before committing.

## Where things are tested

| Area | Test classes |
|---|---|
| Roles and access | `RoleAccessMatrixTest`, `RoleAuthorizationTest`, `NavigationTest`, `GuestAccessTest`, `DoctorAccessAuthorizationTest`, `DoctorDataIsolationTest` |
| Authentication | `AuthenticationTest`, `LoginRateLimitingTest`, `PasswordResetTest`, `PasswordChangeSessionTest`, `PatientRegistrationTest` |
| Doctor onboarding | `DoctorOnboardingTest`, `DoctorManagementTest`, `DoctorAccountStatusTest`, `AdminUserOnboardingRulesTest` |
| Assistants | `AssistantInvitationTest`, `AssistantLoginTest`, `AssistantWorkspaceTest`, `AssistantAssignmentManagementTest`, `AssistantScenariosTest`, `AssistantAccountTest`, `AssistantMedicalDocumentScopeTest`, `AdminAssistantManagementTest` |
| Booking | `AppointmentBookingTest`, `BookingIntegrityTest`, `BookingCorrectionsTest`, `AppointmentAuthorizationTest`, `DirectoryBookingUiTest` |
| Schedule and slots | `SlotGenerationTest`, `SlotDurationTest`, `SlotBlockingTest`, `ScheduleIntegrityTest`, `DoctorLocationTest`, `RescheduleFormTest` |
| Lifecycle | `StaffAppointmentCancellationTest`, `FollowUpAppointmentTest`, `ConsultationFeeSnapshotTest`, `PatientUpcomingAppointmentsTest` |
| Waiting list | `WaitlistTest` |
| Staff-created patients | `WalkInPatientTest`, `PatientLookupTest`, `DoctorPatientListTest` |
| Announcements | `DoctorAnnouncementTest` |
| Prescriptions | `PrescriptionPadTest`, `PrescriptionTest`, `PrescriptionPhrasePicksTest`, `PatientNumberTest`, `DoctorMedicineTest`, `VisitPreparationTest` |
| Payments | `PaymentTest` (uses `FakePaymentGateway`; never a real gateway) |
| Medical records | `MedicalDocumentPatientTest`, `MedicalDocumentDoctorAccessTest`, `MedicalDocumentAdminTest`, `MedicalDocumentPreviewTest`, `MedicalDocumentDoctorCardsTest` |
| Notifications | `AppointmentEmailNotificationTest`, `AppointmentEmailQueueRecoveryTest`, `AppointmentSmsNotificationTest`, `AppointmentSmsDeliveryTest`, `AppointmentSmsReminderTest`, `BulkSmsBdDeliveryOutcomeTest`, `SmsPreferenceTest`, `AdminSmsIssuesTest` |
| Google Calendar | `GoogleCalendarTest`, `GoogleCalendarHardeningTest`, `GoogleCalendarCompletionTest` |
| Security | `SecurityHardeningTest`, `SecurityHeadersTest`, `UrlKeyTest` |
| Misc | `TimezoneTest`, `OperationalReadinessTest`, `DemoUsersSeederTest`, `PatientPhotoTest`, profile tests, migration backfill tests |

## Manual checks

Pages are covered by HTTP rendering tests. The main doctor and assistant pages were also checked in headless
Chrome at desktop and phone widths. A full manual cross-browser pass has not been done.
