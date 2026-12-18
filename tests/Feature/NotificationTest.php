<?php

use App\Enums\BookingStatus;
use App\Enums\NotifyVia;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Notifications\AppointmentReminder;
use App\Notifications\BookingCancelled;
use App\Notifications\BookingConfirmed;
use App\Notifications\BookingRescheduled;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\EmployeeBookingUpdate;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/* CR-07 (proposed): phone number, delivery preference, confirmations and reminders. */

beforeEach(function () {
    freezeTime();
    Notification::fake();
});

function register(array $overrides = [])
{
    return test()->post(route('register'), [
        'name' => 'Ilze', 'email' => 'ilze@example.test',
        'password' => 'correct-horse-1', 'password_confirmation' => 'correct-horse-1',
        'notify_via' => 'email', ...$overrides,
    ]);
}

test('registration stores a normalised phone and the chosen channel, and sends a welcome', function () {
    register(['notify_via' => 'both', 'phone' => '+371 2000-0123'])->assertSessionHasNoErrors();

    $user = User::where('email', 'ilze@example.test')->first();
    expect($user->phone)->toBe('+37120000123')
        ->and($user->notify_via)->toBe(NotifyVia::Both);
    Notification::assertSentTo($user, AccountCreated::class, fn ($n, $channels) => $channels === ['mail', SmsChannel::class]);
});

test('text messages need a phone number in international format', function () {
    register(['notify_via' => 'sms'])->assertSessionHasErrors(['phone' => 'Add a phone number to get text messages.']);
    register(['notify_via' => 'sms', 'phone' => '20000000'])->assertSessionHasErrors('phone');
    register(['notify_via' => 'pigeon'])->assertSessionHasErrors('notify_via');

    expect(User::count())->toBe(0);
});

test('channels follow the preference, falling back to email without a phone', function (string $via, ?string $phone, array $expected) {
    $user = User::factory()->make(['notify_via' => $via, 'phone' => $phone]);

    expect((new AccountCreated)->via($user))->toBe($expected);
})->with([
    'email' => ['email', '+37120000123', ['mail']],
    'sms' => ['sms', '+37120000123', [SmsChannel::class]],
    'both' => ['both', '+37120000123', ['mail', SmsChannel::class]],
    'sms without phone' => ['sms', null, ['mail']],
]);

test('booking an appointment sends the customer a confirmation for that booking', function () {
    $service = Service::factory()->create();
    $employee = employeeFor($service);
    $customer = User::factory()->create();

    bookAs($customer, $employee, $service, NEXT_MONDAY.' 10:00')->assertSessionHas('status');

    $booking = Booking::sole();
    Notification::assertSentTo($customer, BookingConfirmed::class, fn ($n) => $n->booking->is($booking));
    expect((new BookingConfirmed($booking))->toSms($customer))->toContain('Mon 04.01.2027 10:00');
});

test('a failed booking sends no confirmation', function () {
    $service = Service::factory()->create();
    $employee = employeeFor($service);

    bookAs(User::factory()->create(), $employee, $service, NEXT_MONDAY.' 08:00')->assertSessionHas('error');

    Notification::assertNothingSent();
});

test('a notification failure does not turn a successful booking into an error', function () {
    Notification::swap(new class
    {
        public function __call($method, $args)
        {
            throw new RuntimeException('mail server down');
        }
    });
    $service = Service::factory()->create();

    bookAs(User::factory()->create(), employeeFor($service), $service, NEXT_MONDAY.' 10:00')
        ->assertRedirect()->assertSessionHas('status');
    expect(Booking::count())->toBe(1);
});

