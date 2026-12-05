<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\Specialty;
use App\Models\User;
use App\Services\CommonPhrases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrescriptionPhrasePicksTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private DoctorProfile $profile;

    private int $slotOffset = 0;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->doctor, $this->profile] = $this->doctor('Dr. Maya Bennett');
    }

    public function test_the_writer_offers_common_complaints_and_advice_for_the_doctors_specialty(): void
    {
        $this->profile->specialties()->attach(Specialty::create(['name' => 'Cardiology'])->id);

        $response = $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $this->appointment('confirmed')))->assertOk();

        $complaints = $response->viewData('complaintSuggestions');
        $advice = $response->viewData('adviceSuggestions');
        $this->assertSame([], $complaints['often'], 'Nothing written yet.');
        $this->assertSame('Chest pain', $complaints['common'][0], 'Specialty lines come first.');
        $this->assertContains('Low salt diet', $advice['common']);
        $this->assertCount(CommonPhrases::COMMON_LIMIT, $complaints['common']);
        $response->assertSee('data-rx-phrase-target="complaints"', false)->assertSee('data-rx-phrase-target="advice"', false)
            ->assertSee('value="Palpitation"', false)->assertSee('value="Low salt diet"', false)->assertDontSee('You often write');
    }

    public function test_lines_the_doctor_writes_often_come_first_and_complaints_are_learned_without_their_duration(): void
    {
        foreach (["Fever for 3 days\nGum bleeding since 2 weeks", "fever for 2 days, Gum bleeding x 5 days\nRash"] as $complaints) {
            $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $this->appointment('completed')), [
                'intent' => 'finalise', 'complaints' => $complaints, 'advice' => "Rest at home\nNo cold water, ice cream",
            ])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $this->appointment('completed')), [
            'intent' => 'save', 'complaints' => 'Rash', 'advice' => 'Drafts do not count',
        ])->assertSessionHasNoErrors();
        [$otherDoctor, $otherProfile] = $this->doctor('Dr. Other');

        $complaints = CommonPhrases::suggestionsFor($this->profile, CommonPhrases::KIND_COMPLAINTS);
        $advice = CommonPhrases::suggestionsFor($this->profile, CommonPhrases::KIND_ADVICE);
        $this->assertEqualsCanonicalizing(['Fever', 'Gum bleeding'], $complaints['often'], 'Rash was finalised only once.');
        $this->assertNotContains('Fever', $complaints['common'], 'A line is never offered twice.');
        $this->assertSame(['Rest at home', 'No cold water, ice cream'], $advice['often'], 'Advice keeps its commas.');
        $this->assertSame([], CommonPhrases::suggestionsFor($otherProfile, CommonPhrases::KIND_ADVICE)['often'], 'Only the doctor\'s own prescriptions count.');

        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $this->appointment('confirmed')))->assertOk()
            ->assertSee('You often write')->assertSee('Your usual advice')->assertSee('value="Gum bleeding"', false);
    }

    public function test_assistants_see_their_doctors_complaint_picks_when_preparing_a_visit_and_others_are_refused(): void
    {
        $assistant = User::factory()->create();
        $assistant->forceFill(['role' => User::ROLE_ASSISTANT])->save();
        $this->profile->assistants()->attach($assistant->id);
        $appointment = $this->appointment('confirmed');
        $parameters = ['doctorProfile' => $this->profile, 'appointment' => $appointment];

        $this->actingAs($assistant)->get(route('assistant.workspace.appointments.prepare', $parameters))->assertOk()
            ->assertSee('data-rx-phrase-target="complaints"', false)->assertSee('value="Fever"', false)
            ->assertDontSee('data-rx-phrase-target="advice"', false);

        [$otherDoctor, $otherProfile] = $this->doctor('Dr. Other');
        $this->actingAs($assistant)->get(route('assistant.workspace.appointments.prepare', ['doctorProfile' => $otherProfile, 'appointment' => $appointment]))->assertForbidden();
        $this->actingAs($otherDoctor)->get(route('doctor.prescriptions.create', $appointment))->assertNotFound();
    }

    public function test_phrases_are_split_per_field_and_specialty_lists_fall_back_to_general_ones(): void
    {
        $this->assertSame(['Fever', 'Cough', 'Headache', 'Pain in the left knee'], CommonPhrases::split("1. Fever for 3 days, Cough since a week\n- Headache x 2 days;\nPain in the left knee.", CommonPhrases::KIND_COMPLAINTS));
        $this->assertSame(['Avoid oily, spicy food', 'Rest'], CommonPhrases::split("Avoid oily, spicy food\n\n• Rest", CommonPhrases::KIND_ADVICE));
        $this->assertSame([], CommonPhrases::split(str_repeat('x', CommonPhrases::MAX_LENGTH + 1), CommonPhrases::KIND_ADVICE), 'Long notes are not phrases.');

        $this->assertSame(CommonPhrases::GENERAL_ADVICE, CommonPhrases::forSpecialties(['Something New'], CommonPhrases::KIND_ADVICE)->all());
        $this->assertSame('Cough', CommonPhrases::forSpecialties(['Chest Medicine'], CommonPhrases::KIND_COMPLAINTS)->first());
        $this->assertNotContains('Ear pain', CommonPhrases::forSpecialties(['Dental Surgery'], CommonPhrases::KIND_COMPLAINTS)->all(), '"ent" only matches as a word.');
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

    private function appointment(string $status): Appointment
    {
        $startsAt = now()->startOfHour()->subDay()->addMinutes(10 * $this->slotOffset++);
        $slot = AppointmentSlot::create(['doctor_profile_id' => $this->profile->id, 'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes(10), 'status' => 'booked']);

        return Appointment::create(['appointment_slot_id' => $slot->id, 'patient_id' => User::factory()->create(['role' => 'patient'])->id, 'status' => $status, 'consultation_type' => 'physical']);
    }
}
