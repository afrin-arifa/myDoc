<?php

namespace Tests\Feature;

use App\Jobs\SendAppointmentNotification;
use App\Jobs\SyncAppointmentToGoogleCalendar;
use App\Models\Appointment;
use App\Models\AppointmentNotification;
use App\Models\AppointmentSlot;
use App\Models\DoctorLocation;
use App\Models\DoctorProfile;
use App\Models\DoctorWorkspaceEvent;
use App\Models\Prescription;
use App\Models\Specialty;
use App\Models\User;
use App\Notifications\PrescriptionReadyNotification;
use App\Services\CommonInvestigations;
use App\Services\PrescriptionPadImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrescriptionTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private DoctorProfile $profile;

    private DoctorLocation $location;

    private User $patient;

    private int $slotOffset = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([SyncAppointmentToGoogleCalendar::class]);
        Storage::fake(PrescriptionPadImageStorage::DISK);
        [$this->doctor, $this->profile, $this->location] = $this->doctor('Dr. Maya Bennett');
        $this->patient = User::factory()->create(['role' => 'patient', 'name' => 'Rahim Uddin']);
    }

    public function test_doctor_writes_a_draft_from_the_appointment_and_continues_it_later(): void
    {
        $appointment = $this->appointment('confirmed');

        $this->actingAs($this->doctor)->get(route('doctor.appointments.show', $appointment))
            ->assertOk()
            ->assertSee(route('doctor.prescriptions.create', $appointment));
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $appointment))
            ->assertOk()
            ->assertSee('Rahim Uddin')
            ->assertSee($this->patient->fresh()->patient_number);

        $response = $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), $this->content([
            'items' => [
                ['medicine' => 'Tab. Napa 500 mg', 'dose' => '1+1+1', 'timing' => 'after_meal', 'duration_value' => 5, 'duration_unit' => 'days'],
                ['medicine' => '', 'dose' => '1+0+1'],
                ['medicine' => 'Cap. Seclo 20 mg', 'dose' => '1+0+1', 'timing' => 'before_meal', 'duration_unit' => 'continue', 'duration_value' => 9],
            ],
        ]));

        $prescription = Prescription::query()->sole();
        $response->assertRedirect(route('doctor.prescriptions.edit', $prescription));
        $this->assertTrue($prescription->isDraft());
        $this->assertNull($prescription->number);
        $this->assertSame(['bp' => '130/85', 'pulse' => '78'], $prescription->vitals);
        $this->assertSame(['Tab. Napa 500 mg', 'Cap. Seclo 20 mg'], $prescription->items->pluck('medicine')->all(), 'Empty lines are dropped, order is kept.');
        $this->assertSame('১+১+১ · খাবারের পর · ৫ দিন', $prescription->items[0]->instructionLine());
        $this->assertSame('১+০+১ · খাবারের আগে · চলবে', $prescription->items[1]->instructionLine());
        $this->assertNull($prescription->items[1]->duration_value);

        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $appointment))->assertRedirect(route('doctor.prescriptions.edit', $prescription));
        $this->actingAs($this->doctor)->get(route('doctor.appointments.show', $appointment))->assertSee('Continue writing');
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.show', $prescription))->assertOk()->assertSee('Draft, not a valid prescription');

        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), $this->content(['diagnosis' => 'Dengue fever']))->assertRedirect();
        $this->assertSame(1, Prescription::query()->count(), 'A second save of a new prescription updates the open draft.');
        $this->assertSame('Dengue fever', $prescription->fresh()->diagnosis);
    }

    public function test_finalising_numbers_the_prescription_copies_the_pad_and_locks_it(): void
    {
        $this->actingAs($this->doctor)->put(route('doctor.prescription-pad.update'), [
            'print_mode' => 'letterhead', 'paper_size' => 'a5', 'header_left' => "Dr. Maya Bennett\nMBBS", 'header_right' => 'ডাঃ মায়া বেনেট',
            'margin_top_mm' => 45, 'margin_bottom_mm' => 25, 'margin_left_mm' => 15, 'margin_right_mm' => 15,
            'signature' => UploadedFile::fake()->createWithContent('sig.png', $this->pngBytes()),
        ])->assertSessionHasNoErrors();
        $appointment = $this->appointment('completed');

        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), $this->content(['intent' => 'finalise']))
            ->assertRedirect();

        $prescription = Prescription::query()->sole();
        $this->assertTrue($prescription->isFinal());
        $this->assertMatchesRegularExpression('/^RX-\d{4}-\d{5}$/', $prescription->number);
        $this->assertSame($this->doctor->id, $prescription->author_id);
        $this->assertSame('a5', $prescription->pad['paper_size']);
        $this->assertSame('ডাঃ মায়া বেনেট', $prescription->pad['header_right']);
        $this->assertNotSame($this->profile->prescriptionPad()->value('signature_path'), $prescription->pad['signature_path'], 'The signature is copied, not shared.');
        Storage::disk(PrescriptionPadImageStorage::DISK)->assertExists($prescription->pad['signature_path']);
        $this->assertDatabaseHas('doctor_workspace_events', [
            'action' => DoctorWorkspaceEvent::ACTION_PRESCRIPTION_FINALISED,
            'appointment_id' => $appointment->id,
            'actor_id' => $this->doctor->id,
        ]);

        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.edit', $prescription))->assertRedirect(route('doctor.prescriptions.show', $prescription));
        $this->actingAs($this->doctor)->put(route('doctor.prescriptions.update', $prescription), $this->content(['diagnosis' => 'Changed']))
            ->assertSessionHasErrors('prescription');
        $this->actingAs($this->doctor)->delete(route('doctor.prescriptions.destroy', $prescription))->assertSessionHasErrors('prescription');
        $this->assertSame('Viral fever', $prescription->fresh()->diagnosis);

        $this->actingAs($this->doctor)->put(route('doctor.prescription-pad.update'), [
            'print_mode' => 'letterhead', 'paper_size' => 'a4', 'header_left' => 'Completely New Header',
            'margin_top_mm' => 45, 'margin_bottom_mm' => 25, 'margin_left_mm' => 15, 'margin_right_mm' => 15, 'remove_signature' => 1,
        ]);
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.print', $prescription))
            ->assertOk()
            ->assertSee('@page { size: 148mm 210mm; margin: 0; }', false)
            ->assertSee('Dr. Maya Bennett')
            ->assertDontSee('Completely New Header')
            ->assertSee('src="data:image/png;base64,', false)
            ->assertSee('Rx No. '.$prescription->number)
            ->assertSee('Tab. Napa 500 mg')
            ->assertSee('১+১+১ · খাবারের পর · ৫ দিন')
            ->assertSee('BP 130/85 mmHg')
            ->assertSee($this->patient->fresh()->patient_number)
            ->assertSee('Green Life Hospital');
    }

    public function test_a_prescription_needs_a_medicine_or_advice_before_it_is_final(): void
    {
        $appointment = $this->appointment('confirmed');

        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), $this->content(['intent' => 'finalise', 'items' => [], 'advice' => null]))
            ->assertSessionHasErrors('items');

        $this->assertTrue(Prescription::query()->sole()->isDraft(), 'The draft is kept so nothing typed is lost.');
    }

    public function test_prescriptions_are_only_for_this_doctors_confirmed_or_completed_appointments(): void
    {
        foreach (['booked', 'cancelled', 'rejected', 'expired'] as $status) {
            $appointment = $this->appointment($status);
            $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $appointment))->assertRedirect(route('doctor.appointments.show', $appointment));
            $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), $this->content())->assertSessionHasErrors('prescription');
        }

        [, $otherProfile] = $this->doctor('Dr. Other');
        $othersAppointment = $this->appointment('confirmed', $otherProfile);
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $othersAppointment))->assertNotFound();
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $othersAppointment), $this->content())->assertNotFound();

        $this->assertDatabaseCount('prescriptions', 0);
    }

    public function test_a_revision_replaces_the_final_prescription_only_once_it_is_finalised(): void
    {
        $appointment = $this->appointment('completed');
        $original = $this->finalPrescription($appointment);

        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.revise', $original))->assertRedirect();
        $revision = Prescription::query()->where('revision_of_id', $original->id)->sole();
        $this->assertTrue($revision->isDraft());
        $this->assertSame(2, $revision->version);
        $this->assertSame(['Tab. Napa 500 mg'], $revision->items->pluck('medicine')->all());

        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.revise', $original))->assertRedirect(route('doctor.prescriptions.edit', $revision));
        $this->assertSame(2, Prescription::query()->count(), 'Revising twice continues the same draft.');
        $this->actingAs($this->patient)->get(route('patient.appointments.show', $appointment))->assertSee($original->number);

        $this->actingAs($this->doctor)->put(route('doctor.prescriptions.update', $revision), $this->content(['intent' => 'finalise', 'diagnosis' => 'Dengue fever']))->assertRedirect();

        $this->assertNotNull($original->fresh()->superseded_at);
        $revision->refresh();
        $this->assertTrue($revision->isFinal());
        $this->assertNotSame($original->number, $revision->number);
        $this->actingAs($this->patient)->get(route('patient.appointments.show', $appointment))->assertSee($revision->number)->assertDontSee($original->number);
        $this->actingAs($this->patient)->get(route('patient.prescriptions.show', $original))->assertOk()->assertSee('Your doctor has corrected this prescription')->assertSee($revision->number);
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.revise', $original))->assertSessionHasErrors('prescription');
    }

    public function test_doctor_can_discard_a_draft(): void
    {
        $appointment = $this->appointment('confirmed');
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), $this->content());

        $this->actingAs($this->doctor)->delete(route('doctor.prescriptions.destroy', Prescription::query()->sole()))
            ->assertRedirect(route('doctor.appointments.show', $appointment));

        $this->assertDatabaseCount('prescriptions', 0);
        $this->assertDatabaseCount('prescription_items', 0);
    }

    public function test_patients_see_and_print_only_their_own_final_prescriptions(): void
    {
        $appointment = $this->appointment('completed');
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), $this->content());
        $draft = Prescription::query()->sole();

        $this->actingAs($this->patient)->get(route('patient.prescriptions.show', $draft))->assertForbidden();
        $this->actingAs($this->patient)->get(route('patient.appointments.show', $appointment))->assertDontSee('Your prescription');

        $this->actingAs($this->doctor)->put(route('doctor.prescriptions.update', $draft), $this->content(['intent' => 'finalise']));
        $final = $draft->fresh();

        $this->actingAs($this->patient)->get(route('patient.appointments.show', $appointment))
            ->assertSee('Your prescription')
            ->assertSee(route('patient.prescriptions.print', $final));
        $this->actingAs($this->patient)->get(route('patient.prescriptions.show', $final))->assertOk()->assertSee('Tab. Napa 500 mg');
        $this->actingAs($this->patient)->get(route('patient.prescriptions.print', $final))->assertOk()->assertSee($final->number);

        $stranger = User::factory()->create(['role' => 'patient']);
        $this->actingAs($stranger)->get(route('patient.prescriptions.show', $final))->assertForbidden();
        $this->actingAs($stranger)->get(route('patient.prescriptions.print', $final))->assertForbidden();
    }

    public function test_assistants_view_and_print_final_prescriptions_in_the_doctors_workspace_but_never_write(): void
    {
        $assistant = User::factory()->create();
        $assistant->forceFill(['role' => User::ROLE_ASSISTANT])->save();
        $this->profile->assistants()->attach($assistant->id);
        [, $otherProfile] = $this->doctor('Dr. Other');
        $otherProfile->assistants()->attach($assistant->id);

        $appointment = $this->appointment('completed');
        $final = $this->finalPrescription($appointment);
        $draftAppointment = $this->appointment('confirmed');
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $draftAppointment), $this->content());
        $draft = Prescription::query()->where('appointment_id', $draftAppointment->id)->sole();

        $workspace = fn (string $name, mixed $record, DoctorProfile $profile) => route('assistant.workspace.'.$name, ['doctorProfile' => $profile, 'prescription' => $record]);

        $this->actingAs($assistant)->get(route('assistant.workspace.appointments.show', ['doctorProfile' => $this->profile, 'appointment' => $appointment]))
            ->assertOk()
            ->assertSee($workspace('prescriptions.print', $final, $this->profile))
            ->assertDontSee('Write prescription');
        $this->actingAs($assistant)->get($workspace('prescriptions.show', $final, $this->profile))->assertOk()->assertDontSee('Revise');
        $this->actingAs($assistant)->get($workspace('prescriptions.print', $final, $this->profile))->assertOk()->assertSee($final->number);
        $this->actingAs($assistant)->get($workspace('prescriptions.show', $draft, $this->profile))->assertForbidden();
        $this->actingAs($assistant)->get($workspace('prescriptions.show', $final, $otherProfile))->assertNotFound();

        $this->actingAs($assistant)->get(route('doctor.prescriptions.create', $draftAppointment))->assertForbidden();
        $this->actingAs($assistant)->put(route('doctor.prescriptions.update', $draft), $this->content())->assertForbidden();
        $this->actingAs($assistant)->post(route('doctor.prescriptions.revise', $final))->assertForbidden();
        $this->actingAs($assistant)->get(route('doctor.prescriptions.show', $final))->assertForbidden();
    }

    public function test_a_doctor_cannot_reach_another_doctors_prescriptions(): void
    {
        $final = $this->finalPrescription($this->appointment('completed'));
        [$otherDoctor] = $this->doctor('Dr. Other');

        foreach (['show', 'print', 'edit'] as $page) {
            $this->actingAs($otherDoctor)->get(route('doctor.prescriptions.'.$page, $final))->assertNotFound();
        }
        $this->actingAs($otherDoctor)->post(route('doctor.prescriptions.revise', $final))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('doctor.prescriptions.show', $final))->assertForbidden();
    }

    public function test_doctor_saves_a_template_and_it_is_offered_in_the_writer(): void
    {
        $final = $this->finalPrescription($this->appointment('completed'));

        $this->actingAs($this->doctor)->post(route('doctor.prescription-templates.store', $final), ['name' => 'Viral fever'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->doctor)->post(route('doctor.prescription-templates.store', $final), ['name' => 'Viral fever'])
            ->assertSessionHasErrors('name');

        $template = $this->profile->prescriptionTemplates()->sole();
        $this->assertSame('Viral fever', $template->content['diagnosis']);
        $this->assertSame('Tab. Napa 500 mg', $template->content['items'][0]['medicine']);
        $this->assertArrayNotHasKey('complaints', $template->content, 'Templates never keep anything about one patient.');

        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $this->appointment('confirmed')))
            ->assertOk()
            ->assertSee('<option value="'.$template->id.'">Viral fever</option>', false)
            ->assertSee('data-rx-templates', false);
        $this->actingAs($this->doctor)->get(route('doctor.prescription-templates.index'))->assertOk()->assertSee('Viral fever');

        [$otherDoctor] = $this->doctor('Dr. Other');
        $this->actingAs($otherDoctor)->get(route('doctor.prescriptions.create', $this->appointment('confirmed', $otherDoctor->doctorProfile)))
            ->assertDontSee('>Viral fever</option>', false);
        $this->actingAs($otherDoctor)->delete(route('doctor.prescription-templates.destroy', $template))->assertNotFound();
        $this->actingAs($otherDoctor)->post(route('doctor.prescription-templates.store', $final), ['name' => 'Stolen'])->assertNotFound();

        $this->actingAs($this->doctor)->delete(route('doctor.prescription-templates.destroy', $template))->assertRedirect();
        $this->assertDatabaseCount('prescription_templates', 0);
    }

    public function test_copy_last_prescription_fills_the_treatment_but_not_this_visits_findings(): void
    {
        $last = $this->finalPrescription($this->appointment('completed'));
        $appointment = $this->appointment('confirmed');

        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $appointment))
            ->assertSee('Copy last prescription ('.$last->number.')')
            ->assertSee('placeholder="Tab. Napa 500 mg" value=""', false);

        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', [$appointment, 'copy' => 'last']))
            ->assertOk()
            ->assertSee('Copied the medicines')
            ->assertSee('placeholder="Tab. Napa 500 mg" value="Tab. Napa 500 mg"', false)
            ->assertSee('>Plenty of fluids and rest</textarea>', false)
            ->assertDontSee('Headache');
    }

    public function test_finalising_tells_the_patient_without_revealing_the_prescription(): void
    {
        Notification::fake();
        $appointment = $this->appointment('completed');
        $final = $this->finalPrescription($appointment);

        $row = AppointmentNotification::query()->where('type', AppointmentNotification::TYPE_PRESCRIPTION_READY)->sole();
        $this->assertSame(AppointmentNotification::CHANNEL_EMAIL, $row->channel);
        $this->assertSame(AppointmentNotification::STATUS_SENT, $row->status);
        Notification::assertSentTo($this->patient, PrescriptionReadyNotification::class, function (PrescriptionReadyNotification $mail) use ($final): bool {
            $html = (string) $mail->toMail($this->patient)->render();

            return str_contains($html, route('patient.prescriptions.show', $final))
                && ! str_contains($html, 'Napa')
                && ! str_contains($html, 'Viral fever');
        });
        Notification::assertNotSentTo($this->doctor, PrescriptionReadyNotification::class);

        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.revise', $final));
        $revision = Prescription::query()->where('revision_of_id', $final->id)->sole();
        $this->actingAs($this->doctor)->put(route('doctor.prescriptions.update', $revision), $this->content(['intent' => 'finalise']));
        $this->assertSame(2, AppointmentNotification::query()->where('type', AppointmentNotification::TYPE_PRESCRIPTION_READY)->count());

        $row->forceFill(['status' => AppointmentNotification::STATUS_PENDING, 'sent_at' => null])->save();
        SendAppointmentNotification::dispatchSync($row->id);
        $this->assertSame(AppointmentNotification::STATUS_SKIPPED, $row->fresh()->status, 'A replaced version is never announced.');
    }

    public function test_admins_read_every_final_prescription_but_never_drafts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $final = $this->finalPrescription($this->appointment('completed'));
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $draftAppointment = $this->appointment('confirmed')), $this->content());
        $draft = Prescription::query()->where('appointment_id', $draftAppointment->id)->sole();

        $this->actingAs($admin)->get(route('admin.prescriptions.index'))->assertOk()->assertSee($final->number)->assertSee('Rahim Uddin');
        $this->actingAs($admin)->get(route('admin.prescriptions.index', ['search' => $this->patient->fresh()->patient_number]))->assertSee($final->number);
        $this->actingAs($admin)->get(route('admin.prescriptions.show', $final))->assertOk()->assertSee('Tab. Napa 500 mg');
        $this->actingAs($admin)->get(route('admin.prescriptions.print', $final))->assertOk();
        $this->actingAs($admin)->get(route('admin.prescriptions.show', $draft))->assertForbidden();
        $this->actingAs($this->doctor)->get(route('admin.prescriptions.index'))->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    public function test_the_writer_suggests_the_doctors_frequent_tests_and_tests_for_their_specialty(): void
    {
        $this->profile->specialties()->attach(Specialty::create(['name' => 'Cardiology'])->id);
        $this->finalPrescription($this->appointment('completed'));
        [$otherDoctor, $otherProfile] = $this->doctor('Dr. Other');
        $otherAppointment = $this->appointment('completed', $otherProfile);
        $this->actingAs($otherDoctor)->post(route('doctor.prescriptions.store', $otherAppointment), $this->content(['intent' => 'finalise', 'investigations' => 'Bone marrow study']))->assertSessionHasNoErrors();

        $response = $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $this->appointment('confirmed')))->assertOk();

        $suggestions = $response->viewData('testSuggestions');
        $this->assertSame(['CBC', 'CRP'], $suggestions['often'], 'Taken from this doctor\'s own final prescriptions only.');
        $this->assertContains('Echocardiography', $suggestions['common']);
        $this->assertNotContains('CBC', $suggestions['common'], 'A test is never offered twice.');
        $response->assertSee('You often order')->assertSee('Common in Cardiology')->assertSee('value="Troponin I"', false)
            ->assertDontSee('Bone marrow study');
    }

    public function test_specialty_test_lists_match_by_keyword_and_fall_back_to_general_tests(): void
    {
        $this->assertContains('Echocardiography', CommonInvestigations::forSpecialties(['Heart Diseases'])->all());
        $this->assertContains('OPG X-ray', CommonInvestigations::forSpecialties(['Dental Surgery'])->all());
        $this->assertNotContains('Pure tone audiometry', CommonInvestigations::forSpecialties(['Dental Surgery'])->all(), '"ent" only matches as a word.');
        $this->assertContains('Pure tone audiometry', CommonInvestigations::forSpecialties(['ENT'])->all());
        $this->assertSame(CommonInvestigations::GENERAL, CommonInvestigations::forSpecialties(['Something New'])->all());
        $this->assertSame(CommonInvestigations::GENERAL, CommonInvestigations::forSpecialties([])->all());
        $this->assertSame('Chest X-ray P/A view', CommonInvestigations::forSpecialties(['Chest Medicine'])->first(), 'Specialty tests come before general ones.');
        $this->assertSame(['CBC', 'CRP', 'Urine R/E', 'S. TSH'], CommonInvestigations::split("CBC, CRP\n- Urine R/E;\n\nS. TSH."));
    }

    private function content(array $override = []): array
    {
        return [
            'intent' => 'save',
            'patient_age' => '42 y',
            'patient_sex' => 'male',
            'vitals' => ['bp' => '130/85', 'pulse' => '78', 'temperature' => ''],
            'complaints' => "Fever for 3 days\nHeadache",
            'diagnosis' => 'Viral fever',
            'investigations' => 'CBC, CRP',
            'advice' => 'Plenty of fluids and rest',
            'next_visit' => 'After 7 days',
            'items' => [
                ['medicine' => 'Tab. Napa 500 mg', 'dose' => '1+1+1', 'timing' => 'after_meal', 'duration_value' => 5, 'duration_unit' => 'days'],
            ],
            ...$override,
        ];
    }

    private function finalPrescription(Appointment $appointment): Prescription
    {
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), $this->content(['intent' => 'finalise']))->assertSessionHasNoErrors();

        return Prescription::query()->where('appointment_id', $appointment->id)->current()->sole();
    }

    /**
     * @return array{0: User, 1: DoctorProfile, 2: DoctorLocation}
     */
    private function doctor(string $name): array
    {
        $doctor = User::factory()->create(['role' => 'doctor', 'name' => $name]);
        $profile = DoctorProfile::create(['user_id' => $doctor->id, 'professional_title' => 'GP', 'license_number' => 'LIC-'.$doctor->id, 'consultation_fee' => 500]);
        $location = DoctorLocation::factory()->create(['doctor_profile_id' => $profile->id, 'name' => 'Green Life Hospital']);

        return [$doctor, $profile, $location];
    }

    private function appointment(string $status, ?DoctorProfile $profile = null): Appointment
    {
        $profile ??= $this->profile;
        $startsAt = now()->startOfHour()->subDay()->addMinutes(10 * $this->slotOffset++);
        $slot = AppointmentSlot::create([
            'doctor_profile_id' => $profile->id,
            'doctor_location_id' => $profile->locations()->value('id'),
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(10),
            'status' => in_array($status, ['cancelled', 'rejected', 'expired'], true) ? 'available' : 'booked',
        ]);

        return Appointment::create(['appointment_slot_id' => $slot->id, 'patient_id' => $this->patient->id, 'status' => $status, 'consultation_type' => 'physical']);
    }

    /**
     * A real PNG built without GD (not installed for PHP 8.5 here), so image validation sees genuine image data.
     */
    private function pngBytes(int $width = 120, int $height = 60): string
    {
        $raw = '';
        for ($row = 0; $row < $height; $row++) {
            $raw .= "\0".str_repeat("\x16\x7d\x91", $width);
        }
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress($raw))
            .$chunk('IEND', '');
    }
}
