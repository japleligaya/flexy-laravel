<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Payroll\Access;
use App\Services\Payroll\LeaveLedger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class LeaveController extends Controller
{
    public function index(Request $request, LeaveLedger $leave)
    {
        $filters = $request->validate(LeaveLedger::FILTERS + ['balance_page' => ['sometimes', 'integer', 'between:1,10000']]);
        $actor = $request->user();
        $staff = Access::allows($actor, 'leave_read');
        $requests = $leave->requests($actor, $filters)->with(['employee', 'leaveType'])
            ->latest('id')->simplePaginate(20)->withQueryString();

        return view('leave.index', [
            'staff' => $staff, 'personal' => LeaveLedger::personal($actor), 'filters' => $filters,
            'requests' => $requests, 'summary' => $leave->summary($actor, $filters),
            'balances' => $leave->balances($actor, $filters)->simplePaginate(20, ['*'], 'balance_page')->withQueryString(),
            'leaveTypes' => LeaveType::orderBy('name')->get(),
            'employees' => $staff ? Employee::orderBy('last_name')->get() : collect(),
            'departments' => $staff ? Department::orderBy('name')->get() : collect(),
        ]);
    }

    public function setup()
    {
        return view('leave.setup', [
            'leaveTypes' => LeaveType::orderBy('name')->get(), 'employees' => Employee::orderBy('last_name')->get(),
        ]);
    }

    public function saveType(Request $request, LeaveLedger $leave, ?LeaveType $leaveType = null)
    {
        $leave->saveType($request->user(), $leaveType, $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('leave_types')->ignore($leaveType)],
            'day_count' => ['required', 'in:calendar,weekdays'], 'is_active' => ['required', 'boolean'],
        ]));

        return back()->with('success', 'Leave type saved.');
    }

    public function allocate(Request $request, LeaveLedger $leave)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'year' => ['required', 'integer', 'between:1900,2200'], 'days' => ['required', 'integer', 'between:0,366'],
        ]);
        $leave->allocate($request->user(), Employee::findOrFail($data['employee_id']), LeaveType::findOrFail($data['leave_type_id']), $data['year'], $data['days']);

        return back()->with('success', 'Employee entitlement saved.');
    }

    public function submit(Request $request, LeaveLedger $leave)
    {
        $leave->submit($request->user(), $request->validate([
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2200-12-31'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'reason' => ['required', 'string', 'max:500'],
        ]));

        return back()->with('success', 'Leave request submitted.');
    }

    public function transition(Request $request, LeaveRequest $leaveRequest, LeaveLedger $leave)
    {
        $data = $request->validate(['status' => ['required', 'in:approved,rejected,cancelled'], 'reason' => ['required', 'string', 'max:500']]);
        $leave->changeStatus($request->user(), $leaveRequest, $data['status'], $data['reason']);

        return back()->with('success', 'Leave status updated.');
    }
}
