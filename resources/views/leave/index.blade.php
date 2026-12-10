@extends('layouts.app')
@section('title', 'Leave | PayrollGO')
@section('page-title', 'Leave')
@section('content')
<div class="container-fluid pro-page">
    <div class="pro-page-heading">
        <h1>{{ $staff ? 'Leave management' : 'My leave' }}</h1>
        @can('settings')<a class="btn btn-outline-primary" href="{{ route('leave.setup') }}">Configure leave</a>@endcan
    </div>
    @if ($personal)
        <section class="card p-3">
            <h2 class="h5">Request leave</h2>
            <form method="POST" action="{{ route('leave.submit') }}" class="row g-3">@csrf
                <div class="col-md"><label class="form-label" for="request-type">Leave type</label>
                    <select class="form-select" id="request-type" name="leave_type_id" required>
                        <option value="">Select leave type</option>
                        @foreach ($leaveTypes->where('is_active', true) as $type)<option value="{{ $type->id }}" @selected(old('leave_type_id') == $type->id)>{{ $type->name }}</option>@endforeach
                    </select>
                </div>
                <div class="col-sm-6 col-md"><label for="request-start" class="form-label">Start date</label><input class="form-control" type="date" id="request-start" name="starts_on" value="{{ old('starts_on') }}" required></div>
                <div class="col-sm-6 col-md"><label for="request-end" class="form-label">End date</label><input class="form-control" type="date" id="request-end" name="ends_on" value="{{ old('ends_on') }}" required></div>
                <div class="col-12"><label for="request-reason" class="form-label">Reason</label><textarea class="form-control" id="request-reason" name="reason" maxlength="500" rows="2" required>{{ old('reason') }}</textarea></div>
                <div class="col-12"><button class="btn btn-primary">Submit request</button></div>
            </form>
        </section>
    @endif
    <section class="card p-3">
        <h2 class="h5">Filters</h2>
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-sm-auto"><label class="form-label" for="leave-year">Year</label><input class="form-control" type="number" id="leave-year" name="year" min="1900" max="2200" value="{{ $filters['year'] ?? today()->year }}" required></div>
            @if ($staff)
                <div class="col-sm-auto"><label class="form-label" for="leave-employee">Employee</label><select class="form-select" id="leave-employee" name="employee_id"><option value="">All employees</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected(($filters['employee_id'] ?? null) == $employee->id)>{{ $employee->full_name }} ({{ $employee->employee_number }})</option>@endforeach</select></div>
                <div class="col-sm-auto"><label class="form-label" for="leave-department">Department</label><select class="form-select" id="leave-department" name="department_id"><option value="">All departments</option>@foreach ($departments as $department)<option value="{{ $department->id }}" @selected(($filters['department_id'] ?? null) == $department->id)>{{ $department->name }}</option>@endforeach</select></div>
            @endif
            <div class="col-sm-auto"><label class="form-label" for="leave-type-filter">Type</label><select class="form-select" id="leave-type-filter" name="leave_type_id"><option value="">All types</option>@foreach ($leaveTypes as $type)<option value="{{ $type->id }}" @selected(($filters['leave_type_id'] ?? null) == $type->id)>{{ $type->name }}</option>@endforeach</select></div>
            <div class="col-sm-auto"><label class="form-label" for="leave-status">Request status</label><select class="form-select" id="leave-status" name="status"><option value="">All statuses</option>@foreach (array_keys($summary) as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
            <div class="col-auto"><button class="btn btn-outline-primary">Apply filters</button></div>
        </form>
    </section>
    <section class="card p-3">
        <h2 class="h5">Leave balances</h2>
        <p>Only approved requests use the annual entitlement.</p>
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr>@if ($staff)<th>Employee</th>@endif<th>Type</th><th>Entitled</th><th>Used</th><th>Remaining</th></tr></thead>
            <tbody>@forelse ($balances as $balance)
                <tr>@if ($staff)<td>{{ trim($balance->first_name.' '.$balance->last_name) }}</td>@endif<td>{{ $balance->leave_type }}</td><td>{{ $balance->entitled_days }}</td><td>{{ $balance->used_days }}</td><td>{{ $balance->remaining_days }}</td></tr>
            @empty<tr><td colspan="{{ $staff ? 5 : 4 }}">No entitlements match these filters.</td></tr>@endforelse</tbody>
        </table></div>
        @if ($balances->hasPages())<div class="mt-3">{{ $balances->links() }}</div>@endif
    </section>
    <section class="card p-3">
        <h2 class="h5">Request history</h2>
        <dl class="d-flex flex-wrap gap-4">
            @foreach ($summary as $status => $totals)<div><dt>{{ ucfirst($status) }}</dt><dd>{{ $totals['requests'] }} requests · {{ $totals['days'] }} days</dd></div>@endforeach
        </dl>
        @forelse ($requests as $record)
            @php
                $owner = $personal && (int) auth()->user()->employee_id === (int) $record->employee_id;
                $decide = auth()->user()->can('leave_decide');
                $canDecide = $record->status === 'pending' && $decide && ! $owner;
                $canCancel = ($record->status === 'pending' && ($owner || $decide)) || ($record->status === 'approved' && $decide);
            @endphp
            <article class="border-top py-3">
                <h3 class="h6">{{ $record->leaveType->name }} · {{ ucfirst($record->status) }} @if ($staff) · {{ $record->employee->full_name }} @endif</h3>
                <p class="mb-1">{{ $record->starts_on->toDateString() }} to {{ $record->ends_on->toDateString() }} · {{ $record->days }} days</p>
                <p class="mb-1">{{ $record->reason }}</p>
                @if ($record->decided_at)<p class="text-muted mb-1">{{ $record->decided_at->toDateString() }} · {{ $record->decision_reason }}</p>@endif
                @if ($canDecide || $canCancel)
                    <form class="row g-2 align-items-end mt-1" method="POST" action="{{ route('leave.transition', $record) }}">@csrf @method('PATCH')
                        <div class="col-sm"><label class="form-label" for="decision-{{ $record->id }}">Reason for decision</label><input class="form-control" id="decision-{{ $record->id }}" name="reason" maxlength="500" required></div>
                        <div class="col-sm-auto d-flex flex-wrap gap-2">
                            @if ($canDecide)<button class="btn btn-outline-primary" name="status" value="approved">Approve</button><button class="btn btn-outline-danger" name="status" value="rejected">Reject</button>@endif
                            @if ($canCancel)<button class="btn btn-outline-secondary" name="status" value="cancelled">Cancel request</button>@endif
                        </div>
                    </form>
                @endif
            </article>
        @empty<p class="mb-0">No requests match these filters.</p>@endforelse
        @if ($requests->hasPages()){{ $requests->links() }}@endif
    </section>
</div>
@endsection
