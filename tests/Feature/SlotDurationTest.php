<?php

namespace Tests\Feature;

use App\Models\AppointmentSlot;
use App\Models\DoctorAvailability;
use App\Models\DoctorProfile;
use App\Models\DoctorWorkspaceEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesDoctorLocations;
use Tests\TestCase;

/**
 * Doctors choose a visit length (1–120 minutes) per weekly window. Slots already generated and bookings keep their
 * times when the length changes; only slots generated afterwards use the new length.
 */
class SlotDurationTest extends TestCase
{
    use CreatesDoctorLocations, RefreshDatabase;

    public function test_new_availability_defaults_to_ten_minutes_when_no_length_is_given(): void
    {
        $doctor = $this->doctor();

        $this->store($doctor, ['day_of_week' => 1])->assertSessionHasNoErrors();

        $this->assertSame(10, $doctor->doctorProfile->availabilities()->sole()->slot_duration_minutes);
    }

    public function test_new_availability_stores_any_whole_minute_length_from_one_to_one_hundred_twenty(): void
    {
        $doctor = $this->doctor();

        foreach ([1, 2, 7, 45, 120] as $day => $minutes) {
            $this->store($doctor, ['day_of_week' => $day, 'start_time' => '09:00', 'end_time' => '11:00', 'slot_duration_minutes' => $minutes])->assertSessionHasNoErrors();
        }

        $this->assertSame([1, 2, 7, 45, 120], $doctor->doctorProfile->availabilities()->orderBy('day_of_week')->pluck('slot_duration_minutes')->all());
    }

    public function test_visit_lengths_outside_the_allowed_range_are_rejected(): void
    {
        $doctor = $this->doctor();

        foreach ([0, -5, 121, 500, 'abc', '2.5'] as $minutes) {
            $this->store($doctor, ['day_of_week' => 1, 'slot_duration_minutes' => $minutes])->assertSessionHasErrors('slot_duration_minutes');
        }

        $this->assertSame(0, DoctorAvailability::count());
    }

    public function test_hours_shorter_than_one_visit_are_rejected(): void
    {
        $doctor = $this->doctor();

        $this->store($doctor, ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '09:20', 'slot_duration_minutes' => 30])
            ->assertSessionHasErrors(['slot_duration_minutes' => 'These hours are shorter than one 30-minute visit. Choose a shorter visit length or longer hours.']);

