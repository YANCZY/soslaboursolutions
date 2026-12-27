<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 28px 30px; }
        body { font-family: DejaVu Sans, sans-serif; color: #0b1d35; font-size: 10px; }
        .banner { background: #071c32; color: #fff; padding: 16px 19px; border-bottom: 4px solid #e32636; }
        .banner table, .summary, .records { width: 100%; border-collapse: collapse; }
        .banner h1 { color: #f04452; font-size: 23px; margin: 0; }
        .brand { text-align: right; font-size: 16px; font-weight: bold; }
        .brand span { color: #f04452; }
        .summary { margin: 18px 0 7px; }
        .summary td { width: 50%; vertical-align: top; padding: 4px 5px; }
        .label { color: #53657e; font-weight: bold; }
        .dates { margin: 6px 5px 18px; color: #53657e; font-size: 9px; }
        .records { table-layout: fixed; }
        .records th { background: #3d4b5c; color: #fff; border-bottom: 3px solid #e32636; padding: 8px 5px; text-align: left; }
        .records td { padding: 8px 5px; border-bottom: 1px solid #d7e1eb; vertical-align: top; overflow-wrap: break-word; }
        .records tr { page-break-inside: avoid; }
        .number { text-align: right !important; white-space: nowrap; }
        .notes { white-space: pre-wrap; }
        .footer { margin-top: 17px; color: #53657e; font-size: 9px; }
    </style>
</head>
<body>
    <div class="banner">
        <table><tr><td><h1>Timesheet</h1></td><td class="brand"><span>SOS</span> Labour Solutions</td></tr></table>
    </div>

    <table class="summary">
        <tr>
            <td><span class="label">Name:</span> {{ $timesheet['name'] }}</td>
            <td><span class="label">Date:</span> {{ \Carbon\Carbon::parse($timesheet['dates'][0])->format('d M Y') }}{{ count($timesheet['dates']) > 1 ? ' to '.\Carbon\Carbon::parse($timesheet['dates'][array_key_last($timesheet['dates'])])->format('d M Y') : '' }}</td>
        </tr>
        <tr>
            <td><span class="label">Rate:</span> {{ $timesheet['rates_vary'] ? 'Varies by site' : ($timesheet['rate_cents'] === null ? '-' : '$'.number_format($timesheet['rate_cents'] / 100, 2).' / hour') }}</td>
            <td><span class="label">Total Hours:</span> {{ number_format($timesheet['total_seconds'] / 3600, 2) }}</td>
        </tr>
        <tr>
            <td><span class="label">Company/Site:</span> {{ $timesheet['company_sites'] }}</td>
            <td><span class="label">Cost:</span> {{ $timesheet['total_cost_cents'] === null ? '-' : '$'.number_format($timesheet['total_cost_cents'] / 100, 2) }}</td>
        </tr>
    </table>
    <div class="dates"><strong>Submitted dates:</strong> @foreach ($timesheet['dates'] as $date){{ \Carbon\Carbon::parse($date)->format('d M Y') }}{{ $loop->last ? '' : ', ' }}@endforeach</div>

    <table class="records">
        <thead><tr>
            <th style="width:8%">Rate</th>
            <th style="width:10%">Log Date</th>
            @if ($timesheet['show_covering_for'])<th style="width:11%">Covering For</th>@endif
            <th style="width:{{ $timesheet['show_covering_for'] ? '31%' : '42%' }}">Notes</th>
            <th class="number" style="width:8%">Log Hours</th>
            <th class="number" style="width:9%">Log Minutes</th>
            <th class="number" style="width:10%">Total Hours</th>
            <th class="number" style="width:10%">Cost</th>
        </tr></thead>
        <tbody>
        @foreach ($timesheet['rows'] as $row)
            <tr>
                <td>{{ $row['rate_cents'] === null ? '-' : '$'.number_format($row['rate_cents'] / 100, 2) }}</td>
                <td>{{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}</td>
                @if ($timesheet['show_covering_for'])<td>{{ $row['covering_for'] ?: '-' }}</td>@endif
                <td class="notes">{{ $row['notes'] ?: '-' }}</td>
                <td class="number">{{ $row['log_hours'] }}</td>
                <td class="number">{{ $row['log_minutes'] }}</td>
                <td class="number">{{ number_format($row['total_hours'], 2) }}</td>
                <td class="number">{{ $row['cost_cents'] === null ? '-' : '$'.number_format($row['cost_cents'] / 100, 2) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="footer">Prepared for approval by SOS Labour Solutions. Only the dates listed above are included.</div>
</body>
</html>
