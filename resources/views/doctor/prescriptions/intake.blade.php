@extends('layouts.app')

@section('title', 'Prepare visit | myDoc')

@section('content')
    <div class="doctor-workspace"><div class="container-fluid doctor-workspace__container">
        <a class="back-link mb-3" href="{{ $workspace->url('doctor.appointments.show', $appointment) }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to appointment</a>
        <x-assistant.workspace-banner class="mb-4" />
        <div class="doctor-page-header">
            <div>
                <p class="doctor-eyebrow">Prepare visit for {{ $doctorProfile->user->name }}</p>
                <h1 class="doctor-page-title">{{ $patient->name }}</h1>
                <p class="text-secondary mb-0">@if ($patient->patient_number){{ $patient->patient_number }} · @endif{{ $appointment->slot->starts_at->format('D, M j, Y g:i A') }} · {{ $appointment->reference() }}</p>
            </div>
            @if ($intake->prepared_at)
                <span class="badge rounded-pill text-bg-success align-self-start">Prepared {{ $intake->prepared_at->diffForHumans() }}</span>
            @endif
        </div>

        @if ($errors->any())
            <x-ui.alert type="danger" role="alert">{{ $errors->first() }}</x-ui.alert>
        @endif

        <form method="POST" action="{{ route('assistant.workspace.appointments.prepare.update', ['doctorProfile' => $doctorProfile, 'appointment' => $appointment]) }}" data-disable-on-submit>
            @csrf @method('PUT')
            <div class="row g-4">
                <div class="col-xl-5">
                    <section class="doctor-panel rx-alerts-panel" aria-labelledby="rx-alerts-heading">
                        <h2 class="doctor-panel__title mb-3" id="rx-alerts-heading">Alerts</h2>
                        <x-prescriptions.alert-fields :allergies="$intake->allergies ?? $patient->allergies" :conditions="$intake->chronic_conditions ?? $patient->chronic_conditions" />
                    </section>
                </div>
                <div class="col-xl-7">
                    <section class="doctor-panel" aria-labelledby="rx-intake-heading">
                        <h2 class="doctor-panel__title mb-3" id="rx-intake-heading">Before the doctor sees the patient</h2>
                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label" for="patient_age">Age</label>
                                <input class="form-control @error('patient_age') is-invalid @enderror" id="patient_age" name="patient_age" maxlength="20" placeholder="42 y" value="{{ old('patient_age', $intake->patient_age) }}">
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="patient_sex">Sex</label>
                                <select class="form-select" id="patient_sex" name="patient_sex">
                                    <option value="">Not stated</option>
                                    @foreach (App\Models\Prescription::SEXES as $value => $label)
                                        <option value="{{ $value }}" @selected(old('patient_sex', $intake->patient_sex) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <p class="form-label mt-3 mb-2">Vitals</p>
                        <div class="rx-vitals">
                            @foreach (App\Models\Prescription::VITALS as $key => $vital)
                                <div>
                                    <label class="form-label small mb-1" for="vitals_{{ $key }}">{{ $vital['label'] }} <span class="text-secondary">{{ $vital['unit'] }}</span></label>
                                    <input class="form-control form-control-sm @error('vitals.'.$key) is-invalid @enderror" id="vitals_{{ $key }}" name="vitals[{{ $key }}]" maxlength="20" placeholder="{{ $vital['placeholder'] }}" value="{{ old('vitals.'.$key, $intake->vitals[$key] ?? '') }}">
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-3">
                            <label class="form-label" for="complaints">Chief complaints</label>
                            <textarea class="form-control @error('complaints') is-invalid @enderror" id="complaints" name="complaints" rows="3" placeholder="Fever for 3 days">{{ old('complaints', $intake->complaints) }}</textarea>
                            @include('doctor.prescriptions.partials.phrase-picks', ['target' => 'complaints', 'suggestions' => $complaintSuggestions])
                        </div>
                        <div class="rx-writer-actions">
                            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-clipboard-check me-1" aria-hidden="true"></i>Save for the doctor</button>
                            <span class="small text-secondary">The doctor writes the diagnosis and medicines, and finalises.</span>
                        </div>
                    </section>
                </div>
            </div>
        </form>
    </div></div>
@endsection
