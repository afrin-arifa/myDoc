<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\DoctorWorkspaceEvent;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PaymentGatewayException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Payments of the consultation fee stored on an appointment.
 *
 * Rules that hold however the money arrives:
 *  - the amount is always the appointment's stored fee (never a submitted amount); a fee of 0 or a missing fee has
 *    nothing to pay;
 *  - only confirmed or completed appointments can be paid;
 *  - an appointment has at most one payment counted as paid (a generated unique column guards it); a refunded
 *    payment no longer counts, so the patient can pay again.
 *
 * Lock order: appointment, then payment(s). Online results are trusted only after the gateway's validation service
 * confirms the transaction id, amount and currency.
 */
class PaymentService
{
    public function __construct(
        private readonly DoctorWorkspace $workspace,
        private readonly DoctorWorkspaceEventService $events,
        private readonly PaymentGateway $gateway,
    ) {}

    public function onlinePaymentsEnabled(): bool
    {
        return $this->gateway->isConfigured();
    }

    /**
     * The fee still to be paid for the appointment, or null when nothing can be paid now (with the reason).
     *
     * @return array{0: ?string, 1: ?string} [amount, reason it cannot be paid]
     */
    public function amountDue(Appointment $appointment): array
    {
        return match (true) {
            ! in_array($appointment->status, Payment::PAYABLE_APPOINTMENT_STATUSES, true) => [null, 'Only confirmed or completed appointments can be paid.'],
            $appointment->consultation_fee === null => [null, 'No consultation fee was recorded for this appointment.'],
            (float) $appointment->consultation_fee <= 0 => [null, 'There is no fee to pay for this appointment.'],
            Payment::query()->where('appointment_id', $appointment->id)->paid()->exists() => [null, 'This appointment is already paid.'],
            default => [number_format((float) $appointment->consultation_fee, 2, '.', ''), null],
        };
    }

