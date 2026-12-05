<?php

namespace App\Http\Requests\Doctor;

use App\Models\DoctorTest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A test on the doctor's list. Whether the user may change this doctor's list is decided by the controller.
 */
class SaveDoctorTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['doctor', 'assistant'], true);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.DoctorTest::NAME_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'test name'];
    }
}
