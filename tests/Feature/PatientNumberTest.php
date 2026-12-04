<?php

namespace Tests\Feature;

use App\Models\DoctorProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_new_patient_gets_a_patient_number_and_staff_do_not(): void
    {
        $patient = User::factory()->create(['role' => 'patient']);
        $doctor = User::factory()->create(['role' => 'doctor']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->assertSame('P-'.($patient->id + 10000), $patient->fresh()->patient_number);
        $this->assertNull($doctor->fresh()->patient_number);
        $this->assertNull($admin->fresh()->patient_number);
    }

    public function test_self_registered_patients_get_a_number_that_never_changes(): void
    {
        $this->post(route('register'), [
            'name' => 'Rahim Uddin',
            'email' => 'rahim@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])->assertRedirect();

        $patient = User::query()->where('email', 'rahim@example.com')->firstOrFail();
        $number = $patient->patient_number;
        $this->assertNotNull($number);

        $patient->update(['name' => 'Rahim Uddin Ahmed', 'phone' => '01712345678']);
        $this->assertSame($number, $patient->fresh()->patient_number);

        $this->actingAs($patient->fresh())->get(route('patient.profile'))->assertOk()->assertSee('Patient ID '.$number);
    }

    public function test_typed_patient_numbers_are_normalised(): void
    {
        foreach (['P-10458', 'p10458', ' P 10458 ', '10458', 'p-10458'] as $typed) {
            $this->assertSame('P-10458', User::normalizePatientNumber($typed), $typed);
        }
        foreach (['', 'Rahim', '458', 'P-10A58', null] as $typed) {
            $this->assertNull(User::normalizePatientNumber($typed));
        }
    }

    public function test_doctor_finds_their_own_patient_by_patient_number_but_not_someone_elses(): void
    {
        $doctor = User::factory()->create(['role' => 'doctor']);
        $profile = DoctorProfile::create([
            'user_id' => $doctor->id,
            'professional_title' => 'Physician',
            'license_number' => 'LIC-'.$doctor->id,
            'consultation_fee' => 500,
        ]);
        $own = User::factory()->create(['role' => 'patient', 'name' => 'Own Patient', 'registered_by_doctor_profile_id' => $profile->id]);
        $other = User::factory()->create(['role' => 'patient', 'name' => 'Other Patient']);
        $ownNumber = $own->fresh()->patient_number;

        $this->actingAs($doctor)->get(route('doctor.patients.index', ['search' => strtolower(str_replace('-', '', $ownNumber))]))
            ->assertOk()
            ->assertSee('Own Patient')
            ->assertSee($ownNumber);

        $this->actingAs($doctor)->get(route('doctor.patients.index', ['search' => $other->fresh()->patient_number]))
            ->assertOk()
            ->assertDontSee('Other Patient');
    }
}
