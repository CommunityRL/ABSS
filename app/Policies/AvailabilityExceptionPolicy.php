<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\AvailabilityException;
use App\Models\User;

/** FR-09: employees manage only their own exceptions; administrators manage anyone's. */
class AvailabilityExceptionPolicy
{
    public function delete(User $user, AvailabilityException $exception): bool
    {
        return $user->hasRole(Role::Admin)
            || ($user->hasRole(Role::Employee) && $exception->employee_id === $user->id);
    }
}
