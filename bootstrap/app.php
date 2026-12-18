<?php

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\SetSecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'active' => EnsureAccountIsActive::class,
        ]);
        $middleware->web(append: [SetSecurityHeaders::class]);
        // A password change or reset ends the user's sessions on other devices.
        $middleware->authenticateSessions();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never kept in the session as "old input", neither after a validation error nor after a business-rule refusal.
        $secrets = ['current_password', 'password', 'password_confirmation', 'delete_password'];
        $exceptions->dontFlash($secrets);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // FR-25 / SDD 8.6: a broken business rule is an expected outcome, not a crash.
        // The transaction has already rolled back; show the safe message where the user was.
        $exceptions->dontReport(BusinessRuleException::class);
        $exceptions->render(function (BusinessRuleException $e, Request $request) use ($secrets) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return back()->withInput($request->except($secrets))->with('error', $e->getMessage());
        });
    })->create();
