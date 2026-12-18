<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** FR-04 service fields. Route access is already limited to administrators. */
class ServiceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            // BR-01: 15-240 minutes in 15-minute steps.
            'duration_minutes' => [
                'required', 'integer',
                'min:'.config('booking.min_duration_minutes'),
                'max:'.config('booking.max_duration_minutes'),
                'multiple_of:'.config('booking.slot_step_minutes'),
            ],
            // Euros with up to two decimals; non-negative by construction.
            'price' => ['required', 'regex:/^\d{1,6}([.,]\d{1,2})?$/'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['price.regex' => 'Enter the price in euros, e.g. 25 or 25.50.'];
    }

    public function attributes(): array
    {
        return ['duration_minutes' => 'duration'];
    }
}
