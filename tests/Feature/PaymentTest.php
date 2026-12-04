<?php

namespace Tests\Feature;

use App\Jobs\SyncAppointmentToGoogleCalendar;
use App\Models\Appointment;
use App\Models\AppointmentSlot;
use App\Models\DoctorProfile;
use App\Models\DoctorWorkspaceEvent;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\FakePaymentGateway;
use App\Services\Payments\GatewayValidation;
use App\Services\Payments\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private DoctorProfile $profile;

    private User $assistant;

    private User $patient;

    private int $slotOffset = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([SyncAppointmentToGoogleCalendar::class]);
        [$this->doctor, $this->profile] = $this->doctor('Dr. Maya Bennett');
        $this->assistant = User::factory()->create();
        $this->assistant->forceFill(['role' => User::ROLE_ASSISTANT])->save();
        $this->profile->assistants()->attach($this->assistant->id);
        $this->patient = User::factory()->create(['role' => 'patient', 'name' => 'Rahim Uddin', 'phone' => '8801712345678']);
    }

    public function test_staff_record_a_counter_payment_of_the_stored_fee_once(): void
    {
        $appointment = $this->appointment('confirmed', fee: '800.00');

        $this->actingAs($this->doctor)->get(route('doctor.appointments.show', $appointment))
            ->assertOk()->assertSee('Not paid')->assertSee('BDT 800.00 due')->assertSee('Record payment');

        $this->actingAs($this->assistant)
            ->post(route('assistant.workspace.payments.store', ['doctorProfile' => $this->profile, 'appointment' => $appointment]), [
                'method' => 'bkash', 'reference' => 'TRX9AB12', 'amount' => '1', 'note' => 'Paid at desk',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $payment = Payment::query()->sole();
        $this->assertSame('800.00', $payment->amount, 'The amount comes from the appointment, never the form.');
        $this->assertSame('bkash', $payment->method);
        $this->assertSame(Payment::STATUS_PAID, $payment->status);
        $this->assertSame($this->assistant->id, $payment->recorded_by);
        $this->assertMatchesRegularExpression('/^MR-\d{4}-\d{5}$/', $payment->receiptNumber());
        $this->assertDatabaseHas('doctor_workspace_events', ['action' => DoctorWorkspaceEvent::ACTION_PAYMENT_RECORDED, 'actor_id' => $this->assistant->id, 'appointment_id' => $appointment->id]);

        $this->actingAs($this->doctor)->post(route('doctor.payments.store', $appointment), ['method' => 'cash'])
            ->assertSessionHasErrors('payment');
        $this->assertSame(1, Payment::query()->count());
        $this->actingAs($this->doctor)->get(route('doctor.appointments.show', $appointment))
            ->assertSee('BDT 800.00 · bKash')->assertDontSee('Record payment');
        $this->actingAs($this->doctor)->get(route('doctor.payments.index'))->assertOk()->assertSee('Rahim Uddin')->assertSee('BDT 800.00');
        $this->actingAs($this->doctor)->get(route('doctor.payments.receipt', $payment))->assertOk()->assertSee('Money receipt')->assertSee($payment->receiptNumber())->assertSee('TRX9AB12');
    }

    public function test_only_payable_appointments_of_this_doctor_can_be_paid(): void
    {
        foreach (['booked', 'cancelled', 'rejected', 'expired'] as $status) {
            $this->actingAs($this->doctor)->post(route('doctor.payments.store', $this->appointment($status)), ['method' => 'cash'])->assertSessionHasErrors('payment');
        }
        $this->actingAs($this->doctor)->post(route('doctor.payments.store', $this->appointment('confirmed', fee: null)), ['method' => 'cash'])->assertSessionHasErrors('payment');
        $this->actingAs($this->doctor)->post(route('doctor.payments.store', $this->appointment('confirmed', fee: '0.00')), ['method' => 'cash'])->assertSessionHasErrors('payment');
        $this->actingAs($this->doctor)->post(route('doctor.payments.store', $this->appointment('confirmed')), ['method' => 'online'])->assertSessionHasErrors('method');

        [, $otherProfile] = $this->doctor('Dr. Other');
        $this->actingAs($this->doctor)->post(route('doctor.payments.store', $this->appointment('confirmed', $otherProfile)), ['method' => 'cash'])->assertNotFound();
        $this->actingAs($this->patient)->post(route('doctor.payments.store', $this->appointment('confirmed')), ['method' => 'cash'])->assertForbidden();

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_the_doctor_refunds_and_the_patient_can_pay_again_but_assistants_cannot_refund(): void
    {
        $appointment = $this->appointment('completed');
        $this->actingAs($this->doctor)->post(route('doctor.payments.store', $appointment), ['method' => 'cash']);
        $payment = Payment::query()->sole();

        $this->actingAs($this->assistant)->post(route('doctor.payments.refund', $payment), ['refund_reason' => 'x'])->assertForbidden();
        $this->actingAs($this->doctor)->post(route('doctor.payments.refund', $payment), ['refund_reason' => ''])->assertSessionHasErrors('refund_reason');
        $this->actingAs($this->doctor)->post(route('doctor.payments.refund', $payment), ['refund_reason' => 'Visit not held'])->assertSessionHasNoErrors();

        $payment->refresh();
        $this->assertSame(Payment::STATUS_REFUNDED, $payment->status);
        $this->assertSame('Visit not held', $payment->refund_reason);
        $this->assertDatabaseHas('doctor_workspace_events', ['action' => DoctorWorkspaceEvent::ACTION_PAYMENT_REFUNDED, 'actor_id' => $this->doctor->id]);
        $this->actingAs($this->doctor)->get(route('doctor.payments.receipt', $payment))->assertSee('Refunded');

        $this->actingAs($this->doctor)->post(route('doctor.payments.store', $appointment), ['method' => 'nagad'])->assertSessionHasNoErrors();
        $this->assertSame(1, Payment::query()->paid()->count());
        $this->actingAs($this->doctor)->post(route('doctor.payments.refund', $payment), ['refund_reason' => 'Again'])->assertSessionHasErrors('payment');
    }

    public function test_without_an_online_gateway_patients_are_told_to_pay_at_the_clinic(): void
    {
        $appointment = $this->appointment('confirmed');

        $this->actingAs($this->patient)->get(route('patient.appointments.show', $appointment))
            ->assertOk()->assertSee('pay at the clinic')->assertDontSee('online</button>', false);
        $this->actingAs($this->patient)->post(route('patient.payments.start', $appointment))->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_patient_pays_online_and_only_a_validated_result_counts(): void
    {
        $gateway = $this->fakeGateway();
        $appointment = $this->appointment('confirmed', fee: '1500.00');

        $this->actingAs($this->patient)->get(route('patient.appointments.show', $appointment))->assertSee('Pay BDT 1,500.00 online');
        $response = $this->actingAs($this->patient)->post(route('patient.payments.start', $appointment));

        $payment = Payment::query()->sole();
        $response->assertRedirect('https://gateway.test/pay/'.$payment->transaction_id);
        $this->assertSame(Payment::STATUS_PENDING, $payment->status);
        $this->assertSame('1500.00', $gateway->checkouts[0]['amount']);
        $this->assertSame(route('payments.gateway.ipn'), $gateway->checkouts[0]['callback_urls']['ipn']);

        // A forged success post (no matching validation) changes nothing.
        $this->post(route('payments.gateway.return', 'success'), ['tran_id' => $payment->transaction_id, 'val_id' => 'forged', 'status' => 'VALID'])
            ->assertRedirect();
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);

        $gateway->willValidate('VAL-1', new GatewayValidation(true, $payment->transaction_id, '1500.00', 'BDT', 'VAL-1', 'BKASH-BKash', 'BANK-77'));
        $this->flushSession();
        $this->post(route('payments.gateway.return', 'success'), ['tran_id' => $payment->transaction_id, 'val_id' => 'VAL-1'])
            ->assertRedirect(route('patient.appointments.show', ['appointment' => $appointment, 'payment' => $payment->getRouteKey()]))
            ->assertCookieMissing(config('session.cookie'));
        $this->post(route('payments.gateway.ipn'), ['tran_id' => $payment->transaction_id, 'val_id' => 'VAL-1'])->assertOk();

        $payment->refresh();
        $this->assertSame(Payment::STATUS_PAID, $payment->status);
        $this->assertSame('BANK-77', $payment->reference);
        $this->assertSame('BKASH-BKash', $payment->gateway_card_type);
        $this->assertSame(1, DoctorWorkspaceEvent::query()->where('action', DoctorWorkspaceEvent::ACTION_PAYMENT_RECEIVED)->count(), 'The IPN after the browser return changes nothing.');

        $this->actingAs($this->patient)->get(route('patient.appointments.show', ['appointment' => $appointment, 'payment' => $payment->getRouteKey()]))
            ->assertSee('Payment received')->assertSee(route('patient.payments.receipt', $payment))->assertDontSee('online</button>', false);
        $this->actingAs($this->patient)->get(route('patient.payments.receipt', $payment))->assertOk()->assertSee('Online (BKASH-BKash)');
        $this->actingAs(User::factory()->create(['role' => 'patient']))->get(route('patient.payments.receipt', $payment))->assertNotFound();
    }

    public function test_mismatched_risky_or_duplicate_online_payments_are_held_for_review(): void
    {
        $gateway = $this->fakeGateway();
        $cases = [
            'amount' => fn (Payment $payment) => new GatewayValidation(true, $payment->transaction_id, '1.00', 'BDT', 'V'),
            'currency' => fn (Payment $payment) => new GatewayValidation(true, $payment->transaction_id, '800.00', 'USD', 'V'),
            'risky' => fn (Payment $payment) => new GatewayValidation(true, $payment->transaction_id, '800.00', 'BDT', 'V', risky: true),
        ];

        foreach ($cases as $case => $validation) {
            $appointment = $this->appointment('confirmed');
            $this->actingAs($this->patient)->post(route('patient.payments.start', $appointment));
            $payment = Payment::query()->where('appointment_id', $appointment->id)->sole();
            $gateway->willValidate('VAL-'.$case, $validation($payment));

            $this->post(route('payments.gateway.ipn'), ['tran_id' => $payment->transaction_id, 'val_id' => 'VAL-'.$case]);
            $this->assertSame(Payment::STATUS_NEEDS_REVIEW, $payment->fresh()->status, $case);
        }

        $appointment = $this->appointment('confirmed');
        $this->actingAs($this->patient)->post(route('patient.payments.start', $appointment));
        $online = Payment::query()->where('appointment_id', $appointment->id)->sole();
        $this->actingAs($this->doctor)->post(route('doctor.payments.store', $appointment), ['method' => 'cash']);
        $gateway->willValidate('VAL-dup', new GatewayValidation(true, $online->transaction_id, '800.00', 'BDT', 'VAL-dup'));
        $this->post(route('payments.gateway.ipn'), ['tran_id' => $online->transaction_id, 'val_id' => 'VAL-dup']);
        $this->assertSame(Payment::STATUS_NEEDS_REVIEW, $online->fresh()->status);
        $this->assertSame(1, Payment::query()->where('appointment_id', $appointment->id)->paid()->count());

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.payments.index', ['status' => 'needs_review']))->assertOk()->assertSee('Needs review')->assertSee($online->transaction_id);
        $this->actingAs($admin)->post(route('admin.payments.refund', $online), ['refund_reason' => 'Refunded in SSLCommerz panel'])->assertSessionHasNoErrors();
        $this->assertSame(Payment::STATUS_REFUNDED, $online->fresh()->status);
        $this->actingAs($this->doctor)->post(route('admin.payments.refund', $online), ['refund_reason' => 'x'])->assertForbidden();
    }

    public function test_cancelled_or_failed_attempts_charge_nothing_and_a_new_attempt_replaces_an_open_one(): void
    {
        $gateway = $this->fakeGateway();
        $appointment = $this->appointment('confirmed');

        $this->actingAs($this->patient)->post(route('patient.payments.start', $appointment));
        $first = Payment::query()->sole();
        $this->post(route('payments.gateway.return', 'cancel'), ['tran_id' => $first->transaction_id])->assertRedirect();
        $this->assertSame(Payment::STATUS_CANCELLED, $first->fresh()->status);
        $this->actingAs($this->patient)->get(route('patient.appointments.show', ['appointment' => $appointment, 'payment' => $first->getRouteKey()]))
            ->assertSee('You cancelled the payment');

        $this->actingAs($this->patient)->post(route('patient.payments.start', $appointment));
        $this->actingAs($this->patient)->post(route('patient.payments.start', $appointment));
        $this->assertSame(1, Payment::query()->where('status', Payment::STATUS_PENDING)->count(), 'Only the newest attempt stays open.');

        $gateway->failCheckout = true;
        $this->actingAs($this->patient)->post(route('patient.payments.start', $appointment))->assertSessionHasErrors('payment');
        $this->assertSame(Payment::STATUS_FAILED, Payment::query()->latest('id')->first()->status);

        $this->actingAs($this->patient)->post(route('patient.payments.start', $this->appointment('confirmed', patient: User::factory()->create(['role' => 'patient']))))->assertForbidden();
        $noPhone = User::factory()->create(['role' => 'patient', 'phone' => null]);
        $gateway->failCheckout = false;
        $this->actingAs($noPhone)->post(route('patient.payments.start', $this->appointment('confirmed', patient: $noPhone)))->assertSessionHasErrors('payment');
    }

    private function fakeGateway(): FakePaymentGateway
    {
        $gateway = new FakePaymentGateway;
        $this->app->instance(PaymentGateway::class, $gateway);

        return $gateway;
    }

    /**
     * @return array{0: User, 1: DoctorProfile}
     */
    private function doctor(string $name): array
    {
        $doctor = User::factory()->create(['role' => 'doctor', 'name' => $name]);
        $profile = DoctorProfile::create(['user_id' => $doctor->id, 'professional_title' => 'GP', 'license_number' => 'LIC-'.$doctor->id, 'consultation_fee' => 800]);

        return [$doctor, $profile];
    }

    private function appointment(string $status, ?DoctorProfile $profile = null, ?string $fee = '800.00', ?User $patient = null): Appointment
    {
        $profile ??= $this->profile;
        $startsAt = now()->startOfHour()->addDay()->addMinutes(10 * $this->slotOffset++);
        $slot = AppointmentSlot::create([
            'doctor_profile_id' => $profile->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(10),
            'status' => in_array($status, ['cancelled', 'rejected', 'expired'], true) ? 'available' : 'booked',
        ]);
        $appointment = Appointment::create(['appointment_slot_id' => $slot->id, 'patient_id' => ($patient ?? $this->patient)->id, 'status' => $status, 'consultation_type' => 'physical']);
        $appointment->forceFill(['consultation_fee' => $fee, 'fee_type' => $fee === null ? null : 'standard'])->save();

        return $appointment;
    }
}
