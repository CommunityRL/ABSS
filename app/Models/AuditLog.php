<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only audit record (FR-19, NFR-13). metadata must never contain passwords or secrets.
 */
#[WithoutTimestamps]
class AuditLog extends Model
{
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at_utc' => 'immutable_datetime',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
