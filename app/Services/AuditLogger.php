<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes append-only audit records (FR-19, NFR-13).
 * Call it inside the same transaction as the change, so both commit or neither does.
 * Never pass passwords, tokens or full customer notes in $metadata.
 */
class AuditLogger
{
    public function log(?User $actor, string $action, Model $subject, array $metadata = []): void
    {
        $log = new AuditLog;
        $log->actor_id = $actor?->id;
        $log->action = $action;
        $log->subject_type = class_basename($subject);
        $log->subject_id = $subject->getKey();
        $log->metadata = $metadata ?: null;
        $log->occurred_at_utc = CarbonImmutable::now('UTC');
        $log->save();
    }
}
