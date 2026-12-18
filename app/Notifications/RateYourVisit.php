<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Support\Format;
use Illuminate\Notifications\Messages\MailMessage;

/** CR-10: sent when the session is marked completed, inviting the customer to rate it. */
class RateYourVisit extends UserNotification
{
    public function __construct(public readonly Booking $booking) {}

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;

        return (new MailMessage)
            ->subject("How was your visit with {$b->employee->name}?")
            ->greeting("Hello {$notifiable->name},")
            ->line("Thank you for visiting us: {$b->service_name_snapshot} with {$b->employee->name}, ".Format::local($b->starts_at_utc).'.')
            ->line('It takes a few seconds to rate the visit, and it helps other customers choose.')
            ->action('Rate your visit', route('bookings.show', $b).'#rate');
    }

    public function toSms(object $notifiable): string
    {
        return config('app.name').": how was your visit with {$this->booking->employee->name}? Rate it: ".route('bookings.show', $this->booking).'#rate';
    }
}
