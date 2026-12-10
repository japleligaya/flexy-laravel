@extends('layouts.app')
@section('title', 'Employee summary | PayrollGO')
@section('page-title', 'Employees')
@section('content')
<div class="container-fluid pro-page">
    <a href="{{ route('employees.index') }}">Back to employee directory</a>
    <h1 class="h3 mt-3">Employee summary</h1>
    <section class="card p-3">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-sm-auto">
                <label for="department-id" class="form-label">Department</label>
                <select id="department-id" name="department_id" class="form-select">
                    <option value="">All departments</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected($report['department_id'] === $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto"><button class="btn btn-primary">Apply filter</button></div>
        </form>
        <dl class="d-flex flex-wrap gap-4 mt-4 mb-0">
            <div><dt>Total employees</dt><dd>{{ $report['total'] }}</dd></div>
            <div><dt>Active</dt><dd>{{ $report['active'] }}</dd></div>
            <div><dt>Inactive</dt><dd>{{ $report['inactive'] }}</dd></div>
        </dl>
    </section>
</div>
@endsection
