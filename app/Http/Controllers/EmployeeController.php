<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Services\Payroll\EmployeeChanges;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    public function index(Request $request): View
    {
        $employees = Employee::with('department')
            ->when($request->filled('q'), function ($query) use ($request) {
                $text = '%'.addcslashes((string) $request->input('q'), '%_\\').'%';
                $query->where(function ($q) use ($text) {
                    $q->whereLike('employee_number', $text)
                        ->orWhereLike('first_name', $text)
                        ->orWhereLike('last_name', $text)
                        ->orWhereLike('email', $text);
                });
            })
            ->orderBy('last_name')->orderBy('first_name')->paginate(10)->withQueryString();

        return view('employees.index', ['employees' => $employees]);
    }

    public function create(): View
    {
        return view('employees.form', [
            'employee' => new Employee(['is_active' => true]),
            'departments' => Department::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(Employee::rules());
        DB::transaction(fn () => EmployeeChanges::create(
            EmployeeChanges::profile($data),
            Money::toCents((string) $data['monthly_salary']),
            $data['initial_effective_on'] ?? $data['hired_on'] ?? null,
            $data['initial_basis'] ?? 'monthly',
        ));

        return redirect()->route('employees.index')->with('success', 'Employee created.');
    }

    public function edit(Employee $employee): View
    {
        return view('employees.form', [
            'employee' => $employee,
            'departments' => Department::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Employee $employee): RedirectResponse
    {
        $data = $request->validate(Employee::rules($employee));
        EmployeeChanges::requireUnchangedSalary($employee, (string) $data['monthly_salary']);
        DB::transaction(fn () => $employee->update(EmployeeChanges::profile($data)));

        return redirect()->route('employees.index')->with('success', 'Employee updated.');
    }

    public function destroy(Employee $employee): RedirectResponse
    {
        return DB::transaction(function () use ($employee) {
            $employee = Employee::whereKey($employee->getKey())->lockForUpdate()->firstOrFail();
            if ($message = EmployeeChanges::deletionBlocker($employee)) {
                return back()->with('error', $message);
            }
            $employee->delete();

            return back()->with('success', 'Employee deleted.');
        }, 3);
    }
}
