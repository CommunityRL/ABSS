<?php

namespace App\Http\Requests;

/** FR-09. A full day off is entered as 06:00-22:00. */
class AvailabilityExceptionRequest extends TimeIntervalRequest
{
    /** Separate bag: on the admin schedule page this form shares field names with the weekly form. */
    protected $errorBag = 'exception';

    public function rules(): array
    {
        return parent::rules() + [
            'exception_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:160'],
        ];
    }
}
