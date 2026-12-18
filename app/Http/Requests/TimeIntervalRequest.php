<?php

namespace App\Http\Requests;

use App\Rules\WorkingTime;
use Illuminate\Foundation\Http\FormRequest;

/** Local start/end times shared by weekly intervals and exceptions. */
class TimeIntervalRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'start_time' => ['required', new WorkingTime],
            // No overnight intervals: the end must be later on the same day (BR-12).
            'end_time' => ['required', new WorkingTime, 'after:start_time'],
        ];
    }

    public function messages(): array
    {
        return ['end_time.after' => 'The end time must be later than the start time.'];
    }
}
