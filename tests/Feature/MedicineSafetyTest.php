<?php

namespace Tests\Feature;

use App\Jobs\SyncAppointmentToGoogleCalendar;
use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\DoctorWorkspaceEvent;
use App\Models\Prescription;
use App\Models\User;
use App\Services\MedicineSafety;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MedicineSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private DoctorProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([SyncAppointmentToGoogleCalendar::class]);
        $this->doctor = User::factory()->create(['role' => 'doctor', 'name' => 'Dr. Maya Bennett']);
        $this->profile = DoctorProfile::create(['user_id' => $this->doctor->id, 'professional_title' => 'GP', 'license_number' => 'LIC-1', 'consultation_fee' => 500]);
        $this->profile->medicines()->create(['form' => 'capsule', 'name' => 'Moxatest', 'strength' => '500 mg', 'generic_name' => 'Amoxicillin']);
    }

    public function test_finalising_stops_on_an_allergy_match_until_the_doctor_confirms(): void
    {
        $appointment = $this->appointment();
        $content = [
            'intent' => 'finalise',
            'allergies' => 'Penicillin allergy',
            'items' => [['medicine' => 'Cap. Moxatest 500 mg', 'dose' => '1+1+1']],
        ];

        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), $content)
            ->assertSessionHasErrors(['safety' => 'Cap. Moxatest 500 mg (Amoxicillin): the patient is allergic to Penicillin.']);
        $prescription = Prescription::query()->sole();
        $this->assertTrue($prescription->isDraft(), 'The draft is saved but not final.');
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.edit', $prescription))->assertOk()
            ->assertSee('Check before finalising')->assertSee('I have checked these warnings');

        $this->actingAs($this->doctor)->put(route('doctor.prescriptions.update', $prescription), [...$content, 'safety_checked' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($prescription->fresh()->isFinal());
        $event = DoctorWorkspaceEvent::query()->where('action', DoctorWorkspaceEvent::ACTION_PRESCRIPTION_FINALISED)->sole();
        $this->assertSame(1, $event->context['safety_warnings'], 'The audit trail shows the doctor finalised past a warning.');
    }

    public function test_the_same_medicine_or_ingredient_twice_is_flagged_and_saving_a_draft_is_never_blocked(): void
    {
        $appointment = $this->appointment();
        $items = [
            ['medicine' => 'Tab. Napa 500 mg', 'dose' => '1+1+1'],
            ['medicine' => 'Tab. Napa Extra 500 mg + 65 mg', 'dose' => '1+0+1'],
            ['medicine' => 'Tab. Napa 500 mg', 'dose' => '0+0+1'],
        ];

        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), ['intent' => 'save', 'items' => $items])->assertSessionHasNoErrors();
        $prescription = Prescription::query()->sole();

        $this->actingAs($this->doctor)->put(route('doctor.prescriptions.update', $prescription), ['intent' => 'finish', 'items' => $items])
            ->assertSessionHasErrors('safety');
        $this->assertSame([
            'Tab. Napa 500 mg is written 2 times.',
            'Tab. Napa 500 mg and Tab. Napa Extra 500 mg + 65 mg both contain Paracetamol.',
        ], session('errors')->get('safety'));
        $this->assertTrue($prescription->fresh()->isDraft());
        $this->assertSame('confirmed', $appointment->fresh()->status, 'Finish visit stopped before completing the appointment.');
    }

    public function test_allergy_text_is_read_sensibly(): void
    {
        $safety = app(MedicineSafety::class);
        $moxatest = ['Cap. Moxatest 500 mg'];

        $this->assertSame([], $safety->warnings($this->profile, 'None', $moxatest));
        $this->assertSame([], $safety->warnings($this->profile, 'No known drug allergy', $moxatest));
        $this->assertSame([], $safety->warnings($this->profile, 'Sulfa drugs, dust', $moxatest));
        $this->assertCount(1, $safety->warnings($this->profile, "Dust\nAmoxicillin", $moxatest));
        $this->assertSame(['Diclofenac: the patient is allergic to NSAID.'], $safety->warnings($this->profile, 'NSAID', ['Diclofenac']));
        $this->assertSame(['sulfa', 'NSAID', 'aspirin'], MedicineSafety::allergyTerms('Allergic to sulfa drugs; NSAID and aspirin. Nil'));
    }

    public function test_the_writer_gets_what_it_needs_to_warn_while_typing(): void
    {
        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $this->appointment()))->assertOk()
            ->assertSee('data-rx-allergy-groups', false)
            ->assertSee('"name":"Cap. Moxatest 500 mg","details":"Amoxicillin","generic":"Amoxicillin"', false)
            ->assertSee('data-rx-safety', false);
    }

    private function appointment(): Appointment
    {
        $startsAt = now()->startOfHour()->subHour();
        $slot = AppointmentSlot::create(['doctor_profile_id' => $this->profile->id, 'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes(10), 'status' => 'booked']);

        return Appointment::create(['appointment_slot_id' => $slot->id, 'patient_id' => User::factory()->create(['role' => 'patient'])->id, 'status' => 'confirmed', 'consultation_type' => 'physical']);
    }
}
