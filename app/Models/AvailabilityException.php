<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A local (Europe/Riga) closed interval on one date that overrides weekly availability.
 */
#[Fillable(['exception_date', 'start_time', 'end_time', 'reason'])]
class AvailabilityException extends Model
{
    protected function casts(): array
    {
        return ['exception_date' => 'immutable_date'];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employee_id');
    }
}
