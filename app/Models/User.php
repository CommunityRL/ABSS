<?php

namespace App\Models;

use App\Enums\NotifyVia;
use App\Enums\Role;
use App\Notifications\ResetPasswordLink;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * One table for all three roles (customer, employee, admin).
 *
 * role and is_active are deliberately NOT fillable: a submitted form can never
 * promote itself to employee/admin or reactivate an account (FR-01, BR-11).
 * Code that legitimately sets them must assign them explicitly.
 */
#[Fillable(['name', 'email', 'password', 'phone', 'notify_via'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Same default as the column, so a new, unsaved-then-saved model already has it (CR-07). */
    protected $attributes = ['notify_via' => 'email'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'anonymised_at' => 'immutable_datetime',
            'notify_via' => NotifyVia::class,
        ];
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordLink($token));
    }

    public function hasRole(Role $role): bool
    {
        return $this->role === $role;
    }

    /** Services this employee is assigned to perform. */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'employee_services', 'employee_id', 'service_id');
    }

    public function weeklyAvailabilities(): HasMany
    {
        return $this->hasMany(WeeklyAvailability::class, 'employee_id');
    }

    public function availabilityExceptions(): HasMany
    {
        return $this->hasMany(AvailabilityException::class, 'employee_id');
    }

    /** Bookings this user made as a customer. */
    public function customerBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'customer_id');
    }

    /** Bookings this user serves as the employee. */
    public function employeeBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'employee_id');
    }

    /** CR-10: ratings customers gave this employee. */
    public function ratingsReceived(): HasMany
    {
        return $this->hasMany(Rating::class, 'employee_id');
    }
}
