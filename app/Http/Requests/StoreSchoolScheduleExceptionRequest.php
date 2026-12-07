<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSchoolScheduleExceptionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'is_non_school_day' => ['required', 'boolean'],
            'exit_time' => [
                Rule::requiredIf(! $this->boolean('is_non_school_day')),
                'nullable',
                'date_format:H:i',
            ],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_non_school_day' => $this->boolean('is_non_school_day'),
        ]);
    }
}
