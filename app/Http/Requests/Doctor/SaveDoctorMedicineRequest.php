<?php

namespace App\Http\Requests\Doctor;

use App\Models\DoctorMedicine;
use App\Models\PrescriptionItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A medicine on the doctor's list. Whether the user may change this doctor's list is decided by the controller.
 */
class SaveDoctorMedicineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['doctor', 'assistant'], true);
    }

    public function rules(): array
    {
        return [
            'form' => ['nullable', Rule::in(array_keys(DoctorMedicine::FORMS))],
            'name' => ['required', 'string', 'max:100'],
            'strength' => ['nullable', 'string', 'max:50'],
            'generic_name' => ['nullable', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:100'],
            'default_dose' => ['nullable', 'string', 'max:30'],
            'default_timing' => ['nullable', Rule::in(array_keys(PrescriptionItem::TIMINGS))],
            'default_duration_value' => ['nullable', 'integer', 'between:1,365'],
            'default_duration_unit' => ['nullable', Rule::in(array_keys(PrescriptionItem::DURATION_UNITS))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'medicine name',
            'generic_name' => 'generic name',
            'default_dose' => 'usual dose',
            'default_timing' => 'usual timing',
            'default_duration_value' => 'usual duration',
            'default_duration_unit' => 'duration unit',
        ];
    }
}
