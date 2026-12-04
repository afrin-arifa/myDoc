@extends('layouts.app')
@section('title', $prescription->number.' | myDoc')
@section('content')
<div class="container py-5">
    <a class="back-link mb-4" href="{{ route('admin.prescriptions.index') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to prescriptions</a>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="h2 mb-1">{{ $prescription->number }}</h1>
            <p class="text-secondary mb-0">
                {{ $prescription->patient->name }} · {{ $doctorName }} · finalised {{ $prescription->finalised_at->format('M j, Y g:i A') }}
                · <a href="{{ route('admin.appointments.show', $prescription->appointment) }}">{{ $prescription->appointment->reference() }}</a>
                @if ($prescription->superseded_at) · <span class="badge text-bg-light">Replaced by a newer version</span>@endif
            </p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.prescriptions.print', $prescription) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Print</a>
    </div>
    <div class="rx-preview" data-rx-preview>
        <x-prescriptions.document :prescription="$prescription" :pad="$pad" :doctor-name="$doctorName" :location="$location" :logo-src="$logoSrc" :signature-src="$signatureSrc" />
    </div>
</div>
@endsection
