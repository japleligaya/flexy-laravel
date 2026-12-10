<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use App\Services\Payroll\UserAccounts;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class UserManagementController extends Controller
{
    private const REASON = ['required', 'string', 'min:10', 'max:500'];

    public function index(): View
    {
        return view('users.index', [
            'users' => User::with('employee')->orderBy('name')->orderBy('id')->paginate(20),
            'roles' => UserAccounts::ROLES,
        ]);
    }

    public function create(): View
    {
        return $this->form(new User(['role' => 'employee']));
    }

    public function edit(User $user): View
    {
        return $this->form($user);
    }

    public function store(Request $request, UserAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(UserAccounts::accessRules() + [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => UserAccounts::PASSWORD_RULES,
        ], ['password.regex' => 'The password must be at most 72 bytes and contain no null characters.']);

        try {
            $accounts->create($data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email.']);
        }

        return redirect()->route('users.index')->with('success', 'Account created.');
    }

    public function update(Request $request, User $user, UserAccounts $accounts): RedirectResponse
    {
        $accounts->updateAccess($user, $request->validate(UserAccounts::accessRules($user) + ['reason' => self::REASON]));

        return back()->with('success', 'Role / payslip link updated.');
    }

    public function status(Request $request, User $user, UserAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean'], 'reason' => self::REASON]);
        $accounts->setActive($user, (bool) $data['is_active'], $data['reason']);

        return back()->with('success', $data['is_active'] ? 'Account activated.' : 'Account deactivated.');
    }

    public function password(Request $request, User $user, UserAccounts $accounts): RedirectResponse
    {
        $data = $request->validate([
            'password' => UserAccounts::PASSWORD_RULES,
            'reason' => self::REASON,
        ], ['password.regex' => 'The password must be at most 72 bytes and contain no null characters.']);
        $accounts->resetPassword($user, $data['password'], $data['reason']);

        return back()->with('success', 'Password reset. The user can sign in with the new password.');
    }

    private function form(User $user): View
    {
        $roles = UserAccounts::ROLES;
        if ($user->role === 'adi_work') {
            $roles['adi_work'] = 'ADI Work (existing)';
        }

        return view('users.form', [
            'account' => $user,
            'roles' => $roles,
            'employees' => Employee::whereDoesntHave('userAccount', fn ($query) => $query->when($user->exists, fn ($linked) => $linked->whereKeyNot($user->id)))
                ->orderBy('last_name')->orderBy('first_name')->get(),
        ]);
    }
}
