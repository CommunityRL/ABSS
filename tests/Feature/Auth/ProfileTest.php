<?php

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

// FR-07: own name and password; email visible but not editable.

test('the profile shows the registered email', function () {
    $user = User::factory()->create(['email' => 'me@example.test']);

    $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('me@example.test');
});

test('a user changes own name; a submitted email is ignored', function () {
    $user = User::factory()->create(['email' => 'me@example.test']);

    $this->actingAs($user)->put(route('profile.update'), ['name' => 'New Name', 'email' => 'hijack@example.test'])->assertSessionHas('status');

    expect($user->fresh()->name)->toBe('New Name')->and($user->fresh()->email)->toBe('me@example.test');
});

test('changing the password needs the current password', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('profile.password'), [
        'current_password' => 'wrong', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1',
    ])->assertSessionHasErrors('current_password');

    $this->actingAs($user)->put(route('profile.password'), [
        'current_password' => 'password', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1',
    ])->assertSessionHas('status');

    expect(Hash::check('brand-new-pass-1', $user->fresh()->password))->toBeTrue();
});

test('NFR-13 the password change is audited without the password', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->put(route('profile.password'), [
        'current_password' => 'password', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1',
    ]);

    $log = AuditLog::where('action', 'PROFILE_UPDATED')->sole();
    expect(json_encode($log->metadata))->not->toContain('brand-new-pass-1');
});
