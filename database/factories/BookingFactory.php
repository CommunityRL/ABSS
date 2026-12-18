<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Inserts bookings directly, bypassing BookingService, for test fixtures and seed data.
 * Use ->at($utcStart) to place it; the end is derived from the service duration.
 *
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => User::factory(),
            'employee_id' => User::factory()->employee(),
            'service_id' => Service::factory(),
            'starts_at_utc' => CarbonImmutable::now('UTC')->addDays(3)->setTime(9, 0),
            'ends_at_utc' => fn (array $attributes) => CarbonImmutable::parse($attributes['starts_at_utc'], 'UTC')
                ->addMinutes(Service::find($attributes['service_id'])->duration_minutes),
            'status' => BookingStatus::Confirmed,
            'service_name_snapshot' => fn (array $attributes) => Service::find($attributes['service_id'])->name,
            'duration_minutes_snapshot' => fn (array $attributes) => Service::find($attributes['service_id'])->duration_minutes,
            'price_cents_snapshot' => fn (array $attributes) => Service::find($attributes['service_id'])->price_cents,
        ];
    }

    public function at(CarbonImmutable $startUtc): static
    {
        return $this->state(['starts_at_utc' => $startUtc->utc()]);
    }

    public function status(BookingStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
