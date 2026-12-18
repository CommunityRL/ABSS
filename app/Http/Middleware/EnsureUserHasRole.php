<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Coarse role gate for a route group, e.g. ->middleware('role:admin') (SDD 9.2).
 * Record-level ownership is checked separately by policies.
 * Must run after 'auth', so a user is always present here.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        abort_unless($request->user()->hasRole(Role::from($role)), 403);

        return $next($request);
    }
}
