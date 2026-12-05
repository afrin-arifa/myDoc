<?php

namespace Tests\Feature;

use App\Jobs\SendAppointmentNotification;
use App\Jobs\SyncAppointmentToGoogleCalendar;
use App\Models\AppointmentNotification;
use App\Models\Prescription;
use App\Models\User;
use App\Notifications\FollowUpReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\InteractsWithAppointmentSms;
use Tests\TestCase;

class FollowUpReminderTest extends TestCase
{
    use InteractsWithAppointmentSms;
    use RefreshDatabase;

    private User $doctor;

    private User $patient;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([SyncAppointmentToGoogleCalendar::class]);
        Notification::fake();
        $this->fakeSms();
        $this->travelTo(Carbon::parse('2026-12-05 10:00:00'));
        $this->doctor = $this->smsDoctor();
        $this->patient = $this->smsPatient();
    }

    public function test_the_patient_is_reminded_the_day_before_an_unbooked_follow_up_once(): void
    {
        $prescription = $this->prescriptionWithFollowUp('2026-12-12');

        $this->travelTo(Carbon::parse('2026-12-10 10:00:00'));
        $this->runReminders();
        $this->assertSame(0, $this->followUpRows()->count(), 'Nothing two days before.');

        $this->travelTo(Carbon::parse('2026-12-11 09:05:00'));
        $this->runReminders();
        $this->runReminders();

        $this->assertSame(['email', 'sms'], $this->followUpRows()->pluck('channel')->sort()->values()->all(), 'One email and one SMS, never duplicated.');
        $sms = collect($this->sms->sent)->last()['message'];
        $this->assertSame('myDoc reminder: Dr. Rowan Hale asked to see you again on Sat 12 Dec. Book your visit on myDoc.', $sms);
        $this->assertStringNotContainsString('Viral fever', $sms);
        Notification::assertSentTo($this->patient, FollowUpReminderNotification::class, function (FollowUpReminderNotification $mail) {
            $content = json_encode($mail->toMail($this->patient)->toArray());

            return $mail->followUpOn === '2026-12-12' && ! str_contains($content, 'Viral fever') && ! str_contains($content, 'Napa');
        });
        $this->assertTrue($this->followUpRows()->every(fn ($row) => $row->context['prescription_id'] === $prescription->id));
    }

    public function test_no_reminder_when_the_follow_up_is_booked_or_the_prescription_changed(): void
    {
        $booked = $this->prescriptionWithFollowUp('2026-12-12');
        $this->smsAppointment($this->doctor, $this->patient, Carbon::parse('2026-12-12 11:00'), 'confirmed');

        $otherPatient = $this->smsPatient('01712345679');
        $revised = $this->prescriptionWithFollowUp('2026-12-12', $otherPatient);
        $revised->forceFill(['superseded_at' => now()])->save();

        $thirdPatient = $this->smsPatient('01712345670');
        $moved = $this->prescriptionWithFollowUp('2026-12-20', $thirdPatient);

        $this->travelTo(Carbon::parse('2026-12-11 10:00:00'));
        $this->runReminders();

        $this->assertSame(0, $this->followUpRows()->count());
        $this->assertNotNull($booked->id);
        $this->assertNotNull($moved->id);
    }

    public function test_a_reminder_waiting_in_the_queue_is_dropped_if_the_patient_books_first(): void
    {
        $this->prescriptionWithFollowUp('2026-12-12');
        $this->travelTo(Carbon::parse('2026-12-11 10:00:00'));
        $this->app['config']->set('queue.default', 'database');
        $this->runReminders();

        $this->smsAppointment($this->doctor, $this->patient, Carbon::parse('2026-12-14 11:00'), 'booked');
        foreach ($this->followUpRows()->pluck('id') as $id) {
            (new SendAppointmentNotification($id))->handle();
        }

        $this->assertSame([], collect($this->sms->sent)->filter(fn (array $sent): bool => str_contains($sent['message'], 'asked to see you again'))->all());
        Notification::assertNotSentTo($this->patient, FollowUpReminderNotification::class);
        $this->assertTrue($this->followUpRows()->every(fn ($row) => $row->status === 'skipped'));
    }

    private function prescriptionWithFollowUp(string $date, ?User $patient = null): Prescription
    {
        $appointment = $this->smsAppointment($this->doctor, $patient ?? $this->patient, now()->subHour(), 'completed');
        $this->actingAs($this->doctor)->post(route('doctor.prescriptions.store', $appointment), [
            'intent' => 'finalise',
            'diagnosis' => 'Viral fever',
            'items' => [['medicine' => 'Tab. Napa 500 mg', 'dose' => '1+1+1']],
            'next_visit' => 'After 7 days',
            'next_visit_on' => $date,
        ])->assertSessionHasNoErrors();

        return Prescription::query()->where('appointment_id', $appointment->id)->current()->sole();
    }

    /**
     * @return Collection<int, AppointmentNotification>
     */
    private function followUpRows()
    {
        return AppointmentNotification::query()->where('type', AppointmentNotification::TYPE_FOLLOW_UP_REMINDER)->orderBy('id')->get();
    }

    private function runReminders(): void
    {
        $this->artisan('mydoc:queue-follow-up-reminders')->assertSuccessful();
    }
}
