@extends('layouts.app')

@section('title', 'User Management - PayrollGO')
@section('page-title', 'Users')

@section('content')
<div class="container-fluid pro-page">
    <div class="pro-page-heading">
        <h1>User Management</h1>
        <a class="btn btn-primary" href="{{ route('users.create') }}">Create account</a>
    </div>

    <section class="card p-3">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Account</th>
                        <th scope="col" class="d-none d-md-table-cell">Role</th>
                        <th scope="col" class="d-none d-md-table-cell">Employee</th>
                        <th scope="col" class="d-none d-md-table-cell">Status</th>
                        <th scope="col"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $account)
                        @php
                            $role = $roles[$account->role] ?? ($account->role === 'adi_work' ? 'ADI Work' : $account->role);
                            $employee = $account->employee?->full_name ?? 'Unlinked';
                            $status = $account->is_active ? 'Active' : 'Inactive';
                        @endphp
                        <tr>
                            <td>
                                <strong>{{ $account->name }}</strong><br>
                                <span class="text-muted text-break">{{ $account->email }}</span>
                                <div class="d-md-none small mt-1">{{ $role }} · {{ $employee }} · {{ $status }}</div>
                            </td>
                            <td class="d-none d-md-table-cell">{{ $role }}</td>
                            <td class="d-none d-md-table-cell">{{ $employee }}</td>
                            <td class="d-none d-md-table-cell"><span class="badge {{ $account->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $status }}</span></td>
                            <td><a class="btn btn-sm btn-outline-primary" href="{{ route('users.edit', $account) }}" aria-label="Manage {{ $account->email }}">Manage</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($users->hasPages())
            <div class="mt-3">{{ $users->links() }}</div>
        @endif
    </section>
</div>
@endsection
