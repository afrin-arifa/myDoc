@extends('layouts.app')

@section('title', 'Payments | myDoc')

@section('content')
    <div class="doctor-workspace"><div class="container-fluid doctor-workspace__container">
        <x-assistant.workspace-banner class="mb-4" />
        <div class="doctor-page-header">
            <div>
                <p class="doctor-eyebrow">Payments</p>
                <h1 class="doctor-page-title">{{ $from === $to ? ($from === today()->toDateString() ? "Today's collection" : 'Collection on '.\Carbon\Carbon::parse($from)->format('M j, Y')) : 'Collection' }}</h1>
                <p class="text-secondary mb-0">Consultation fees received at the counter and online. Record a payment from the appointment page.</p>
            </div>
        </div>

        <form class="filter-bar row g-3 align-items-end mb-4" method="GET" action="{{ $workspace->url('doctor.payments.index') }}">
            <div class="col-6 col-md-3">
                <label class="form-label" for="from">From</label>
                <input class="form-control" id="from" name="from" type="date" value="{{ $from }}">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="to">To</label>
                <input class="form-control" id="to" name="to" type="date" value="{{ $to }}">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="method">Method</label>
                <select class="form-select" id="method" name="method">
                    <option value="">All methods</option>
                    @foreach (App\Models\Payment::METHOD_LABELS as $value => $label)
                        <option value="{{ $value }}" @selected($method === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 d-grid">
                <button class="btn btn-outline-primary" type="submit">Show</button>
            </div>
        </form>

        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3"><x-ui.stat label="Collected" :value="App\Services\ConsultationFee::format($collected)" icon="fa-regular fa-money-bill-1" /></div>
            @foreach ($totals as $total)
                <div class="col-sm-6 col-xl-3"><x-ui.stat :label="(App\Models\Payment::METHOD_LABELS[$total->method] ?? $total->method).' · '.$total->payment_count" :value="App\Services\ConsultationFee::format($total->total)" icon="fa-solid fa-wallet" tone="info" /></div>
            @endforeach
        </div>

        @if ($payments->isEmpty())
            <x-ui.empty-state icon="fa-regular fa-money-bill-1" title="No payments in this period" message="Payments you record on appointment pages, and online payments, appear here." />
        @else
            <section class="doctor-panel">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th scope="col">Receipt</th><th scope="col">Patient</th><th scope="col">Amount</th><th scope="col">Method</th><th scope="col">Status</th><th scope="col">Received</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($payments as $payment)
                                <tr>
                                    <td>{{ $payment->receiptNumber() }}</td>
                                    <td>{{ $payment->patient->name }}<br><span class="small text-secondary">{{ $payment->patient->patient_number }}</span></td>
                                    <td>{{ $payment->amountLabel() }}</td>
                                    <td>{{ $payment->methodLabel() }}@if ($payment->reference)<br><span class="small text-secondary">{{ $payment->reference }}</span>@endif</td>
                                    <td><span @class(['badge', 'text-bg-success' => $payment->isPaid(), 'text-bg-light' => ! $payment->isPaid() && $payment->status !== 'needs_review', 'text-bg-danger' => $payment->status === 'needs_review'])>{{ $payment->statusLabel() }}</span></td>
                                    <td>{{ $payment->paid_at->format('M j, g:i A') }}@if ($payment->recorder)<br><span class="small text-secondary">{{ $payment->recorder->name }}</span>@endif</td>
                                    <td class="text-end text-nowrap">
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ $workspace->url('doctor.payments.receipt', $payment) }}" target="_blank" rel="noopener">Receipt</a>
                                        <a class="btn btn-sm btn-outline-primary" href="{{ $workspace->url('doctor.appointments.show', App\Models\Appointment::urlKey((int) $payment->appointment_id)) }}">Appointment</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            <div class="mt-3">{{ $payments->links() }}</div>
        @endif
    </div></div>
@endsection
