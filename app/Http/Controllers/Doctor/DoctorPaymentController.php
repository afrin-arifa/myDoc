<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\DoctorProfile;
use App\Models\Payment;
use App\Services\DoctorAccess;
use App\Services\DoctorWorkspace;
use App\Services\PaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Payments in a doctor's workspace: the day's collection, recording a fee paid at the counter, receipts and (doctor
 * only) refunds. Assistants use the same pages in /assistant/doctors/{doctorProfile}/...
 */
class DoctorPaymentController extends Controller
{
    public function __construct(
        private readonly DoctorWorkspace $workspace,
        private readonly PaymentService $payments,
    ) {}

    public function index(Request $request): View
    {
        $profile = $this->contextFor($request, DoctorAccess::VIEW_PAYMENTS);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'method' => ['nullable', Rule::in(array_keys(Payment::METHOD_LABELS))],
        ]);
        $from = $filters['from'] ?? today()->toDateString();
        $to = $filters['to'] ?? $from;

        $inRange = fn (Builder $query) => $query
            ->where('payments.doctor_profile_id', $profile->id)
            ->whereDate('payments.paid_at', '>=', $from)
            ->whereDate('payments.paid_at', '<=', $to)
            ->when($filters['method'] ?? null, fn (Builder $methods, string $method) => $methods->where('payments.method', $method));

        $payments = Payment::query()
            ->tap($inRange)
            ->with(['patient:id,name,patient_number', 'appointment:id,appointment_slot_id', 'recorder:id,name'])
            ->latest('paid_at')
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $totals = Payment::query()
            ->tap($inRange)
            ->paid()
            ->selectRaw('method, count(*) as payment_count, sum(amount) as total')
            ->groupBy('method')
            ->get();

        return view('doctor.payments.index', [
            'payments' => $payments,
            'totals' => $totals,
            'collected' => (string) $totals->sum('total'),
            'from' => $from,
            'to' => $to,
            'method' => $filters['method'] ?? null,
        ]);
    }

    public function store(Request $request, Appointment $appointment): RedirectResponse
    {
        $profile = $this->contextFor($request, DoctorAccess::RECORD_PAYMENTS);
        $validated = $request->validate([
            'method' => ['required', Rule::in(array_keys(Payment::COUNTER_METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['method.required' => 'Choose how the patient paid.']);

        $payment = $this->payments->recordCounterPayment(
            $request->user(),
            $appointment,
            $validated['method'],
            $validated['reference'] ?? null,
            $validated['note'] ?? null,
            $profile,
        );

        return back()->with('status', 'Payment of '.$payment->amountLabel().' recorded. Receipt '.$payment->receiptNumber().'.');
    }

    public function refund(Request $request, Payment $payment): RedirectResponse
    {
        $profile = $this->contextFor($request, DoctorAccess::REFUND_PAYMENTS);
        $this->workspace->ensureBelongs($profile, $payment->doctor_profile_id);
        $validated = $request->validate(['refund_reason' => ['required', 'string', 'max:255']], [], ['refund_reason' => 'reason']);

        $this->payments->refund($request->user(), $payment, $validated['refund_reason'], $profile);

        return back()->with('status', $payment->isOnline()
            ? 'Payment marked refunded. Return the money to the patient from your payment gateway merchant panel.'
            : 'Payment marked refunded.');
    }

    public function receipt(Request $request, Payment $payment): View
    {
        $profile = $this->contextFor($request, DoctorAccess::VIEW_PAYMENTS);
        $this->workspace->ensureBelongs($profile, $payment->doctor_profile_id);
        abort_if($payment->paid_at === null, 404);

        return view('payments.receipt', [
            'payment' => $payment->load(['patient', 'appointment.slot.location', 'doctorProfile.user', 'recorder:id,name']),
            'backUrl' => $this->workspace->url('doctor.appointments.show', Appointment::urlKey((int) $payment->appointment_id)),
        ]);
    }

    private function contextFor(Request $request, string $ability): DoctorProfile
    {
        $profile = $this->workspace->forRequest($request, $ability);
        abort_unless($profile !== null, 403);

        return $profile;
    }
}
