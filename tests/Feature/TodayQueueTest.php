<?php

namespace Tests\Feature;

use App\Jobs\SyncAppointmentToGoogleCalendar;
use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\DoctorWorkspaceEvent;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TodayQueueTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private DoctorProfile $profile;

    private User $assistant;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([SyncAppointmentToGoogleCalendar::class]);
        $this->travelTo(today()->setTime(11, 0));
        [$this->doctor, $this->profile] = $this->doctor('Dr. Maya Bennett');
        $this->assistant = User::factory()->create(['name' => 'Asha']);
        $this->assistant->forceFill(['role' => User::ROLE_ASSISTANT])->save();
        $this->profile->assistants()->attach($this->assistant->id);
    }

    public function test_the_queue_shows_todays_visits_in_order_with_where_each_patient_is(): void
    {
        $late = $this->appointment('Late Patient', '09:00');
        $arrived = $this->appointment('Waiting Patient', '10:30', arrivedAt: '10:20');
        $done = $this->appointment('Done Patient', '09:30', 'completed');
        $expected = $this->appointment('Later Patient', '12:00');
        $pending = $this->appointment('Pending Patient', '12:30', 'booked');
        $tomorrow = $this->appointment('Tomorrow Patient', '10:00', day: today()->addDay());
        [, $otherProfile] = $this->doctor('Dr. Other');
        $theirs = $this->appointment('Their Patient', '10:00', profile: $otherProfile);

        $response = $this->actingAs($this->doctor)->get(route('doctor.queue'))->assertOk()
            ->assertSeeInOrder(['Late Patient', 'Done Patient', 'Waiting Patient', 'Later Patient'])
            ->assertDontSee('Pending Patient')->assertDontSee('Tomorrow Patient')->assertDontSee('Their Patient')
            ->assertSee('data-auto-refresh="60"', false);

        $stages = collect($response->viewData('rows'))->mapWithKeys(fn (array $row): array => [$row['appointment']->id => $row['stage']]);
        $this->assertSame(['late', 'done', 'arrived', 'expected'], [$stages[$late->id], $stages[$done->id], $stages[$arrived->id], $stages[$expected->id]]);
        $this->assertSame($arrived->id, $response->viewData('nextId'), 'The first patient waiting is next.');
        $this->assertSame(['total' => 4, 'waiting' => 1, 'expected' => 2, 'done' => 1], $response->viewData('counts'));
        $response->assertSee(route('doctor.prescriptions.create', $arrived), false);
        $this->assertNotNull($pending->id);
        $this->assertNotNull($tomorrow->id);
        $this->assertNotNull($theirs->id);
    }

    public function test_preparing_and_writing_move_the_patient_along_and_a_final_prescription_is_done(): void
    {
        $appointment = $this->appointment('Rahim Uddin', '10:30', arrivedAt: '10:25');
        $workspace = ['doctorProfile' => $this->profile, 'appointment' => $appointment];

        $this->actingAs($this->assistant)->put(route('assistant.workspace.appointments.prepare.update', $workspace), ['patient_age' => '42 y', 'vitals' => ['bp' => '120/80']])
            ->assertSessionHasNoErrors();
        $this->assertSame('prepared', $this->stageFor($appointment));

        $draft = Prescription::query()->sole();
        $this->actingAs($this->doctor)->put(route('doctor.prescriptions.update', $draft), ['intent' => 'save', 'diagnosis' => 'Viral fever'])->assertSessionHasNoErrors();
        $this->assertSame($this->doctor->id, $draft->fresh()->author_id, 'The doctor becomes the author when they first save.');
        $this->assertSame('writing', $this->stageFor($appointment));

        $this->actingAs($this->doctor)->put(route('doctor.prescriptions.update', $draft), ['intent' => 'finalise', 'advice' => 'Rest'])->assertSessionHasNoErrors();
        $this->assertSame('done', $this->stageFor($appointment));
    }

    public function test_front_desk_marks_a_patient_arrived_and_can_undo_it(): void
    {
        $appointment = $this->appointment('Rahim Uddin', '11:30');
        $workspace = ['doctorProfile' => $this->profile, 'appointment' => $appointment];

        $this->actingAs($this->assistant)->get(route('assistant.workspace.queue', ['doctorProfile' => $this->profile]))->assertOk()
            ->assertSee("Today's queue for Dr. Maya Bennett", false)
            ->assertSee(route('assistant.workspace.appointments.arrived', $workspace), false)
            ->assertSee(route('assistant.workspace.appointments.prepare', $workspace), false)
            ->assertDontSee(route('doctor.prescriptions.create', $appointment), false);

        $this->actingAs($this->assistant)->post(route('assistant.workspace.appointments.arrived', $workspace))->assertSessionHas('status', 'Rahim Uddin is marked as arrived.');
        $appointment->refresh();
        $this->assertTrue($appointment->arrived_at->eq(now()));
        $this->assertSame($this->assistant->id, $appointment->arrived_by);
        $this->assertDatabaseHas('doctor_workspace_events', ['appointment_id' => $appointment->id, 'action' => DoctorWorkspaceEvent::ACTION_PATIENT_ARRIVED, 'actor_id' => $this->assistant->id]);
        $this->actingAs($this->doctor)->get(route('doctor.appointments.show', $appointment))->assertSee('Arrived')->assertSee('marked by Asha');

        $this->travel(5)->minutes();
        $this->actingAs($this->doctor)->post(route('doctor.appointments.arrived', $appointment))->assertSessionHasNoErrors();
        $this->assertTrue($appointment->fresh()->arrived_at->eq($appointment->arrived_at), 'Marking again keeps the first time.');

        $this->actingAs($this->doctor)->delete(route('doctor.appointments.arrived.undo', $appointment))->assertSessionHas('status');
        $this->assertNull($appointment->fresh()->arrived_at);
        $this->assertDatabaseHas('doctor_workspace_events', ['appointment_id' => $appointment->id, 'action' => DoctorWorkspaceEvent::ACTION_ARRIVAL_UNDONE]);
    }

    public function test_only_todays_confirmed_appointments_of_your_own_doctor_can_be_marked_arrived(): void
    {
        $tomorrow = $this->appointment('Tomorrow Patient', '10:00', day: today()->addDay());
        $pending = $this->appointment('Pending Patient', '12:00', 'booked');
        [$otherDoctor, $otherProfile] = $this->doctor('Dr. Other');
        $theirs = $this->appointment('Their Patient', '10:00', profile: $otherProfile);

        $this->actingAs($this->doctor)->post(route('doctor.appointments.arrived', $tomorrow))->assertSessionHasErrors('arrival');
        $this->actingAs($this->doctor)->post(route('doctor.appointments.arrived', $pending))->assertSessionHasErrors('arrival');
        $this->actingAs($this->doctor)->post(route('doctor.appointments.arrived', $theirs))->assertForbidden();
        $this->actingAs($this->assistant)->post(route('assistant.workspace.appointments.arrived', ['doctorProfile' => $otherProfile, 'appointment' => $theirs]))->assertForbidden();
        $this->actingAs($this->assistant)->post(route('assistant.workspace.appointments.arrived', ['doctorProfile' => $this->profile, 'appointment' => $theirs]))->assertForbidden();
        $this->actingAs($this->assistant)->get(route('assistant.workspace.queue', ['doctorProfile' => $otherProfile]))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'patient']))->get(route('doctor.queue'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('doctor.queue'))->assertForbidden();
        $this->actingAs($otherDoctor)->get(route('doctor.queue'))->assertOk()->assertDontSee('Tomorrow Patient')->assertSee('Their Patient');

        $this->assertSame(0, Appointment::query()->whereNotNull('arrived_at')->count());
    }

    private function stageFor(Appointment $appointment): string
    {
        $rows = $this->actingAs($this->doctor)->get(route('doctor.queue'))->viewData('rows');

        return collect($rows)->firstWhere(fn (array $row): bool => $row['appointment']->id === $appointment->id)['stage'];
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

    private function appointment(string $patientName, string $time, string $status = 'confirmed', ?string $arrivedAt = null, mixed $day = null, ?DoctorProfile $profile = null): Appointment
    {
        $profile ??= $this->profile;
        $startsAt = ($day ?? today())->copy()->setTimeFromTimeString($time);
        $slot = AppointmentSlot::create(['doctor_profile_id' => $profile->id, 'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes(10), 'status' => 'booked']);
        $appointment = Appointment::create([
            'appointment_slot_id' => $slot->id,
            'patient_id' => User::factory()->create(['role' => 'patient', 'name' => $patientName])->id,
            'status' => $status,
            'consultation_type' => 'physical',
        ]);

        if ($arrivedAt !== null) {
            $appointment->forceFill(['arrived_at' => today()->setTimeFromTimeString($arrivedAt)])->save();
        }

        return $appointment;
    }
}
