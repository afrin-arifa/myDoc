<?php

namespace Tests\Feature;

use App\Jobs\SyncAppointmentToGoogleCalendar;
use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\DoctorWorkspaceEvent;
use App\Models\MedicalDocument;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class VisitPreparationTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private DoctorProfile $profile;

    private User $assistant;

    private User $patient;

    private int $slotOffset = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([SyncAppointmentToGoogleCalendar::class]);
        [$this->doctor, $this->profile] = $this->doctor('Dr. Maya Bennett');
        $this->assistant = User::factory()->create(['name' => 'Asha Assistant']);
        $this->assistant->forceFill(['role' => User::ROLE_ASSISTANT])->save();
        $this->profile->assistants()->attach($this->assistant->id);
        $this->patient = User::factory()->create(['role' => 'patient', 'name' => 'Rahim Uddin']);
    }

    public function test_assistant_prepares_the_visit_and_the_doctor_continues_from_it(): void
    {
        $appointment = $this->appointment('confirmed');
        $workspace = ['doctorProfile' => $this->profile, 'appointment' => $appointment];

        $this->actingAs($this->assistant)->get(route('assistant.workspace.appointments.show', $workspace))
            ->assertOk()->assertSee('Prepare visit')->assertSee(route('assistant.workspace.appointments.prepare', $workspace));
        $this->actingAs($this->assistant)->get(route('assistant.workspace.appointments.prepare', $workspace))->assertOk()->assertSee('Rahim Uddin');

        $this->actingAs($this->assistant)->put(route('assistant.workspace.appointments.prepare.update', $workspace), [
            'patient_age' => '42 y', 'patient_sex' => 'male', 'vitals' => ['bp' => '140/90', 'pulse' => '88'],
            'complaints' => 'Headache for 2 days', 'allergies' => 'Penicillin', 'chronic_conditions' => 'Hypertension',
            'diagnosis' => 'Should be ignored', 'items' => [['medicine' => 'Should be ignored']],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $draft = Prescription::query()->sole();
        $this->assertTrue($draft->isDraft());
        $this->assertSame($this->assistant->id, $draft->prepared_by);
        $this->assertNotNull($draft->prepared_at);
        $this->assertSame(['bp' => '140/90', 'pulse' => '88'], $draft->vitals);
        $this->assertNull($draft->diagnosis, 'Assistants never write the diagnosis.');
        $this->assertSame(0, $draft->items()->count());
        $this->assertSame('Penicillin', $this->patient->fresh()->allergies);
        $this->assertSame('Hypertension', $this->patient->fresh()->chronic_conditions);
        $this->assertDatabaseHas('doctor_workspace_events', ['action' => DoctorWorkspaceEvent::ACTION_PRESCRIPTION_PREPARED, 'actor_id' => $this->assistant->id]);

        $this->actingAs($this->doctor)->get(route('doctor.appointments.show', $appointment))->assertSee('Prepared by Asha Assistant');
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $appointment))->assertRedirect(route('doctor.prescriptions.edit', $draft));
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.edit', $draft))
            ->assertOk()->assertSee('Prepared by Asha Assistant')->assertSee('>Penicillin</textarea>', false)->assertSee('value="140/90"', false);

        $this->actingAs($this->doctor)->put(route('doctor.prescriptions.update', $draft), [
            'intent' => 'save', 'patient_age' => '42 y', 'complaints' => 'Headache for 2 days', 'vitals' => ['bp' => '140/90'],
            'allergies' => 'Penicillin', 'diagnosis' => 'Tension headache',
            'items' => [['medicine' => 'Tab. Napa 500 mg', 'dose' => '1+1+1']],
        ])->assertSessionHasNoErrors();

        // The assistant updates vitals later: the doctor's diagnosis and medicines stay.
        $this->actingAs($this->assistant)->put(route('assistant.workspace.appointments.prepare.update', $workspace), ['vitals' => ['bp' => '130/85'], 'allergies' => 'Penicillin'])
            ->assertSessionHasNoErrors();
        $draft->refresh();
        $this->assertSame(['bp' => '130/85'], $draft->vitals);
        $this->assertSame('Tension headache', $draft->diagnosis);
        $this->assertSame(['Tab. Napa 500 mg'], $draft->items()->pluck('medicine')->all());
    }

    public function test_visits_cannot_be_prepared_after_the_doctor_finalises_or_for_other_doctors(): void
    {
        $booked = $this->appointment('booked');
        $this->actingAs($this->assistant)->get(route('assistant.workspace.appointments.prepare', ['doctorProfile' => $this->profile, 'appointment' => $booked]))->assertRedirect();
        $this->actingAs($this->assistant)->put(route('assistant.workspace.appointments.prepare.update', ['doctorProfile' => $this->profile, 'appointment' => $booked]), ['complaints' => 'x'])
            ->assertSessionHasErrors('prescription');

        $appointment = $this->appointment('completed');
        $this->finish($appointment);
        $this->actingAs($this->assistant)->get(route('assistant.workspace.appointments.show', ['doctorProfile' => $this->profile, 'appointment' => $appointment]))->assertDontSee('Prepare visit');
        $this->actingAs($this->assistant)->put(route('assistant.workspace.appointments.prepare.update', ['doctorProfile' => $this->profile, 'appointment' => $appointment]), ['complaints' => 'x'])
            ->assertSessionHasErrors('prescription');

        [, $otherProfile] = $this->doctor('Dr. Other');
        $theirs = $this->appointment('confirmed', $otherProfile);
        $this->actingAs($this->assistant)->get(route('assistant.workspace.appointments.prepare', ['doctorProfile' => $otherProfile, 'appointment' => $theirs]))->assertForbidden();
        $this->actingAs($this->assistant)->get(route('assistant.workspace.appointments.prepare', ['doctorProfile' => $this->profile, 'appointment' => $theirs]))->assertNotFound();
        $this->actingAs($this->patient)->get(route('assistant.workspace.appointments.prepare', ['doctorProfile' => $this->profile, 'appointment' => $appointment]))->assertForbidden();
    }

    public function test_finish_visit_finalises_completes_opens_printing_and_offers_the_follow_up(): void
    {
        $appointment = $this->appointment('confirmed');
        $followUpDate = today()->addDays(7)->toDateString();

        $response = $this->finish($appointment, ['next_visit' => 'After 7 days', 'next_visit_on' => $followUpDate]);

        $prescription = Prescription::query()->sole();
        $response->assertRedirect(route('doctor.prescriptions.print', [$prescription, 'auto' => 1]));
        $this->assertTrue($prescription->isFinal());
        $this->assertSame('completed', $appointment->fresh()->status);
        $this->assertSame($followUpDate, $prescription->next_visit_on->toDateString());
        $this->assertDatabaseHas('doctor_workspace_events', ['action' => DoctorWorkspaceEvent::ACTION_COMPLETED, 'appointment_id' => $appointment->id]);

        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.print', [$prescription, 'auto' => 1]))->assertOk()->assertSee('data-auto-print', false);
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.print', $prescription))->assertDontSee('data-auto-print', false);

        $bookUrl = route('doctor.appointments.create', ['follow_up' => $appointment->getRouteKey(), 'date' => $followUpDate]);
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.show', $prescription))->assertSee('Book follow-up for')->assertSee($bookUrl);
        $this->actingAs($this->assistant)->get(route('assistant.workspace.prescriptions.show', ['doctorProfile' => $this->profile, 'prescription' => $prescription]))
            ->assertSee('Book follow-up for');

        $slot = AppointmentSlot::create(['doctor_profile_id' => $this->profile->id, 'starts_at' => now()->addDays(7)->setTime(10, 0), 'ends_at' => now()->addDays(7)->setTime(10, 10), 'status' => 'booked']);
        Appointment::create(['appointment_slot_id' => $slot->id, 'patient_id' => $this->patient->id, 'status' => 'booked', 'consultation_type' => 'physical', 'follow_up_of_id' => $appointment->id]);
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.show', $prescription))->assertDontSee('Book follow-up for');
    }

    public function test_finishing_a_completed_visit_only_finalises_and_dates_are_checked(): void
    {
        $appointment = $this->appointment('completed');

        $this->finish($appointment, ['next_visit_on' => today()->addYears(2)->toDateString()])->assertSessionHasErrors('next_visit_on');
        $this->finish($appointment)->assertRedirect();

        $this->assertSame('completed', $appointment->fresh()->status);
        $this->assertTrue(Prescription::query()->sole()->isFinal());
    }

    public function test_allergies_are_printed_kept_on_the_record_and_shown_with_the_patients_history(): void
    {
        $first = $this->appointment('completed');
        $this->finish($first, ['allergies' => 'Penicillin', 'chronic_conditions' => 'Diabetes', 'diagnosis' => 'Viral fever']);
        $final = Prescription::query()->sole();

        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.print', $final))
            ->assertSee('Allergy:</strong> Penicillin', false)->assertSee('>Hx</h3>', false)->assertSee('Diabetes');
        $this->assertSame('Penicillin', $this->patient->fresh()->allergies);

        $document = new MedicalDocument;
        $document->forceFill([
            'patient_id' => $this->patient->id, 'uploaded_by' => $this->patient->id, 'category' => 'laboratory_report',
            'title' => 'CBC report', 'original_name' => 'cbc.pdf', 'storage_path' => 'medical-documents/x/cbc.pdf', 'mime_type' => 'application/pdf', 'size' => 1000,
        ])->save();

        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $this->appointment('confirmed')))
            ->assertOk()
            ->assertSee('>Penicillin</textarea>', false)
            ->assertSee('>Diabetes</textarea>', false)
            ->assertSee('Patient history')
            ->assertSee($final->number)
            ->assertSee('Dx: Viral fever')
            ->assertSee('Tab. Napa 500 mg (1+1+1)')
            ->assertSee('CBC report');
    }

    /**
     * @param  array<string, mixed>  $override
     */
    private function finish(Appointment $appointment, array $override = []): TestResponse
    {
        return $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), [
            'intent' => 'finish',
            'items' => [['medicine' => 'Tab. Napa 500 mg', 'dose' => '1+1+1']],
            ...$override,
        ]);
    }

    /**
     * @return array{0: User, 1: DoctorProfile}
     */
    private function doctor(string $name): array
    {
        $doctor = User::factory()->create(['role' => 'doctor', 'name' => $name]);
        $profile = DoctorProfile::create(['user_id' => $doctor->id, 'professional_title' => 'GP', 'license_number' => 'LIC-'.$doctor->id, 'consultation_fee' => 500]);

        return [$doctor, $profile];
    }

    private function appointment(string $status, ?DoctorProfile $profile = null): Appointment
    {
        $profile ??= $this->profile;
        $startsAt = now()->startOfHour()->subHours(2)->addMinutes(10 * $this->slotOffset++);
        $slot = AppointmentSlot::create([
            'doctor_profile_id' => $profile->id, 'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes(10),
            'status' => in_array($status, ['cancelled', 'rejected', 'expired'], true) ? 'available' : 'booked',
        ]);

        return Appointment::create(['appointment_slot_id' => $slot->id, 'patient_id' => $this->patient->id, 'status' => $status, 'consultation_type' => 'physical']);
    }
}
