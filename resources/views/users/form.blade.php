@extends('layouts.app')

@section('title', ($account->exists ? 'Manage account' : 'Create account').' - PayrollGO')
@section('page-title', 'Users')

@section('content')
<div class="container-fluid pro-page">
    <a class="d-inline-block mb-3" href="{{ route('users.index') }}">Back to User Management</a>
    <h1 class="h3">{{ $account->exists ? $account->name : 'Create account' }}</h1>
    @if ($account->exists)
        <p class="text-muted">{{ $account->email }} · {{ $account->is_active ? 'Active' : 'Inactive' }}</p>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
            <section class="card p-3">
                <h2 class="h5">{{ $account->exists ? 'Role and employee link' : 'Account details' }}</h2>
                <form method="POST" action="{{ $account->exists ? route('users.update', $account) : route('users.store') }}" data-pro-submit-lock>
                    @csrf
                    @if ($account->exists)
                        @method('PATCH')
                    @else
                        <div class="mb-3">
                            <label class="form-label" for="account-name">Name</label>
                            <input id="account-name" name="name" class="form-control" value="{{ old('name') }}" required maxlength="255" autocomplete="off">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="account-email">Sign-in email</label>
                            <input id="account-email" type="email" name="email" class="form-control" value="{{ old('email') }}" required maxlength="255" autocomplete="off">
                        </div>
                    @endif
                    <div class="mb-3">
                        <label class="form-label" for="account-role">Role</label>
                        <select id="account-role" name="role" class="form-select" required>
                            @foreach ($roles as $key => $label)
                                <option value="{{ $key }}" @selected(old('role', $account->role) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="account-employee">Employee link</label>
                        <select id="account-employee" name="employee_id" class="form-select" aria-describedby="employee-link-help">
                            <option value="">Unlinked</option>
                            @foreach ($employees as $employee)
                                <option value="{{ $employee->id }}" @selected((string) old('employee_id', $account->employee_id) === (string) $employee->id)>{{ $employee->full_name }} ({{ $employee->employee_number }})</option>
                            @endforeach
                        </select>
                        <div class="form-text" id="employee-link-help">Link an employee to give their account access to their own finalized payslips.</div>
                    </div>
                    @if ($account->exists)
                        <div class="mb-3">
                            <label class="form-label" for="access-reason">Reason for access change</label>
                            <input id="access-reason" name="reason" class="form-control" required minlength="10" maxlength="500">
                        </div>
                    @else
                        @include('users.password-fields', ['passwordPrefix' => 'initial'])
                    @endif
                    <button class="btn btn-primary" type="submit">{{ $account->exists ? 'Save access' : 'Create account' }}</button>
                </form>
            </section>
        </div>

        @if ($account->exists)
            <div class="col-lg-5">
                <section class="card p-3 mb-3">
                    <h2 class="h5">Reset password</h2>
                    <p class="text-muted">Set a new password and share it privately with the account holder. This ends their existing sessions and revokes integration tokens.</p>
                    <form method="POST" action="{{ route('users.password', $account) }}" data-pro-submit-lock>
                        @csrf
                        @method('PATCH')
                        @include('users.password-fields', ['passwordPrefix' => 'reset'])
                        <div class="mb-3">
                            <label class="form-label" for="reset-reason">Reason for reset</label>
                            <input id="reset-reason" name="reason" class="form-control" required minlength="10" maxlength="500">
                        </div>
                        <button class="btn btn-outline-primary" type="submit">Reset password</button>
                    </form>
                </section>

                <section class="card p-3">
                    <h2 class="h5">Account status</h2>
                    <p class="text-muted">{{ $account->is_active ? 'Deactivation blocks sign-in and revokes integration tokens.' : 'Activation lets the user sign in again.' }}</p>
                    <form method="POST" action="{{ route('users.status', $account) }}" data-pro-submit-lock>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="is_active" value="{{ $account->is_active ? '0' : '1' }}">
                        <div class="mb-3">
                            <label class="form-label" for="status-reason">Reason for status change</label>
                            <input id="status-reason" name="reason" class="form-control" required minlength="10" maxlength="500">
                        </div>
                        <button class="btn {{ $account->is_active ? 'btn-outline-danger' : 'btn-outline-primary' }}" type="submit">{{ $account->is_active ? 'Deactivate account' : 'Activate account' }}</button>
                    </form>
                </section>
            </div>
        @endif
    </div>
</div>
@endsection
