<?php

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\AppointmentReminder;
use App\Services\Notifier;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * CR-07: reminds customers of confirmed appointments starting within the next
 * booking.reminder_hours. Bookings made inside that window are skipped (their confirmation
 * just arrived). Each booking time is reminded at most once. Delivery is queued and retried by the
 * queue worker; a reminder that cannot even be queued is retried at the next run.
 * Scheduled every 15 minutes in routes/console.php.
 */
class SendReminders extends Command
{
    protected $signature = 'abss:send-reminders';

    protected $description = 'Send reminders for upcoming appointments';

    public function handle(Notifier $notifier): int
    {
        $hours = (int) config('booking.reminder_hours');
        $now = CarbonImmutable::now('UTC');
        $sent = 0;
        $failed = 0;

        Booking::with(['customer', 'employee'])
            ->where('status', BookingStatus::Confirmed)
            ->whereNull('reminder_sent_at_utc')
            ->where('starts_at_utc', '>', $now)
            ->where('starts_at_utc', '<=', $now->addHours($hours))
            ->where('created_at', '<=', DB::raw("DATE_SUB(starts_at_utc, INTERVAL $hours HOUR)"))
            ->chunkById(100, function ($bookings) use ($notifier, &$sent, &$failed) {
                foreach ($bookings as $booking) {
                    // Claim it in one conditional UPDATE: if it was cancelled, moved or claimed by another run
                    // since the query above, nothing matches and the stale reminder is skipped.
                    $claimedAt = CarbonImmutable::now('UTC');
                    $claim = fn () => Booking::whereKey($booking->id)
                        ->where('status', BookingStatus::Confirmed)
                        ->where('starts_at_utc', $booking->starts_at_utc);
                    if (! $claim()->whereNull('reminder_sent_at_utc')->update(['reminder_sent_at_utc' => $claimedAt])) {
                        continue;
                    }

                    if ($notifier->send($booking->customer, new AppointmentReminder($booking))) {
                        $sent++;
                    } else {
                        // Could not even be queued: release the claim so the next run tries again.
                        $claim()->where('reminder_sent_at_utc', $claimedAt)->update(['reminder_sent_at_utc' => null]);
                        $failed++;
                    }
                }
            });

        $this->info("Reminders sent: $sent, failed (will retry): $failed.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
