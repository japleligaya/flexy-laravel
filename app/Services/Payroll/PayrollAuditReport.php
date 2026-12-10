<?php

namespace App\Services\Payroll;

use App\Models\PayrollEntry;
use App\Models\PayrollPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PayrollAuditReport
{
    public const MONEY = ['base_pay_cents', 'overtime_pay_cents', 'allowances_cents', 'deductions_cents', 'gross_cents', 'net_cents'];

    public const ISSUES = ['missing_calculation', 'missing_snapshot', 'calculation_exceptions', 'total_mismatch', 'not_reviewed', 'negative_net'];

    public const FILTERS = [
        'employee_id' => WorkforceReports::SCOPE_RULES['employee_id'],
        'issue' => ['nullable', 'in:flagged,missing_calculation,missing_snapshot,calculation_exceptions,total_mismatch,not_reviewed,negative_net'],
        'page' => WorkforceReports::PAGE_RULE,
    ];

    public function __construct(private PayrollEngine $engine) {}

    public function report(PayrollPeriod $period, array $filters): array
    {
        $entries = $period->entries()->with('employee:id,first_name,last_name')
            ->when($filters['employee_id'] ?? null, fn ($query, $id) => $query->where('employee_id', $id));
        $page = (int) ($filters['page'] ?? 1);
        $offset = ($page - 1) * 25;
        $totals = array_fill_keys(self::MONEY, 0);
        $issues = array_fill_keys(self::ISSUES, 0);
        $rows = [];
        $count = $flagged = $matches = 0;
        foreach ($entries->lazyById(100) as $entry) {
            $row = $this->entry($entry, $period);
            $count++;
            $flagged += (int) ($row['issues'] !== []);
            foreach ($row['totals'] as $key => $amount) {
                $totals[$key] += $amount;
            }
            foreach ($row['issues'] as $issue) {
                $issues[$issue]++;
            }
            $filter = $filters['issue'] ?? null;
            if ($filter && ($filter === 'flagged' ? $row['issues'] === [] : ! in_array($filter, $row['issues'], true))) {
                continue;
            }
            if ($matches++ >= $offset && count($rows) < 25) {
                $rows[] = $row;
            }
        }
        $missing = ! $period->correction_of && in_array($period->status, ['draft', 'review', 'approved'], true)
            ? $this->engine->employeeQuery($period)
                ->when($filters['employee_id'] ?? null, fn ($query, $id) => $query->whereKey($id))
                ->whereNotIn('id', $period->entries()->select('employee_id'))->count()
            : null;

        return [
            'period_id' => (string) $period->id, 'status' => $period->status, 'entry_count' => $count, 'flagged_count' => $flagged,
            'missing_entry_count' => $missing,
            'totals' => $totals, 'issues' => $issues, 'records' => $rows, 'page' => $page, 'has_more' => $matches > $offset + 25,
        ];
    }

    public function check(PayrollEntry $entry, PayrollWorkflow $workflow): array
    {
        $period = $entry->payrollPeriod;
        $recorded = $entry->snapshot['calculation'] ?? $entry->calculation;
        $candidate = in_array($period->status, ['draft', 'review', 'approved'], true)
            && in_array($entry->source, ['engine', 'manual'], true) && isset($recorded['fingerprint'])
            ? $workflow->candidate($entry) : null;

        return $this->entry($entry, $period) + [
            'current_sources_match' => $candidate ? $candidate['fingerprint'] === $recorded['fingerprint'] : null,
            'engine_version' => $recorded['engine_version'] ?? null,
            'lines' => array_map(fn (array $line) => array_intersect_key($line, array_flip(['type', 'label', 'amount_cents', 'earning_date'])), $recorded['lines'] ?? []),
            'exceptions' => $recorded['exceptions'] ?? [],
        ];
    }

    public function events(PayrollPeriod $period, ?int $employeeId, ?string $action): Builder
    {
        $liveEntries = $period->entries()->when($employeeId, fn ($q, $id) => $q->where('employee_id', $id))->select('id');
        $deletedEntries = DB::table('audit_events')->select('subject_id')
            ->where('subject_type', 'PayrollEntry')->where('action', 'deleted');
        $grammar = $deletedEntries->getGrammar();
        // The deleted event preserves the entry's former period and employee.
        $deletedEntries->whereRaw('CAST('.$grammar->wrap('before->payroll_period_id').' AS varchar) = ?', [(string) $period->id])
            ->when($employeeId, fn ($q, $id) => $q->whereRaw('CAST('.$grammar->wrap('before->employee_id').' AS varchar) = ?', [(string) $id]));

        return DB::table('audit_events')->where(function ($query) use ($period, $employeeId, $liveEntries, $deletedEntries) {
            $query->where('subject_type', 'PayrollEntry')->where(fn ($scope) => $scope->whereIn('subject_id', $liveEntries)
                ->orWhereIn('subject_id', $deletedEntries));
            if (! $employeeId) {
                $query->orWhere(fn ($scope) => $scope->where('subject_type', 'PayrollPeriod')->where('subject_id', $period->id));
                foreach (['PayrollCorrection' => 'payroll_corrections', 'PayrollPayment' => 'payroll_payments'] as $type => $table) {
                    $query->orWhere(fn ($scope) => $scope->where('subject_type', $type)
                        ->whereIn('subject_id', DB::table($table)->where('payroll_period_id', $period->id)->select('id')));
                }
            }
        })->when($action, fn ($q, $value) => $q->where('action', $value))->latest('id')
            ->select('id', 'action', 'subject_type', 'subject_id', 'actor_id', 'created_at');
    }

    private function entry(PayrollEntry $entry, PayrollPeriod $period): array
    {
        $stored = [
            'base_pay_cents' => (int) $entry->base_pay_cents, 'overtime_pay_cents' => (int) $entry->overtime_pay_cents,
            'allowances_cents' => (int) $entry->allowances_cents, 'deductions_cents' => (int) $entry->deductions_cents,
            'gross_cents' => $entry->gross_pay_cents, 'net_cents' => $entry->net_pay_cents,
        ];
        $recorded = $entry->snapshot['calculation'] ?? $entry->calculation;
        $recordedTotals = $entry->snapshot['totals'] ?? $recorded['totals'] ?? [];
        $final = in_array($period->status, ['finalized', 'paid'], true);
        $mismatch = false;
        foreach ($stored as $key => $value) {
            if (array_key_exists($key, $recordedTotals) && (int) $recordedTotals[$key] !== $value) {
                $mismatch = true;
            }
        }
        $issues = array_keys(array_filter([
            'missing_calculation' => ! $recorded || array_diff(self::MONEY, array_keys(array_filter($recordedTotals, is_numeric(...)))) !== [],
            'missing_snapshot' => $final && ! $entry->snapshot,
            'calculation_exceptions' => ! empty($recorded['exceptions']),
            'total_mismatch' => $mismatch,
            'not_reviewed' => ! $entry->reviewed_at,
            'negative_net' => $stored['net_cents'] < 0 && ! $period->correction_of,
        ]));

        return [
            'id' => (string) $entry->id, 'employee_id' => (string) $entry->employee_id,
            'employee' => $entry->snapshot['employee']['name'] ?? $entry->employee->full_name,
            'source' => $entry->source, 'snapshot' => (bool) $entry->snapshot, 'reviewed' => (bool) $entry->reviewed_at,
            'totals' => $stored, 'issues' => $issues,
        ];
    }
}