describe('reminders', function () {
    beforeEach(function () {
        $this->service = Service::factory()->create();
        $this->employee = employeeFor($this->service, [[1, '09:00', '17:00'], [5, '09:00', '17:00']]);
        $this->customer = User::factory()->create();
        // Booked days in advance; now is Fri 2027-01-01 10:00 Riga.
        $this->booking = fn (string $localStart, array $attributes = []) => Booking::factory()
            ->at(riga($localStart))->create(['customer_id' => $this->customer->id, 'employee_id' => $this->employee->id,
                'service_id' => $this->service->id, 'created_at' => now()->subDays(5), ...$attributes]);
    });

    test('a booking within the next 24 hours is reminded exactly once', function () {
        $tomorrow = ($this->booking)('2027-01-02 09:00');

        $this->artisan('abss:send-reminders')->assertSuccessful();
        $this->artisan('abss:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($this->customer, AppointmentReminder::class, 1);
        expect($tomorrow->fresh()->reminder_sent_at_utc)->not->toBeNull();
    });

    test('later, cancelled and last-minute bookings get no reminder', function () {
        ($this->booking)(NEXT_MONDAY.' 10:00');                                          // > 24 h away
        ($this->booking)('2027-01-02 09:00')->forceFill(['status' => BookingStatus::Cancelled])->save();
        ($this->booking)('2027-01-02 08:00', ['created_at' => now()]);                   // booked 22 h ahead: confirmation suffices

        $this->artisan('abss:send-reminders')->assertSuccessful();

        Notification::assertNothingSent();
    });

    test('rescheduling clears the reminder so the new time is reminded again', function () {
        $booking = ($this->booking)(NEXT_MONDAY.' 10:00', ['reminder_sent_at_utc' => now()]);

        $this->actingAs($this->customer)->post(route('bookings.reschedule', $booking), [
            'starts_at' => riga(NEXT_MONDAY.' 11:00')->utc()->format('Y-m-d H:i:s'),
        ])->assertSessionHas('status');

        expect($booking->fresh()->reminder_sent_at_utc)->toBeNull();
    });

    test('Codex BUG-01: a reminder still waiting in the queue is dropped if the booking moved or was cancelled', function () {
        $booking = ($this->booking)('2027-01-02 09:00');
        $queued = new AppointmentReminder($booking);
        expect($queued->shouldSend($this->customer, 'mail'))->toBeTrue();

        $booking->forceFill(['starts_at_utc' => riga(NEXT_MONDAY.' 10:00')->utc(), 'ends_at_utc' => riga(NEXT_MONDAY.' 10:30')->utc()])->save();
        expect($queued->shouldSend($this->customer, 'mail'))->toBeFalse();

        $cancelled = ($this->booking)('2027-01-02 10:00');
        $queuedForCancelled = new AppointmentReminder($cancelled);
        $cancelled->forceFill(['status' => BookingStatus::Cancelled])->save();
        expect($queuedForCancelled->shouldSend($this->customer, 'mail'))->toBeFalse();
    });

    test('Codex BUG-01: a reminder that cannot be queued is released and retried at the next run', function () {
        $booking = ($this->booking)('2027-01-02 09:00');
        Notification::swap(new class
        {
            public function __call($method, $args)
            {
                throw new RuntimeException('queue down');
            }
        });

        $this->artisan('abss:send-reminders')->assertFailed();

        expect($booking->fresh()->reminder_sent_at_utc)->toBeNull();
    });
});

test('Codex PERF-01: messages are queued, not sent while the customer waits', function () {
    Notification::swap(new ChannelManager(app())); // the real sender instead of this file's fake
    Queue::fake();
    $service = Service::factory()->create();

    bookAs(User::factory()->create(), employeeFor($service), $service, NEXT_MONDAY.' 10:00')->assertSessionHas('status');

    Queue::assertPushed(SendQueuedNotifications::class, 2); // customer confirmation + employee update
});

test('the profile updates phone and preference', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('profile.notifications'), ['notify_via' => 'sms', 'phone' => '+44 7700 900123'])
        ->assertSessionHas('status');

    expect($user->fresh()->phone)->toBe('+447700900123')
        ->and($user->fresh()->notify_via)->toBe(NotifyVia::Sms);
});

test('the SMS channel masks the number in the log', function () {
    expect(SmsChannel::mask('+37120000123'))->toBe('+371*****123');
});

