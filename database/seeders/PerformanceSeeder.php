<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * NFR-02 / SDD 10.6 dataset: 5,000 bookings, 20 employees, 10 services, 200 customers.
 * Deterministic (fixed random seed). Inserts in bulk for speed; run on an empty database:
 *   php artisan migrate:fresh --seeder=PerformanceSeeder
 * Accounts: admin@perf.test, employee1..20@perf.test, customer1..200@perf.test, password "password".
 */
class PerformanceSeeder extends Seeder
{
    private const BOOKINGS = 5000;

    public function run(): void
    {
        mt_srand(2027);
        $now = CarbonImmutable::now('UTC');
        $password = Hash::make('password');
        $timezone = config('booking.timezone');

        $user = fn (string $name, string $email, string $role) => [
            'name' => $name, 'email' => $email, 'password' => $password, 'role' => $role,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ];

        DB::table('users')->insert($user('Perf Admin', 'admin@perf.test', 'admin'));
        DB::table('users')->insert(array_map(fn ($i) => $user("Employee $i", "employee$i@perf.test", 'employee'), range(1, 20)));
        DB::table('users')->insert(array_map(fn ($i) => $user("Customer $i", "customer$i@perf.test", 'customer'), range(1, 200)));
        $employees = DB::table('users')->where('role', 'employee')->orderBy('id')->pluck('id')->all();
        $customers = DB::table('users')->where('role', 'customer')->pluck('id')->all();

        DB::table('services')->insert(array_map(fn ($i) => [
            'name' => "Service $i", 'description' => "Performance test service $i.",
            'duration_minutes' => [30, 45, 60][$i % 3], 'price_cents' => 1500 + $i * 500,
            'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
        ], range(1, 10)));
        $services = DB::table('services')->get()->keyBy('id');

        // Every employee offers 5 services and works Mon-Fri 09:00-17:00.
        $assignments = [];
        $weekly = [];
        foreach ($employees as $index => $employeeId) {
            foreach (range(0, 4) as $k) {
                $assignments[] = ['employee_id' => $employeeId, 'service_id' => $services->keys()[($index + $k) % 10]];
            }
            foreach (range(1, 5) as $day) {
                $weekly[] = ['employee_id' => $employeeId, 'weekday' => $day, 'start_time' => '09:00', 'end_time' => '17:00', 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('employee_services')->insert($assignments);
        DB::table('weekly_availabilities')->insert($weekly);
        $offered = collect($assignments)->groupBy('employee_id')->map->pluck('service_id');

        // Up to 3 non-overlapping bookings per employee per weekday (09:00, 11:00, 14:00 local),
        // from 90 days ago to 59 days ahead, until 5,000 rows exist.
        $rows = [];
        for ($offset = -90; $offset < 60 && count($rows) < self::BOOKINGS; $offset++) {
            $day = CarbonImmutable::now($timezone)->startOfDay()->addDays($offset);
            if ($day->isWeekend()) {
                continue;
            }
            foreach ($employees as $employeeId) {
                foreach ([9, 11, 14] as $hour) {
                    if (count($rows) >= self::BOOKINGS) {
                        break 3;
                    }
                    $service = $services[$offered[$employeeId][mt_rand(0, 4)]];
                    $start = $day->setTime($hour, 0)->utc();
                    $status = $start->isPast()
                        ? [BookingStatus::Completed, BookingStatus::Completed, BookingStatus::Completed, BookingStatus::NoShow, BookingStatus::Cancelled][mt_rand(0, 4)]
                        : [BookingStatus::Confirmed, BookingStatus::Confirmed, BookingStatus::Confirmed, BookingStatus::Cancelled][mt_rand(0, 3)];
                    $rows[] = [
                        'customer_id' => $customers[mt_rand(0, count($customers) - 1)],
                        'employee_id' => $employeeId,
                        'service_id' => $service->id,
                        'starts_at_utc' => $start,
                        'ends_at_utc' => $start->addMinutes($service->duration_minutes),
                        'status' => $status->value,
                        'service_name_snapshot' => $service->name,
                        'duration_minutes_snapshot' => $service->duration_minutes,
                        'price_cents_snapshot' => $service->price_cents,
                        'cancelled_at_utc' => $status === BookingStatus::Cancelled ? $start->subDay() : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('bookings')->insert($chunk);
        }

        $this->command?->info(sprintf('Seeded %d bookings, %d employees, %d services, %d customers.', count($rows), count($employees), $services->count(), count($customers)));
    }
}
