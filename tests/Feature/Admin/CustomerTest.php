<?php

use App\Enums\BookingStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Services\BookingService;

/* CR-11 (proposed): administrators manage customer accounts. */

beforeEach(function () {
    freezeTime(); // Fri 01.01.2027 10:00 Riga
    $this->admin = User::factory()->admin()->create();
    $this->customer = User::factory()->create(['name' => 'Liga Ozola', 'email' => 'liga@example.test', 'phone' => '+37120000001']);
});

test('the list searches by name, email or phone and shows booking counts', function () {
    User::factory()->create(['name' => 'Someone Else']);
    User::factory()->employee()->create(['name' => 'Liga Employee']);
    Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['customer_id' => $this->customer->id]);
    Booking::factory()->at(riga('2026-12-28 10:00'))->status(BookingStatus::NoShow)->create(['customer_id' => $this->customer->id]);

    foreach (['ozola', 'liga@example', '20000001'] as $term) {
        $page = $this->actingAs($this->admin)->get(route('admin.customers.index', ['q' => $term]))->assertOk()
            ->assertSee('Liga Ozola')->assertDontSee('Someone Else')->assertDontSee('Liga Employee');
    }
    $row = $page->viewData('customers')->first();
    expect([$row->upcoming_count, $row->bookings_count, $row->no_show_count])->toBe([1, 2, 1]);
});

test('the search treats % and _ literally', function () {
    $this->actingAs($this->admin)->get(route('admin.customers.index', ['q' => '%']))->assertOk()->assertDontSee('Liga Ozola');
});

test('the detail page shows contact details and history; employee accounts are not customers', function () {
    $booking = Booking::factory()->at(riga('2026-12-28 10:00'))->status(BookingStatus::Completed)->create(['customer_id' => $this->customer->id]);

    $this->actingAs($this->admin)->get(route('admin.customers.show', $this->customer))->assertOk()
        ->assertSee('+37120000001')->assertSee(route('bookings.show', $booking))->assertSee('Deactivate account');
    $this->get(route('admin.customers.show', User::factory()->employee()->create()))->assertNotFound();
});

test('deactivation is refused while the customer has upcoming bookings', function () {
    Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['customer_id' => $this->customer->id]);

    $this->actingAs($this->admin)->put(route('admin.customers.active', $this->customer), ['active' => 0])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'has 1 upcoming booking'));

    expect($this->customer->fresh()->is_active)->toBeTrue();
});

test('a deactivated customer is logged out, cannot log in or book, and can be reactivated', function () {
    Booking::factory()->at(riga('2026-12-28 10:00'))->status(BookingStatus::Completed)->create(['customer_id' => $this->customer->id]);

    $this->actingAs($this->admin)->put(route('admin.customers.active', $this->customer), ['active' => 0])->assertSessionHas('status');
    expect($this->customer->fresh()->is_active)->toBeFalse()
        ->and(AuditLog::where('action', 'CUSTOMER_DEACTIVATED')->where('subject_id', $this->customer->id)->exists())->toBeTrue()
        ->and(Booking::where('customer_id', $this->customer->id)->count())->toBe(1); // history kept

    $this->actingAs($this->customer->fresh())->get(route('bookings.index'))->assertRedirect(route('login'));
    auth()->logout();
    $this->post(route('login'), ['email' => 'liga@example.test', 'password' => 'password'])->assertSessionHasErrors('email');

    $this->actingAs($this->admin)->put(route('admin.customers.active', $this->customer), ['active' => 1])->assertSessionHas('status');
    expect($this->customer->fresh()->is_active)->toBeTrue()
        ->and(AuditLog::where('action', 'CUSTOMER_REACTIVATED')->exists())->toBeTrue();
});

test('a booking is refused for an account deactivated in the meantime', function () {
    $service = Service::factory()->create();
    $employee = employeeFor($service);
    $stale = $this->customer->replicate(); // the request's copy still says "active"
    $stale->id = $this->customer->id;
    $this->customer->forceFill(['is_active' => false])->save();

    expect(fn () => app(BookingService::class)->create($stale, $employee->id, $service->id, riga(NEXT_MONDAY.' 10:00')))
        ->toThrow(BusinessRuleException::class, 'deactivated');
});

test('only administrators manage customers', function () {
    $this->actingAs($this->customer)->get(route('admin.customers.index'))->assertForbidden();
    $this->actingAs(User::factory()->employee()->create())->put(route('admin.customers.active', $this->customer), ['active' => 0])->assertForbidden();
    expect($this->customer->fresh()->is_active)->toBeTrue();
});

test('every admin page shows the admin menu, with the number of bookings needing an outcome', function () {
    Booking::factory()->at(riga('2026-12-28 10:00'))->create();

    $this->actingAs($this->admin)->get(route('admin.services.index'))
        ->assertSee('aria-label="Admin"', false)
        ->assertSeeInOrder(['Overview', '1', 'need an outcome', 'Bookings', 'Customers', 'Services', 'Employees', 'Reports', 'Ratings', 'Audit log']);
    $this->actingAs($this->customer)->get(route('home'))->assertDontSee('aria-label="Admin"', false);
});
