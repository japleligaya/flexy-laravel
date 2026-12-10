@extends('layouts.app')
@section('title', 'Attendance summary | PayrollGO')
@section('page-title', 'Attendance')
@section('content')
<div class="container-fluid pro-page">
    <a href="{{ route('attendance.index') }}">Back to daily attendance</a>
    <h1 class="h3 mt-3">Attendance summary</h1>
    <p>Absences come from recorded absences. Present records without a time in are shown separately.</p>
    <section class="card p-3">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-sm-6 col-xl"><label class="form-label" for="starts-on">From</label><input class="form-control" id="starts-on" type="date" name="starts_on" value="{{ $filters['starts_on'] }}" required></div>
            <div class="col-sm-6 col-xl"><label class="form-label" for="ends-on">To</label><input class="form-control" id="ends-on" type="date" name="ends_on" value="{{ $filters['ends_on'] }}" required></div>
            <div class="col-sm-6 col-xl"><label class="form-label" for="summary-employee">Employee</label><select class="form-select" id="summary-employee" name="employee_id"><option value="">All employees</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}" @selected(($filters['employee_id'] ?? null) == $employee->id)>{{ $employee->full_name }} ({{ $employee->employee_number }})</option>@endforeach</select></div>
            <div class="col-sm-6 col-xl"><label class="form-label" for="summary-department">Department</label><select class="form-select" id="summary-department" name="department_id"><option value="">All departments</option>@foreach ($departments as $department)<option value="{{ $department->id }}" @selected(($filters['department_id'] ?? null) == $department->id)>{{ $department->name }}</option>@endforeach</select></div>
            <div class="col-sm-6 col-xl"><label class="form-label" for="summary-status">Record filter</label><select class="form-select" id="summary-status" name="status"><option value="">All records</option>@foreach (['late'=>'Late', 'absent'=>'Absent', 'present'=>'Present', 'leave'=>'On leave', 'untimed'=>'Missing time in'] as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-auto"><button class="btn btn-primary">Apply filters</button></div>
        </form>
    </section>
    <p>{{ $report['rule'] ? 'Late after '.$report['rule']['starts_at'].' plus '.$report['rule']['grace_minutes'].' minutes of grace.' : 'Lateness is unclassified until a Super Admin sets the reporting rule.' }}</p>
    <dl class="d-flex flex-wrap gap-4">
        @foreach (['present'=>'Present', 'late'=>'Late (of present)', 'absent'=>'Absent', 'leave'=>'On leave', 'untimed'=>'Missing time in'] as $key => $label)
            <div><dt>{{ $label }}</dt><dd>{{ $key === 'late' && ! $report['rule'] ? 'Unclassified' : $report['summary'][$key] }}</dd></div>
        @endforeach
    </dl>
    <div class="card table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Date</th><th>Employee</th><th>Status</th><th>Time in</th></tr></thead>
            <tbody>@forelse ($report['records'] as $row)
                <tr><td>{{ $row['work_date'] }}</td><td>{{ $row['employee'] }}</td><td>{{ $row['late'] ? 'Late' : ucfirst($row['status']) }}</td><td>{{ $row['time_in'] ?? '—' }}</td></tr>
            @empty<tr><td colspan="4">No attendance records match.</td></tr>@endforelse</tbody>
        </table>
    </div>
    <nav class="d-flex gap-3 mb-3" aria-label="Attendance pages">
        @if ($report['page'] > 1)<a href="{{ request()->fullUrlWithQuery(['page' => $report['page'] - 1]) }}">Previous</a>@endif
        @if ($report['has_more'])<a href="{{ request()->fullUrlWithQuery(['page' => $report['page'] + 1]) }}">Next</a>@endif
    </nav>
    @can('settings')
        <section class="card p-3">
            <h2 class="h5">Lateness rule</h2>
            <p>This report applies the current rule to the selected dates using the clock times recorded in PayrollGO.</p>
            <form class="row g-3 align-items-end" method="POST" action="{{ route('attendance.reporting-rule') }}">@csrf
                <div class="col-sm-auto"><label for="starts-at" class="form-label">Work starts at</label><input id="starts-at" name="starts_at" class="form-control" type="time" value="{{ old('starts_at', $report['rule']['starts_at'] ?? '') }}" required></div>
                <div class="col-sm-auto"><label for="grace-minutes" class="form-label">Grace minutes</label><input id="grace-minutes" name="grace_minutes" class="form-control" type="number" min="0" max="180" value="{{ old('grace_minutes', $report['rule']['grace_minutes'] ?? 0) }}" required></div>
                <div class="col-auto"><button class="btn btn-outline-primary">Save rule</button></div>
            </form>
        </section>
    @endcan
</div>
@endsection
