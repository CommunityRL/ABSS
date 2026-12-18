<?php

namespace App\Enums;

/**
 * User roles (SRS 4.2). Stored as the string value in users.role.
 */
enum Role: string
{
    case Customer = 'customer';
    case Employee = 'employee';
    case Admin = 'admin';

    /** Route name a user of this role lands on after login. */
    public function homeRoute(): string
    {
        return match ($this) {
            self::Customer => 'home',
            self::Employee => 'employee.dashboard',
            self::Admin => 'admin.dashboard',
        };
    }
}
