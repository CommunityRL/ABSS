<?php

use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

test('TC-I17 a mutation without a CSRF token is rejected and changes nothing', function () {
    freezeTime();
    $service = Service::factory()->create();
    $employee = employeeFor($service);
    $customer = User::factory()->create();

    // Laravel skips CSRF checks while running tests; switch that shortcut off for this test.
    $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests()
        {
            return false;
        }
    });

    bookAs($customer, $employee, $service, NEXT_MONDAY.' 10:00')->assertStatus(419);

    expect(Booking::count())->toBe(0);
});

test('NFR-03 pages are sent with clickjacking and MIME-sniffing protection', function () {
    $this->get('/')->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security'); // only over HTTPS
});

test('NFR-03 outside debug mode only same-site scripts may run, and pages use no inline script', function () {
    config(['app.debug' => false]);
    $customer = User::factory()->customer()->create();
    $booking = Booking::factory()->at(now()->toImmutable()->addDays(5))->create(['customer_id' => $customer->id]);

    $html = $this->actingAs($customer)->get(route('bookings.show', $booking))
        ->assertHeader('Content-Security-Policy')
        ->getContent();

    expect($this->get('/')->headers->get('Content-Security-Policy'))->toContain("script-src 'self'")
        ->and($html)->not->toMatch('/\son[a-z]+="/')       // no inline event handlers
        ->and($html)->toContain('data-confirm="Cancel booking');
});
