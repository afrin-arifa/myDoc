<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\User;
use App\Services\CommonMedicines;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoctorMedicineTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private DoctorProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->doctor, $this->profile] = $this->doctor('Dr. Maya Bennett');
    }

    public function test_new_doctors_start_with_the_common_medicines_and_can_remove_or_restore_them(): void
    {
        $this->assertSame(100, count(CommonMedicines::LIST));
        $this->assertSame(100, $this->profile->medicines()->where('is_common', true)->count());
        $this->assertDatabaseHas('doctor_medicines', [
            'doctor_profile_id' => $this->profile->id, 'form' => 'tablet', 'name' => 'Napa', 'strength' => '500 mg',
            'company' => 'Beximco Pharmaceuticals', 'generic_name' => 'Paracetamol', 'label' => 'Tab. Napa 500 mg',
        ]);
        $this->actingAs($this->doctor)->get(route('doctor.medicines.index'))->assertOk()
            ->assertSee('100 of 100 common medicines')->assertSee('Remove all common medicines');
        $this->actingAs($this->doctor)->get(route('doctor.medicines.index', ['search' => 'Napa']))->assertSee('Tab. Napa 500 mg')->assertSee('Paracetamol · Beximco Pharmaceuticals');

        $edited = $this->profile->medicines()->where('label', 'Cap. Seclo 20 mg')->sole();
        $this->actingAs($this->doctor)->patch(route('doctor.medicines.update', $edited), ['form' => 'capsule', 'name' => 'Seclo', 'strength' => '20 mg', 'default_dose' => '1+0+1'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->doctor)->post(route('doctor.medicines.store'), ['form' => 'tablet', 'name' => 'Mine', 'strength' => '5 mg']);

        $this->actingAs($this->doctor)->post(route('doctor.medicines.common.remove'))->assertSessionHas('status');
        $this->assertSame(['Cap. Seclo 20 mg', 'Tab. Mine 5 mg'], $this->profile->medicines()->orderBy('label')->pluck('label')->all(), 'Edited and own medicines stay.');
        $this->actingAs($this->doctor)->get(route('doctor.medicines.index'))->assertSee('Add the common medicines')->assertDontSee('Remove all common medicines');

        $this->actingAs($this->doctor)->post(route('doctor.medicines.common.restore'));
        $this->assertSame(101, $this->profile->medicines()->count(), 'The edited one is not added twice.');
        $this->assertSame(99, $this->profile->medicines()->where('is_common', true)->count());
    }

    public function test_doctor_adds_edits_and_removes_medicines_with_form_strength_company_and_usual_dose(): void
    {
        $this->actingAs($this->doctor)->post(route('doctor.medicines.store'), [
            'form' => 'syrup', 'name' => '  Tusca  ', 'strength' => '100 ml', 'company' => 'Square Pharmaceuticals', 'generic_name' => 'Herbal',
            'default_dose' => '2 tsp+0+2 tsp', 'default_timing' => 'after_meal', 'default_duration_value' => 5, 'default_duration_unit' => 'days',
        ])->assertSessionHasNoErrors();

        $medicine = $this->profile->medicines()->where('name', 'Tusca')->sole();
        $this->assertSame('Syp. Tusca 100 ml', $medicine->label);
        $this->assertFalse($medicine->is_common);
        $this->assertSame($this->doctor->id, $medicine->created_by);
        $this->actingAs($this->doctor)->get(route('doctor.medicines.index', ['search' => 'Tusca']))
            ->assertSee('Syp. Tusca 100 ml')->assertSee('Herbal · Square Pharmaceuticals')->assertSee('2 tsp+0+2 tsp · After meal · 5 days');
        $this->actingAs($this->doctor)->get(route('doctor.medicines.index', ['search' => 'Square']))->assertSee('Syp. Tusca 100 ml');

        $this->actingAs($this->doctor)->post(route('doctor.medicines.store'), ['form' => 'syrup', 'name' => 'tusca', 'strength' => '100 ML'])->assertSessionHasErrors('name');
        $this->actingAs($this->doctor)->post(route('doctor.medicines.store'), ['form' => 'syrup', 'name' => 'Tusca', 'strength' => '200 ml'])->assertSessionHasNoErrors();

        $this->actingAs($this->doctor)->patch(route('doctor.medicines.update', $medicine), ['form' => 'tablet', 'name' => 'Tusca', 'strength' => '10 mg', 'default_duration_unit' => 'continue', 'default_duration_value' => 9])
            ->assertSessionHasNoErrors();
        $this->assertSame('Tab. Tusca 10 mg', $medicine->fresh()->label);
        $this->assertNull($medicine->fresh()->default_duration_value);

        $this->actingAs($this->doctor)->delete(route('doctor.medicines.destroy', $medicine))->assertRedirect();
        $this->assertDatabaseMissing('doctor_medicines', ['id' => $medicine->id]);
    }

    public function test_the_writer_offers_the_list_and_adds_a_new_medicine_without_leaving_the_page(): void
    {
        $appointment = $this->appointment();

        $this->actingAs($this->doctor)->get(route('doctor.prescriptions.create', $appointment))
            ->assertOk()
            ->assertSee('"name":"Tab. Napa 500 mg","details":"Paracetamol \u00b7 Beximco Pharmaceuticals"', false)
            ->assertSee('data-rx-medicine-add-url="'.route('doctor.medicines.store').'"', false)
            ->assertSee('role="combobox"', false);

        $this->actingAs($this->doctor)->postJson(route('doctor.medicines.store'), ['name' => 'Tab. Rupa 10 mg'])
            ->assertCreated()
            ->assertJsonPath('medicine.name', 'Tab. Rupa 10 mg');
        $this->actingAs($this->doctor)->postJson(route('doctor.medicines.store'), ['name' => 'TAB. RUPA 10 MG'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        // The prescription keeps the name as written; removing it from the list changes nothing there.
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), [
            'intent' => 'finalise',
            'items' => [['medicine' => 'Tab. Rupa 10 mg', 'dose' => '0+0+1']],
        ])->assertSessionHasNoErrors();
        $this->profile->medicines()->where('name', 'Tab. Rupa 10 mg')->delete();
        $this->assertDatabaseHas('prescription_items', ['medicine' => 'Tab. Rupa 10 mg']);
    }

    public function test_assistants_keep_the_list_of_their_doctor_only(): void
    {
        $assistant = User::factory()->create();
        $assistant->forceFill(['role' => User::ROLE_ASSISTANT])->save();
        $this->profile->assistants()->attach($assistant->id);
        [, $otherProfile] = $this->doctor('Dr. Other');
        $theirs = $otherProfile->medicines()->create(['name' => 'Tab. Other 10 mg']);

        $this->actingAs($assistant)->post(route('assistant.workspace.medicines.store', ['doctorProfile' => $this->profile]), ['form' => 'syrup', 'name' => 'Ace Kids', 'strength' => '120 mg/5 ml'])
            ->assertSessionHasNoErrors();
        $added = $this->profile->medicines()->where('name', 'Ace Kids')->sole();
        $this->assertSame($assistant->id, $added->created_by);
        $this->actingAs($assistant)->get(route('assistant.workspace.medicines.index', ['doctorProfile' => $this->profile]))
            ->assertOk()->assertDontSee('Tab. Other 10 mg');
        $this->actingAs($assistant)->get(route('assistant.workspace.medicines.index', ['doctorProfile' => $this->profile, 'search' => 'Kids']))->assertSee('Syp. Ace Kids 120 mg/5 ml');
        $this->actingAs($assistant)->post(route('assistant.workspace.medicines.common.remove', ['doctorProfile' => $this->profile]))->assertSessionHas('status');
        $this->assertSame(0, $this->profile->medicines()->where('is_common', true)->count());

        $this->actingAs($assistant)->get(route('assistant.workspace.medicines.index', ['doctorProfile' => $otherProfile]))->assertForbidden();
        $this->actingAs($assistant)->delete(route('assistant.workspace.medicines.destroy', ['doctorProfile' => $this->profile, 'medicine' => $theirs]))->assertNotFound();
        $this->actingAs($assistant)->post(route('doctor.medicines.store'), ['name' => 'X'])->assertForbidden();

        [$otherDoctor] = $this->doctor('Dr. Third');
        $this->actingAs($otherDoctor)->patch(route('doctor.medicines.update', $added), ['name' => 'Changed'])->assertNotFound();
        $this->actingAs($otherDoctor)->delete(route('doctor.medicines.destroy', $added))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'patient']))->get(route('doctor.medicines.index'))->assertForbidden();
        $this->assertSame('Ace Kids', $added->fresh()->name);
    }

    public function test_invalid_medicines_are_refused(): void
    {
        $this->actingAs($this->doctor)->post(route('doctor.medicines.store'), [
            'name' => '', 'form' => 'pill', 'default_timing' => 'whenever', 'default_duration_value' => 999, 'default_duration_unit' => 'years',
        ])->assertSessionHasErrors(['name', 'form', 'default_timing', 'default_duration_value', 'default_duration_unit']);

        $this->assertSame(100, $this->profile->medicines()->count());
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

    private function appointment(): Appointment
    {
        $startsAt = now()->startOfHour()->subDay();
        $slot = AppointmentSlot::create(['doctor_profile_id' => $this->profile->id, 'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes(10), 'status' => 'booked']);

        return Appointment::create(['appointment_slot_id' => $slot->id, 'patient_id' => User::factory()->create(['role' => 'patient'])->id, 'status' => 'completed', 'consultation_type' => 'physical']);
    }
}
