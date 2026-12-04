@extends('layouts.app')

@section('title', $prescription->number.' | myDoc')

@section('content')
    <div class="container py-5">
        <a class="back-link mb-4" href="{{ route('patient.appointments.show', $prescription->appointment) }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to appointment</a>
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
            <div>
                <p class="hero__eyebrow mb-2">Your prescription</p>
                <h1 class="h2 mb-1">{{ $prescription->number }}</h1>
                <p class="text-secondary mb-0">{{ $doctorName }} · {{ $prescription->finalised_at->format('M j, Y') }}</p>
            </div>
            <a class="btn btn-primary" href="{{ route('patient.prescriptions.print', $prescription) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print me-2" aria-hidden="true"></i>Print or save as PDF</a>
        </div>

        @if ($replacement)
            <x-ui.alert type="warning" role="status">
                Your doctor has corrected this prescription. Use <a href="{{ route('patient.prescriptions.show', $replacement) }}">{{ $replacement->number }}</a> instead.
            </x-ui.alert>
        @endif

        <div class="rx-preview" data-rx-preview>
            <x-prescriptions.document :prescription="$prescription" :pad="$pad" :doctor-name="$doctorName" :location="$location" :logo-src="$logoSrc" :signature-src="$signatureSrc" />
        </div>
    </div>
@endsection
