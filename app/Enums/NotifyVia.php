<?php

namespace App\Enums;

/** How a user wants confirmations and reminders delivered (CR-07). */
enum NotifyVia: string
{
    case Email = 'email';
    case Sms = 'sms';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Email',
            self::Sms => 'Text message (SMS)',
            self::Both => 'Email and text message',
        };
    }

    public function wantsSms(): bool
    {
        return $this !== self::Email;
    }
}
