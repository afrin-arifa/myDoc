<?php

namespace App\Http\Requests\Doctor;

use App\Models\PrescriptionPad;
use App\Services\PrescriptionPadImageStorage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePrescriptionPadRequest extends FormRequest
{
    /**
     * Only a doctor, for their own profile. Assistants never change a doctor's letterhead or signature.
     */
    public function authorize(): bool
    {
        $profile = $this->user()?->doctorProfile;

        return $this->user()?->role === 'doctor'
            && $profile !== null
            && $this->user()->can('update', $profile);
    }

    public function rules(): array
    {
        return [
            'print_mode' => ['required', Rule::in(array_keys(PrescriptionPad::MODES))],
            'paper_size' => ['required', Rule::in(array_keys(PrescriptionPad::PAPER_SIZES))],
            'header_left' => ['required_if:print_mode,'.PrescriptionPad::MODE_LETTERHEAD, 'nullable', 'string', 'max:500'],
            'header_right' => ['nullable', 'string', 'max:500'],
            'footer_note' => ['nullable', 'string', 'max:200'],
            'margin_top_mm' => ['required', 'integer', 'between:0,'.PrescriptionPad::MAX_VERTICAL_MARGIN_MM],
            'margin_bottom_mm' => ['required', 'integer', 'between:0,'.PrescriptionPad::MAX_VERTICAL_MARGIN_MM],
            'margin_left_mm' => ['required', 'integer', 'between:0,'.PrescriptionPad::MAX_SIDE_MARGIN_MM],
            'margin_right_mm' => ['required', 'integer', 'between:0,'.PrescriptionPad::MAX_SIDE_MARGIN_MM],
            'logo' => PrescriptionPadImageStorage::rules(),
            'remove_logo' => ['sometimes', 'boolean'],
            'signature' => PrescriptionPadImageStorage::rules(),
            'remove_signature' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'header_left' => 'English letterhead',
            'header_right' => 'Bangla letterhead',
            'footer_note' => 'footer note',
            'margin_top_mm' => 'top margin',
            'margin_bottom_mm' => 'bottom margin',
            'margin_left_mm' => 'left margin',
            'margin_right_mm' => 'right margin',
        ];
    }
}
