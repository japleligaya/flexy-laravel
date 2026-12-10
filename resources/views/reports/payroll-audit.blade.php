@extends('layouts.app')
@section('title', 'Payroll audit | PayrollGO')
@section('page-title', 'Payroll audit')
@section('content')
<div class="container-fluid pro-page">
    <a href="{{ route('payroll-periods.show', $period) }}">Back to payroll period</a>
    <h1 class="h3 mt-3">Payroll audit report</h1>
    <p>{{ $period->label }} · {{ ucfirst($period->status) }}</p>
    <section class="card p-3">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-sm-auto"><label class="form-label" for="audit-employee">Employee</label><select id="audit-employee" name="employee_id" class="form-select"><option value="">All employees</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected(($filters['employee_id'] ?? null) == $employee->id)>{{ $employee->full_name }}</option>@endforeach</select></div>
            <div class="col-sm-auto"><label class="form-label" for="audit-issue">Discrepancy</label><select id="audit-issue" name="issue" class="form-select"><option value="">All results</option><option value="flagged" @selected(($filters['issue'] ?? null) === 'flagged')>Any discrepancy</option>@foreach (array_keys($report['issues']) as $issue)<option value="{{ $issue }}" @selected(($filters['issue'] ?? null) === $issue)>{{ ucfirst(str_replace('_', ' ', $issue)) }}</option>@endforeach</select></div>
            <div class="col-sm-auto"><label class="form-label" for="audit-action">Audit action (exact)</label><input id="audit-action" name="action" class="form-control" maxlength="80" value="{{ $filters['action'] ?? '' }}"></div>
            <div class="col-auto"><button class="btn btn-outline-primary">Apply filters</button></div>
        </form>
    </section>
    <section class="card p-3">
        <h2 class="h5">Discrepancy summary</h2>
        <dl class="d-flex flex-wrap gap-4">
            <div><dt>Entries</dt><dd>{{ $report['entry_count'] }}</dd></div>
            <div><dt>Flagged entries</dt><dd>{{ $report['flagged_count'] }}</dd></div>
            @if ($report['missing_entry_count'] !== null)<div><dt>Eligible employees without an entry</dt><dd>{{ $report['missing_entry_count'] }}</dd></div>@endif
            <div><dt>Recorded gross pay</dt><dd>{{ \App\Support\Money::input($report['totals']['gross_cents']) }}</dd></div>
            <div><dt>Recorded net pay</dt><dd>{{ \App\Support\Money::input($report['totals']['net_cents']) }}</dd></div>
        </dl>
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Employee</th><th>Flags</th><th>Recorded net</th><th>Calculation</th></tr></thead>
            <tbody>@forelse ($report['records'] as $row)
                <tr><td>{{ $row['employee'] }}</td><td>{{ $row['issues'] ? ucfirst(str_replace('_', ' ', implode(', ', $row['issues']))) : 'No recorded discrepancy' }}</td><td>{{ \App\Support\Money::input($row['totals']['net_cents']) }}</td><td><a href="{{ route('payroll-audit.entry', [$period, $row['id']]) }}">Review calculation</a></td></tr>
            @empty<tr><td colspan="4">No payroll entries match these filters.</td></tr>@endforelse</tbody>
        </table></div>
        <nav class="d-flex gap-3 mt-3" aria-label="Payroll result pages">
            @if ($report['page'] > 1)<a href="{{ request()->fullUrlWithQuery(['page' => $report['page'] - 1]) }}">Previous</a>@endif
            @if ($report['has_more'])<a href="{{ request()->fullUrlWithQuery(['page' => $report['page'] + 1]) }}">Next</a>@endif
        </nav>
    </section>
    <section class="card p-3">
        <h2 class="h5">Audit history</h2>
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>When</th><th>Action</th><th>Record</th><th>Actor</th></tr></thead>
            <tbody>@forelse ($events as $event)
                <tr><td>{{ $event->created_at }}</td><td>{{ $event->action }}</td><td>{{ $event->subject_type }} #{{ $event->subject_id }}</td><td>{{ $event->actor_id ?? 'System' }}</td></tr>
            @empty<tr><td colspan="4">No audit events match these filters.</td></tr>@endforelse</tbody>
        </table></div>
        @if ($events->hasPages())<div class="mt-3">{{ $events->links() }}</div>@endif
    </section>
</div>
@endsection
