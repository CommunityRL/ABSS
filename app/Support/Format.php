<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Presentation helpers: EUR amounts and Europe/Riga local times (BR-14, NFR-08).
 */
final class Format
{
    /** 1250 -> "12,50 €" */
    public static function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ').' €';
    }

    /** UTC instant -> local wall-clock text, e.g. "Mon 04.01.2027 09:00". */
    public static function local(DateTimeInterface $utc, string $format = 'D d.m.Y H:i'): string
    {
        return CarbonImmutable::instance($utc)->setTimezone(config('booking.timezone'))->format($format);
    }

    /** Price entered as euros ("12.50" or "12,50") -> integer cents. */
    public static function euroToCents(string $euros): int
    {
        return (int) round((float) str_replace(',', '.', $euros) * 100);
    }

    /** ISO weekday 1..7 -> "Monday".."Sunday". */
    public static function weekday(int $isoWeekday): string
    {
        return ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'][$isoWeekday - 1];
    }

    /** 'HH:MM:SS' from the database -> 'HH:MM'. */
    public static function time(string $time): string
    {
        return substr($time, 0, 5);
    }

    /** Today's date in the business timezone, as 'Y-m-d'. */
    public static function today(): string
    {
        return CarbonImmutable::now(config('booking.timezone'))->toDateString();
    }
}
