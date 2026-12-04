{{-- A medicine's parts and usual use; $prefix keeps ids unique when several forms are on the page. --}}
@php($medicine ??= null)
<div class="row g-2">
    <div class="col-6 col-md-3 col-xl-2">
        <label class="form-label small mb-1" for="{{ $prefix }}_form">Form</label>
        <select class="form-select form-select-sm" id="{{ $prefix }}_form" name="form" data-medicine-preview-field>
            <option value="">—</option>
            @foreach (App\Models\DoctorMedicine::FORMS as $value => $form)
                <option value="{{ $value }}" data-print="{{ $form['print'] }}" @selected(($medicine?->form ?? ($medicine ? null : 'tablet')) === $value)>{{ $form['label'] }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-6 col-md-5 col-xl-3">
        <label class="form-label small mb-1" for="{{ $prefix }}_name">Medicine name</label>
        <input class="form-control form-control-sm" id="{{ $prefix }}_name" name="name" maxlength="100" placeholder="Napa" value="{{ $medicine?->name ?? '' }}" required data-medicine-preview-field>
    </div>
    <div class="col-6 col-md-4 col-xl-2">
        <label class="form-label small mb-1" for="{{ $prefix }}_strength">Strength</label>
        <input class="form-control form-control-sm" id="{{ $prefix }}_strength" name="strength" maxlength="50" placeholder="500 mg" value="{{ $medicine?->strength ?? '' }}" data-medicine-preview-field>
    </div>
    <div class="col-6 col-md-6 col-xl-2">
        <label class="form-label small mb-1" for="{{ $prefix }}_company">Company</label>
        <input class="form-control form-control-sm" id="{{ $prefix }}_company" name="company" maxlength="100" placeholder="Beximco Pharmaceuticals" value="{{ $medicine?->company ?? '' }}">
    </div>
    <div class="col-md-6 col-xl-3">
        <label class="form-label small mb-1" for="{{ $prefix }}_generic">Generic name <span class="text-secondary">(optional)</span></label>
        <input class="form-control form-control-sm" id="{{ $prefix }}_generic" name="generic_name" maxlength="150" placeholder="Paracetamol" value="{{ $medicine?->generic_name ?? '' }}">
    </div>
    <div class="col-6 col-md-3 col-xl-2">
        <label class="form-label small mb-1" for="{{ $prefix }}_dose">Usual dose</label>
        <input class="form-control form-control-sm" id="{{ $prefix }}_dose" name="default_dose" maxlength="30" placeholder="1+0+1" value="{{ $medicine?->default_dose ?? '' }}">
    </div>
    <div class="col-6 col-md-3 col-xl-2">
        <label class="form-label small mb-1" for="{{ $prefix }}_timing">When</label>
        <select class="form-select form-select-sm" id="{{ $prefix }}_timing" name="default_timing">
            <option value="">—</option>
            @foreach (App\Models\PrescriptionItem::TIMINGS as $value => $timing)
                <option value="{{ $value }}" @selected($medicine?->default_timing === $value)>{{ $timing['label'] }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4 col-xl-3">
        <label class="form-label small mb-1" for="{{ $prefix }}_duration">Usual duration</label>
        <div class="input-group input-group-sm">
            <input class="form-control" id="{{ $prefix }}_duration" name="default_duration_value" type="number" min="1" max="365" step="1" inputmode="numeric" value="{{ $medicine?->default_duration_value ?? '' }}">
            <select class="form-select" name="default_duration_unit" aria-label="Duration unit">
                <option value="">—</option>
                @foreach (App\Models\PrescriptionItem::DURATION_UNITS as $value => $unit)
                    <option value="{{ $value }}" @selected($medicine?->default_duration_unit === $value)>{{ $unit['label'] }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="col-md-2 col-xl-5 d-flex align-items-end justify-content-between gap-2 flex-wrap">
        <p class="small text-secondary mb-1">Prints as: <strong data-medicine-preview>{{ $medicine?->label ?? 'Tab.' }}</strong></p>
        <button class="btn btn-sm btn-primary" type="submit">{{ $medicine ? 'Save' : 'Add medicine' }}</button>
    </div>
</div>
