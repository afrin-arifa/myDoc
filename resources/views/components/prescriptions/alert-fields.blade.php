@props(['allergies' => null, 'conditions' => null])
{{-- Allergies and long-term conditions: kept on the patient's record and printed on the prescription. --}}
<div class="rx-alert-fields">
    <div>
        <label class="form-label" for="allergies"><i class="fa-solid fa-triangle-exclamation text-danger me-1" aria-hidden="true"></i>Allergies</label>
        <textarea class="form-control @error('allergies') is-invalid @enderror" id="allergies" name="allergies" rows="2" maxlength="1000" placeholder="Penicillin, sulfa drugs. Leave empty if none known.">{{ old('allergies', $allergies) }}</textarea>
        @error('allergies')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div>
        <label class="form-label" for="chronic_conditions">Long-term conditions</label>
        <textarea class="form-control @error('chronic_conditions') is-invalid @enderror" id="chronic_conditions" name="chronic_conditions" rows="2" maxlength="1000" placeholder="Diabetes, hypertension, asthma">{{ old('chronic_conditions', $conditions) }}</textarea>
        @error('chronic_conditions')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <p class="form-text mb-0">Saved on the patient's record, so every future prescription starts with them.</p>
</div>
