<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Sent after self-registration (CR-07). */
class AccountCreated extends UserNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Welcome to '.config('app.name'))
            ->greeting("Hello {$notifiable->name},")
            ->line('Your account is ready. You can now book appointments and manage them online.')
            ->action('Book an appointment', route('home'))
            ->line('If you did not create this account, you can ignore this message.');
    }

    public function toSms(object $notifiable): string
    {
        return config('app.name').': your account is ready. Book at '.route('home');
    }
}
