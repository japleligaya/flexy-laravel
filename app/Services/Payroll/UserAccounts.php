<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class UserAccounts
{
    public const ROLES = [
        'super_admin' => 'Super Admin',
        'hr' => 'HR',
        'payroll_officer' => 'Payroll Officer',
        'approver' => 'Approver',
        'employee' => 'Employee',
    ];

    public const PASSWORD_RULES = ['required', 'string', 'min:12', 'regex:/\A[^\x00]{12,72}\z/', 'confirmed'];

    public function __construct(private AgentTokenService $tokens) {}

    public static function accessRules(?User $user = null): array
    {
        $roles = array_keys(self::ROLES);
        if ($user?->role === 'adi_work') {
            $roles[] = 'adi_work';
        }

        return [
            'role' => ['required', Rule::in($roles)],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
        ];
    }

    public function create(#[\SensitiveParameter] array $data): void
    {
        $data['password'] = Hash::make($data['password']);
        DB::transaction(function () use ($data) {
            $this->checkEmployeeLink($data['employee_id'] ?? null);
            $user = User::create($data);
            Audit::record('account_created', $user, after: $this->access($user));
        }, 3);
    }

    public function updateAccess(User $user, array $data): void
    {
        $this->change($user, 'role_changed', [
            'role' => $data['role'],
            'employee_id' => $data['employee_id'] ?? null,
        ], $data['reason']);
    }

    public function setActive(User $user, bool $active, string $reason): void
    {
        $this->change($user, $active ? 'account_activated' : 'account_deactivated', ['is_active' => $active], $reason);
    }

    public function resetPassword(User $user, #[\SensitiveParameter] string $password, string $reason): void
    {
        $this->change($user, 'account_password_reset', ['password' => Hash::make($password)], $reason);
    }

    private function change(User $user, string $action, #[\SensitiveParameter] array $changes, string $reason): void
    {
        DB::transaction(function () use ($user, $action, $changes, $reason) {
            $admins = User::where('role', 'super_admin')->orderBy('id')->lockForUpdate()->get();
            $target = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $before = $this->access($target);
            if (($changes['role'] ?? null) === 'adi_work' && $target->role !== 'adi_work') {
                throw ValidationException::withMessages(['role' => 'Choose a PayrollGO role.']);
            }
            if (array_key_exists('employee_id', $changes)) {
                if ($changes['role'] === 'adi_work' && $changes['employee_id'] !== null
                    && (int) $changes['employee_id'] !== (int) $target->employee_id) {
                    throw ValidationException::withMessages(['employee_id' => 'Choose a PayrollGO role before linking an employee.']);
                }
                $this->checkEmployeeLink($changes['employee_id'], $target);
            }
            $target->forceFill($changes);
            if ($before['role'] === 'super_admin' && $before['is_active']
                && ($target->role !== 'super_admin' || ! $target->is_active)
                && $admins->where('is_active', true)->count() < 2) {
                throw ValidationException::withMessages([
                    array_key_exists('is_active', $changes) ? 'is_active' : 'role' => 'Keep at least one active Super Admin.',
                ]);
            }
            if (! $target->isDirty() && $action !== 'account_password_reset') {
                return;
            }

            $target->auth_version++;
            $target->setRememberToken(null);
            $target->save();
            $this->tokens->revokeForUser($target);
            Audit::record($action, $target, $before, $this->access($target) + ['reason' => $reason]);
        }, 3);
    }

    private function checkEmployeeLink(int|string|null $employeeId, ?User $target = null): void
    {
        if ($employeeId === null) {
            return;
        }

        $employee = Employee::whereKey($employeeId)->lockForUpdate()->first();
        $linkedAccount = User::where('employee_id', $employeeId)->first();
        if (! $employee || ($linkedAccount && ! $linkedAccount->is($target))) {
            throw ValidationException::withMessages(['employee_id' => 'Select an employee who is available to link.']);
        }
    }

    private function access(User $user): array
    {
        return ['role' => $user->role, 'employee_id' => $user->employee_id, 'is_active' => $user->is_active];
    }
}
