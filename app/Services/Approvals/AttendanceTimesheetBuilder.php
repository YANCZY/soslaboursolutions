<?php

namespace App\Services\Approvals;

use App\Models\Attendance;
use App\Services\UserLocationService;
use Illuminate\Database\Eloquent\Collection;

class AttendanceTimesheetBuilder
{
    /** Build a snapshot so a queued email reflects the records as submitted. */
    public function build(Collection $records, string $name, string $company, array $dates): array
    {
        $records->loadMissing(['user.profile', 'user.companyWorkDetails', 'client', 'site']);

        $rows = $records->sortBy('check_in_date')->map(function (Attendance $record): array {
            $workDetails = $record->user?->companyWorkDetails
                ?->where('client_id', $record->client_id);
            $siteDetail = $workDetails?->firstWhere('site_id', $record->site_id);
            $companyDetail = $workDetails?->firstWhere('site_id', null);
            $salary = $siteDetail?->salary ?? $companyDetail?->salary ?? $record->user?->profile?->salary;
            $rateCents = $salary !== null ? (int) round((float) $salary * 100) : 0;
            $rateCents = $rateCents > 0 ? $rateCents : null;
            $seconds = (int) ($record->total_working_seconds ?? 0);

            return [
                'date' => $record->check_in_date->format('Y-m-d'),
                'company_site' => UserLocationService::label($record->client, $record->site),
                'rate_cents' => $rateCents,
                'covering_for' => trim((string) $record->covering_for),
                'notes' => null, // Attendance does not currently store notes.
                'log_hours' => intdiv($seconds, 3600),
                'log_minutes' => intdiv($seconds % 3600, 60),
                'total_hours' => round($seconds / 3600, 2),
                'cost_cents' => $rateCents === null ? null : (int) round($rateCents * $seconds / 3600),
            ];
        })->values()->all();

        $rates = collect($rows)->pluck('rate_cents')->unique();
        $costsKnown = collect($rows)->every(fn (array $row) => $row['cost_cents'] !== null);

        return [
            'name' => $name,
            'company' => $company,
            'dates' => $dates,
            'company_sites' => collect($rows)->pluck('company_site')->unique()->implode(', '),
            'rate_cents' => $rates->count() === 1 ? $rates->first() : null,
            'rates_vary' => $rates->count() > 1,
            'total_seconds' => $records->sum(fn (Attendance $record) => (int) ($record->total_working_seconds ?? 0)),
            'total_cost_cents' => $costsKnown ? collect($rows)->sum('cost_cents') : null,
            'show_covering_for' => collect($rows)->contains(fn (array $row) => $row['covering_for'] !== ''),
            'rows' => $rows,
        ];
    }
}
