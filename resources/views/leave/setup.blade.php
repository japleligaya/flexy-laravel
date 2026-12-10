@extends('layouts.app')
@section('title', 'Configure leave | PayrollGO')
@section('page-title', 'Leave setup')
@section('content')
<div class="container-fluid pro-page">
    <a href="{{ route('leave.index') }}">Back to leave management</a>
    <h1 class="h3 mt-3">Configure leave</h1>
    <div class="row g-3">
        <div class="col-lg-6"><section class="card p-3">
            <h2 class="h5">Leave types</h2>
            <form method="POST" action="{{ route('leave.types.store') }}">@csrf
                @include('leave.type-fields', ['type' => null])
                <button class="btn btn-primary mt-3">Create leave type</button>
            </form>
            @foreach ($leaveTypes as $type)
                <details class="border-top mt-3 pt-3"><summary>{{ $type->name }} · {{ $type->is_active ? 'Active' : 'Inactive' }}</summary>
                    <form class="mt-3" method="POST" action="{{ route('leave.types.update', $type) }}">@csrf @method('PATCH')
                        @include('leave.type-fields', ['type' => $type])
                        <button class="btn btn-outline-primary mt-3">Save leave type</button>
                    </form>
                </details>
            @endforeach
        </section></div>
        <div class="col-lg-6"><section class="card p-3">
            <h2 class="h5">Employee entitlement</h2>
            <p>Set the total whole days for an employee, leave type and year.</p>
            <form method="POST" action="{{ route('leave.allocate') }}" class="row g-3">@csrf
                <div class="col-12"><label class="form-label" for="entitlement-employee">Employee</label><select id="entitlement-employee" class="form-select" name="employee_id" required><option value="">Select an employee</option>@foreach ($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->full_name }} ({{ $employee->employee_number }})</option>@endforeach</select></div>
                <div class="col-12"><label class="form-label" for="entitlement-type">Leave type</label><select id="entitlement-type" class="form-select" name="leave_type_id" required><option value="">Select leave type</option>@foreach ($leaveTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</select></div>
                <div class="col-sm-6"><label class="form-label" for="entitlement-year">Year</label><input id="entitlement-year" class="form-control" name="year" type="number" min="1900" max="2200" value="{{ today()->year }}" required></div>
                <div class="col-sm-6"><label class="form-label" for="entitlement-days">Days</label><input id="entitlement-days" class="form-control" name="days" type="number" min="0" max="366" required></div>
                <div class="col-12"><button class="btn btn-primary">Save entitlement</button></div>
            </form>
        </section></div>
    </div>
</div>
@endsection
