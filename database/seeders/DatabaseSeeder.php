<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Development/demo seed: fictional people only (SDD 9.4). Password for every account: "password".
 * Never run against a production database.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::factory()->admin()->create(['name' => 'Demo Admin', 'email' => 'admin@example.test']);

        $services = collect([
            ['Haircut', 30, 2500, 'Wash, cut and style.'],
            ['Beard trim', 15, 1200, 'Shape and tidy.'],
            ['Colouring', 90, 6500, 'Full colour with consultation.'],
        ])->map(fn ($s) => Service::factory()->create([
            'name' => $s[0], 'duration_minutes' => $s[1], 'price_cents' => $s[2], 'description' => $s[3],
        ]));

        $anna = User::factory()->employee()->create(['name' => 'Anna Bērziņa', 'email' => 'employee@example.test']);
        $janis = User::factory()->employee()->create(['name' => 'Jānis Kalniņš', 'email' => 'janis@example.test']);
        $anna->services()->attach($services->pluck('id'));
        $janis->services()->attach($services->take(2)->pluck('id'));

        // Mon-Fri 09:00-17:00 for both, plus Saturday morning for Anna.
        foreach ([$anna, $janis] as $employee) {
            foreach (range(1, 5) as $day) {
                $employee->weeklyAvailabilities()->create(['weekday' => $day, 'start_time' => '09:00', 'end_time' => '17:00']);
            }
        }
        $anna->weeklyAvailabilities()->create(['weekday' => 6, 'start_time' => '10:00', 'end_time' => '14:00']);

        $customer = User::factory()->create(['name' => 'Demo Customer', 'email' => 'customer@example.test']);

        // A few bookings around today, on weekdays at 10:00 Riga time: one completed, one past
        // and still confirmed (waiting for the admin to record the outcome, FR-18), two upcoming.
        $timezone = config('booking.timezone');
        foreach ([-7, -2, 3, 8] as $offset) {
            $day = CarbonImmutable::now($timezone)->addDays($offset);
            if ($day->isWeekend()) {
                $day = $offset < 0 ? $day->previous('Friday') : $day->next('Monday');
            }
            Booking::factory()
                ->at($day->setTime(10, 0))
                ->status($offset === -7 ? BookingStatus::Completed : BookingStatus::Confirmed)
                ->create(['customer_id' => $customer->id, 'employee_id' => $anna->id, 'service_id' => $services[0]->id]);
        }
    }
}
