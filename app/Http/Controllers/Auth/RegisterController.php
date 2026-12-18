<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\AccountCreated;
use App\Services\Notifier;
use App\Support\ContactRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Customer self-registration (FR-01).
 */
class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request, Notifier $notifier): RedirectResponse
    {
        ContactRules::normalise($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            ...ContactRules::rules(),
        ], ContactRules::messages());

        // Only validated fields are mass-assigned; role and is_active are set here by the
        // server, so self-registration always yields an active customer (FR-01, BR-11).
        $user = new User($data);
        $user->role = Role::Customer;
        $user->is_active = true;
        $user->save();

        Auth::login($user);
        $request->session()->regenerate();
        $notifier->send($user, new AccountCreated); // CR-07

        return redirect()->route($user->role->homeRoute())->with('status', 'Welcome! Your account is ready.');
    }
}
