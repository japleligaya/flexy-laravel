<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\LeaveRequest;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Services\Payroll\Access;
use App\Services\Payroll\LeaveLedger;
use App\Services\Payroll\PayrollAuditReport;
use App\Services\Payroll\PayrollWorkflow;
use App\Services\Payroll\WorkforceReports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;

final class AgentAssistantReportsController extends Controller
{
    public function attendance(Request $request, WorkforceReports $reports): JsonResponse
    {
        abort_unless(Access::allows($request->user(), 'attendance_read'), 403);

        return response()->json($reports->attendance($this->query($request, WorkforceReports::ATTENDANCE_RULES)));
    }

    public function employees(Request $request, WorkforceReports $reports): JsonResponse
    {
        abort_unless(Access::allows($request->user(), 'people'), 403);
        $filter = $this->query($request, ['department_id' => WorkforceReports::SCOPE_RULES['department_id']]);

        return response()->json(['summary' => $reports->employees($filter['department_id'] ?? null)]);
    }

    public function leaveBalances(Request $request, LeaveLedger $leave): JsonResponse
    {
        $filters = $this->query($request, array_diff_key(LeaveLedger::FILTERS, ['status' => true]));
        $rows = $leave->balances($request->user(), $filters)->simplePaginate(25, ['*'], 'page', $filters['page'] ?? 1);
        $rows->through(fn ($row) => [
            'employee_id' => (string) $row->employee_id, 'leave_type_id' => (string) $row->leave_type_id,
            'leave_type' => $row->leave_type, 'year' => (int) $row->year, 'entitled_days' => (int) $row->entitled_days,
            'used_days' => (int) $row->used_days, 'remaining_days' => (int) $row->remaining_days,
        ]);

        return $this->page($rows);
    }

    public function leaveRequests(Request $request, LeaveLedger $leave): JsonResponse
    {
        $filters = $this->query($request, LeaveLedger::FILTERS);
        $rows = $leave->requests($request->user(), $filters)->latest('id')->simplePaginate(25, ['*'], 'page', $filters['page'] ?? 1);
        $rows->through(fn (LeaveRequest $record) => [
            'id' => (string) $record->id, 'employee_id' => (string) $record->employee_id, 'leave_type_id' => (string) $record->leave_type_id,
            'starts_on' => $record->starts_on->toDateString(), 'ends_on' => $record->ends_on->toDateString(),
            'days' => (int) $record->days, 'status' => $record->status,
        ]);

        return $this->page($rows);
    }

    public function leaveSummary(Request $request, LeaveLedger $leave): JsonResponse
    {
        $filters = $this->query($request, array_diff_key(LeaveLedger::FILTERS, ['page' => true]));

        return response()->json(['summary' => $leave->summary($request->user(), $filters)]);
    }

    public function payroll(Request $request, PayrollPeriod $payrollPeriod, PayrollAuditReport $audit): JsonResponse
    {
        abort_unless(Access::allows($request->user(), 'read'), 403);

        return response()->json($audit->report($payrollPeriod, $this->query($request, PayrollAuditReport::FILTERS)));
    }

    public function calculation(Request $request, PayrollPeriod $payrollPeriod, PayrollEntry $payrollEntry, PayrollAuditReport $audit, PayrollWorkflow $workflow): JsonResponse
    {
        abort_unless(Access::allows($request->user(), 'read'), 403);
        $this->query($request, []);
        abort_unless((int) $payrollEntry->payroll_period_id === (int) $payrollPeriod->id, 404);
        $record = $audit->check($payrollEntry, $workflow);
        $record['exception_count'] = count($record['exceptions']);
        unset($record['exceptions']);

        return response()->json(['record' => $record]);
    }

    public function events(Request $request, PayrollPeriod $payrollPeriod, PayrollAuditReport $audit): JsonResponse
    {
        abort_unless(Access::allows($request->user(), 'export'), 403);
        $filters = $this->query($request, ['employee_id' => WorkforceReports::SCOPE_RULES['employee_id'],
            'action' => ['nullable', 'string', 'max:80'], 'page' => WorkforceReports::PAGE_RULE]);

        return $this->page($audit->events($payrollPeriod, $filters['employee_id'] ?? null, $filters['action'] ?? null)
            ->simplePaginate(25, ['*'], 'page', $filters['page'] ?? 1));
    }

    private function query(Request $request, array $rules): array
    {
        abort_if(array_diff_key($request->query(), $rules) !== [], 422);

        return Validator::make($request->query(), $rules)->validate();
    }

    private function page(Paginator $rows): JsonResponse
    {
        return response()->json(['records' => $rows->items(), 'page' => $rows->currentPage(), 'has_more' => $rows->hasMorePages()]);
    }
}
