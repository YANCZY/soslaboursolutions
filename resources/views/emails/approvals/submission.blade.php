<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
<table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="padding:24px 12px;background:#f1f5f9;"><tr><td align="center">
    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="max-width:640px;background:#ffffff;border:1px solid #dbe3eb;border-radius:12px;">
        <tr><td style="padding:22px 28px;background:#071c32;color:#ffffff;border-bottom:5px solid #e32636;">
            <strong style="font-size:22px;"><span style="color:#f04452;">SOS</span> Labour Solutions</strong>
        </td></tr>
        <tr><td style="padding:28px;">
            <p style="margin:0 0 8px;color:#0e7490;font-size:12px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;">For approval</p>
            <h1 style="margin:0 0 12px;font-size:24px;">{{ $kind }} submitted</h1>
            <p style="margin:0 0 18px;line-height:1.5;">{{ $submittedBy }} submitted {{ count($rows) }} {{ count($rows) === 1 ? 'record' : 'records' }} for {{ $company }}.</p>
            <p style="margin:0 0 8px;"><strong>Submitted dates:</strong>
                @foreach ($dates as $date){{ \Carbon\Carbon::parse($date)->format('d M Y') }}{{ $loop->last ? '' : ', ' }}@endforeach
            </p>
            <p style="margin:0 0 18px;color:#475569;font-size:13px;">Only the dates listed above were submitted. Dates between them may have no record.</p>
            @if ($kind === 'Attendance')
                <table role="presentation" cellpadding="10" cellspacing="0" width="100%" style="border-collapse:collapse;font-size:13px;">
                    <tbody>
                        <tr><th scope="row" align="left" width="36%" style="border:1px solid #dbe3eb;background:#eaf5fa;">Period</th><td style="border:1px solid #dbe3eb;">{{ \Carbon\Carbon::parse($dates[0])->format('d M Y') }}{{ count($dates) > 1 ? ' to '.\Carbon\Carbon::parse($dates[array_key_last($dates)])->format('d M Y') : '' }}</td></tr>
                        <tr><th scope="row" align="left" style="border:1px solid #dbe3eb;background:#eaf5fa;">Company</th><td style="border:1px solid #dbe3eb;">{{ $company }}</td></tr>
                        <tr><th scope="row" align="left" style="border:1px solid #dbe3eb;background:#eaf5fa;">Total Hours</th><td style="border:1px solid #dbe3eb;">{{ intdiv($totalWorkingSeconds ?? 0, 3600) }}h {{ intdiv(($totalWorkingSeconds ?? 0) % 3600, 60) }}m</td></tr>
                        <tr><th scope="row" align="left" style="border:1px solid #dbe3eb;background:#eaf5fa;">Total Cost</th><td style="border:1px solid #dbe3eb;">{{ $totalCost === null ? '—' : '$'.number_format($totalCost, 2) }}</td></tr>
                    </tbody>
                </table>
            @else
                <table role="presentation" cellpadding="8" cellspacing="0" width="100%" style="border-collapse:collapse;font-size:13px;">
                    <thead><tr style="background:#eaf5fa;text-align:left;"><th style="border:1px solid #dbe3eb;">Date</th><th style="border:1px solid #dbe3eb;">Company / Site</th><th style="border:1px solid #dbe3eb;">Details</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $row)
                        <tr><td style="border:1px solid #dbe3eb;white-space:nowrap;">{{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}</td><td style="border:1px solid #dbe3eb;">{{ $row['site'] }}</td><td style="border:1px solid #dbe3eb;">{{ $row['details'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
            <p style="margin:26px 0 0;"><a href="{{ $approvalUrl }}" style="display:inline-block;padding:12px 20px;border-radius:7px;background:#e32636;color:#ffffff;text-decoration:none;font-weight:bold;">Review in SOS Labour Solutions</a></p>
            <p style="margin:22px 0 0;color:#64748b;font-size:12px;line-height:1.5;">Sign in to review and approve or reject these records. This is an automated email.</p>
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
