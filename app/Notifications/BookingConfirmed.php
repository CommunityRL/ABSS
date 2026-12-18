<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Support\Format;
use Illuminate\Notifications\Messages\MailMessage;

/** Sent when a customer books an appointment (CR-07). */
class BookingConfirmed extends UserNotification
{
    public function __construct(public readonly Booking $booking) {}

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;

        return (new MailMessage)
            ->subject("Booking #{$b->id} confirmed: {$b->service_name_snapshot}, ".Format::local($b->starts_at_utc))
            ->greeting("Hello {$notifiable->name},")
            ->line("Your appointment is confirmed: {$b->service_name_snapshot} with {$b->employee->name}.")
            ->line('When: '.Format::local($b->starts_at_utc).'–'.Format::local($b->ends_at_utc, 'H:i').' (Riga time)')
            ->line('Price: '.Format::money($b->price_cents_snapshot))
            ->action('View booking', route('bookings.show', $b))
            ->line('You can cancel or reschedule online until '.config('booking.change_deadline_hours').' hours before the start.');
    }

    public function toSms(object $notifiable): string
    {
        $b = $this->booking;

        return config('app.name').": booking #{$b->id} confirmed. {$b->service_name_snapshot} with {$b->employee->name}, "
            .Format::local($b->starts_at_utc).' (Riga time).';
    }
}
