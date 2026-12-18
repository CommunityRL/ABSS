<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A recurring local (Europe/Riga) working interval [start_time, end_time) on an ISO weekday.
 * Times stay plain 'HH:MM:SS' strings: they are wall-clock values without a date or zone.
 */
#[Fillable(['weekday', 'start_time', 'end_time'])]
class WeeklyAvailability extends Model
{
    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }
}
