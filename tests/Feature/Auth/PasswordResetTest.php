<?php

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\ResetPasswordLink;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

/* CR-08 (proposed): forgot-password by emailed, expiring, single-use link. */

const RESET_MESSAGE = 'If an account exists for that email, we have sent a link';

test('a reset link is emailed to an existing account', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'anna@example.test']);

    $this->post(route('password.email'), ['email' => 'anna@example.test'])
        ->assertSessionHas('status', fn ($s) => str_contains($s, RESET_MESSAGE));

    Notification::assertSentTo($user, ResetPasswordLink::class);
});

test('an unknown email gets the same answer and nothing is sent', function () {
    Notification::fake();

    $this->post(route('password.email'), ['email' => 'nobody@example.test'])
        ->assertSessionHas('status', fn ($s) => str_contains($s, RESET_MESSAGE));

    Notification::assertNothingSent();
});

test('a valid link sets the new password once, logs it, and the link cannot be reused', function () {
    $user = User::factory()->create(['email' => 'anna@example.test']);
    $token = Password::createToken($user);
    $form = ['token' => $token, 'email' => 'anna@example.test', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'];

    $this->post(route('password.update'), $form)->assertRedirect(route('login'))->assertSessionHas('status');

    expect(Hash::check('brand-new-pass-1', $user->fresh()->password))->toBeTrue()
        ->and(AuditLog::where('action', 'PASSWORD_RESET')->where('subject_id', $user->id)->exists())->toBeTrue();
    $this->post(route('password.update'), [...$form, 'password' => 'another-pass-22', 'password_confirmation' => 'another-pass-22'])
        ->assertSessionHasErrors('email');
});

test('a wrong or expired token is refused', function () {
    $user = User::factory()->create(['email' => 'anna@example.test']);
    $form = ['email' => 'anna@example.test', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'];

    $this->post(route('password.update'), [...$form, 'token' => 'wrong'])->assertSessionHasErrors('email');

    $token = Password::createToken($user);
    $this->travel(61)->minutes();
    $this->post(route('password.update'), [...$form, 'token' => $token])->assertSessionHasErrors('email');

    expect(Hash::check('brand-new-pass-1', $user->fresh()->password))->toBeFalse();
});

test('the login page links to password reset', function () {
    $this->get(route('login'))->assertSee(route('password.request'), false);
    $this->get(route('password.reset', ['token' => 'abc', 'email' => 'anna@example.test']))->assertOk()->assertSee('value="anna@example.test"', false);
});
