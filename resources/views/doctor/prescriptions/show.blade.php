@extends('layouts.app')

@section('title', ($prescription->number ?? 'Draft prescription').' | myDoc')

@section('content')
    @php
        $isCurrent = $prescription->isFinal() && ! $prescription->isSuperseded();
    @endphp
    <div class="doctor-workspace"><div class="container-fluid doctor-workspace__container">
        <a class="back-link mb-3" href="{{ $workspace->url('doctor.appointments.show', $prescription->appointment) }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to appointment</a>
        <x-assistant.workspace-banner class="mb-4" />
        <div class="doctor-page-header">
            <div>
                <p class="doctor-eyebrow">Prescription</p>
                <h1 class="doctor-page-title">{{ $prescription->number ?? 'Draft prescription' }}</h1>
                <p class="text-secondary mb-0">
                    {{ $prescription->patient->name }}@if ($prescription->patient->patient_number) · {{ $prescription->patient->patient_number }}@endif
                    @if ($prescription->finalised_at) · Finalised {{ $prescription->finalised_at->format('M j, Y g:i A') }}@if ($prescription->author) by {{ $prescription->author->name }}@endif @endif
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2 align-self-start">
                @if ($prescription->isDraft())
                    <span class="badge rounded-pill text-bg-warning align-self-center">Draft</span>
                    @if ($canWrite)
                        <a class="btn btn-primary" href="{{ route('doctor.prescriptions.edit', $prescription) }}"><i class="fa-solid fa-pen me-1" aria-hidden="true"></i>Continue writing</a>
                    @endif
                @else
                    @if ($prescription->isSuperseded())
                        <span class="badge rounded-pill text-bg-light align-self-center">Replaced by a newer version</span>
                    @else
                        <span class="badge rounded-pill text-bg-success align-self-center">Final</span>
                    @endif
                    <a class="btn btn-primary" href="{{ $workspace->url('doctor.prescriptions.print', $prescription) }}" target="_blank" rel="noopener"><i class="fa-solid fa-print me-1" aria-hidden="true"></i>Print</a>
                    @if ($canBookFollowUp)
                        <a class="btn btn-outline-primary" href="{{ $workspace->url('doctor.appointments.create', ['follow_up' => $prescription->appointment->getRouteKey(), 'date' => $prescription->next_visit_on->toDateString()]) }}"><i class="fa-solid fa-rotate-right me-1" aria-hidden="true"></i>Book follow-up for {{ $prescription->next_visit_on->format('D, M j') }}</a>
                    @endif
                    @if ($canWrite && $isCurrent)
                        @if ($prescription->pendingRevision)
                            <a class="btn btn-outline-primary" href="{{ route('doctor.prescriptions.edit', $prescription->pendingRevision) }}">Continue revision</a>
                        @else
                            <form method="POST" action="{{ route('doctor.prescriptions.revise', $prescription) }}">
                                @csrf
                                <button class="btn btn-outline-primary" type="submit"><i class="fa-solid fa-code-branch me-1" aria-hidden="true"></i>Revise</button>
                            </form>
                        @endif
                    @endif
                @endif
            </div>
        </div>

        @if (session('status'))
            <x-ui.alert type="success" role="status">{{ session('status') }}</x-ui.alert>
        @endif
        @error('prescription')
            <x-ui.alert type="danger" role="alert">{{ $message }}</x-ui.alert>
        @enderror

        @if ($canWrite)
            <form class="rx-save-template" method="POST" action="{{ route('doctor.prescription-templates.store', $prescription) }}">
                @csrf
                <label class="form-label small mb-0" for="template_name">Save as template</label>
                <input class="form-control form-control-sm @error('name') is-invalid @enderror" id="template_name" name="name" maxlength="80" placeholder="Viral fever" value="{{ old('name') }}" required>
                <button class="btn btn-sm btn-outline-primary" type="submit">Save</button>
                <a class="btn btn-sm btn-link" href="{{ route('doctor.prescription-templates.index') }}">Manage templates</a>
                @error('name')<div class="invalid-feedback d-block w-100">{{ $message }}</div>@enderror
            </form>
        @endif

        <div class="row g-4">
            <div class="col-xl-9">
                <div class="rx-preview" data-rx-preview>
                    <x-prescriptions.document :prescription="$prescription" :pad="$pad" :doctor-name="$doctorName" :location="$location" :logo-src="$logoSrc" :signature-src="$signatureSrc" />
                </div>
            </div>
            @if ($versions->count() > 1)
                <div class="col-xl-3">
                    <section class="doctor-panel" aria-labelledby="rx-versions-heading">
                        <h2 class="doctor-panel__title mb-3" id="rx-versions-heading">Versions</h2>
                        <ul class="list-unstyled mb-0">
                            @foreach ($versions as $version)
                                <li class="mb-2">
                                    <a href="{{ $workspace->url('doctor.prescriptions.show', $version) }}" @if ($version->is($prescription)) aria-current="page" class="fw-semibold" @endif>{{ $version->number }}</a>
                                    <span class="small text-secondary d-block">Version {{ $version->version }} · {{ $version->finalised_at->format('M j, Y') }}{{ $version->superseded_at ? ' · replaced' : ' · current' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                </div>
            @endif
        </div>
    </div></div>
@endsection
