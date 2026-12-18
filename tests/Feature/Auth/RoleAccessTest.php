<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

// FR-03 / NFR-03: role areas are enforced server-side (D.1 stage 1 exit: unauthorized route test).

it('redirects guests from protected areas to login', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with(['/admin', '/employee']);

it('lets each role into its own area only', function (string $state, string $url, int $status) {
    $user = User::factory()->{$state}()->create();

    $this->actingAs($user)->get($url)->assertStatus($status);
})->with([
    'customer → admin' => ['customer', '/admin', 403],
    'customer → employee' => ['customer', '/employee', 403],
    'employee → admin' => ['employee', '/admin', 403],
    'employee → employee' => ['employee', '/employee', 200],
    'admin → admin' => ['admin', '/admin', 200],
    'admin → employee' => ['admin', '/employee', 403],
]);

it('serves the public home page to guests', function () {
    $this->get('/')->assertOk();
});

test('the 403 page explains the problem and links back to the user\'s start page', function () {
    $this->actingAs(User::factory()->customer()->create())->get('/admin')
        ->assertForbidden()
        ->assertSee('You do not have access to this page')
        ->assertSee(route('home'), false);
});

test('an unknown page shows the 404 page with a way back', function () {
    $this->get('/no-such-page')->assertNotFound()->assertSee('Page not found')->assertSee(route('home'), false);
});

test('a server error shows a self-contained page without technical details', function () {
    config(['app.debug' => false]);
    Route::get('/_boom', fn () => throw new RuntimeException('secret internal detail'))->middleware('web');

    $this->get('/_boom')->assertStatus(500)->assertSee('Something went wrong')->assertDontSee('secret internal detail');
});
