<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\Specialty;
use App\Models\User;
use App\Services\CommonInvestigations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoctorTestListTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private DoctorProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->doctor, $this->profile] = $this->doctor('Dr. Maya Bennett');
    }

    public function test_new_doctors_start_with_common_tests_and_get_their_specialty_tests_added_on_request(): void
    {
        $this->assertEqualsCanonicalizing(CommonInvestigations::GENERAL, $this->profile->tests()->pluck('name')->all(), 'No specialty yet: the general list.');
        $this->assertSame(count(CommonInvestigations::GENERAL), $this->profile->tests()->where('is_common', true)->count());

        $this->profile->specialties()->attach(Specialty::create(['name' => 'Cardiology'])->id);
        $this->actingAs($this->doctor)->get(route('doctor.tests.index'))->assertOk()
            ->assertSee('Common tests for Cardiology')->assertSee('Add the missing common tests')->assertSee('Remove all common tests');

        $this->actingAs($this->doctor)->post(route('doctor.tests.store'), ['name' => '  S.  ferritin, ']);
        $this->actingAs($this->doctor)->post(route('doctor.tests.common.restore'))->assertSessionHas('status');
        $this->assertTrue($this->profile->tests()->where('name', 'Echocardiography')->where('is_common', true)->exists());

        $this->actingAs($this->doctor)->post(route('doctor.tests.common.remove'))->assertSessionHas('status');
        $this->assertSame(['S. ferritin'], $this->profile->tests()->pluck('name')->all(), 'Tests the doctor added stay.');
        $this->actingAs($this->doctor)->get(route('doctor.tests.index'))->assertSee('Add the common tests')->assertDontSee('Remove all common tests');
    }

    public function test_doctor_adds_and_removes_tests_and_names_are_unique_ignoring_case(): void
    {
        $this->actingAs($this->doctor)->post(route('doctor.tests.store'), ['name' => 'Bone marrow study'])->assertSessionHasNoErrors();
        $test = $this->profile->tests()->where('name', 'Bone marrow study')->sole();
        $this->assertFalse($test->is_common);
        $this->assertSame($this->doctor->id, $test->created_by);

        $this->actingAs($this->doctor)->post(route('doctor.tests.store'), ['name' => 'BONE MARROW STUDY'])->assertSessionHasErrors('name');
        $this->actingAs($this->doctor)->post(route('doctor.tests.store'), ['name' => str_repeat('x', 101)])->assertSessionHasErrors('name');
        $this->actingAs($this->doctor)->post(route('doctor.tests.store'), ['name' => ' , ; '])->assertSessionHasErrors('name');

        $this->actingAs($this->doctor)->delete(route('doctor.tests.destroy', $test))->assertRedirect();
        $this->assertDatabaseMissing('doctor_tests', ['id' => $test->id]);
    }

    public function test_the_writer_ticks_from_the_doctors_list_with_frequent_tests_first(): void
    {
        $this->profile->tests()->whereIn('name', ['CRP'])->delete();
        $this->actingAs($this->doctor)->post(route('doctor.tests.store'), ['name' => 'KBC']);
        $appointment = $this->appointment('completed');
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), [
            'intent' => 'finalise', 'advice' => 'Rest', 'investigations' => "CBC\nKBC\nCRP",
        ])->assertSessionHasNoErrors();
        [$otherDoctor, $otherProfile] = $this->doctor('Dr. Other');
        $otherProfile->tests()->create(['name' => 'Bone marrow study']);

        $response = $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $this->appointment('confirmed')))->assertOk();
        $suggestions = $response->viewData('testSuggestions');
        $this->assertSame(['CBC', 'KBC'], $suggestions['often'], 'Only tests still on the list; CRP was removed from it.');
        $this->assertContains('Widal test', $suggestions['others']);
        $this->assertNotContains('CBC', $suggestions['others'], 'A test is never offered twice.');
        $response->assertSee('You often order')->assertSee('Your other tests')->assertSee('value="Widal test"', false)
            ->assertSee('data-rx-test-add-url="'.route('doctor.tests.store').'"', false)
            ->assertDontSee('Bone marrow study');

        // Removing a mistyped test takes it out of the suggestions; the prescription keeps what was written.
        $this->profile->tests()->where('name', 'KBC')->delete();
        $this->assertSame(['CBC'], CommonInvestigations::suggestionsFor($this->profile)['often']);
        $this->assertDatabaseHas('prescriptions', ['investigations' => "CBC\nKBC\nCRP"]);

        $this->actingAs($this->doctor)->postJson(route('doctor.tests.store'), ['name' => 'Serum ferritin'])
            ->assertCreated()->assertJsonPath('test', 'Serum ferritin');
        $this->actingAs($this->doctor)->postJson(route('doctor.tests.store'), ['name' => 'serum ferritin'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
    }

    public function test_assistants_keep_the_list_of_their_doctor_only(): void
    {
        $assistant = User::factory()->create();
        $assistant->forceFill(['role' => User::ROLE_ASSISTANT])->save();
        $this->profile->assistants()->attach($assistant->id);
        [$otherDoctor, $otherProfile] = $this->doctor('Dr. Other');
        $theirs = $otherProfile->tests()->create(['name' => 'Bone marrow study']);
        $parameters = ['doctorProfile' => $this->profile];

        $this->actingAs($assistant)->post(route('assistant.workspace.tests.store', $parameters), ['name' => 'Lipase'])->assertSessionHasNoErrors();
        $this->assertSame($assistant->id, $this->profile->tests()->where('name', 'Lipase')->value('created_by'));
        $this->actingAs($assistant)->get(route('assistant.workspace.tests.index', $parameters))->assertOk()
            ->assertSee('Tests of Dr. Maya Bennett')->assertSee('Lipase')->assertDontSee('Bone marrow study');
        $this->actingAs($assistant)->post(route('assistant.workspace.tests.common.remove', $parameters))->assertSessionHas('status');
        $this->assertSame(['Lipase'], $this->profile->tests()->pluck('name')->all());

        $this->actingAs($assistant)->get(route('assistant.workspace.tests.index', ['doctorProfile' => $otherProfile]))->assertForbidden();
        $this->actingAs($assistant)->delete(route('assistant.workspace.tests.destroy', [...$parameters, 'test' => $theirs]))->assertNotFound();
        $this->actingAs($assistant)->post(route('doctor.tests.store'), ['name' => 'X'])->assertForbidden();
        $this->actingAs($otherDoctor)->delete(route('doctor.tests.destroy', $this->profile->tests()->first()))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'patient']))->get(route('doctor.tests.index'))->assertForbidden();
        $this->assertDatabaseHas('doctor_tests', ['id' => $theirs->id]);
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
        static $offset = 0;
        $startsAt = now()->startOfHour()->subDay()->addMinutes(10 * $offset++);
        $slot = AppointmentSlot::create(['doctor_profile_id' => $this->profile->id, 'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes(10), 'status' => 'booked']);

        return Appointment::create(['appointment_slot_id' => $slot->id, 'patient_id' => User::factory()->create(['role' => 'patient'])->id, 'status' => $status, 'consultation_type' => 'physical']);
    }
}
