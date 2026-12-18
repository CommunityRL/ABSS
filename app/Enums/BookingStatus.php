<?php

namespace App\Enums;

/**
 * Booking lifecycle states (BR-16): exactly these four, no pending state.
 */
enum BookingStatus: string
{
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case NoShow = 'no_show';
}
