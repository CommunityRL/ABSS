<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Sends a notification without letting a delivery problem (mail server down, SMS provider
 * error) turn a successful booking into an error page. Call it only after the transaction
 * has committed, so nothing is announced that was rolled back.
 */
class Notifier
{
    public function send(User $user, Notification $notification): bool
    {
        try {
            $user->notify($notification);

            return true;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }
}
