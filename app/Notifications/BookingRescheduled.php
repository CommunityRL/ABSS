<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

/** Confirms the new time after a customer reschedules (CR-07). */
class BookingRescheduled extends UserNotification
{
    public function __construct(public readonly Booking $booking, public readonly CarbonImmutable $previousStartUtc) {}

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;

        return (new MailMessage)
            ->subject("Booking #{$b->id} moved to ".Format::local($b->starts_at_utc))
            ->greeting("Hello {$notifiable->name},")
            ->line("Your appointment {$b->service_name_snapshot} with {$b->employee->name} has moved.")
            ->line('New time: '.Format::local($b->starts_at_utc).'–'.Format::local($b->ends_at_utc, 'H:i').' (Riga time)')
            ->line('Previous time: '.Format::local($this->previousStartUtc))
            ->action('View booking', route('bookings.show', $b));
    }

    public function toSms(object $notifiable): string
    {
        $b = $this->booking;

        return config('app.name').": booking #{$b->id} moved to ".Format::local($b->starts_at_utc).' (Riga time).';
    }
}
