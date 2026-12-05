<?php

namespace App\Console\Commands;

use App\Models\Prescription;
use App\Services\AppointmentNotificationService;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Queues a reminder (email, and SMS for patients who opted in) to book the follow-up visit a doctor asked for, a
 * set number of days before the follow-up date on the current final prescription. Patients who already booked or
 * had another visit with the doctor are skipped. Each reminder's ledger key holds the prescription and date, so
 * running hourly never duplicates it; delivery checks again before sending.
 */
class QueueFollowUpReminders extends Command
{
    protected $signature = 'mydoc:queue-follow-up-reminders';

    protected $description = 'Queue reminders for follow-up visits patients have not booked yet';

    public function handle(AppointmentNotificationService $notifications): int
    {
        $followUpOn = today()->addDays(max(0, (int) config('booking.follow_up_reminders.days_before', 1)))->toDateString();
        $queued = 0;

        Prescription::query()
            ->current()
            ->whereDate('next_visit_on', $followUpOn)
            ->with(['appointment.slot.doctorProfile.user', 'appointment.patient', 'patient'])
            ->chunkById(100, function ($prescriptions) use ($notifications, $followUpOn, &$queued): void {
                foreach ($prescriptions as $prescription) {
                    if ($prescription->appointment === null || ! AppointmentNotificationService::followUpStillNeeded($prescription, $followUpOn)) {
                        continue;
                    }

                    try {
                        DB::transaction(fn () => $notifications->recordFollowUpReminder($prescription));
                        $queued++;
                    } catch (UniqueConstraintViolationException) {
                        // Another run recorded the same reminder at the same moment; it will be delivered once.
                    }
                }
            });

        $this->info("Checked follow-up reminders for {$followUpOn} ({$queued} considered).");

        return self::SUCCESS;
    }
}
