<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * A patient paying their own appointment online, and their receipts.
 */
class PatientPaymentController extends Controller
{
    public function start(Request $request, Appointment $appointment, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('view', $appointment);

        $url = $payments->startOnlinePayment($request->user(), $appointment, [
            'success' => route('payments.gateway.return', 'success'),
            'fail' => route('payments.gateway.return', 'fail'),
            'cancel' => route('payments.gateway.return', 'cancel'),
            'ipn' => route('payments.gateway.ipn'),
        ]);

        return redirect()->away($url);
    }

    public function receipt(Request $request, Payment $payment): View
    {
        abort_unless((int) $payment->patient_id === (int) $request->user()->id && $payment->paid_at !== null, 404);

        return view('payments.receipt', [
            'payment' => $payment->load(['patient', 'appointment.slot.location', 'doctorProfile.user', 'recorder:id,name']),
            'backUrl' => route('patient.appointments.show', Appointment::urlKey((int) $payment->appointment_id)),
        ]);
    }
}