describe('changes to a booking', function () {
    beforeEach(function () {
        $this->service = Service::factory()->create();
        $this->employee = employeeFor($this->service);
        $this->customer = User::factory()->create();
        $this->booking = Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create([
            'customer_id' => $this->customer->id, 'employee_id' => $this->employee->id, 'service_id' => $this->service->id,
        ]);
    });

    test('a customer who cancels gets a cancellation receipt', function () {
        $this->actingAs($this->customer)->post(route('bookings.cancel', $this->booking))->assertSessionHas('status');

        Notification::assertSentTo($this->customer, BookingCancelled::class, fn ($n) => $n->byCustomer && $n->booking->is($this->booking));
    });

    test('when an administrator cancels, the customer is told it was cancelled by the business', function () {
        $this->actingAs(User::factory()->admin()->create())->post(route('bookings.cancel', $this->booking))->assertSessionHas('status');

        Notification::assertSentTo($this->customer, BookingCancelled::class, fn ($n) => ! $n->byCustomer);
        expect((new BookingCancelled($this->booking->fresh(), false))->toSms($this->customer))->toContain('cancelled by');
    });

    test('rescheduling confirms the new time and mentions the old one', function () {
        $this->actingAs($this->customer)->post(route('bookings.reschedule', $this->booking), [
            'starts_at' => riga(NEXT_MONDAY.' 11:00')->utc()->format('Y-m-d H:i:s'),
        ])->assertSessionHas('status');

        Notification::assertSentTo($this->customer, BookingRescheduled::class, function ($n) {
            $mail = implode(' ', $n->toMail($this->customer)->introLines);

            return str_contains($mail, 'Mon 04.01.2027 11:00') && str_contains($mail, 'Mon 04.01.2027 10:00');
        });
    });

    test('a refused cancellation sends nothing', function () {
        freezeTime('2027-01-03 12:00'); // inside the 24-hour deadline

        $this->actingAs($this->customer)->post(route('bookings.cancel', $this->booking))->assertSessionHas('error');

        Notification::assertNothingSent();
    });
});

describe('employees hear about changes to their appointments (CR-13)', function () {
    beforeEach(function () {
        $this->service = Service::factory()->create(['name' => 'Haircut']);
        $this->employee = employeeFor($this->service);
        $this->customer = User::factory()->create(['name' => 'Liga Ozola']);
    });

    test('a new booking, with the customer note', function () {
        $this->actingAs($this->customer)->post(route('bookings.store'), [
            'service_id' => $this->service->id, 'employee_id' => $this->employee->id,
            'starts_at' => riga(NEXT_MONDAY.' 10:00')->utc()->format('Y-m-d H:i:s'), 'customer_note' => 'Short, please',
        ])->assertSessionHas('status');

        Notification::assertSentTo($this->employee, EmployeeBookingUpdate::class, function ($n) {
            $lines = implode(' ', $n->toMail($this->employee)->introLines);

            return $n->change === 'booked' && str_contains($lines, 'Liga Ozola booked Haircut') && str_contains($lines, 'Short, please');
        });
        Notification::assertNotSentTo($this->customer, EmployeeBookingUpdate::class);
    });

    test('a move shows both times, and a cancellation says the time is free again', function () {
        $booking = Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create([
            'customer_id' => $this->customer->id, 'employee_id' => $this->employee->id, 'service_id' => $this->service->id,
        ]);

        $this->actingAs($this->customer)->post(route('bookings.reschedule', $booking), ['starts_at' => riga(NEXT_MONDAY.' 11:00')->utc()->format('Y-m-d H:i:s')]);
        Notification::assertSentTo($this->employee, EmployeeBookingUpdate::class, function ($n) {
            $lines = implode(' ', $n->toMail($this->employee)->introLines);

            return $n->change === 'moved' && str_contains($lines, 'Mon 04.01.2027 11:00') && str_contains($lines, 'Previous time: Mon 04.01.2027 10:00');
        });

        $this->actingAs(User::factory()->admin()->create())->post(route('bookings.cancel', $booking));
        Notification::assertSentTo($this->employee, EmployeeBookingUpdate::class, fn ($n) => $n->change === 'cancelled'
            && str_contains(implode(' ', $n->toMail($this->employee)->introLines), 'The time is free again'));
    });

    test('a booking an administrator makes for a customer', function () {
        $this->actingAs(User::factory()->admin()->create())->post(route('admin.customers.bookings.store', $this->customer), [
            'service_id' => $this->service->id, 'employee_id' => $this->employee->id,
            'starts_at' => riga(NEXT_MONDAY.' 10:00')->utc()->format('Y-m-d H:i:s'),
        ])->assertSessionHas('status');

        Notification::assertSentTo($this->employee, EmployeeBookingUpdate::class, fn ($n) => $n->change === 'booked');
    });

    test('a refused change tells nobody', function () {
        $this->actingAs($this->customer)->post(route('bookings.store'), [
            'service_id' => $this->service->id, 'employee_id' => $this->employee->id,
            'starts_at' => riga('2026-12-28 10:00')->utc()->format('Y-m-d H:i:s'), // in the past
        ])->assertSessionHas('error');

        Notification::assertNothingSent();
    });
});
