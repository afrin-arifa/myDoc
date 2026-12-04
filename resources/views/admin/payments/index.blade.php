@extends('layouts.app')
@section('title', 'Payments | myDoc')
@section('content')
<div class="container py-5">
    <h1 class="h2 mb-1">Payments</h1>
    <p class="text-secondary mb-4">All consultation fee payments. Online payments that need review were taken by the gateway but could not simply count as paid; refund them in the gateway's merchant panel, then mark them refunded here.</p>

    @if (session('status'))
        <x-ui.alert type="success" role="status">{{ session('status') }}</x-ui.alert>
    @endif
    @error('payment')<x-ui.alert type="danger" role="alert">{{ $message }}</x-ui.alert>@enderror

    <div class="row g-3 mb-4">
        @foreach ([App\Models\Payment::STATUS_PAID => 'fa-regular fa-circle-check', App\Models\Payment::STATUS_NEEDS_REVIEW => 'fa-solid fa-triangle-exclamation', App\Models\Payment::STATUS_REFUNDED => 'fa-solid fa-rotate-left', App\Models\Payment::STATUS_PENDING => 'fa-regular fa-clock'] as $status => $icon)
            @php($row = $summary->get($status))
            <div class="col-sm-6 col-xl-3"><x-ui.stat :label="App\Models\Payment::STATUS_LABELS[$status].' · '.($row->payment_count ?? 0)" :value="App\Services\ConsultationFee::format($row->total ?? 0)" :icon="$icon" :tone="$status === 'needs_review' ? 'warning' : 'primary'" /></div>
        @endforeach
    </div>

    <form class="filter-bar row g-3 align-items-end mb-4" method="GET" action="{{ route('admin.payments.index') }}" role="search">
        <div class="col-md-3">
            <label class="form-label" for="search">Search</label>
            <input class="form-control" id="search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Patient, doctor, transaction">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="status">Status</label>
            <select class="form-select" id="status" name="status">
                <option value="">All</option>
                @foreach (App\Models\Payment::STATUS_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="method">Method</label>
            <select class="form-select" id="method" name="method">
                <option value="">All</option>
                @foreach (App\Models\Payment::METHOD_LABELS as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['method'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-2"><label class="form-label" for="from">From</label><input class="form-control" id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></div>
        <div class="col-6 col-md-2"><label class="form-label" for="to">To</label><input class="form-control" id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></div>
        <div class="col-md-1 d-grid"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
    </form>

    @if ($payments->isEmpty())
        <x-ui.empty-state title="No payments found" :message="array_filter($filters) ? 'No payments match these filters.' : 'No payments have been made yet.'" />
    @else
        <div class="table-responsive">
            <table class="table align-middle">
                <thead><tr><th scope="col">Patient</th><th scope="col">Doctor</th><th scope="col">Amount</th><th scope="col">Method</th><th scope="col">Status</th><th scope="col">Date</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($payments as $payment)
                        <tr>
                            <td>{{ $payment->patient->name }}<br><span class="small text-secondary">{{ $payment->patient->patient_number }}</span></td>
                            <td>{{ $payment->doctorProfile->user->name }}</td>
                            <td>{{ $payment->amountLabel() }}</td>
                            <td>{{ $payment->methodLabel() }}@if ($payment->transaction_id)<br><span class="small text-secondary">{{ $payment->transaction_id }}</span>@endif</td>
                            <td>
                                <span @class(['badge', 'text-bg-success' => $payment->isPaid(), 'text-bg-danger' => $payment->status === 'needs_review', 'text-bg-light' => ! $payment->isPaid() && $payment->status !== 'needs_review'])>{{ $payment->statusLabel() }}</span>
                                @if ($payment->gateway_message)<br><span class="small text-secondary">{{ $payment->gateway_message }}</span>@endif
                            </td>
                            <td>{{ ($payment->paid_at ?? $payment->created_at)->format('M j, Y g:i A') }}</td>
                            <td class="text-end text-nowrap">
                                @if ($payment->paid_at)<a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.payments.receipt', $payment) }}" target="_blank" rel="noopener">Receipt</a>@endif
                                @if (in_array($payment->status, ['paid', 'needs_review'], true))
                                    <details class="payment-refund d-inline-block text-start">
                                        <summary class="btn btn-sm btn-outline-danger">Mark refunded</summary>
                                        <form method="POST" action="{{ route('admin.payments.refund', $payment) }}" data-confirm="Mark {{ $payment->amountLabel() }} as refunded?">
                                            @csrf
                                            <label class="form-label small mb-1" for="admin_refund_{{ $payment->id }}">Reason</label>
                                            <input class="form-control form-control-sm" id="admin_refund_{{ $payment->id }}" name="refund_reason" maxlength="255" required>
                                            <button class="btn btn-sm btn-danger mt-1" type="submit">Mark refunded</button>
                                        </form>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $payments->links() }}
    @endif
</div>
@endsection
