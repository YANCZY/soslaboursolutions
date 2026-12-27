<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class MobileAttendanceIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'week_start' => ['sometimes', 'date_format:Y-m-d'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:2048'],
        ];
    }
}
