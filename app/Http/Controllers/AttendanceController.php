<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Services\Payroll\PayInputChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function index(Request $request): View
    {
        return view('attendance.index', [
            'records' => AttendanceRecord::with('employee')
                ->when($request->filled('date'), fn ($q) => $q->whereDate('work_date', $request->input('date')))
                ->latest('work_date')->latest('id')->paginate(15)->withQueryString(),
            'employees' => Employee::where('is_active', true)->orderBy('last_name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(AttendanceRecord::rules());
        DB::transaction(function () use ($data) {
            $employee = Employee::whereKey($data['employee_id'])->lockForUpdate()->first();
            if (! $employee?->is_active) {
                throw ValidationException::withMessages(['employee_id' => 'Select an active employee.']);
            }
            if (PayInputChanges::attendanceExists($employee, $data['work_date'])) {
                throw ValidationException::withMessages(['work_date' => 'Attendance already recorded for this employee and date.']);
            }
            PayInputChanges::createAttendance($data);
        }, 3);

        return back()->with('success', 'Attendance saved. This does not automatically change payroll amounts.');
    }

    public function destroy(AttendanceRecord $attendanceRecord): RedirectResponse
    {
        return DB::transaction(function () use ($attendanceRecord) {
            $record = AttendanceRecord::whereKey($attendanceRecord->getKey())->lockForUpdate()->firstOrFail();
            if (! PayInputChanges::canDeleteAttendance($record)) {
                return back()->with('error', 'Approved attendance cannot be deleted.');
            }
            $record->delete();

            return back()->with('success', 'Attendance record removed.');
        }, 3);
    }

    public function approve(Request $request, AttendanceRecord $attendanceRecord): RedirectResponse
    {
        $data = $request->validate(PayInputChanges::attendanceRules($attendanceRecord));
        PayInputChanges::approveAttendance($attendanceRecord, $data, auth()->id());

        return back()->with('success', 'Explicit OT / leave approval saved. Recalculate affected drafts.');
    }
}
