<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\NotifyVia;
use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\Rating;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * CR-11 (proposed): administrators deactivate and reactivate customer accounts.
 * Mirrors employee deactivation (FR-24, BR-15): nothing is deleted, and upcoming bookings must be resolved first.
 */
class CustomerAccountService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function setActive(User $admin, User $customer, bool $active): void
    {
        DB::transaction(function () use ($admin, $customer, $active) {
            // BookingService::create takes the same lock, so no booking can be made while this is checked.
            $customer = User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($customer->is_active === $active) {
                return;
            }
            if ($active && $customer->anonymised_at) {
                throw new BusinessRuleException("This account was deleted at the customer's request and cannot be reactivated.");
            }

            if (! $active) {
                $this->assertNoUpcomingBookings($customer, 'deactivate the account');
            }

            $customer->is_active = $active;
            $customer->save();

            $this->audit->log($admin, $active ? 'CUSTOMER_REACTIVATED' : 'CUSTOMER_DEACTIVATED', $customer);
        });
    }

    /**
     * CR-14 (GDPR right to erasure): removes the personal data but keeps the bookings, ratings and
     * audit records as anonymous history (BR-15). Requested by the customer, or by an administrator for them.
     */
    public function anonymise(User $actor, User $customer): void
    {
        DB::transaction(function () use ($actor, $customer) {
            $customer = User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($customer->anonymised_at) {
                return;
            }
            $this->assertNoUpcomingBookings($customer, 'delete the account');
            $oldEmail = $customer->email;

            $customer->forceFill([
                'name' => 'Deleted customer',
                'email' => "deleted-{$customer->id}@deleted.invalid",
                'phone' => null,
                'notify_via' => NotifyVia::Email,
                'password' => Str::random(64),
                'remember_token' => Str::random(60),
            ]);
            $customer->is_active = false;
            $customer->anonymised_at = CarbonImmutable::now('UTC');
            $customer->save();

            // Free text the customer wrote may contain personal data; stars and statuses stay for reports.
            Booking::where('customer_id', $customer->id)->update(['customer_note' => null]);
            Rating::where('customer_id', $customer->id)->update(['comment' => null]);
            DB::table('password_reset_tokens')->where('email', $oldEmail)->delete();
            // Open sessions end at their next request: EnsureAccountIsActive logs out inactive accounts.

            $this->audit->log($actor, 'CUSTOMER_ANONYMISED', $customer);
        });
    }

    private function assertNoUpcomingBookings(User $customer, string $action): void
    {
        $upcoming = Booking::where('customer_id', $customer->id)
            ->where('status', BookingStatus::Confirmed)
            ->where('starts_at_utc', '>', CarbonImmutable::now('UTC'))
            ->count();
        if ($upcoming > 0) {
            throw new BusinessRuleException(trans_choice(
                '{1} :name has 1 upcoming booking. Cancel it first (the customer is told), then :action.|[2,*] :name has :count upcoming bookings. Cancel them first (the customer is told), then :action.',
                $upcoming, ['name' => $customer->name, 'action' => $action],
            ));
        }
    }
}
