<?php

namespace App\Services;

use App\Jobs\SendAppointmentNotification;
use App\Models\Appointment;
use App\Models\AppointmentNotification;
use App\Models\Prescription;
use App\Models\User;
use App\Models\WaitlistOffer;
use Illuminate\Support\Facades\DB;
use LogicException;

class AppointmentNotificationService
{
    /**
     * SMS recipients per event. Emails keep their P1.2 recipients (see SendAppointmentNotification); SMS also
     * confirms a booking to the patient.
     *
     * @var array<string, list<string>>
     */
    public const SMS_AUDIENCES = [
        AppointmentNotification::TYPE_BOOKED => [AppointmentNotification::AUDIENCE_PATIENT, AppointmentNotification::AUDIENCE_DOCTOR],
        AppointmentNotification::TYPE_CONFIRMED => [AppointmentNotification::AUDIENCE_PATIENT],
        AppointmentNotification::TYPE_REJECTED => [AppointmentNotification::AUDIENCE_PATIENT],
        AppointmentNotification::TYPE_CANCELLED => [AppointmentNotification::AUDIENCE_DOCTOR],
        AppointmentNotification::TYPE_RESCHEDULED => [AppointmentNotification::AUDIENCE_PATIENT],
        AppointmentNotification::TYPE_REMINDER => [AppointmentNotification::AUDIENCE_PATIENT],
        AppointmentNotification::TYPE_STAFF_CANCELLED => [AppointmentNotification::AUDIENCE_PATIENT, AppointmentNotification::AUDIENCE_DOCTOR],
        AppointmentNotification::TYPE_EXPIRED => [AppointmentNotification::AUDIENCE_PATIENT],
        AppointmentNotification::TYPE_PRESCRIPTION_READY => [AppointmentNotification::AUDIENCE_PATIENT],
        AppointmentNotification::TYPE_FOLLOW_UP_REMINDER => [AppointmentNotification::AUDIENCE_PATIENT],
    ];

    /**
     * Appointment statuses that receive reminders. Pending ("booked") requests are not reminded: the doctor has not
     * accepted them yet, and they expire at their start time if never confirmed.
     *
     * @var list<string>
     */
    public const REMINDER_STATUSES = ['confirmed'];

    /**
     * Events whose email goes to several audiences, one ledger row each (keyed "{type}:{audience}"). Every other
     * event keeps its single P1.2 email recipient, decided by type in SendAppointmentNotification.
     *
     * @var array<string, list<string>>
     */
    public const EMAIL_AUDIENCES = [
        AppointmentNotification::TYPE_STAFF_CANCELLED => [AppointmentNotification::AUDIENCE_PATIENT, AppointmentNotification::AUDIENCE_DOCTOR],
        AppointmentNotification::TYPE_EXPIRED => [AppointmentNotification::AUDIENCE_PATIENT],
        AppointmentNotification::TYPE_PRESCRIPTION_READY => [AppointmentNotification::AUDIENCE_PATIENT],
        AppointmentNotification::TYPE_FOLLOW_UP_REMINDER => [AppointmentNotification::AUDIENCE_PATIENT],
    ];

    /**
     * Events that keep their single P1.2 email (doctor, ledger key "{type}") and also send the patient their own
     * receipt email (ledger key "{type}:patient"). Keeping the original row unchanged means rows recorded before
     * the patient receipts existed are still delivered to the doctor.
     *
     * @var list<string>
     */
    public const PATIENT_RECEIPT_EMAILS = [
        AppointmentNotification::TYPE_BOOKED,
        AppointmentNotification::TYPE_CANCELLED,
    ];

    /**
     * Record an appointment email (and the matching SMS for recipients who opted in) and queue delivery once the
     * surrounding transaction commits.
     *
     * Call this inside the transaction that performs the appointment change: if that transaction rolls back,
     * the ledger rows and the queued jobs are discarded, so nothing is ever sent for an uncommitted change.
     * Each (appointment, channel, type, transition) identity is unique, so recording the same transition twice
     * is a no-op.
     *
     * @param  array<string, int|string>  $context  Non-sensitive identifiers needed to render the message later.
     */
    public function record(Appointment $appointment, string $type, ?string $transitionKey = null, array $context = []): void
    {
        $this->ensureInsideTransaction();

        if (isset(self::EMAIL_AUDIENCES[$type])) {
            foreach (self::EMAIL_AUDIENCES[$type] as $audience) {
                $this->recordOne($appointment, AppointmentNotification::CHANNEL_EMAIL, $type, ($transitionKey ?? $type).':'.$audience, [...$context, 'audience' => $audience]);
            }
        } else {
            $this->recordOne($appointment, AppointmentNotification::CHANNEL_EMAIL, $type, $transitionKey ?? $type, $context);
        }

        if (in_array($type, self::PATIENT_RECEIPT_EMAILS, true)) {
            $this->recordPatientEmail($appointment, $type, $transitionKey, $context);
        }

        $this->recordSms($appointment, $type, $transitionKey, $context);
    }

