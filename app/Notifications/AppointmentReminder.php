<?php

namespace App\Notifications;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

/** Sent by `abss:send-reminders` before an upcoming appointment (CR-07). */
class AppointmentReminder extends UserNotification
{
    /** The start time being reminded of, fixed when the reminder was claimed. */
    public readonly CarbonImmutable $startsAtUtc;

    public function __construct(public readonly Booking $booking)
    {
        $this->startsAtUtc = $booking->starts_at_utc;
    }

    /** The queue may deliver later: skip it if the booking was cancelled or moved meanwhile (the new time gets its own reminder). */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        $now = $this->booking->fresh();

        return parent::shouldSend($notifiable, $channel)
            && $now?->status === BookingStatus::Confirmed
            && $now->starts_at_utc->equalTo($this->startsAtUtc);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;

        return (new MailMessage)
            ->subject("Reminder: {$b->service_name_snapshot}, ".Format::local($b->starts_at_utc))
            ->greeting("Hello {$notifiable->name},")
            ->line("This is a reminder of your appointment: {$b->service_name_snapshot} with {$b->employee->name}.")
            ->line('When: '.Format::local($b->starts_at_utc).'–'.Format::local($b->ends_at_utc, 'H:i').' (Riga time)')
            ->action('View booking', route('bookings.show', $b));
    }

    public function toSms(object $notifiable): string
    {
        $b = $this->booking;

        return config('app.name').": reminder, {$b->service_name_snapshot} with {$b->employee->name}, "
            .Format::local($b->starts_at_utc).' (Riga time).';
    }
}
