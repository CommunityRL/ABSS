<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Notifications\BookingRescheduled;
use App\Notifications\ResetPasswordLink;
use App\Support\Format;
use Illuminate\Support\Facades\Notification;

/* CR-12 (proposed): administrators act on behalf of customers and manage administrator accounts. */

beforeEach(function () {
    freezeTime(); // Fri 01.01.2027 10:00 Riga
    Notification::fake();
    $this->admin = User::factory()->admin()->create(['name' => 'Main Admin']);
    $this->customer = User::factory()->create(['name' => 'Liga Ozola', 'email' => 'liga@example.test']);
    $this->service = Service::factory()->create(['name' => 'Haircut']);
    $this->employee = employeeFor($this->service);
});

describe('customer details', function () {
    test('an admin corrects name, email, phone and channel; the audit keeps field names only', function () {
        $this->actingAs($this->admin)->put(route('admin.customers.update', $this->customer), [
            'name' => 'Līga Ozola', 'email' => 'liga.ozola@example.test', 'phone' => '+371 2000 0002', 'notify_via' => 'both',
        ])->assertRedirect(route('admin.customers.show', $this->customer))->assertSessionHas('status');

        $fresh = $this->customer->fresh();
        expect([$fresh->name, $fresh->email, $fresh->phone, $fresh->notify_via->value])->toBe(['Līga Ozola', 'liga.ozola@example.test', '+37120000002', 'both']);
        $log = AuditLog::where('action', 'CUSTOMER_UPDATED')->sole();
        expect($log->actor_id)->toBe($this->admin->id)->and(json_encode($log->metadata))->not->toContain('liga.ozola');
    });

    test('the same validation applies as for the customer', function () {
        User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($this->admin)->put(route('admin.customers.update', $this->customer), ['name' => 'X', 'email' => 'taken@example.test', 'notify_via' => 'sms'])
            ->assertSessionHasErrors(['email', 'phone']);
        expect($this->customer->fresh()->email)->toBe('liga@example.test');
    });

    test('an admin sends a password reset link but never sees or sets the password', function () {
        $hash = $this->customer->password;

        $this->actingAs($this->admin)->post(route('admin.customers.password-reset', $this->customer))->assertSessionHas('status');

        Notification::assertSentTo($this->customer, ResetPasswordLink::class);
        expect($this->customer->fresh()->password)->toBe($hash)
            ->and(AuditLog::where('action', 'PASSWORD_RESET_LINK_SENT')->where('actor_id', $this->admin->id)->exists())->toBeTrue();
    });
});

describe('booking on behalf of a customer', function () {
    test('the admin sees the same free times and books; the customer owns it and is told', function () {
        $this->actingAs($this->admin)
            ->get(route('admin.customers.book', [$this->customer, 'service' => $this->service->id, 'employee' => $this->employee->id, 'date' => NEXT_MONDAY]))
            ->assertOk()->assertSee('Book for Liga Ozola')->assertSee('value="'.riga(NEXT_MONDAY.' 09:00')->utc()->format('Y-m-d H:i:s').'"', false);

        $this->post(route('admin.customers.bookings.store', $this->customer), [
            'service_id' => $this->service->id, 'employee_id' => $this->employee->id,
            'starts_at' => riga(NEXT_MONDAY.' 09:00')->utc()->format('Y-m-d H:i:s'), 'customer_note' => 'Booked by phone',
        ])->assertSessionHas('status');

        $booking = Booking::sole();
        expect($booking->customer_id)->toBe($this->customer->id)
            ->and(AuditLog::where('action', 'BOOKING_CREATED')->sole()->actor_id)->toBe($this->admin->id);
        Notification::assertSentTo($this->customer, BookingConfirmed::class);
    });

    test('the usual rules still apply: taken slots, past times, deactivated accounts', function () {
        bookAs(User::factory()->create(), $this->employee, $this->service, NEXT_MONDAY.' 09:00');
        $form = ['service_id' => $this->service->id, 'employee_id' => $this->employee->id];

        $this->actingAs($this->admin)->post(route('admin.customers.bookings.store', $this->customer), [...$form, 'starts_at' => riga(NEXT_MONDAY.' 09:00')->utc()->format('Y-m-d H:i:s')])
            ->assertSessionHas('error');
        $this->post(route('admin.customers.bookings.store', $this->customer), [...$form, 'starts_at' => riga('2026-12-28 09:00')->utc()->format('Y-m-d H:i:s')])
            ->assertSessionHas('error');
        $this->customer->forceFill(['is_active' => false])->save();
        $this->post(route('admin.customers.bookings.store', $this->customer), [...$form, 'starts_at' => riga(NEXT_MONDAY.' 10:00')->utc()->format('Y-m-d H:i:s')])
            ->assertSessionHas('error', 'This account has been deactivated.');

        expect(Booking::where('customer_id', $this->customer->id)->count())->toBe(0);
    });

    test('only customer accounts can be booked for', function () {
        $this->actingAs($this->admin)->get(route('admin.customers.book', $this->employee))->assertNotFound();
    });
});

