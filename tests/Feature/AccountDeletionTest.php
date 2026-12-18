<?php

use App\Enums\BookingStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Rating;
use App\Models\User;
use App\Notifications\BookingConfirmed;
use App\Services\CustomerAccountService;
use App\Services\RatingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/* CR-14 (proposed): a customer can delete their account (GDPR right to erasure); history stays anonymous. */

beforeEach(function () {
    freezeTime(); // Fri 01.01.2027 10:00 Riga
    $this->customer = User::factory()->create(['name' => 'Liga Ozola', 'email' => 'liga@example.test', 'phone' => '+37120000001']);
    $this->past = Booking::factory()->at(riga('2026-12-28 10:00'))->status(BookingStatus::Completed)
        ->create(['customer_id' => $this->customer->id, 'customer_note' => 'My address is ...']);
});

test('a customer deletes their account: personal data gone, history kept, logged out', function () {
    $rating = new Rating;
    $rating->forceFill(['booking_id' => $this->past->id, 'customer_id' => $this->customer->id, 'employee_id' => $this->past->employee_id,
        'service_id' => $this->past->service_id, 'stars' => 4, 'comment' => 'Ask for Liga next time'])->save();
    Password::createToken($this->customer);

    $this->actingAs($this->customer)->delete(route('profile.destroy'), ['delete_password' => 'password'])
        ->assertRedirect(route('home'))->assertSessionHas('status');

    $gone = $this->customer->fresh();
    expect($gone->name)->toBe('Deleted customer')
        ->and($gone->email)->toBe("deleted-{$gone->id}@deleted.invalid")
        ->and($gone->phone)->toBeNull()
        ->and($gone->is_active)->toBeFalse()
        ->and($gone->anonymised_at)->not->toBeNull()
        ->and($this->past->fresh()->customer_note)->toBeNull()
        ->and($this->past->fresh()->status)->toBe(BookingStatus::Completed) // history and reports keep the booking
        ->and($rating->fresh()->comment)->toBeNull()
        ->and($rating->fresh()->stars)->toBe(4)
        ->and(DB::table('password_reset_tokens')->where('email', 'liga@example.test')->exists())->toBeFalse()
        ->and(AuditLog::where('action', 'CUSTOMER_ANONYMISED')->where('subject_id', $gone->id)->exists())->toBeTrue();
    $this->assertGuest();
    $this->post(route('login'), ['email' => 'liga@example.test', 'password' => 'password'])->assertSessionHasErrors('email');
});

test('the password must be right', function () {
    $this->actingAs($this->customer)->delete(route('profile.destroy'), ['delete_password' => 'wrong'])
        ->assertSessionHasErrors('delete_password', null, 'deleteAccount');

    expect($this->customer->fresh()->anonymised_at)->toBeNull();
});

test('deletion waits until upcoming bookings are cancelled', function () {
    Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['customer_id' => $this->customer->id]);

    $this->actingAs($this->customer)->delete(route('profile.destroy'), ['delete_password' => 'password'])
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'upcoming booking'));

    expect($this->customer->fresh()->anonymised_at)->toBeNull();
});

test('staff accounts cannot use it, and the form is shown to customers only', function () {
    $employee = User::factory()->employee()->create();
    $this->actingAs($employee)->delete(route('profile.destroy'), ['delete_password' => 'password'])->assertForbidden();
    $this->get(route('profile.edit'))->assertDontSee('Delete my account');
    $this->actingAs($this->customer)->get(route('profile.edit'))->assertSee('Delete my account');
});

test('an administrator deletes an account on request after typing DELETE; it cannot be reactivated', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->delete(route('admin.customers.destroy', $this->customer), ['confirm' => 'delete'])->assertSessionHasErrors('confirm');
    expect($this->customer->fresh()->anonymised_at)->toBeNull();

    $this->delete(route('admin.customers.destroy', $this->customer), ['confirm' => 'DELETE'])->assertSessionHas('status');
    expect($this->customer->fresh()->name)->toBe('Deleted customer')
        ->and(AuditLog::where('action', 'CUSTOMER_ANONYMISED')->sole()->actor_id)->toBe($admin->id);

    $this->get(route('admin.customers.show', $this->customer))->assertSee('Deleted')->assertDontSee('Book for');
    $this->put(route('admin.customers.active', $this->customer), ['active' => 1])->assertSessionHas('error', fn ($m) => str_contains($m, 'cannot be reactivated'));
    expect($this->customer->fresh()->is_active)->toBeFalse();
});

