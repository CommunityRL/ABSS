<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Administrator-controlled employee accounts and service assignments (FR-05, FR-24).
 * Employee accounts are only ever created here, never through self-registration.
 */
class StaffService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  list<int>  $serviceIds */
    public function createEmployee(User $admin, string $name, string $email, string $password, array $serviceIds): User
    {
        return DB::transaction(function () use ($admin, $name, $email, $password, $serviceIds) {
            $employee = new User(['name' => $name, 'email' => $email, 'password' => $password]);
            $employee->role = Role::Employee;
            $employee->is_active = true;
            $employee->save();

            $employee->services()->sync($this->activeServiceIds($serviceIds));
            $this->audit->log($admin, 'EMPLOYEE_CREATED', $employee, ['services' => $serviceIds]);

            return $employee;
        });
    }

    /** @param  list<int>  $serviceIds */
    public function updateEmployee(User $admin, User $employee, string $name, string $email, array $serviceIds, bool $active): void
    {
        DB::transaction(function () use ($admin, $employee, $name, $email, $serviceIds, $active) {
            // Same lock as bookings: no booking can slip in while deactivation is checked.
            $employee = User::whereKey($employee->id)->lockForUpdate()->firstOrFail();

            if ($employee->is_active && ! $active) {
                $this->assertNoFutureBookings($employee);
            }

            $employee->name = $name;
            $employee->email = $email;
            $employee->is_active = $active;
            $employee->save();

            // Inactive services may stay assigned for history, but cannot be newly assigned (FR-05).
            $keep = $employee->services()->where('is_active', false)->pluck('services.id')->all();
            $employee->services()->sync([...$keep, ...$this->activeServiceIds($serviceIds)]);

            $this->audit->log($admin, 'EMPLOYEE_UPDATED', $employee, [
                'is_active' => $active,
                'services' => $serviceIds,
            ]);
        });
    }

    /** FR-24 / BR-15: deactivation waits until future confirmed bookings are resolved. */
    private function assertNoFutureBookings(User $employee): void
    {
        $count = Booking::query()
            ->where('employee_id', $employee->id)
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at_utc', '>=', CarbonImmutable::now('UTC'))
            ->count();

        if ($count > 0) {
            throw new BusinessRuleException(sprintf(
                '%s still has %d upcoming confirmed booking(s). Cancel or reschedule them before deactivating.',
                $employee->name,
                $count,
            ));
        }
    }

    /** @return list<int> */
    private function activeServiceIds(array $ids): array
    {
        return Service::whereKey($ids)->where('is_active', true)->pluck('id')->all();
    }
}
