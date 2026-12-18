<?php

namespace App\Support;

use App\Enums\NotifyVia;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Phone and notification-preference validation shared by registration and the profile (CR-07). */
final class ContactRules
{
    /** Strips spaces, dashes and brackets ("+371 2000-0000" becomes "+37120000000"); defaults the channel to email. */
    public static function normalise(Request $request): void
    {
        $phone = preg_replace('/[\s\-()]/', '', (string) $request->input('phone'));
        // Email unless the user picks otherwise, so FR-01 registration needs no extra field.
        $request->merge(['phone' => $phone === '' ? null : $phone, 'notify_via' => $request->input('notify_via') ?: 'email']);
    }

    public static function rules(): array
    {
        return [
            'phone' => ['nullable', 'regex:/^\+[1-9]\d{6,14}$/', 'required_if:notify_via,sms,both'],
            'notify_via' => ['required', Rule::enum(NotifyVia::class)],
        ];
    }

    public static function messages(): array
    {
        return [
            'phone.regex' => 'Enter the number in international format, e.g. +371 20000000.',
            'phone.required_if' => 'Add a phone number to get text messages.',
        ];
    }
}
