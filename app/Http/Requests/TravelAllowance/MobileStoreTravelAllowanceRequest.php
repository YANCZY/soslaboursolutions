<?php

namespace App\Http\Requests\TravelAllowance;

use Illuminate\Foundation\Http\FormRequest;

class MobileStoreTravelAllowanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'location_assignment_id' => ['required', 'integer', 'min:1'],
            'description' => ['nullable', 'string'],
            'rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'quantity' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ];
    }
}
