<?php

namespace App\Http\Controllers;

use App\Models\AttendanceReportingRule;
use App\Models\Department;
use App\Models\Employee;
use App\Services\Payroll\WorkforceReports;
use App\Services\Payroll\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class WorkforceReportController extends Controller
{
    public function attendance(Request $request, WorkforceReports $reports)
    {
        $request->mergeIfMissing(['starts_on' => today()->startOfMonth()->toDateString(), 'ends_on' => today()->toDateString()]);
        $filters = $request->validate(WorkforceReports::ATTENDANCE_RULES);

        return view('attendance.summary', [
            'report' => $reports->attendance($filters), 'filters' => $filters,
            'employees' => Employee::orderBy('last_name')->get(), 'departments' => Department::orderBy('name')->get(),
        ]);
    }

    public function saveAttendanceRule(Request $request)
    {
        $data = $request->validate(['starts_at' => ['required', 'date_format:H:i'], 'grace_minutes' => ['required', 'integer', 'between:0,180']]);
        DB::transaction(function () use ($data) {
            $rule = AttendanceReportingRule::lockForUpdate()->find(1);
            DB::table('attendance_reporting_rules')->upsert([['id' => 1] + $data], ['id'], ['starts_at', 'grace_minutes']);
            Audit::record('attendance_reporting_rule_saved', AttendanceReportingRule::findOrFail(1), $rule?->getAttributes() ?? [], $data);
        }, 3);

        return back()->with('success', 'Attendance reporting rule saved.');
    }

    public function employees(Request $request, WorkforceReports $reports)
    {
        $filter = $request->validate(['department_id' => WorkforceReports::SCOPE_RULES['department_id']]);

        return view('employees.summary', [
            'report' => $reports->employees($filter['department_id'] ?? null),
            'departments' => Department::orderBy('name')->get(),
        ]);
    }
}
