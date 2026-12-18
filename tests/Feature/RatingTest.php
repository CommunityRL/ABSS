<?php

use App\Enums\BookingStatus;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Rating;
use App\Models\Service;
use App\Models\User;
use App\Notifications\RateYourVisit;
use App\Services\BookingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/* CR-10 (proposed): customers rate employees, only for appointments they actually had. */

beforeEach(function () {
    freezeTime(); // Fri 01.01.2027 10:00 Riga
    $this->service = Service::factory()->create(['name' => 'Haircut']);
    $this->employee = employeeFor($this->service);
    $this->customer = User::factory()->create();
    $this->visit = fn (BookingStatus $status, string $start = '2026-12-30 09:00', ?User $customer = null) => Booking::factory()
        ->at(riga($start))->status($status)
        ->create(['customer_id' => ($customer ?? $this->customer)->id, 'employee_id' => $this->employee->id, 'service_id' => $this->service->id]);
});

test('a customer rates a completed appointment; employee and service come from the booking', function () {
    $booking = ($this->visit)(BookingStatus::Completed);
    $other = User::factory()->employee()->create();

    $this->actingAs($this->customer)
        ->post(route('bookings.rate', $booking), ['stars' => 4, 'comment' => 'Friendly and on time.', 'employee_id' => $other->id])
        ->assertRedirect(route('bookings.show', $booking))->assertSessionHas('status');

    $rating = Rating::sole();
    expect($rating->stars)->toBe(4)
        ->and($rating->employee_id)->toBe($this->employee->id)
        ->and($rating->service_id)->toBe($this->service->id)
        ->and($rating->customer_id)->toBe($this->customer->id)
        ->and(AuditLog::where('action', 'RATING_CREATED')->exists())->toBeTrue();
});

test('appointments the customer did not have cannot be rated', function (BookingStatus $status, string $start) {
    $booking = ($this->visit)($status, $start);

    $this->actingAs($this->customer)->post(route('bookings.rate', $booking), ['stars' => 5])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'marked as completed'));

    expect(Rating::count())->toBe(0);
})->with([
    'upcoming' => [BookingStatus::Confirmed, '2027-01-04 10:00'],
    'over but no outcome recorded yet' => [BookingStatus::Confirmed, '2026-12-30 09:00'],
    'cancelled' => [BookingStatus::Cancelled, '2026-12-30 09:00'],
    'no-show' => [BookingStatus::NoShow, '2026-12-30 09:00'],
]);

test("nobody can rate someone else's appointment, and staff cannot rate at all", function () {
    $booking = ($this->visit)(BookingStatus::Completed, '2026-12-30 09:00', User::factory()->create());

    $this->actingAs($this->customer)->post(route('bookings.rate', $booking), ['stars' => 5])->assertForbidden();
    $this->actingAs($this->employee)->post(route('bookings.rate', $booking), ['stars' => 5])->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->post(route('bookings.rate', $booking), ['stars' => 5])->assertForbidden();
    auth()->logout();
    $this->post(route('bookings.rate', $booking), ['stars' => 5])->assertRedirect(route('login'));

    expect(Rating::count())->toBe(0);
});

test('each appointment can be rated only once', function () {
    $booking = ($this->visit)(BookingStatus::Completed);
    $this->actingAs($this->customer)->post(route('bookings.rate', $booking), ['stars' => 2]);

    $this->post(route('bookings.rate', $booking), ['stars' => 5])->assertSessionHas('error', 'You have already rated this appointment.');

    expect(Rating::sole()->stars)->toBe(2);
});

test('stars must be 1 to 5 and the comment at most 500 characters', function (array $input, string $field) {
    $booking = ($this->visit)(BookingStatus::Completed);

    $this->actingAs($this->customer)->post(route('bookings.rate', $booking), $input)->assertSessionHasErrors($field);

    expect(Rating::count())->toBe(0);
})->with([
    'missing' => [[], 'stars'],
    'zero' => [['stars' => 0], 'stars'],
    'six' => [['stars' => 6], 'stars'],
    'not a number' => [['stars' => 'five'], 'stars'],
    'long comment' => [['stars' => 3, 'comment' => str_repeat('a', 501)], 'comment'],
]);

test('the database refuses stars outside 1 to 5 and a second rating for one booking', function () {
    $booking = ($this->visit)(BookingStatus::Completed);
    $row = ['booking_id' => $booking->id, 'customer_id' => $this->customer->id, 'employee_id' => $this->employee->id, 'service_id' => $this->service->id, 'stars' => 6];

    expect(fn () => DB::table('ratings')->insert($row))->toThrow(QueryException::class);
    DB::table('ratings')->insert([...$row, 'stars' => 3]);
    expect(fn () => DB::table('ratings')->insert([...$row, 'stars' => 4]))->toThrow(UniqueConstraintViolationException::class);
});

