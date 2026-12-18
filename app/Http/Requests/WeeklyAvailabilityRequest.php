<?php

namespace App\Http\Requests;

/** FR-08. The weekday is only submitted when creating; an update keeps the block's weekday. */
class WeeklyAvailabilityRequest extends TimeIntervalRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'weekday' => [$this->isMethod('post') ? 'required' : 'prohibited', 'integer', 'between:1,7'],
        ];
    }
}
