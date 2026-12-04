@extends('layouts.app')
@section('title', 'Prescriptions | myDoc')
@section('content')
<div class="container py-5">
    <h1 class="h2 mb-1">Prescriptions</h1>
    <p class="text-secondary mb-4">Every final prescription on the platform, read only. Drafts stay private to the doctor.</p>

    <form class="filter-bar row g-3 align-items-end mb-4" method="GET" action="{{ route('admin.prescriptions.index') }}" role="search">
        <div class="col-md-6">
            <label class="form-label" for="search">Search</label>
            <input class="form-control" id="search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Rx number, patient, patient ID or doctor">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="from">Finalised from</label>
            <input class="form-control" id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label" for="to">Finalised to</label>
            <input class="form-control" id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}">
        </div>
        <div class="col-md-2 d-grid">
            <button class="btn btn-outline-primary" type="submit">Filter</button>
        </div>
    </form>

    @if ($prescriptions->isEmpty())
        <x-ui.empty-state title="No prescriptions found" :message="array_filter($filters) ? 'No prescriptions match these filters.' : 'Doctors have not finalised any prescriptions yet.'" />
    @else
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr><th scope="col">Rx number</th><th scope="col">Patient</th><th scope="col">Doctor</th><th scope="col">Finalised</th><th scope="col">Status</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
                </thead>
                <tbody>
                    @foreach ($prescriptions as $prescription)
                        <tr>
                            <td><strong>{{ $prescription->number }}</strong>@if ($prescription->version > 1) <span class="small text-secondary">v{{ $prescription->version }}</span>@endif</td>
                            <td>{{ $prescription->patient->name }}<br><span class="small text-secondary">{{ $prescription->patient->patient_number }}</span></td>
                            <td>{{ $prescription->doctorProfile->user->name }}</td>
                            <td>{{ $prescription->finalised_at->format('M j, Y g:i A') }}</td>
                            <td>@if ($prescription->superseded_at)<span class="badge text-bg-light">Replaced</span>@else<span class="badge text-bg-success">Current</span>@endif</td>
                            <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.prescriptions.show', $prescription) }}">View</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $prescriptions->links() }}
    @endif
</div>
@endsection
