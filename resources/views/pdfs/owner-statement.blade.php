@php
    $money = fn ($n) => 'R ' . number_format((float) $n, 2, '.', ' ');
    $signed = fn ($n) => ($n < -0.004 ? '- ' : '') . $money(abs($n));
    $t = $statement['ytd'];
    $title = ($isMonth ? 'Owner statement ' : 'Income & expenses summary ') . $periodLabel;
    $docMeta = '<strong>' . ($isMonth ? 'OWNER STATEMENT' : 'ANNUAL SUMMARY') . '</strong><br>' . e($periodLabel);
@endphp

<x-pdf-layout :title="$title" :docMeta="$docMeta">

<h1>{{ $isMonth ? 'Owner Statement' : 'Income & Expenses Summary' }}</h1>
<p class="subtitle">{{ $periodLabel }} · gross rent less deductions · generated {{ now()->format('d M Y') }}</p>

<table class="kv">
    <tr><th>Owner</th><td>{{ $ownerName }}</td></tr>
    <tr><th>Email</th><td>{{ $ownerEmail }}</td></tr>
</table>

<h2>Summary</h2>
<table class="lines">
    <tbody>
        <tr><td>Gross rent collected</td><td class="right mono">{{ $money($t['gross']) }}</td></tr>
        <tr><td>Less: agency commission</td><td class="right mono">- {{ $money($t['commission']) }}</td></tr>
        <tr><td>Less: maintenance</td><td class="right mono">- {{ $money($t['maintenance']) }}</td></tr>
        <tr><td>Less: your own expenses</td><td class="right mono">- {{ $money($t['expenses']) }}</td></tr>
        <tr><td class="bold">Net income</td><td class="right mono bold">{{ $signed($t['net']) }}</td></tr>
        <tr><td class="muted small">Paid to you by the agency</td><td class="right mono small muted">{{ $money($t['paid_to_you']) }}</td></tr>
    </tbody>
</table>

@if (! $isMonth)
    <h2>By month</h2>
    <table class="lines">
        <thead><tr><th>Month</th><th class="right">Gross rent</th><th class="right">Commission</th><th class="right">Maintenance</th><th class="right">Own expenses</th><th class="right">Net</th></tr></thead>
        <tbody>
            @foreach ($statement['months'] as $m)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($m['month'] . '-01')->format('M Y') }}</td>
                    <td class="right mono small">{{ $money($m['gross']) }}</td>
                    <td class="right mono small">{{ $money($m['commission']) }}</td>
                    <td class="right mono small">{{ $money($m['maintenance']) }}</td>
                    <td class="right mono small">{{ $money($m['expenses']) }}</td>
                    <td class="right mono small bold">{{ $signed($m['net']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if (count($statement['maintenance_lines']))
    <h2>Maintenance</h2>
    <table class="lines">
        <thead><tr><th>Date</th><th>Job</th><th>Property</th><th class="right">Amount</th></tr></thead>
        <tbody>
            @foreach ($statement['maintenance_lines'] as $l)
                <tr><td class="small">{{ $l['date'] }}</td><td>{{ $l['job'] }}</td><td class="small">{{ $l['property'] }}</td><td class="right mono small">{{ $money($l['amount']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif

@if (count($statement['expense_lines']))
    <h2>Your expenses</h2>
    <table class="lines">
        <thead><tr><th>Date</th><th>Category</th><th>Description</th><th>Property</th><th class="right">Amount</th></tr></thead>
        <tbody>
            @foreach ($statement['expense_lines'] as $l)
                <tr><td class="small">{{ $l['date'] }}</td><td>{{ $l['category'] }}</td><td class="small">{{ $l['description'] }}</td><td class="small">{{ $l['property'] }}</td><td class="right mono small">{{ $money($l['amount']) }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif

<p class="muted small" style="margin-top: 16px;">
    Cash basis: rent is counted in the month the agency's payment run recorded it, maintenance when the invoice was paid, and your
    expenses on the date you captured. {{ $isMonth ? '' : 'Give this summary to your accountant or tax practitioner for your rental income on your tax return.' }}
</p>

</x-pdf-layout>