        $this->assertSame(0, DoctorAvailability::count());
    }

    public function test_editing_changes_the_visit_length_and_records_it_in_the_activity_log(): void
    {
        $doctor = $this->doctor();
        $availability = $this->availability($doctor->doctorProfile, 10);

        $this->actingAs($doctor)
            ->patch(route('doctor.availability.update', $availability), ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '10:00', 'slot_duration_minutes' => 15, 'is_active' => 1])
            ->assertSessionHasNoErrors();

        $this->assertSame(15, $availability->fresh()->slot_duration_minutes);
        $this->assertSame(['slot_duration_minutes' => [10, 15]], DoctorWorkspaceEvent::where('action', DoctorWorkspaceEvent::ACTION_AVAILABILITY_UPDATED)->sole()->context['changes']);
    }

    public function test_saving_without_a_visit_length_keeps_the_current_one(): void
    {
        $doctor = $this->doctor();
        $availability = $this->availability($doctor->doctorProfile, 25);

        // The schedule's Pause / Turn on buttons submit the times only.
        $this->actingAs($doctor)
            ->patch(route('doctor.availability.update', $availability), ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '10:00', 'is_active' => 0])
            ->assertSessionHasNoErrors();

        $this->assertSame(25, $availability->fresh()->slot_duration_minutes);
        $this->assertFalse((bool) $availability->fresh()->is_active);
    }

    public function test_an_existing_window_shorter_than_its_visit_length_can_still_be_paused(): void
    {
        $doctor = $this->doctor();
        $availability = $this->availability($doctor->doctorProfile, 10, end: '09:05');

        $this->actingAs($doctor)
            ->patch(route('doctor.availability.update', $availability), ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '09:05', 'is_active' => 0])
            ->assertSessionHasNoErrors();

        $this->assertFalse((bool) $availability->fresh()->is_active);
    }

    public function test_generated_and_previewed_slots_use_each_windows_own_length(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 11, 2, 7, 0, 0, config('app.timezone')));
        $doctor = $this->doctor();
        $this->availability($doctor->doctorProfile, 15, start: '09:00', end: '10:00');
        // 7-minute visits fit 8 times into an hour; the last 4 minutes stay free.
        $this->availability($doctor->doctorProfile, 7, start: '10:00', end: '11:00');
        $range = ['start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'weekdays' => [1, 2, 3, 4, 5, 6, 7]];

        $this->actingAs($doctor)->postJson(route('doctor.slots.preview'), $range)->assertOk()->assertJsonPath('total', 12);
        $this->actingAs($doctor)->post(route('doctor.slots.generate'), $range)->assertSessionHasNoErrors();

        $slots = AppointmentSlot::query()->orderBy('starts_at')->get();
        $this->assertSame(['09:00', '09:15', '09:30', '09:45'], $slots->take(4)->map(fn (AppointmentSlot $slot): string => $slot->starts_at->format('H:i'))->all());
        $this->assertSame([15, 15, 15, 15], $slots->take(4)->map(fn (AppointmentSlot $slot): int => (int) $slot->starts_at->diffInMinutes($slot->ends_at))->all());
        $this->assertSame('10:49', $slots->last()->starts_at->format('H:i'));
        $this->assertSame('10:56', $slots->last()->ends_at->format('H:i'));
    }

    public function test_two_minute_visits_generate_thirty_slots_an_hour(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 11, 2, 7, 0, 0, config('app.timezone')));
        $doctor = $this->doctor();
        $this->availability($doctor->doctorProfile, 2);

        $this->actingAs($doctor)->post(route('doctor.slots.generate'), ['start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'weekdays' => [1, 2, 3, 4, 5, 6, 7]])->assertSessionHasNoErrors();

        $this->assertSame(30, AppointmentSlot::count());
        $this->assertSame('09:58', AppointmentSlot::query()->orderByDesc('starts_at')->first()->starts_at->format('H:i'));
    }

    public function test_changing_the_visit_length_keeps_existing_slots_and_bookings(): void
    {
        $this->travelTo(CarbonImmutable::create(2026, 11, 2, 7, 0, 0, config('app.timezone')));
        $doctor = $this->doctor();
        $availability = $this->availability($doctor->doctorProfile, 10);
        $range = ['start_date' => '2026-11-02', 'end_date' => '2026-11-02', 'weekdays' => [1, 2, 3, 4, 5, 6, 7]];
        $this->actingAs($doctor)->post(route('doctor.slots.generate'), $range);
        AppointmentSlot::query()->orderBy('starts_at')->first()->update(['status' => 'booked']);
        $before = AppointmentSlot::query()->orderBy('id')->get(['id', 'starts_at', 'ends_at', 'status'])->toArray();

        $this->actingAs($doctor)
            ->patch(route('doctor.availability.update', $availability), ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '10:00', 'slot_duration_minutes' => 30, 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $this->actingAs($doctor)->post(route('doctor.slots.generate'), $range);

        $this->assertSame($before, AppointmentSlot::query()->orderBy('id')->get(['id', 'starts_at', 'ends_at', 'status'])->toArray());
    }

    public function test_migration_sets_existing_windows_to_the_ten_minutes_they_already_used(): void
    {
        $profile = $this->doctor()->doctorProfile;
        $stamp = '2026-10-01 10:00:00';
        $ids = collect([10, 15, 60])->map(fn (int $minutes, int $day): int => DB::table('doctor_availabilities')->insertGetId([
            'doctor_profile_id' => $profile->id, 'day_of_week' => $day, 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'slot_duration_minutes' => $minutes, 'is_active' => true, 'created_at' => $stamp, 'updated_at' => $stamp,
        ]));
        $before = DB::table('doctor_availabilities')->orderBy('id')->get()->map(fn ($row) => collect((array) $row)->except('slot_duration_minutes')->all());

        $this->migration()->up();

        $this->assertSame([10, 10, 10], DB::table('doctor_availabilities')->whereIn('id', $ids)->orderBy('id')->pluck('slot_duration_minutes')->map(fn ($minutes): int => (int) $minutes)->all());
        $this->assertEquals($before, DB::table('doctor_availabilities')->orderBy('id')->get()->map(fn ($row) => collect((array) $row)->except('slot_duration_minutes')->all()), 'Only the visit length column changes.');
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function store(User $doctor, array $input): TestResponse
    {
        return $this->actingAs($doctor)->post(route('doctor.availability.store'), [
            'doctor_location_id' => $this->locationFor($doctor->doctorProfile)->id,
            'start_time' => '09:00',
            'end_time' => '10:00',
            'is_active' => 1,
            ...$input,
        ]);
    }

    private function availability(DoctorProfile $profile, int $minutes, string $start = '09:00', string $end = '10:00'): DoctorAvailability
    {
        return DoctorAvailability::create([
            'doctor_profile_id' => $profile->id,
            'doctor_location_id' => $this->locationFor($profile)->id,
            'day_of_week' => 1,
            'start_time' => $start,
            'end_time' => $end,
            'slot_duration_minutes' => $minutes,
            'is_active' => true,
        ]);
    }

    private function migration(): Migration
    {
        return require database_path('migrations/2026_11_30_142141_normalize_doctor_availability_slot_durations.php');
    }

    private function doctor(): User
    {
        $doctor = User::factory()->create(['role' => 'doctor']);
        DoctorProfile::create([
            'user_id' => $doctor->id,
            'professional_title' => 'Physician',
            'license_number' => 'LIC-'.$doctor->id,
            'consultation_fee' => 50,
        ]);

        return $doctor->load('doctorProfile');
    }
}