    /**
     * Notify the patient of a booking a doctor or Doctor Assistant made for them: one email and, if the patient
     * opted in, one SMS. The doctor's side made the booking, so the doctor is not notified.
     */
    public function recordStaffBooking(Appointment $appointment): void
    {
        $this->ensureInsideTransaction();

        $context = ['source' => 'staff'];
        $this->recordPatientEmail($appointment, AppointmentNotification::TYPE_BOOKED, null, $context);
        $this->recordSms($appointment, AppointmentNotification::TYPE_BOOKED, context: $context, audiences: [AppointmentNotification::AUDIENCE_PATIENT]);
    }

    /**
     * Record SMS only (no email) for the given audiences, defaulting to the event's standard SMS recipients.
     * Rows are created only for recipients who currently opted in to SMS; the preference, account status and
     * phone number are checked again when the SMS is delivered.
     *
     * @param  array<string, int|string>  $context
     * @param  list<string>|null  $audiences
     */
    public function recordSms(Appointment $appointment, string $type, ?string $transitionKey = null, array $context = [], ?array $audiences = null): void
    {
        $this->ensureInsideTransaction();

        $appointment->loadMissing(['patient', 'slot.doctorProfile.user']);

        foreach ($audiences ?? self::SMS_AUDIENCES[$type] ?? [] as $audience) {
            $recipient = self::smsRecipient($appointment, $audience);

            if ($recipient?->wantsAppointmentSms() !== true) {
                continue;
            }

            $this->recordOne(
                $appointment,
                AppointmentNotification::CHANNEL_SMS,
                $type,
                ($transitionKey ?? $type).':'.$audience,
                [...$context, 'audience' => $audience],
                $recipient->id,
            );
        }
    }

    /**
     * Record the email (and SMS, if the patient opted in) offering a held slot to a waiting-list patient. Call inside
     * the transaction that creates the offer; delivery re-checks that the offer is still open.
     */
    public function recordWaitlistOffer(WaitlistOffer $offer): void
    {
        $this->ensureInsideTransaction();

        $offer->loadMissing('entry.patient');
        $patient = $offer->entry->patient;
        $channels = [AppointmentNotification::CHANNEL_EMAIL];

        if ($patient?->wantsAppointmentSms() === true) {
            $channels[] = AppointmentNotification::CHANNEL_SMS;
        }

        foreach ($channels as $channel) {
            $notification = AppointmentNotification::query()->firstOrCreate(
                [
                    'waitlist_offer_id' => $offer->id,
                    'channel' => $channel,
                    'type' => AppointmentNotification::TYPE_WAITLIST_OFFER,
                    'transition_key' => 'waitlist_offer:'.AppointmentNotification::AUDIENCE_PATIENT,
                ],
                [
                    'status' => AppointmentNotification::STATUS_PENDING,
                    'recipient_id' => $channel === AppointmentNotification::CHANNEL_SMS ? $patient->id : null,
                    'context' => ['audience' => AppointmentNotification::AUDIENCE_PATIENT],
                ]
            );

            if ($notification->wasRecentlyCreated) {
                SendAppointmentNotification::dispatch($notification->id)->afterCommit();
            }
        }
    }

    /**
     * Queue the patient's reminder SMS for the appointment's current slot. The key contains the slot and its start
     * time, so a rescheduled appointment gets fresh reminders and the old ones become irrelevant.
     */
    public function recordReminder(Appointment $appointment, int $hoursBefore): void
    {
        $slot = $appointment->slot;
        $startsAt = $slot->starts_at->getTimestamp();

        $this->recordSms(
            $appointment,
            AppointmentNotification::TYPE_REMINDER,
            "reminder:{$hoursBefore}h:slot:{$slot->id}:{$startsAt}",
            ['reminder_hours' => $hoursBefore, 'slot_id' => $slot->id, 'starts_at' => $startsAt],
        );
    }

