<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A local "HH:MM" time on a slot-step boundary inside the working window (BR-02, BR-12).
 */
class WorkingTime implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $match)) {
            $fail('The :attribute must be a time such as 09:30.');

            return;
        }

        $start = config('booking.work_day_start');
        $end = config('booking.work_day_end');

        if ((int) $match[2] % config('booking.slot_step_minutes') !== 0) {
            $fail('The :attribute must be on a quarter hour (:00, :15, :30 or :45).');
        } elseif ($value < $start || $value > $end) {
            $fail("The :attribute must be between $start and $end.");
        }
    }
}
