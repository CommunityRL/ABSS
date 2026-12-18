<?php

use App\Models\User;

// TC-I01 (FR-02): login and logout part.

it('logs in with valid credentials and lands on the role home', function (string $state, string $route) {
    $user = User::factory()->{$state}()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route($route));

    $this->assertAuthenticatedAs($user);
})->with([
    'admin' => ['admin', 'admin.dashboard'],
    'employee' => ['employee', 'employee.dashboard'],
]);

it('rejects a wrong password without saying whether the email exists', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])
        ->assertSessionHasErrors(['email' => 'These credentials do not match an active account.']);

    $this->assertGuest();
});

it('rejects a deactivated account (BR-15)', function () {
    $user = User::factory()->inactive()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('rate-limits repeated login attempts', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $_) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
    $this->assertGuest();
});

it('does not lock out a different account from the same IP', function () {
    $victim = User::factory()->create();
    $other = User::factory()->employee()->create();

    foreach (range(1, 5) as $_) {
        $this->post('/login', ['email' => $victim->email, 'password' => 'wrong']);
    }

    $this->post('/login', ['email' => $other->email, 'password' => 'password'])->assertRedirect();
    $this->assertAuthenticatedAs($other);
});

it('caps login attempts per IP across many emails', function () {
    foreach (range(1, 30) as $i) {
        $this->post('/login', ['email' => "spray{$i}@example.test", 'password' => 'guess']);
    }

    $this->post('/login', ['email' => 'spray99@example.test', 'password' => 'guess'])->assertTooManyRequests();
});

it('ends the session on logout', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/logout')->assertRedirect(route('home'));

    $this->assertGuest();
});

describe('Codex SEC-02: a password change ends sessions on other devices', function () {
    test('a session from before the change is logged out at its next request', function () {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->get(route('home'))->assertOk(); // the session now holds the password fingerprint

        // Changed from another device (profile or reset link).
        $user->forceFill(['password' => 'changed-elsewhere-1'])->save();
        auth()->forgetGuards(); // like a real request: load the user from the database, not from the test's memory

        $this->get(route('profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    });

    test('the device that changed it stays logged in', function () {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->put(route('profile.password'), [
            'current_password' => 'password', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1',
        ])->assertSessionHas('status');
        auth()->forgetGuards();

        $this->get(route('profile.edit'))->assertOk();
        $this->assertAuthenticatedAs($user);
    });

    test('the change voids "remember me" on other devices', function () {
        $user = User::factory()->create(['remember_token' => 'old-token']);

        $this->actingAs($user)->put(route('profile.password'), [
            'current_password' => 'password', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1',
        ]);

        expect($user->fresh()->remember_token)->not->toBe('old-token');
    });
});
