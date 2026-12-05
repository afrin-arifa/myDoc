@extends('layouts.app')

@section('title', 'Write prescription | myDoc')

@section('content')
    @php
        $patient = $appointment->patient;
        $items = collect(old('items', $prescription->items->map(fn ($item) => $item->only(['medicine', 'dose', 'timing', 'duration_value', 'duration_unit', 'instructions']))->all()))->values();
        if ($items->isEmpty()) {
            $items->push([]);
        }
        $action = $prescription->exists ? route('doctor.prescriptions.update', $prescription) : route('doctor.prescriptions.store', $appointment);
    @endphp
    <div class="doctor-workspace"><div class="container-fluid doctor-workspace__container">
        <a class="back-link mb-3" href="{{ route('doctor.appointments.show', $appointment) }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Back to appointment</a>
        <div class="doctor-page-header">
            <div>
                <p class="doctor-eyebrow">{{ $prescription->revision_of_id ? 'Revising '.$prescription->revisionOf?->number : 'New prescription' }}</p>
                <h1 class="doctor-page-title">{{ $patient->name }}</h1>
                <p class="text-secondary mb-0">
                    @if ($patient->patient_number){{ $patient->patient_number }} · @endif{{ $appointment->slot->starts_at->format('D, M j, Y g:i A') }} · {{ $appointment->reference() }}
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2 align-self-start">
                @if ($prescription->exists)
                    <span class="badge rounded-pill text-bg-warning align-self-center">Draft · saved {{ $prescription->updated_at->diffForHumans() }}</span>
                @endif
                @if (! $prescription->exists && $lastPrescription && ! $copied)
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('doctor.prescriptions.create', [$appointment, 'copy' => 'last']) }}"><i class="fa-regular fa-copy me-1" aria-hidden="true"></i>Copy last prescription ({{ $lastPrescription->number }})</a>
                @endif
                @if ($templates->isNotEmpty())
                    <div class="input-group input-group-sm rx-template-picker">
                        <label class="input-group-text" for="rx-template"><i class="fa-regular fa-file-lines me-1" aria-hidden="true"></i>Template</label>
                        <select class="form-select" id="rx-template" data-rx-template-select>
                            <option value="">Choose…</option>
                            @foreach ($templates as $template)
                                <option value="{{ $template->id }}">{{ $template->name }}</option>
                            @endforeach
                        </select>
                        <button class="btn btn-outline-primary" type="button" data-rx-apply-template>Apply</button>
                    </div>
                @endif
                <a class="btn btn-sm btn-link" href="{{ route('doctor.prescription-templates.index') }}">Manage templates</a>
            </div>
        </div>
        @if ($copied)
            <x-ui.alert type="info" role="status">Copied the medicines, diagnosis, tests and advice from {{ $lastPrescription->number }}. Check them before you finalise.</x-ui.alert>
        @endif

        @if (session('status'))
            <x-ui.alert type="success" role="status">{{ session('status') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert type="danger" role="alert">
                @if ($errors->has('prescription') || $errors->has('items'))
                    {{ $errors->first('prescription') ?: $errors->first('items') }}
                @elseif ($errors->has('safety'))
                    Not finalised yet: check the safety warnings above the buttons, then tick to confirm.
                @else
                    Check the highlighted fields and try again.
                @endif
            </x-ui.alert>
        @endif

        <form method="POST" action="{{ $action }}" data-rx-writer data-disable-on-submit data-rx-medicine-add-url="{{ route('doctor.medicines.store') }}">
            @csrf
            @if ($prescription->exists) @method('PUT') @endif
            {{-- Set by the buttons below: the submit button itself is disabled while sending, so it carries no value. --}}
            <input type="hidden" name="intent" value="save" data-rx-intent>
            @if ($prescription->prepared_at)
                <x-ui.alert type="info" role="status">
                    <i class="fa-solid fa-clipboard-check me-1" aria-hidden="true"></i>Prepared by {{ $prescription->preparer?->name ?? 'your assistant' }} at {{ $prescription->prepared_at->format('g:i A') }}: age, sex, vitals and complaints are filled in. Check them, then write the diagnosis and medicines.
                </x-ui.alert>
            @endif
            <div class="row g-4">
                <div class="col-xl-5">
                    <section class="doctor-panel mb-4 rx-alerts-panel" aria-labelledby="rx-alerts-heading">
                        <h2 class="doctor-panel__title mb-3" id="rx-alerts-heading">Alerts</h2>
                        <x-prescriptions.alert-fields :allergies="$prescription->exists ? ($prescription->allergies ?? $patient->allergies) : $patient->allergies" :conditions="$prescription->exists ? ($prescription->chronic_conditions ?? $patient->chronic_conditions) : $patient->chronic_conditions" />
                    </section>
                    <div class="mb-4">
                        @include('doctor.prescriptions.partials.patient-summary')
                    </div>
                    <section class="doctor-panel" aria-labelledby="rx-notes-heading">
                        <h2 class="doctor-panel__title mb-3" id="rx-notes-heading">Patient and findings</h2>
                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label" for="patient_age">Age</label>
                                <input class="form-control @error('patient_age') is-invalid @enderror" id="patient_age" name="patient_age" maxlength="20" placeholder="42 y" value="{{ old('patient_age', $prescription->patient_age) }}">
                                @error('patient_age')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="patient_sex">Sex</label>
                                <select class="form-select @error('patient_sex') is-invalid @enderror" id="patient_sex" name="patient_sex">
                                    <option value="">Not stated</option>
                                    @foreach (App\Models\Prescription::SEXES as $value => $label)
                                        <option value="{{ $value }}" @selected(old('patient_sex', $prescription->patient_sex) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <p class="form-label mt-3 mb-2">Vitals</p>
                        <div class="rx-vitals">
                            @foreach (App\Models\Prescription::VITALS as $key => $vital)
                                <div>
                                    <label class="form-label small mb-1" for="vitals_{{ $key }}">{{ $vital['label'] }} <span class="text-secondary">{{ $vital['unit'] }}</span></label>
                                    <input class="form-control form-control-sm @error('vitals.'.$key) is-invalid @enderror" id="vitals_{{ $key }}" name="vitals[{{ $key }}]" maxlength="20" placeholder="{{ $vital['placeholder'] }}" value="{{ old('vitals.'.$key, $prescription->vitals[$key] ?? '') }}">
                                </div>
                            @endforeach
                        </div>

                        @foreach (['complaints' => ['Chief complaints (C/C)', 'Fever for 3 days', 3], 'examination' => ['On examination (O/E)', 'Throat congested', 2], 'diagnosis' => ['Diagnosis (Dx)', 'Viral fever', 2], 'investigations' => ['Investigations (Inv)', 'Tests to do, one per line', 3]] as $field => [$label, $placeholder, $rows])
                            <div class="mt-3">
                                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                                <textarea class="form-control @error($field) is-invalid @enderror" id="{{ $field }}" name="{{ $field }}" rows="{{ $rows }}" placeholder="{{ $placeholder }}">{{ old($field, $prescription->{$field}) }}</textarea>
                                @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
                                @if ($field === 'complaints')
                                    @include('doctor.prescriptions.partials.phrase-picks', ['target' => 'complaints', 'suggestions' => $complaintSuggestions])
                                @endif
                                @if ($field === 'investigations')
                                    @include('doctor.prescriptions.partials.test-picks', ['suggestions' => $testSuggestions])
                                @endif
                            </div>
                        @endforeach
                    </section>
                </div>

                <div class="col-xl-7">
                    <section class="doctor-panel" aria-labelledby="rx-medicines-heading">
                        <div class="doctor-panel__header">
                            <h2 class="doctor-panel__title" id="rx-medicines-heading"><span class="rx-symbol-inline" aria-hidden="true">Rx</span> Medicines</h2>
                            <button class="btn btn-sm btn-outline-primary" type="button" data-rx-add-item><i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Add medicine</button>
                        </div>
                        <p class="form-text mt-0">Pick a medicine from your list, or type a new one and add it. Dose is morning + noon + night; instructions print in Bangla. <a href="{{ route('doctor.medicines.index') }}">My medicines</a></p>

                        <div class="rx-items" data-rx-items data-next-index="{{ $items->count() }}">
                            @foreach ($items as $index => $item)
                                @include('doctor.prescriptions.partials.item-row', ['index' => $index, 'item' => $item])
                            @endforeach
                        </div>
                        <script type="application/json" data-rx-medicines>@json($medicines)</script>
                        <script type="application/json" data-rx-templates>@json($templates->mapWithKeys(fn ($template) => [$template->id => $template->content]))</script>
                        <template data-rx-item-template>
                            @include('doctor.prescriptions.partials.item-row', ['index' => '__INDEX__', 'item' => []])
                        </template>

                        <div class="rx-quick-doses" aria-label="Quick dose">
                            <span class="small text-secondary me-1">Quick dose for the selected medicine:</span>
                            @foreach (App\Models\PrescriptionItem::QUICK_DOSES as $dose)
                                <button class="btn btn-sm btn-outline-secondary" type="button" data-rx-quick-dose="{{ $dose }}">{{ $dose }}</button>
                            @endforeach
                        </div>

                        <div class="row g-3 mt-2">
                            <div class="col-md-8">
                                <label class="form-label" for="advice">Advice</label>
                                <textarea class="form-control @error('advice') is-invalid @enderror" id="advice" name="advice" rows="3" placeholder="Plenty of fluids and rest">{{ old('advice', $prescription->advice) }}</textarea>
                                @error('advice')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                @include('doctor.prescriptions.partials.phrase-picks', ['target' => 'advice', 'suggestions' => $adviceSuggestions])
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="next_visit">Next visit</label>
                                <input class="form-control @error('next_visit') is-invalid @enderror" id="next_visit" name="next_visit" maxlength="100" placeholder="After 7 days" value="{{ old('next_visit', $prescription->next_visit) }}" data-rx-next-visit>
                                @error('next_visit')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                <label class="form-label small mt-2 mb-1" for="next_visit_on">Follow-up date</label>
                                <input class="form-control form-control-sm @error('next_visit_on') is-invalid @enderror" id="next_visit_on" name="next_visit_on" type="date" value="{{ old('next_visit_on', $prescription->next_visit_on?->toDateString()) }}" data-rx-next-visit-on>
                                @error('next_visit_on')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                            <div class="col-12 rx-next-visit-choices" aria-label="Quick next visit">
                                @foreach (App\Models\Prescription::NEXT_VISIT_CHOICES as $label => $days)
                                    <button class="btn btn-sm btn-outline-secondary" type="button" data-rx-next-visit-choice="{{ $label }}" data-days="{{ $days }}" data-date="{{ today()->addDays($days)->toDateString() }}">{{ $label }}</button>
                                @endforeach
                                <button class="btn btn-sm btn-link" type="button" data-rx-next-visit-clear>No follow-up</button>
                            </div>
                        </div>

                        @php($safetyWarnings = $errors->get('safety'))
                        <div class="rx-safety" data-rx-safety role="alert" @if ($safetyWarnings === []) hidden @endif>
                            <p class="rx-safety__title"><i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>Check before finalising</p>
                            <ul class="rx-safety__list" data-rx-safety-list>
                                @foreach ($safetyWarnings as $warning)
                                    <li>{{ $warning }}</li>
                                @endforeach
                            </ul>
                            <div class="form-check mb-0">
                                <input class="form-check-input" id="safety_checked" name="safety_checked" type="checkbox" value="1" @checked(old('safety_checked'))>
                                <label class="form-check-label" for="safety_checked">I have checked these warnings. Finalise anyway.</label>
                            </div>
                            <p class="rx-safety__note">A reminder from the patient's allergies and your medicine list, not a full drug check.</p>
                        </div>
                        <script type="application/json" data-rx-allergy-groups>@json($allergyGroups)</script>

                        <div class="rx-writer-actions">
                            <button class="btn btn-outline-primary" type="submit" data-rx-intent-value="save"><i class="fa-regular fa-floppy-disk me-1" aria-hidden="true"></i>Save draft</button>
                            <button class="btn btn-outline-primary" type="submit" data-rx-intent-value="finalise" data-confirm-submit="Finalise this prescription? It can't be edited afterwards; you can still make a revised version."><i class="fa-solid fa-check me-1" aria-hidden="true"></i>Finalise only</button>
                            <button class="btn btn-primary" type="submit" data-rx-intent-value="finish" data-confirm-submit="Finish the visit? The prescription becomes final{{ $appointment->status === 'confirmed' ? ', the appointment is marked completed' : '' }} and the print page opens."><i class="fa-solid fa-flag-checkered me-1" aria-hidden="true"></i>Finish visit and print</button>
                            @if ($prescription->exists)
                                <a class="btn btn-outline-secondary" href="{{ route('doctor.prescriptions.show', $prescription) }}"><i class="fa-regular fa-eye me-1" aria-hidden="true"></i>Preview</a>
                                <button class="btn btn-link text-danger ms-auto" type="submit" form="discard-prescription">Discard draft</button>
                            @endif
                        </div>
                    </section>
                </div>
            </div>
        </form>

        @if ($prescription->exists)
            <form id="discard-prescription" method="POST" action="{{ route('doctor.prescriptions.destroy', $prescription) }}" data-confirm="Discard this draft prescription?">
                @csrf @method('DELETE')
            </form>
        @endif
    </div></div>
@endsection
