<?php

namespace App\Services\Payroll;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkforceReports
{
    public const SCOPE_RULES = [
        'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
        'department_id' => ['nullable', 'integer', 'exists:departments,id'],
    ];

    public const PAGE_RULE = ['sometimes', 'integer', 'between:1,10000'];

    public const ATTENDANCE_RULES = self::SCOPE_RULES + [
        'starts_on' => ['required', 'date_format:Y-m-d'],
        'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        'status' => ['nullable', 'in:late,absent,present,leave,untimed'],
        'page' => self::PAGE_RULE,
    ];

    public function attendance(array $filters): array
    {
        $start = CarbonImmutable::parse($filters['starts_on']);
        $end = CarbonImmutable::parse($filters['ends_on']);
        if ($start->diffInDays($end) >= 93) {
            throw ValidationException::withMessages(['ends_on' => 'Choose a range of 93 days or fewer.']);
        }
        $rule = DB::table('attendance_reporting_rules')->find(1);
        $counts = ['present' => 0, 'absent' => 0, 'leave' => 0, 'late' => 0, 'untimed' => 0];
        $query = AttendanceRecord::query()->join('employees', 'employees.id', '=', 'attendance_records.employee_id')
            ->whereBetween('work_date', [$filters['starts_on'], $filters['ends_on']])
            ->when($filters['employee_id'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->where('employees.department_id', $id))
            ->orderByDesc('work_date')->orderByDesc('attendance_records.id')
            ->select('attendance_records.id', 'employee_id', 'work_date', 'status', 'time_in', 'first_name', 'last_name');
        $page = (int) ($filters['page'] ?? 1);
        $offset = ($page - 1) * 25;
        $matches = 0;
        $rows = [];
        foreach ($query->cursor() as $record) {
            $counts[$record->status]++;
            $day = $record->work_date->toDateString();
            $late = $rule && $record->status === 'present' && $record->time_in
                && CarbonImmutable::parse($record->time_in)->greaterThan(CarbonImmutable::parse($day.' '.$rule->starts_at)->addMinutes($rule->grace_minutes));
            $untimed = $record->status === 'present' && ! $record->time_in;
            $counts['late'] += (int) $late;
            $counts['untimed'] += (int) $untimed;
            $status = $filters['status'] ?? null;
            if ($status !== null && $status !== $record->status && ! ($status === 'late' && $late) && ! ($status === 'untimed' && $untimed)) {
                continue;
            }
            if ($matches++ >= $offset && count($rows) < 25) {
                $rows[] = [
                    'employee_id' => (string) $record->employee_id, 'employee' => trim($record->first_name.' '.$record->last_name),
                    'work_date' => $day, 'status' => $record->status, 'time_in' => $record->time_in,
                    'late' => $rule && ! $untimed && $record->status === 'present' ? (bool) $late : null,
                ];
            }
        }

        return [
            'rule' => $rule ? ['starts_at' => substr($rule->starts_at, 0, 5), 'grace_minutes' => (int) $rule->grace_minutes] : null,
            'summary' => $counts, 'records' => $rows, 'page' => $page, 'has_more' => $matches > $offset + 25,
        ];
    }

    public function employees(?int $departmentId): array
    {
        $query = Employee::query()->when($departmentId, fn ($q) => $q->where('department_id', $departmentId));
        $active = (clone $query)->where('is_active', true)->count();
        $inactive = (clone $query)->where('is_active', false)->count();

        return ['department_id' => $departmentId, 'total' => $active + $inactive, 'active' => $active, 'inactive' => $inactive];
    }
}
