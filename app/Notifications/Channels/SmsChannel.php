<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

/**
 * Text-message channel (CR-07). Notifications implement toSms(): string.
 *
 * shortcut: writes the message to the application log instead of sending it; replace the
 * Log call with an SMS provider's API (e.g. Twilio, Vonage) once CR-07 is approved and an
 * account exists. The number is masked in the log because logs must not collect personal data (NFR-13).
 */
class SmsChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable->phone) {
            return;
        }

        Log::info('SMS (not sent: log-only channel)', [
            'to' => self::mask($notifiable->phone),
            'text' => $notification->toSms($notifiable),
        ]);
    }

    /** "+37120000123" -> "+371*****123" */
    public static function mask(string $phone): string
    {
        return substr($phone, 0, 4).str_repeat('*', max(0, strlen($phone) - 7)).substr($phone, -3);
    }
}
