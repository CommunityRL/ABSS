<?php

namespace App\Notifications;

use App\Enums\NotifyVia;
use App\Notifications\Channels\SmsChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Routes every ABSS notification by the user's chosen channel(s) (CR-07).
 * Queued, so a slow mail server or SMS provider never delays the user's page; a failed delivery is
 * retried by the queue worker and then lands in `failed_jobs` (`php artisan queue:failed`).
 */
abstract class UserNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Seconds before the 2nd and 3rd attempt. */
    public array $backoff = [60, 300];

    public function via(object $notifiable): array
    {
        $choice = $notifiable->notify_via ?? NotifyVia::Email;
        $sms = $choice->wantsSms() && $notifiable->phone;

        return match (true) {
            $choice === NotifyVia::Sms && $sms => [SmsChannel::class],
            $choice === NotifyVia::Both && $sms => ['mail', SmsChannel::class],
            default => ['mail'], // also the fallback if an SMS user has no phone number
        };
    }

    /** Checked by the worker just before delivery: an account deleted meanwhile (CR-14) gets nothing. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return ! $notifiable->anonymised_at;
    }

    abstract public function toSms(object $notifiable): string;
}
