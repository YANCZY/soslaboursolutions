<?php

namespace App\Services\Approvals;

use App\Mail\Approvals\ApprovalSubmissionMail;
use App\Models\Approvals\ApprovalNotificationSetting;
use App\Models\User;
use App\Services\UserLocationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;

class ApprovalSubmissionEmailService
{
    /** One queued email per company for this one submission request. */
    public function queue(string $type, Collection $records, User $submitter): void
    {
        $settings = ApprovalNotificationSetting::query()->find(1);
        if (! $settings?->email_enabled || $records->isEmpty()) {
            return;
        }

        $records->loadMissing(['client', 'site']);
        $submittedBy = trim(($submitter->first_name ?? '').' '.($submitter->last_name ?? ''));

        foreach ($records->groupBy('client_id') as $clientId => $companyRecords) {
            if (! $clientId || ! $companyRecords->first()?->client) {
                continue;
            }

            $to = collect($settings->send_to_specific_emails ? ($settings->specific_emails ?? []) : []);
            if ($settings->send_to_client_admins) {
                $to = $to->merge(User::query()
                    ->where('status', 'active')
                    ->whereHas('userType', fn ($query) => $query->where('user_type_name', 'Client Admin'))
                    ->where(fn ($query) => $query
                        ->where('client_id', $clientId)
                        ->orWhereHas('clients', fn ($clients) => $clients->where('clients.id', $clientId)))
                    ->pluck('email'));
            }

            $to = $to->filter()->map(fn ($email) => mb_strtolower(trim($email)))->unique()->values();
            if ($to->isEmpty()) {
                continue;
            }

            $cc = collect($settings->cc_enabled ? ($settings->cc_emails ?? []) : [])
                ->filter()->map(fn ($email) => mb_strtolower(trim($email)))
                ->reject(fn ($email) => $to->contains($email))->unique()->values()->all();

            $dateField = $type === 'attendance' ? 'check_in_date' : 'date';
            $dates = $companyRecords->map(fn ($record) => substr((string) $record->{$dateField}, 0, 10))
                ->unique()->sort()->values()->all();
            $rows = $companyRecords->sortBy($dateField)->map(function ($record) use ($type): array {
                $seconds = (int) ($record->total_working_seconds ?? 0);

                return [
                    'date' => substr((string) ($type === 'attendance' ? $record->check_in_date : $record->date), 0, 10),
                    'site' => UserLocationService::label($record->client, $record->site),
                    'details' => $type === 'attendance'
                        ? trim(($record->check_in_time ?: '-').' to '.($record->check_out_time ?: '-').
                            ' | '.intdiv($seconds, 3600).'h '.intdiv($seconds % 3600, 60).'m')
                        : trim(($record->description ?: $record->name).' | Qty '.(int) $record->quantity.
                            ' x $'.number_format((float) $record->rate, 2).
                            ' = $'.number_format((float) $record->amount, 2)),
                ];
            })->values()->all();

            $kind = $type === 'attendance' ? 'Attendance' : 'Travel allowance';
            $timesheet = $type === 'attendance'
                ? app(AttendanceTimesheetBuilder::class)->build(
                    $companyRecords, $submittedBy, $companyRecords->first()->client->company_name, $dates,
                )
                : null;
            $mail = new ApprovalSubmissionMail(
                kind: $kind,
                company: $companyRecords->first()->client->company_name,
                submittedBy: $submittedBy,
                dates: $dates,
                rows: $rows,
                approvalUrl: route('for-approvals.index', ['approval_type' => $type]),
                totalWorkingSeconds: $timesheet['total_seconds'] ?? null,
                totalCost: isset($timesheet['total_cost_cents']) ? $timesheet['total_cost_cents'] / 100 : null,
                timesheet: $timesheet,
            );

            Mail::to($to->all())->cc($cc)->queue($mail->afterCommit());
        }
    }
}