test('the form appears only where the customer may rate', function () {
    $completed = ($this->visit)(BookingStatus::Completed);
    $upcoming = ($this->visit)(BookingStatus::Confirmed, '2027-01-04 10:00');

    $this->actingAs($this->customer)->get(route('bookings.show', $completed))->assertSee('Send rating');
    $this->get(route('bookings.show', $upcoming))->assertDontSee('Send rating');
    $this->get(route('bookings.index'))->assertSee(route('bookings.show', $completed).'#rate', false);
    $this->actingAs($this->employee)->get(route('bookings.show', $completed))->assertDontSee('Send rating');

    $this->actingAs($this->customer)->post(route('bookings.rate', $completed), ['stars' => 5, 'comment' => 'Great']);
    $this->get(route('bookings.show', $completed))->assertDontSee('Send rating')->assertSee('Your rating')->assertSee('5/5, Excellent');
    $this->get(route('bookings.index'))->assertDontSee('#rate', false);
});

test('customers see the average per employee; comments are shown to administrators only', function () {
    foreach ([5, 4] as $stars) {
        $this->actingAs($customer = User::factory()->create())
            ->post(route('bookings.rate', ($this->visit)(BookingStatus::Completed, '2026-12-30 09:00', $customer)), ['stars' => $stars, 'comment' => "secret comment $stars"]);
    }

    $this->get(route('services.show', $this->service))->assertSeeInOrder([$this->employee->name, '4.5', '(2)'])->assertDontSee('secret comment');

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.ratings'))
        ->assertOk()->assertSee('secret comment 5')->assertSee('secret comment 4');
    $this->actingAs($this->customer)->get(route('admin.ratings'))->assertForbidden();
});

describe('the employee marks the session, then the customer rates', function () {
    test('the employee marks their own finished session completed; the customer is invited and can rate', function () {
        Notification::fake();
        $booking = ($this->visit)(BookingStatus::Confirmed, '2027-01-01 08:00'); // 08:00–09:00, ended an hour ago

        $this->actingAs($this->employee)->get(route('employee.dashboard'))
            ->assertSee('Finished sessions to mark')->assertSee(route('employee.bookings.status', $booking));
        $this->actingAs($this->employee)->from(route('employee.dashboard'))
            ->post(route('employee.bookings.status', $booking), ['status' => 'completed'])
            ->assertRedirect(route('employee.dashboard'))->assertSessionHas('status');

        expect($booking->fresh()->status)->toBe(BookingStatus::Completed);
        Notification::assertSentTo($this->customer, RateYourVisit::class, fn ($n) => $n->booking->is($booking));
        $this->get(route('employee.dashboard'))->assertDontSee('Finished sessions to mark');

        $this->actingAs($this->customer)->post(route('bookings.rate', $booking), ['stars' => 5])->assertSessionHas('status');
        expect(Rating::sole()->employee_id)->toBe($this->employee->id);
    });

    test('the employee cannot mark a session before it has ended', function () {
        $running = ($this->visit)(BookingStatus::Confirmed, '2027-01-01 09:55'); // started 5 minutes ago, still running

        $this->actingAs($this->employee)->post(route('employee.bookings.status', $running), ['status' => 'completed'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'once it has ended'));

        expect($running->fresh()->status)->toBe(BookingStatus::Confirmed);
        $this->actingAs($this->customer)->post(route('bookings.rate', $running), ['stars' => 5])->assertSessionHas('error');
    });

    test("an employee cannot mark a colleague's session", function () {
        $booking = ($this->visit)(BookingStatus::Confirmed);
        $colleague = employeeFor($this->service);

        $this->actingAs($colleague)->post(route('employee.bookings.status', $booking), ['status' => 'completed'])->assertForbidden();
        expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);

        // Codex ARCH-02: the service refuses it too, for callers that skip the policy.
        expect(fn () => app(BookingService::class)->recordOutcome($colleague, $booking, BookingStatus::Completed))
            ->toThrow(AuthorizationException::class)
            ->and(fn () => app(BookingService::class)->recordOutcome($this->customer, $booking, BookingStatus::Completed))
            ->toThrow(AuthorizationException::class);
        expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);
    });

    test('a no-show sends no invitation and cannot be rated', function () {
        Notification::fake();
        $booking = ($this->visit)(BookingStatus::Confirmed);

        $this->actingAs($this->employee)->post(route('employee.bookings.status', $booking), ['status' => 'no_show'])->assertSessionHas('status');

        Notification::assertNothingSent();
        $this->actingAs($this->customer)->post(route('bookings.rate', $booking), ['stars' => 1])->assertSessionHas('error');
    });
});

test('employees see their own average and recent comments, not a colleague\'s', function () {
    foreach ([[5, 'Lovely cut'], [3, null]] as [$stars, $comment]) {
        $this->actingAs($customer = User::factory()->create())
            ->post(route('bookings.rate', ($this->visit)(BookingStatus::Completed, '2026-12-30 09:00', $customer)), ['stars' => $stars, 'comment' => $comment]);
    }
    $colleague = employeeFor($this->service);

    $this->actingAs($this->employee)->get(route('employee.dashboard'))
        ->assertSeeInOrder(['Your rating', '4.0', '(2)'])->assertSee('Lovely cut');
    $this->actingAs($colleague)->get(route('employee.dashboard'))
        ->assertSee('No ratings yet')->assertDontSee('Lovely cut');
});
