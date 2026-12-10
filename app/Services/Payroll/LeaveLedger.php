<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LeaveLedger
{
    public const STATUSES = ['pending', 'approved', 'rejected', 'cancelled'];

    public const FILTERS = [
        'employee_id' => ['nullable', 'integer', 'min:1'],
        'department_id' => ['nullable', 'integer', 'min:1'],
        'year' => ['nullable', 'integer', 'between:1900,2200'],
        'leave_type_id' => ['nullable', 'integer', 'min:1'],
        'status' => ['nullable', 'in:pending,approved,rejected,cancelled'],
        'page' => WorkforceReports::PAGE_RULE,
    ];

    public static function personal(User $actor): bool
    {
        return $actor->is_active && $actor->employee_id && isset(UserAccounts::ROLES[$actor->role]);
    }

    private function scopedFilters(User $actor, array $filters): array
    {
        if (! Access::allows($actor, 'leave_read')) {
            abort_unless(self::personal($actor)
                && (! isset($filters['employee_id']) || (int) $filters['employee_id'] === (int) $actor->employee_id)
                && ! isset($filters['department_id']), 403);
            $filters['employee_id'] = $actor->employee_id;
        }

        $filters['year'] ??= today()->year;

        return $filters;
    }

    public function requests(User $actor, array $filters): Builder
    {
        $filters = $this->scopedFilters($actor, $filters);

        return LeaveRequest::query()
            ->whereBetween('starts_on', [$filters['year'].'-01-01', $filters['year'].'-12-31'])
            ->when($filters['employee_id'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->whereHas('employee', fn ($employee) => $employee->where('department_id', $id)))
            ->when($filters['leave_type_id'] ?? null, fn ($q, $id) => $q->where('leave_type_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status));
    }

    public function balances(User $actor, array $filters): \Illuminate\Database\Query\Builder
    {
        $filters = $this->scopedFilters($actor, $filters);
        $year = $filters['year'];
        $used = LeaveRequest::query()->select('employee_id', 'leave_type_id')
            ->selectRaw('SUM(days) AS used_days')->where('status', 'approved')
            ->whereBetween('starts_on', [$year.'-01-01', $year.'-12-31'])->groupBy('employee_id', 'leave_type_id');

        return DB::table('leave_entitlements as allocation')
            ->join('leave_types', 'leave_types.id', '=', 'allocation.leave_type_id')
            ->join('employees', 'employees.id', '=', 'allocation.employee_id')
            ->leftJoinSub($used, 'used', function ($join) {
                $join->on('allocation.employee_id', '=', 'used.employee_id')
                    ->on('allocation.leave_type_id', '=', 'used.leave_type_id');
            })
            ->where('allocation.year', $year)
            ->when($filters['employee_id'] ?? null, fn ($q, $id) => $q->where('allocation.employee_id', $id))
            ->when($filters['department_id'] ?? null, fn ($q, $id) => $q->where('employees.department_id', $id))
            ->when($filters['leave_type_id'] ?? null, fn ($q, $id) => $q->where('allocation.leave_type_id', $id))
            ->orderBy('allocation.employee_id')->orderBy('allocation.leave_type_id')
            ->select('allocation.employee_id', 'allocation.leave_type_id', 'allocation.year', 'allocation.days as entitled_days',
                'employees.first_name', 'employees.last_name', 'leave_types.name as leave_type')
            ->selectRaw('COALESCE(used.used_days, 0) AS used_days, allocation.days - COALESCE(used.used_days, 0) AS remaining_days');
    }

    public function summary(User $actor, array $filters): array
    {
        $totals = array_fill_keys(self::STATUSES, ['requests' => 0, 'days' => 0]);
        foreach ($this->requests($actor, $filters)->select('status')->selectRaw('COUNT(*) AS requests, SUM(days) AS days')->groupBy('status')->get() as $row) {
            $totals[$row->status] = ['requests' => (int) $row->requests, 'days' => (int) $row->days];
        }

        return $totals;
    }

    public function saveType(User $actor, ?LeaveType $type, array $data): LeaveType
    {
        abort_unless(Access::allows($actor, 'settings'), 403);

        return DB::transaction(function () use ($actor, $type, $data) {
            $type = $type ? LeaveType::lockForUpdate()->findOrFail($type->id) : new LeaveType;
            $before = $type->only(['name', 'day_count', 'is_active']);
            $type->fill($data)->save();
            Audit::record('leave_type_saved', $type, $before, $type->only(['name', 'day_count', 'is_active']), $actor->id);

            return $type;
        }, 3);
    }

    public function allocate(User $actor, Employee $employee, LeaveType $type, int $year, int $days): void
    {
        abort_unless(Access::allows($actor, 'settings'), 403);
        DB::transaction(function () use ($actor, $employee, $type, $year, $days) {
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            $key = ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => $year];
            $previous = DB::table('leave_entitlements')->where($key)->value('days');
            if ($days < $this->usedDays($employee, $type->id, $year)) {
                throw ValidationException::withMessages(['days' => 'Entitlement cannot be lower than already approved leave.']);
            }
            DB::table('leave_entitlements')->updateOrInsert($key, ['days' => $days]);
            Audit::record('leave_entitlement_saved', $employee, ['days' => $previous], $key + ['days' => $days], $actor->id);
        }, 3);
    }

    public function submit(User $actor, array $data): LeaveRequest
    {
        abort_unless(self::personal($actor), 403);
        $start = CarbonImmutable::parse($data['starts_on']);
        $end = CarbonImmutable::parse($data['ends_on']);
        if ($start->year !== $end->year) {
            throw ValidationException::withMessages(['ends_on' => 'Submit separate requests for each entitlement year.']);
        }

        return DB::transaction(function () use ($actor, $data, $start, $end) {
            $employee = Employee::lockForUpdate()->findOrFail($actor->employee_id);
            abort_unless($employee->is_active, 403);
            $type = LeaveType::lockForUpdate()->findOrFail($data['leave_type_id']);
            if (! $type->is_active) {
                throw ValidationException::withMessages(['leave_type_id' => 'Select an active leave type.']);
            }
            $days = $type->day_count === 'weekdays'
                ? (int) $start->diffInWeekdays($end->addDay())
                : (int) $start->diffInDays($end) + 1;
            if ($days < 1 || $this->overlaps($employee, $data['starts_on'], $data['ends_on'])) {
                throw ValidationException::withMessages(['starts_on' => 'Choose dates with eligible days and no overlapping pending or approved leave.']);
            }
            $this->requireBalance($employee, $type->id, $start->year, $days);
            $leave = $employee->leaveRequests()->create([
                'leave_type_id' => $type->id, 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'],
                'reason' => $data['reason'], 'days' => $days, 'status' => 'pending',
            ]);
            Audit::record('leave_submitted', $leave, after: ['status' => 'pending', 'days' => $days], actorId: $actor->id);

            return $leave;
        }, 3);
    }

    public function changeStatus(User $actor, LeaveRequest $leave, string $status, string $reason): void
    {
        abort_unless(in_array($status, ['approved', 'rejected', 'cancelled'], true), 422);
        DB::transaction(function () use ($actor, $leave, $status, $reason) {
            $employee = Employee::lockForUpdate()->findOrFail($leave->employee_id);
            $leave = LeaveRequest::lockForUpdate()->findOrFail($leave->id);
            $owner = self::personal($actor) && (int) $actor->employee_id === (int) $employee->id;
            $decider = Access::allows($actor, 'leave_decide');
            abort_unless($status === 'cancelled' ? ($decider || $owner) : ($decider && ! $owner), 403);
            $previous = $leave->status;
            if ($previous !== 'pending' && ! ($previous === 'approved' && $status === 'cancelled' && $decider)) {
                throw ValidationException::withMessages(['status' => 'This request cannot change to the selected status.']);
            }
            if ($status === 'approved') {
                $this->requireBalance($employee, $leave->leave_type_id, $leave->starts_on->year, $leave->days);
            }
            $leave->update(['status' => $status, 'decision_reason' => $reason, 'decided_by' => $actor->id, 'decided_at' => now()]);
            Audit::record('leave_'.$status, $leave, ['status' => $previous], ['status' => $status, 'reason' => $reason], $actor->id);
        }, 3);
    }

    private function overlaps(Employee $employee, string $start, string $end): bool
    {
        return $employee->leaveRequests()->whereIn('status', ['pending', 'approved'])
            ->where('starts_on', '<=', $end)->where('ends_on', '>=', $start)->exists();
    }

    private function usedDays(Employee $employee, int $typeId, int $year): int
    {
        return (int) $employee->leaveRequests()->where('leave_type_id', $typeId)->where('status', 'approved')
            ->whereBetween('starts_on', [$year.'-01-01', $year.'-12-31'])->sum('days');
    }

    private function requireBalance(Employee $employee, int $typeId, int $year, int $days): void
    {
        $entitlement = DB::table('leave_entitlements')->where([
            'employee_id' => $employee->id, 'leave_type_id' => $typeId, 'year' => $year,
        ])->value('days');
        if ((int) $entitlement - $this->usedDays($employee, $typeId, $year) < $days) {
            throw ValidationException::withMessages(['leave_type_id' => 'This employee does not have enough available days in the selected entitlement year.']);
        }
    }
}