describe('rescheduling any booking', function () {
    test('an admin moves a booking inside the 24-hour customer deadline; the customer is told', function () {
        $booking = Booking::factory()->at(riga('2027-01-01 15:00'))->create(['customer_id' => $this->customer->id, 'employee_id' => $this->employee->id, 'service_id' => $this->service->id]);
        $this->employee->weeklyAvailabilities()->create(['weekday' => 5, 'start_time' => '09:00', 'end_time' => '17:00']);

        $this->actingAs($this->admin)->get(route('bookings.reschedule', $booking))->assertOk()->assertSee("Move Liga Ozola's booking");
        $this->post(route('bookings.reschedule', $booking), ['starts_at' => riga('2027-01-01 16:00')->utc()->format('Y-m-d H:i:s')])->assertSessionHas('status');

        expect(Format::local($booking->fresh()->starts_at_utc, 'H:i'))->toBe('16:00')
            ->and(AuditLog::where('action', 'BOOKING_RESCHEDULED')->sole()->actor_id)->toBe($this->admin->id);
        Notification::assertSentTo($this->customer, BookingRescheduled::class);
    });

    test('employees still cannot reschedule', function () {
        $booking = Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['employee_id' => $this->employee->id, 'service_id' => $this->service->id]);

        $this->actingAs($this->employee)->get(route('bookings.reschedule', $booking))->assertForbidden();
    });
});

describe('administrator accounts', function () {
    test('an admin adds an administrator, who gets a link to set their own password', function () {
        $this->actingAs($this->admin)->post(route('admin.admins.store'), ['name' => 'Second Admin', 'email' => 'second@example.test'])->assertSessionHas('status');

        $new = User::where('email', 'second@example.test')->sole();
        expect($new->role)->toBe(Role::Admin)->and($new->is_active)->toBeTrue()
            ->and(AuditLog::where('action', 'ADMIN_CREATED')->where('actor_id', $this->admin->id)->exists())->toBeTrue();
        Notification::assertSentTo($new, ResetPasswordLink::class);
    });

    test('an admin deactivates and reactivates another admin, but never themselves', function () {
        $other = User::factory()->admin()->create();

        $this->actingAs($this->admin)->put(route('admin.admins.active', $other), ['active' => 0])->assertSessionHas('status');
        expect($other->fresh()->is_active)->toBeFalse();
        $this->put(route('admin.admins.active', $other), ['active' => 1]);
        expect($other->fresh()->is_active)->toBeTrue();

        $this->put(route('admin.admins.active', $this->admin), ['active' => 0])->assertSessionHas('error', fn ($m) => str_contains($m, 'your own account'));
        expect($this->admin->fresh()->is_active)->toBeTrue();
    });

    test('the admin accounts page cannot touch customers or employees, and others cannot use it', function () {
        $this->actingAs($this->admin)->put(route('admin.admins.active', $this->customer), ['active' => 0])->assertNotFound();
        $this->actingAs($this->employee)->post(route('admin.admins.store'), ['name' => 'X', 'email' => 'x@example.test'])->assertForbidden();
        $this->actingAs($this->customer)->get(route('admin.admins.index'))->assertForbidden();
        expect(User::where('email', 'x@example.test')->exists())->toBeFalse();
    });
});
