<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;

beforeEach(function () {
    freezeTime();
    $this->admin = User::factory()->admin()->create();
});

test('TC-I03 admin creates a service and an employee for it; the catalog then offers both', function () {
    $this->actingAs($this->admin)->post(route('admin.services.store'), [
        'name' => 'Massage', 'description' => 'Relaxing.', 'duration_minutes' => 60, 'price' => '45,50', 'is_active' => '1',
    ])->assertRedirect(route('admin.services.index'));

    $service = Service::sole();
    expect($service->price_cents)->toBe(4550);

    $this->actingAs($this->admin)->post(route('admin.employees.store'), [
        'name' => 'Ilze Therapist', 'email' => 'ilze@example.test',
        'password' => 'initial-pass-1', 'password_confirmation' => 'initial-pass-1',
        'services' => [$service->id],
    ])->assertRedirect();

    $employee = User::where('email', 'ilze@example.test')->sole();
    expect($employee->role)->toBe(Role::Employee);

    $this->get('/')->assertSee('Massage')->assertSee('45,50 €');
    $this->get(route('services.show', $service))->assertSee('Ilze Therapist');
});

test('FR-06 inactive services and inactive employees are hidden from the catalog', function () {
    $inactive = Service::factory()->inactive()->create(['name' => 'Retired service']);
    $service = Service::factory()->create();
    employeeFor($service)->forceFill(['is_active' => false, 'name' => 'Former Employee'])->save();

    $this->get('/')->assertDontSee('Retired service');
    $this->get(route('services.show', $inactive))->assertNotFound();
    $this->get(route('services.show', $service))->assertDontSee('Former Employee');
});

test('FR-04 service validation rejects bad duration and price', function () {
    $this->actingAs($this->admin)->post(route('admin.services.store'), [
        'name' => 'Bad', 'duration_minutes' => 20, 'price' => '-5',
    ])->assertSessionHasErrors(['duration_minutes', 'price']);

    expect(Service::count())->toBe(0);
});

test('FR-04 admin deactivates a service and the change is audited', function () {
    $service = Service::factory()->create();

    $this->actingAs($this->admin)->put(route('admin.services.update', $service), [
        'name' => $service->name, 'duration_minutes' => 30, 'price' => '25', 'is_active' => '0',
    ])->assertRedirect();

    expect($service->fresh()->is_active)->toBeFalse()
        ->and(AuditLog::where('action', 'SERVICE_UPDATED')->exists())->toBeTrue();
});

test('TC-I18 a customer cannot use admin service or employee routes', function () {
    $customer = User::factory()->create();

    $this->actingAs($customer)->post(route('admin.services.store'), ['name' => 'X', 'duration_minutes' => 30, 'price' => '1'])->assertForbidden();
    $this->actingAs($customer)->post(route('admin.employees.store'), ['name' => 'X', 'email' => 'x@example.test'])->assertForbidden();

    expect(Service::count())->toBe(0)->and(User::where('role', Role::Employee)->count())->toBe(0);
});

test('FR-05 only active services can be newly assigned', function () {
    $active = Service::factory()->create();
    $inactive = Service::factory()->inactive()->create();

    $this->actingAs($this->admin)->post(route('admin.employees.store'), [
        'name' => 'New Hire', 'email' => 'hire@example.test',
        'password' => 'initial-pass-1', 'password_confirmation' => 'initial-pass-1',
        'services' => [$active->id, $inactive->id],
    ]);

    expect(User::where('email', 'hire@example.test')->sole()->services->pluck('id')->all())->toBe([$active->id]);
});

test('TC-I16 an employee with an upcoming confirmed booking cannot be deactivated', function () {
    $service = Service::factory()->create();
    $employee = employeeFor($service);
    $booking = Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['employee_id' => $employee->id, 'service_id' => $service->id]);

    $update = fn () => $this->actingAs($this->admin)->put(route('admin.employees.update', $employee), [
        'name' => $employee->name, 'email' => $employee->email, 'services' => [$service->id], 'is_active' => '0',
    ]);

    $update()->assertSessionHas('error', fn ($message) => str_contains($message, 'upcoming confirmed booking'));
    expect($employee->fresh()->is_active)->toBeTrue();

    // Once the booking is resolved, deactivation succeeds and history is kept (BR-15).
    $this->actingAs($this->admin)->post(route('bookings.cancel', $booking));
    $update()->assertSessionMissing('error');
    expect($employee->fresh()->is_active)->toBeFalse()
        ->and(Booking::whereKey($booking->id)->exists())->toBeTrue();
});

test('a deactivated user is logged out on the next request', function () {
    $employee = User::factory()->employee()->create();
    $this->actingAs($employee)->get(route('employee.dashboard'))->assertOk();

    $employee->forceFill(['is_active' => false])->save();

    $this->get(route('employee.dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('admin pages render', function (string $route) {
    $this->actingAs($this->admin)->get(route($route))->assertOk();
})->with(['admin.dashboard', 'admin.services.index', 'admin.services.create', 'admin.employees.index', 'admin.employees.create', 'admin.bookings.index', 'admin.reports', 'admin.audit']);
