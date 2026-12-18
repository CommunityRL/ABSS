<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;

/** CR-13: tells the employee when one of their appointments is booked, moved or cancelled. */
class EmployeeBookingUpdate extends UserNotification
{
    public const BOOKED = 'booked';

    public const MOVED = 'moved';

    public const CANCELLED = 'cancelled';

    public function __construct(
        public readonly Booking $booking,
        public readonly string $change,
        public readonly ?CarbonImmutable $previousStartUtc = null,
    ) {}

    public function toMail(object $notifiable): MailMessage
    {
        $b = $this->booking;
        $when = Format::local($b->starts_at_utc).'–'.Format::local($b->ends_at_utc, 'H:i');
        $mail = (new MailMessage)
            ->subject(match ($this->change) {
                self::BOOKED => "New booking: {$b->service_name_snapshot}, ".Format::local($b->starts_at_utc),
                self::MOVED => "Booking #{$b->id} moved to ".Format::local($b->starts_at_utc),
                default => "Booking #{$b->id} cancelled: ".Format::local($b->starts_at_utc),
            })
            ->greeting("Hello {$notifiable->name},")
            ->line(match ($this->change) {
                self::BOOKED => "{$b->customer->name} booked {$b->service_name_snapshot} with you.",
                self::MOVED => "{$b->customer->name}'s {$b->service_name_snapshot} has moved.",
                default => "{$b->customer->name}'s {$b->service_name_snapshot} was cancelled. The time is free again.",
            })
            ->line(($this->change === self::CANCELLED ? 'Was: ' : 'When: ').$when.' (Riga time)');

        if ($this->previousStartUtc) {
            $mail->line('Previous time: '.Format::local($this->previousStartUtc));
        }
        if ($this->change === self::BOOKED && $b->customer_note) {
            $mail->line('Note from the customer: '.$b->customer_note);
        }

        return $mail->action('View booking', route('bookings.show', $b));
    }

    public function toSms(object $notifiable): string
    {
        $b = $this->booking;

        return config('app.name').": booking #{$b->id} ({$b->service_name_snapshot}, {$b->customer->name}) {$this->change}, "
            .Format::local($b->starts_at_utc).'.';
    }
}
