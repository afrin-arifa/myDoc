<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where the payment gateway sends the patient back (success, fail, cancel) and its server-to-server notification
 * (IPN). These routes run without a session or CSRF check: the gateway posts them from its own site, so the
 * patient's login cookie is not sent, and starting a new session here would replace it.
 *
 * Nothing posted here is trusted. A success is completed only after PaymentService has the gateway's validation
 * service confirm it, and the patient is redirected to their appointment, which shows the stored result.
 */
class PaymentGatewayCallbackController extends Controller
{
    public function return(Request $request, string $result, PaymentService $payments): RedirectResponse
    {
        $transactionId = (string) $request->input('tran_id', '');
        $payment = $transactionId === '' ? null : Payment::query()->where('transaction_id', $transactionId)->first();

        if ($payment === null) {
            return redirect()->route('patient.dashboard');
        }

        if ($result === 'success' && filled($request->input('val_id'))) {
            $payments->completeOnlinePayment($transactionId, (string) $request->input('val_id'));
        } elseif (in_array($result, ['fail', 'cancel'], true)) {
            $payments->closeOnlinePayment($transactionId, $result === 'cancel' ? Payment::STATUS_CANCELLED : Payment::STATUS_FAILED);
        }

        return redirect()->route('patient.appointments.show', [
            'appointment' => Appointment::urlKey((int) $payment->appointment_id),
            'payment' => $payment->getRouteKey(),
        ]);
    }

    public function ipn(Request $request, PaymentService $payments): Response
    {
        $transactionId = (string) $request->input('tran_id', '');
        $validationId = (string) $request->input('val_id', '');

        if ($transactionId !== '' && $validationId !== '') {
            $payments->completeOnlinePayment($transactionId, $validationId);
        }

        return response('OK', 200, ['Content-Type' => 'text/plain']);
    }
}