describe('personal data export (CR-15)', function () {
    test('a customer downloads their own details, bookings and ratings, and nobody else\'s', function () {
        Booking::factory()->at(riga('2026-12-29 10:00'))->create(['customer_note' => 'Someone else entirely']);

        $response = $this->actingAs($this->customer)->get(route('profile.export'))->assertOk()->assertDownload('abss-my-data-2027-01-01.json');
        $data = json_decode($response->streamedContent(), true);

        expect($data['account'])->toMatchArray(['name' => 'Liga Ozola', 'email' => 'liga@example.test', 'phone' => '+37120000001'])
            ->and($data['bookings'])->toHaveCount(1)
            ->and($data['bookings'][0])->toMatchArray(['booking' => $this->past->id, 'status' => 'completed', 'note' => 'My address is ...', 'starts' => '2026-12-28 10:00'])
            ->and($response->streamedContent())->not->toContain('Someone else entirely')
            ->and(AuditLog::where('action', 'PERSONAL_DATA_EXPORTED')->where('actor_id', $this->customer->id)->exists())->toBeTrue();
    });

    test('an administrator can export it on request; staff cannot use the customer route', function () {
        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->get(route('admin.customers.export', $this->customer))->assertOk();
        expect(json_decode($response->streamedContent(), true)['account']['email'])->toBe('liga@example.test');

        $this->actingAs(User::factory()->employee()->create())->get(route('profile.export'))->assertForbidden();
        $this->actingAs($this->customer)->get(route('admin.customers.export', $this->customer))->assertForbidden();
    });
});

test('a deleted account cannot be edited, booked for or sent a reset link, even by typing the URL', function () {
    $admin = User::factory()->admin()->create();
    app(CustomerAccountService::class)->anonymise($admin, $this->customer);
    $this->actingAs($admin);

    $this->get(route('admin.customers.edit', $this->customer))->assertSessionHas('error', fn ($m) => str_contains($m, 'was deleted'));
    $this->put(route('admin.customers.update', $this->customer), ['name' => 'Back again', 'email' => 'back@example.test', 'notify_via' => 'email'])->assertSessionHas('error');
    $this->post(route('admin.customers.password-reset', $this->customer))->assertSessionHas('error');
    $this->get(route('admin.customers.book', $this->customer))->assertSessionHas('error');

    expect($this->customer->fresh()->name)->toBe('Deleted customer');
});

describe('Codex SEC-01: the password is never kept in the session', function () {
    test('not when the password is right but deletion is refused', function () {
        Booking::factory()->at(riga(NEXT_MONDAY.' 10:00'))->create(['customer_id' => $this->customer->id]);

        $this->actingAs($this->customer)->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['delete_password' => 'password'])->assertSessionHas('error');

        expect(session()->getOldInput('delete_password'))->toBeNull();
    });

    test('not when the password is wrong', function () {
        $this->actingAs($this->customer)->from(route('profile.edit'))
            ->delete(route('profile.destroy'), ['delete_password' => 'wrong'])->assertSessionHasErrors('delete_password', null, 'deleteAccount');

        expect(session()->getOldInput('delete_password'))->toBeNull();
    });
});

test('Codex SEC-03: a deleted account cannot add a rating afterwards', function () {
    app(CustomerAccountService::class)->anonymise($this->customer, $this->customer);

    expect(fn () => app(RatingService::class)->rate($this->customer, $this->past, 5, 'My phone is 2000…'))
        ->toThrow(BusinessRuleException::class);
    expect(Rating::count())->toBe(0);
});

test('Codex PERF-01: queued messages to a deleted account are dropped at delivery', function () {
    $notification = new BookingConfirmed($this->past);
    app(CustomerAccountService::class)->anonymise($this->customer, $this->customer);

    expect($notification->shouldSend($this->customer->fresh(), 'mail'))->toBeFalse();
});
