<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Support\Format;
use Illuminate\Notifications\Messages\MailMessage;

/** Sent when a booking is cancelled: a receipt for the customer, or a notice when staff cancelled it (CR-07). */
class BookingCancelled extends UserNotification
{
    public function __construct(public readonly Booking $booking, public readonly bool $byCustomer) {}

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;
        $mail = (new MailMessage)
            ->subject("Booking #{$b->id} cancelled: {$b->service_name_snapshot}, ".Format::local($b->starts_at_utc))
            ->greeting("Hello {$notifiable->name},");

        $mail = $this->byCustomer
            ? $mail->line("You cancelled your appointment: {$b->service_name_snapshot} with {$b->employee->name}, ".Format::local($b->starts_at_utc).' (Riga time).')
            : $mail->line("We are sorry: your appointment {$b->service_name_snapshot} with {$b->employee->name}, ".Format::local($b->starts_at_utc).' (Riga time) had to be cancelled by '.config('app.name').'.');

        return $mail->action('Book a new time', route('home'));
    }

    public function toSms(object $notifiable): string
    {
        $b = $this->booking;
        $who = $this->byCustomer ? 'cancelled' : 'cancelled by '.config('app.name');

        return config('app.name').": booking #{$b->id} ({$b->service_name_snapshot}, ".Format::local($b->starts_at_utc).") was $who.";
    }
}