    /**
     * Remind the patient to book the follow-up their doctor asked for (email, and SMS if they opted in). Keyed by
     * prescription and date, so re-running never duplicates it and a changed follow-up date gets its own reminder.
     */
    public function recordFollowUpReminder(Prescription $prescription): void
    {
        $date = $prescription->next_visit_on->toDateString();

        $this->record(
            $prescription->appointment,
            AppointmentNotification::TYPE_FOLLOW_UP_REMINDER,
            AppointmentNotification::TYPE_FOLLOW_UP_REMINDER.':'.$prescription->id.':'.$date,
            ['prescription_id' => $prescription->id, 'follow_up_on' => $date],
        );
    }

    /**
     * Whether a follow-up reminder for this prescription is still worth sending: it is the current final version,
     * still asks for a visit on that date, the patient's account is active, and they have not already booked (or
     * had) another visit with the doctor since the prescription was written.
     */
    public static function followUpStillNeeded(Prescription $prescription, string $followUpOn): bool
    {
        if (! $prescription->isFinal() || $prescription->superseded_at !== null || $prescription->next_visit_on?->toDateString() !== $followUpOn) {
            return false;
        }

        if ($prescription->patient === null || $prescription->patient->deactivated_at !== null) {
            return false;
        }

        return ! Appointment::query()
            ->where('patient_id', $prescription->patient_id)
            ->whereKeyNot($prescription->appointment_id)
            ->whereHas('slot', fn ($slots) => $slots
                ->where('doctor_profile_id', $prescription->doctor_profile_id)
                ->where('starts_at', '>=', $prescription->finalised_at->copy()->startOfDay()))
            ->whereIn('status', [...Appointment::ACTIVE_STATUSES, 'completed'])
            ->exists();
    }

    /**
     * Recipients come from the appointment's own relationships, never from request input.
     */
    public static function smsRecipient(Appointment $appointment, ?string $audience): ?User
    {
        return match ($audience) {
            AppointmentNotification::AUDIENCE_PATIENT => $appointment->patient,
            AppointmentNotification::AUDIENCE_DOCTOR => $appointment->slot?->doctorProfile?->user,
            default => null,
        };
    }

    /**
     * @param  array<string, int|string>  $context
     */
    private function recordPatientEmail(Appointment $appointment, string $type, ?string $transitionKey, array $context): void
    {
        $audience = AppointmentNotification::AUDIENCE_PATIENT;

        $this->recordOne($appointment, AppointmentNotification::CHANNEL_EMAIL, $type, ($transitionKey ?? $type).':'.$audience, [...$context, 'audience' => $audience]);
    }

    /**
     * @param  array<string, int|string>  $context
     */
    private function recordOne(Appointment $appointment, string $channel, string $type, string $transitionKey, array $context, ?int $recipientId = null): void
    {
        if ($channel === AppointmentNotification::CHANNEL_EMAIL && $this->emailsPatient($type, $context) && $appointment->patient?->email === null) {
            return;
        }

        $notification = AppointmentNotification::query()->firstOrCreate(
            [
                'appointment_id' => $appointment->id,
                'channel' => $channel,
                'type' => $type,
                'transition_key' => $transitionKey,
            ],
            [
                'status' => AppointmentNotification::STATUS_PENDING,
                'recipient_id' => $recipientId,
                'context' => $context === [] ? null : $context,
            ]
        );

        if ($notification->wasRecentlyCreated) {
            SendAppointmentNotification::dispatch($notification->id)->afterCommit();
        }
    }

    /**
     * Whether an email row goes to the patient. Walk-in patients have no email, so nothing is recorded for them.
     *
     * @param  array<string, int|string>  $context
     */
    private function emailsPatient(string $type, array $context): bool
    {
        return isset($context['audience'])
            ? $context['audience'] === AppointmentNotification::AUDIENCE_PATIENT
            : in_array($type, [AppointmentNotification::TYPE_CONFIRMED, AppointmentNotification::TYPE_REJECTED, AppointmentNotification::TYPE_RESCHEDULED], true);
    }

    private function ensureInsideTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Appointment notifications must be recorded inside the transaction that changes the appointment.');
        }
    }
}
