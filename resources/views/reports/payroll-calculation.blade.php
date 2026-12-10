@extends('layouts.app')
@section('title', 'Payroll calculation | PayrollGO')
@section('page-title', 'Calculation')
@section('content')
<div class="container-fluid pro-page">
    <a href="{{ route('payroll-audit.index', $period) }}">Back to payroll audit</a>
    <h1 class="h3 mt-3">Payroll calculation</h1>
    <p>{{ $period->label }} · {{ $record['employee'] }}</p>
    <section class="card p-3">
        <h2 class="h5">Recorded result</h2>
        <p>{{ $record['snapshot'] ? 'Finalized snapshot' : 'Stored entry' }} · {{ $record['reviewed'] ? 'Reviewed' : 'Awaiting review' }}</p>
        @if ($record['current_sources_match'] !== null)
            <p>{{ $record['current_sources_match'] ? 'Current source fingerprint matches the stored calculation.' : 'Current sources differ from the stored calculation.' }}</p>
        @endif
        <dl class="d-flex flex-wrap gap-4">
            @foreach ($record['totals'] as $key => $amount)
                <div><dt>{{ ucfirst(str_replace('_', ' ', str_replace('_cents', '', $key))) }}</dt><dd>{{ \App\Support\Money::input($amount) }}</dd></div>
            @endforeach
        </dl>
        @if ($record['issues'])<p>{{ ucfirst(str_replace('_', ' ', implode(', ', $record['issues']))) }}</p>@endif
        @if ($record['exceptions'])<ul>@foreach ($record['exceptions'] as $exception)<li>{{ $exception }}</li>@endforeach</ul>@endif
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Day</th><th>Calculation line</th><th>Amount</th></tr></thead>
            <tbody>@forelse ($record['lines'] as $line)
                <tr><td>{{ $line['earning_date'] ?? '—' }}</td><td>{{ $line['label'] ?? $line['type'] }}</td><td>{{ \App\Support\Money::input($line['amount_cents'] ?? 0) }}</td></tr>
            @empty<tr><td colspan="3">No calculation lines were recorded.</td></tr>@endforelse</tbody>
        </table></div>
    </section>
</div>
@endsection
