<?php

namespace App\Http\Requests\Doctor;

use App\Models\Prescription;
use App\Models\PrescriptionItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The prescription form. Whether the doctor may write for this appointment is decided by PrescriptionService.
 */
class SavePrescriptionRequest extends FormRequest
{
    public const INTENT_SAVE = 'save';

    public const INTENT_FINALISE = 'finalise';

    /**
     * Finalise, mark the appointment completed and go straight to printing.
     */
    public const INTENT_FINISH = 'finish';

    public function authorize(): bool
    {
        return $this->user()?->role === 'doctor';
    }

    public function rules(): array
    {
        return [
            'intent' => ['required', Rule::in([self::INTENT_SAVE, self::INTENT_FINALISE, self::INTENT_FINISH])],
            'patient_age' => ['nullable', 'string', 'max:20'],
            'patient_sex' => ['nullable', Rule::in(array_keys(Prescription::SEXES))],
            'vitals' => ['nullable', 'array:'.implode(',', array_keys(Prescription::VITALS))],
            'vitals.*' => ['nullable', 'string', 'max:20'],
            'complaints' => ['nullable', 'string', 'max:2000'],
            'examination' => ['nullable', 'string', 'max:2000'],
            'diagnosis' => ['nullable', 'string', 'max:1000'],
            'investigations' => ['nullable', 'string', 'max:1000'],
            'advice' => ['nullable', 'string', 'max:2000'],
            'next_visit' => ['nullable', 'string', 'max:100'],
            'next_visit_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now()->addYear()->toDateString()],
            'allergies' => ['nullable', 'string', 'max:1000'],
            'chronic_conditions' => ['nullable', 'string', 'max:1000'],
            'safety_checked' => ['nullable', 'boolean'],
            'items' => ['nullable', 'array', 'max:'.Prescription::MAX_ITEMS],
            'items.*' => ['array:medicine,dose,timing,duration_value,duration_unit,instructions'],
            'items.*.medicine' => ['nullable', 'string', 'max:150'],
            'items.*.dose' => ['nullable', 'string', 'max:30'],
            'items.*.timing' => ['nullable', Rule::in(array_keys(PrescriptionItem::TIMINGS))],
            'items.*.duration_value' => ['nullable', 'integer', 'between:1,365'],
            'items.*.duration_unit' => ['nullable', Rule::in(array_keys(PrescriptionItem::DURATION_UNITS))],
            'items.*.instructions' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'items.*.medicine' => 'medicine',
            'items.*.dose' => 'dose',
            'items.*.timing' => 'timing',
            'items.*.duration_value' => 'duration',
            'items.*.duration_unit' => 'duration unit',
            'items.*.instructions' => 'instructions',
            'next_visit_on' => 'follow-up date',
            'chronic_conditions' => 'long-term conditions',
        ];
    }

    public function wantsToFinalise(): bool
    {
        return in_array($this->validated('intent'), [self::INTENT_FINALISE, self::INTENT_FINISH], true);
    }

    public function wantsToFinishVisit(): bool
    {
        return $this->validated('intent') === self::INTENT_FINISH;
    }
}
