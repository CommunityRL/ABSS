<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        // Login brute-force protection (SDD 9.2): 5 attempts per minute per account and IP,
        // so guessing one password is slow, plus 30 per minute per IP against
        // password spraying. Users behind one shared IP (an office) do not lock each other out.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by($request->ip()),
        ]);

        // Outside production, a relation loaded lazily inside a loop (one query per row, N+1)
        // throws instead of silently slowing list pages (NFR-02).
        Model::preventLazyLoading(! $this->app->isProduction());
    }
}
