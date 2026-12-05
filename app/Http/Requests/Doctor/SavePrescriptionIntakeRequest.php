<?php

namespace App\Http\Requests\Doctor;

use App\Models\Prescription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * What an assistant enters before the visit. Whether they may do it for this doctor is decided by
 * PrescriptionService::saveIntake().
 */
class SavePrescriptionIntakeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['doctor', 'assistant'], true);
    }

    public function rules(): array
    {
        return [
            'patient_age' => ['nullable', 'string', 'max:20'],
            'patient_sex' => ['nullable', Rule::in(array_keys(Prescription::SEXES))],
            'vitals' => ['nullable', 'array:'.implode(',', array_keys(Prescription::VITALS))],
            'vitals.*' => ['nullable', 'string', 'max:20'],
            'complaints' => ['nullable', 'string', 'max:2000'],
            'allergies' => ['nullable', 'string', 'max:1000'],
            'chronic_conditions' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['chronic_conditions' => 'long-term conditions'];
    }
}
