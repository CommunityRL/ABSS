<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** FR-05 employee account fields. A password is required only when creating. */
class EmployeeRequest extends FormRequest
{
    public function rules(): array
    {
        $employee = $this->route('employee');

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($employee)],
            'password' => [$employee ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            'services' => ['array'],
            'services.*' => ['integer', 'exists:services,id'],
            'is_active' => ['boolean'],
        ];
    }
}
