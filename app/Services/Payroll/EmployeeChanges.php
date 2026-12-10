<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class EmployeeChanges
{
    public static function profile(array $data): array
    {
        $attributes = Arr::except($data, ['monthly_salary', 'initial_effective_on', 'initial_basis']);
        if (array_key_exists('is_active', $attributes)) {
            $attributes['is_active'] = $attributes['is_active'] === '1';
        }

        return $attributes;
    }

    public static function create(array $profile, int $salaryCents = 0, ?string $effectiveOn = null, string $basis = 'monthly'): Employee
    {
        $employee = Employee::create($profile + ['monthly_salary_cents' => $salaryCents]);
        if ($effectiveOn && $salaryCents > 0) {
            $employee->salaryRates()->create([
                'effective_on' => $effectiveOn,
                'basis' => $basis,
                'amount_cents' => $salaryCents,
                'reason' => 'Initial rate confirmed with employee creation',
                'created_by' => auth()->id(),
            ]);
        }

        return $employee;
    }

    public static function requireUnchangedSalary(Employee $employee, string $amount): void
    {
        if (Money::toCents($amount) !== (int) $employee->monthly_salary_cents) {
            throw ValidationException::withMessages(['monthly_salary' => 'Use salary rate history to change pay with an effective date. Legacy display cannot change payroll.']);
        }
    }

    public static function deletionBlocker(Employee $employee): ?string
    {
        if ($employee->hasPayrollHistory()) {
            return 'Employee has payroll, attendance, salary-rate or leave records. Set employee to inactive instead.';
        }
        if ($employee->userAccount()->exists()) {
            return 'This employee has a linked user account. Unlink the account in User Management before deleting the employee.';
        }

        return null;
    }
}
