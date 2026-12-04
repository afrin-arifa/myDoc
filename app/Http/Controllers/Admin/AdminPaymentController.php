<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Every payment on the platform: totals, filters, receipts, and resolving online payments that need review.
 */
class AdminPaymentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(Payment::STATUS_LABELS))],
            'method' => ['nullable', Rule::in(array_keys(Payment::METHOD_LABELS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = $filters['search'] ?? null;

        $filtered = fn (Builder $query) => $query
            ->when($filters['method'] ?? null, fn (Builder $methods, string $method) => $methods->where('method', $method))
            ->when($filters['from'] ?? null, fn (Builder $dates, string $from) => $dates->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $dates, string $to) => $dates->whereDate('created_at', '<=', $to))
            ->when($search, fn (Builder $matches) => $matches->where(fn (Builder $any) => $any
                ->where('transaction_id', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhereHas('patient', fn (Builder $patients) => $patients->where('name', 'like', "%{$search}%")->orWhere('patient_number', $search))
                ->orWhereHas('doctorProfile.user', fn (Builder $doctors) => $doctors->where('name', 'like', "%{$search}%"))));

        $payments = Payment::query()
            ->tap($filtered)
            ->when($filters['status'] ?? null, fn (Builder $statuses, string $status) => $statuses->where('status', $status))
            ->with(['patient:id,name,patient_number', 'doctorProfile.user:id,name', 'recorder:id,name'])
            ->latest()
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $summary = Payment::query()
            ->tap($filtered)
            ->selectRaw('status, count(*) as payment_count, sum(amount) as total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        return view('admin.payments.index', compact('payments', 'summary', 'filters'));
    }

    public function receipt(Payment $payment): View
    {
        abort_if($payment->paid_at === null, 404);

        return view('payments.receipt', [
            'payment' => $payment->load(['patient', 'appointment.slot.location', 'doctorProfile.user', 'recorder:id,name']),
            'backUrl' => route('admin.payments.index'),
        ]);
    }

    public function refund(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $validated = $request->validate(['refund_reason' => ['required', 'string', 'max:255']], [], ['refund_reason' => 'reason']);
        $payments->refundByAdmin($request->user(), $payment, $validated['refund_reason']);

        return back()->with('status', 'Payment marked refunded.');
    }
}
