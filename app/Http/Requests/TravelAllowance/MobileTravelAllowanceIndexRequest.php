<?php

namespace App\Http\Requests\TravelAllowance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MobileTravelAllowanceIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'location_assignment_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(['not_submitted', 'pending', 'approved', 'rejected'])],
            'cursor' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
