{{-- One medicine line of the prescription form; also rendered inside a <template> with index "__INDEX__". --}}
@php
    $field = fn (string $name): string => "items[{$index}][{$name}]";
    $errorKey = fn (string $name): string => "items.{$index}.{$name}";
@endphp
<div class="rx-item" data-rx-item>
    <div class="rx-item__main">
        <label class="visually-hidden" for="item_{{ $index }}_medicine">Medicine</label>
        <div class="rx-medicine-picker">
            <input class="form-control @error($errorKey('medicine')) is-invalid @enderror" id="item_{{ $index }}_medicine" name="{{ $field('medicine') }}" maxlength="150" placeholder="Tab. Napa 500 mg" value="{{ $item['medicine'] ?? '' }}" autocomplete="off" data-rx-field="medicine" data-rx-medicine-input role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="item_{{ $index }}_medicine_list">
            <i class="fa-solid fa-chevron-down rx-medicine-picker__caret" aria-hidden="true"></i>
            <ul class="rx-medicine-picker__list" id="item_{{ $index }}_medicine_list" role="listbox" data-rx-medicine-list hidden></ul>
            <div class="text-danger small mt-1" data-rx-medicine-error hidden></div>
        </div>
        <button class="btn btn-sm btn-link text-danger" type="button" data-rx-remove-item aria-label="Remove this medicine"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="rx-item__details">
        <div>
            <label class="form-label small mb-1" for="item_{{ $index }}_dose">Dose</label>
            <input class="form-control form-control-sm @error($errorKey('dose')) is-invalid @enderror" id="item_{{ $index }}_dose" name="{{ $field('dose') }}" maxlength="30" placeholder="1+0+1" value="{{ $item['dose'] ?? '' }}" data-rx-dose data-rx-field="dose">
        </div>
        <div>
            <label class="form-label small mb-1" for="item_{{ $index }}_timing">When</label>
            <select class="form-select form-select-sm @error($errorKey('timing')) is-invalid @enderror" id="item_{{ $index }}_timing" name="{{ $field('timing') }}" data-rx-field="timing">
                <option value="">—</option>
                @foreach (App\Models\PrescriptionItem::TIMINGS as $value => $timing)
                    <option value="{{ $value }}" @selected(($item['timing'] ?? null) === $value)>{{ $timing['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="form-label small mb-1" for="item_{{ $index }}_duration_value">Duration</label>
            <div class="input-group input-group-sm">
                <input class="form-control @error($errorKey('duration_value')) is-invalid @enderror" id="item_{{ $index }}_duration_value" name="{{ $field('duration_value') }}" type="number" min="1" max="365" step="1" inputmode="numeric" value="{{ $item['duration_value'] ?? '' }}" aria-label="Duration" data-rx-field="duration_value">
                <select class="form-select @error($errorKey('duration_unit')) is-invalid @enderror" name="{{ $field('duration_unit') }}" aria-label="Duration unit" data-rx-field="duration_unit">
                    <option value="">—</option>
                    @foreach (App\Models\PrescriptionItem::DURATION_UNITS as $value => $unit)
                        <option value="{{ $value }}" @selected(($item['duration_unit'] ?? 'days') === $value)>{{ $unit['label'] }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="rx-item__note">
            <label class="form-label small mb-1" for="item_{{ $index }}_instructions">Note</label>
            <input class="form-control form-control-sm @error($errorKey('instructions')) is-invalid @enderror" id="item_{{ $index }}_instructions" name="{{ $field('instructions') }}" maxlength="150" placeholder="Optional" value="{{ $item['instructions'] ?? '' }}" data-rx-field="instructions">
        </div>
    </div>
</div>
