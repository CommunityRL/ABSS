<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

// TC-I01 (FR-01): registration part.

it('shows the registration form', function () {
    $this->get('/register')->assertOk()->assertSee('Create an account');
});

it('registers a customer and logs them in', function () {
    $this->post('/register', [
        'name' => 'Anna Customer',
        'email' => 'anna@example.test',
        'password' => 'secret-pass-123',
        'password_confirmation' => 'secret-pass-123',
    ])->assertRedirect(route('home'));

    $user = User::where('email', 'anna@example.test')->sole();
    expect($user->role)->toBe(Role::Customer)
        ->and($user->is_active)->toBeTrue()
        // NFR-03: stored as a one-way hash, never plain text.
        ->and($user->password)->not->toBe('secret-pass-123')
        ->and(Hash::check('secret-pass-123', $user->password))->toBeTrue();
    $this->assertAuthenticatedAs($user);
});

it('ignores a submitted role and is_active (BR-11)', function () {
    $this->post('/register', [
        'name' => 'Mallory',
        'email' => 'mallory@example.test',
        'password' => 'secret-pass-123',
        'password_confirmation' => 'secret-pass-123',
        'role' => 'admin',
        'is_active' => '0',
    ]);

    $user = User::where('email', 'mallory@example.test')->sole();
    expect($user->role)->toBe(Role::Customer)->and($user->is_active)->toBeTrue();
});

it('rejects a duplicate email', function () {
    User::factory()->create(['email' => 'taken@example.test']);

    $this->post('/register', [
        'name' => 'Second',
        'email' => 'taken@example.test',
        'password' => 'secret-pass-123',
        'password_confirmation' => 'secret-pass-123',
    ])->assertSessionHasErrors('email');

    expect(User::where('email', 'taken@example.test')->count())->toBe(1);
    $this->assertGuest();
});

it('rejects a password confirmation mismatch', function () {
    $this->post('/register', [
        'name' => 'Typo',
        'email' => 'typo@example.test',
        'password' => 'secret-pass-123',
        'password_confirmation' => 'secret-pass-124',
    ])->assertSessionHasErrors('password');

    $this->assertGuest();
});
