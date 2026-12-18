<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Laravel's reset email, queued (CR-08). Sending it during the request would make "forgot password"
 * answer measurably slower for existing accounts, which would reveal who has one.
 */
class ResetPasswordLink extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
}
