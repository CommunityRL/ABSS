<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * CR-12 (proposed): administrators manage administrator accounts.
 * A new administrator sets their own password through an emailed reset link (CR-08), so no password is
 * ever chosen, shown or sent by someone else. An administrator cannot deactivate their own account,
 * so at least one active administrator always remains.
 */
class AdminAccountController extends Controller
{
    public function index(): View
    {
        return view('admin.admins', ['admins' => User::where('role', Role::Admin)->orderBy('name')->get()]);
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
        ]);

        $admin = DB::transaction(function () use ($data, $request, $audit) {
            $admin = new User([...$data, 'password' => Str::random(64)]); // unusable until they set their own
            $admin->role = Role::Admin;
            $admin->is_active = true;
            $admin->save();
            $audit->log($request->user(), 'ADMIN_CREATED', $admin);

            return $admin;
        });
        Password::sendResetLink(['email' => $admin->email]);

        return back()->with('status', "{$admin->name} is now an administrator. A link to set their password was sent to {$admin->email}.");
    }

    public function updateActive(Request $request, User $admin, AuditLogger $audit): RedirectResponse
    {
        abort_unless($admin->hasRole(Role::Admin), 404);
        $active = (bool) $request->validate(['active' => ['required', 'boolean']])['active'];

        if (! $active && $admin->is($request->user())) {
            throw new BusinessRuleException('You cannot deactivate your own account. Ask another administrator.');
        }

        $admin->is_active = $active;
        $admin->save();
        $audit->log($request->user(), $active ? 'ADMIN_REACTIVATED' : 'ADMIN_DEACTIVATED', $admin);

        return back()->with('status', $active ? "{$admin->name} was reactivated." : "{$admin->name} was deactivated and can no longer log in.");
    }
}
