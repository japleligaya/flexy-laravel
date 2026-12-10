<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use App\Services\Payroll\PayrollAuditReport;
use App\Services\Payroll\PayrollWorkflow;
use Illuminate\Http\Request;

final class PayrollAuditReportController extends Controller
{
    public function index(Request $request, PayrollPeriod $payrollPeriod, PayrollAuditReport $audit)
    {
        $filters = $request->validate(PayrollAuditReport::FILTERS + [
            'action' => ['nullable', 'string', 'max:80'], 'event_page' => ['sometimes', 'integer', 'between:1,10000'],
        ]);

        return view('reports.payroll-audit', [
            'period' => $payrollPeriod, 'filters' => $filters, 'report' => $audit->report($payrollPeriod, $filters),
            'employees' => Employee::whereIn('id', $payrollPeriod->entries()->select('employee_id'))->orderBy('last_name')->get(),
            'events' => $audit->events($payrollPeriod, $filters['employee_id'] ?? null, $filters['action'] ?? null)
                ->simplePaginate(20, ['*'], 'event_page')->withQueryString(),
        ]);
    }

    public function entry(PayrollPeriod $payrollPeriod, PayrollEntry $payrollEntry, PayrollAuditReport $audit, PayrollWorkflow $workflow)
    {
        abort_unless((int) $payrollEntry->payroll_period_id === (int) $payrollPeriod->id, 404);

        return view('reports.payroll-calculation', ['period' => $payrollPeriod, 'record' => $audit->check($payrollEntry, $workflow)]);
    }
}