    /**
     * Staff record a fee paid at the clinic counter. It counts as paid at once.
     */
    public function recordCounterPayment(User $actor, Appointment $appointment, string $method, ?string $reference = null, ?string $note = null, ?DoctorProfile $doctorProfile = null): Payment
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::RECORD_PAYMENTS);

        if (! array_key_exists($method, Payment::COUNTER_METHODS)) {
            throw ValidationException::withMessages(['method' => 'Choose how the patient paid.']);
        }

        return DB::transaction(function () use ($actor, $appointment, $method, $reference, $note, $doctorProfile): Payment {
            $locked = $this->lockAppointment($doctorProfile, $appointment->id);
            $amount = $this->payableAmount($locked);

            $payment = new Payment;
            $payment->forceFill([
                'appointment_id' => $locked->id,
                'doctor_profile_id' => $doctorProfile->id,
                'patient_id' => $locked->patient_id,
                'amount' => $amount,
                'currency' => config('payments.currency', 'BDT'),
                'method' => $method,
                'status' => Payment::STATUS_PAID,
                'reference' => filled($reference) ? trim($reference) : null,
                'note' => filled($note) ? trim($note) : null,
                'recorded_by' => $actor->id,
                'paid_at' => now(),
            ])->save();

            $this->events->record($actor, $doctorProfile, DoctorWorkspaceEvent::ACTION_PAYMENT_RECORDED, appointment: $locked, context: [
                'payment_id' => $payment->id,
                'payment_method' => $method,
                'payment_amount' => $amount,
            ]);

            return $payment;
        });
    }

    /**
     * The doctor marks a paid payment refunded. For online payments the money itself is returned in the gateway's
     * merchant panel; this records that it was.
     */
    public function refund(User $actor, Payment $payment, string $reason, ?DoctorProfile $doctorProfile = null): Payment
    {
        $doctorProfile = $this->workspace->authorize($actor, $doctorProfile, DoctorAccess::REFUND_PAYMENTS);

        return DB::transaction(function () use ($actor, $payment, $reason, $doctorProfile): Payment {
            $appointment = $this->lockAppointment($doctorProfile, (int) $payment->appointment_id);
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $this->workspace->ensureBelongs($doctorProfile, $locked->doctor_profile_id);

            if (! in_array($locked->status, [Payment::STATUS_PAID, Payment::STATUS_NEEDS_REVIEW], true)) {
                throw ValidationException::withMessages(['payment' => 'Only a received payment can be refunded.']);
            }

            $locked->forceFill([
                'status' => Payment::STATUS_REFUNDED,
                'refunded_at' => now(),
                'refunded_by' => $actor->id,
                'refund_reason' => trim($reason),
            ])->save();

            $this->events->record($actor, $doctorProfile, DoctorWorkspaceEvent::ACTION_PAYMENT_REFUNDED, appointment: $appointment, context: [
                'payment_id' => $locked->id,
                'payment_method' => $locked->method,
                'payment_amount' => (string) $locked->amount,
            ]);

            return $locked;
        });
    }

    /**
     * An administrator records that a payment was refunded, typically a "needs review" online payment refunded in the
     * gateway's merchant panel. Admins do not act in doctor workspaces, so no workspace event is written; the
     * payment itself keeps who refunded it, when and why.
     */
    public function refundByAdmin(User $admin, Payment $payment, string $reason): Payment
    {
        if ($admin->role !== 'admin' || $admin->deactivated_at !== null) {
            abort(403);
        }

        return DB::transaction(function () use ($admin, $payment, $reason): Payment {
            Appointment::query()->whereKey($payment->appointment_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [Payment::STATUS_PAID, Payment::STATUS_NEEDS_REVIEW], true)) {
                throw ValidationException::withMessages(['payment' => 'Only a received payment can be refunded.']);
            }

            $locked->forceFill([
                'status' => Payment::STATUS_REFUNDED,
                'refunded_at' => now(),
                'refunded_by' => $admin->id,
                'refund_reason' => trim($reason),
            ])->save();

            return $locked;
        });
    }

    /**
     * Start an online payment for the patient's own appointment and return the gateway page to send them to.
     *
     * @param  array{success: string, fail: string, cancel: string, ipn: string}  $callbackUrls
     */
    public function startOnlinePayment(User $patient, Appointment $appointment, array $callbackUrls): string
    {
        if (! $this->gateway->isConfigured()) {
            throw ValidationException::withMessages(['payment' => 'Online payment is not available. Please pay at the clinic.']);
        }

        if ($patient->smsPhoneNumber() === null || blank($patient->email)) {
            throw ValidationException::withMessages(['payment' => 'Add your email and Bangladeshi mobile number in My profile to pay online.']);
        }

        $payment = DB::transaction(function () use ($patient, $appointment): Payment {
            $locked = Appointment::query()->whereKey($appointment->id)->with('slot')->lockForUpdate()->firstOrFail();

            if ((int) $locked->patient_id !== (int) $patient->id) {
                abort(404);
            }

            $amount = $this->payableAmount($locked);

            // Only the newest attempt stays open, so an old gateway tab cannot be mistaken for the current one.
            Payment::query()
                ->where('appointment_id', $locked->id)
                ->where('status', Payment::STATUS_PENDING)
                ->update(['status' => Payment::STATUS_CANCELLED, 'gateway_message' => 'Replaced by a newer attempt.', 'updated_at' => now()]);

            $payment = new Payment;
            $payment->forceFill([
                'appointment_id' => $locked->id,
                'doctor_profile_id' => $locked->slot->doctor_profile_id,
                'patient_id' => $patient->id,
                'amount' => $amount,
                'currency' => config('payments.currency', 'BDT'),
                'method' => Payment::METHOD_ONLINE,
                'status' => Payment::STATUS_PENDING,
                'gateway' => $this->gateway->name(),
                'transaction_id' => 'MD'.Str::upper((string) Str::ulid()),
                'recorded_by' => $patient->id,
            ])->save();

            return $payment;
        });

        try {
            return $this->gateway->startCheckout($payment, $patient, $callbackUrls);
        } catch (PaymentGatewayException $exception) {
            $payment->forceFill(['status' => Payment::STATUS_FAILED, 'gateway_message' => $exception->getMessage()])->save();

            throw ValidationException::withMessages(['payment' => $exception->getMessage()]);
        }
    }

    /**
     * The gateway reported a successful payment (browser return or server notification). Nothing is trusted until
     * the validation service confirms it. Safe to call any number of times for the same transaction.
     */
    public function completeOnlinePayment(string $transactionId, string $validationId): ?Payment
    {
        try {
            $validation = $this->gateway->validate($validationId);
        } catch (PaymentGatewayException $exception) {
            Log::warning('Online payment could not be validated yet.', ['transaction_id' => $transactionId, 'reason' => $exception->getMessage()]);

            return null;
        }

        if (! $validation->valid || $validation->transactionId !== $transactionId) {
            Log::warning('Online payment was not confirmed by the gateway.', ['transaction_id' => $transactionId]);

            return null;
        }

        return DB::transaction(function () use ($transactionId, $validation): ?Payment {
            $payment = Payment::query()->where('transaction_id', $transactionId)->first();

            if ($payment === null) {
                return null;
            }

            $appointment = Appointment::query()->whereKey($payment->appointment_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (in_array($payment->status, [Payment::STATUS_PAID, Payment::STATUS_NEEDS_REVIEW, Payment::STATUS_REFUNDED], true)) {
                return $payment;
            }

            $amountMatches = number_format((float) $validation->amount, 2, '.', '') === number_format((float) $payment->amount, 2, '.', '');
            $alreadyPaid = Payment::query()->where('appointment_id', $appointment->id)->paid()->whereKeyNot($payment->id)->exists();
            $reviewReason = match (true) {
                ! $amountMatches || $validation->currency !== $payment->currency => 'The amount or currency confirmed by the gateway does not match.',
                $validation->risky => 'The gateway flagged this payment as risky.',
                $alreadyPaid => 'The appointment had already been paid; refund one of the payments.',
                default => null,
            };

            $payment->forceFill([
                'status' => $reviewReason === null ? Payment::STATUS_PAID : Payment::STATUS_NEEDS_REVIEW,
                'paid_at' => now(),
                'gateway_validation_id' => $validation->validationId,
                'gateway_card_type' => $validation->cardType,
                'reference' => $validation->bankTransactionId,
                'gateway_message' => $reviewReason,
            ])->save();

            $this->events->recordSystem($payment->doctor_profile_id, DoctorWorkspaceEvent::ACTION_PAYMENT_RECEIVED, $appointment, context: [
                'payment_id' => $payment->id,
                'payment_method' => $payment->method,
                'payment_amount' => (string) $payment->amount,
            ]);

            return $payment;
        });
    }

    /**
     * The patient cancelled on the gateway page, or the gateway reported a failure. Only an open attempt changes;
     * a later confirmed success still completes it.
     */
    public function closeOnlinePayment(string $transactionId, string $status): ?Payment
    {
        return DB::transaction(function () use ($transactionId, $status): ?Payment {
            $payment = Payment::query()->where('transaction_id', $transactionId)->lockForUpdate()->first();

            if ($payment?->status === Payment::STATUS_PENDING) {
                $payment->forceFill([
                    'status' => $status === Payment::STATUS_CANCELLED ? Payment::STATUS_CANCELLED : Payment::STATUS_FAILED,
                    'gateway_message' => $status === Payment::STATUS_CANCELLED ? 'Cancelled on the payment page.' : 'The payment did not go through.',
                ])->save();
            }

            return $payment;
        });
    }

    private function lockAppointment(DoctorProfile $doctorProfile, int $appointmentId): Appointment
    {
        $appointment = Appointment::query()->whereKey($appointmentId)->with('slot')->lockForUpdate()->first();
        $this->workspace->ensureBelongs($doctorProfile, $appointment?->slot?->doctor_profile_id);

        return $appointment;
    }

    /**
     * The amount to charge, after the rules in amountDue(), checked under the appointment lock.
     */
    private function payableAmount(Appointment $appointment): string
    {
        [$amount, $reason] = $this->amountDue($appointment);

        if ($amount === null) {
            throw ValidationException::withMessages(['payment' => $reason]);
        }

        return $amount;
    }
}
