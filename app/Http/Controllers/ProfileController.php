<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Services\AuditLogger;
use App\Services\CustomerAccountService;
use App\Support\ContactRules;
use App\Support\PersonalDataExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** FR-07: view own email, change own name and password. Email is read-only here. */
class ProfileController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        $user = $request->user();
        $user->update($data);
        $this->audit->log($user, 'PROFILE_UPDATED', $user, ['fields' => ['name']]);

        return back()->with('status', 'Your name was updated.');
    }

    /** CR-07: phone number and how confirmations and reminders are delivered. */
    public function updateNotifications(Request $request): RedirectResponse
    {
        ContactRules::normalise($request);
        $data = $request->validate(ContactRules::rules(), ContactRules::messages());

        $user = $request->user();
        $user->update($data);
        $this->audit->log($user, 'PROFILE_UPDATED', $user, ['fields' => ['phone', 'notify_via']]);

        return back()->with('status', 'Your notification settings were saved.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = $request->user();
        // Other devices: their sessions end at the next request (AuthenticateSession), and the new token voids their "remember me".
        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
        // Only the fact of the change is logged, never the password itself (NFR-13).
        $this->audit->log($user, 'PROFILE_UPDATED', $user, ['fields' => ['password']]);

        return back()->with('status', 'Your password was changed.');
    }

    /** CR-14: a customer deletes their own account (anonymised; see CustomerAccountService::anonymise). */
    public function destroy(Request $request, CustomerAccountService $accounts): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole(Role::Customer), 403);
        $request->validateWithBag('deleteAccount', ['delete_password' => ['required', 'current_password']], [
            'delete_password.current_password' => 'The password is incorrect.',
        ]);

        $accounts->anonymise($user, $user);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status', 'Your account was deleted. Your personal details have been removed.');
    }

    /** CR-15: a customer downloads everything stored about them. */
    public function export(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasRole(Role::Customer), 403);
        $this->audit->log($user, 'PERSONAL_DATA_EXPORTED', $user);

        return PersonalDataExport::download($user);
    }
}
