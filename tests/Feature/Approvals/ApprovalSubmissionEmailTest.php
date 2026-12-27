<?php

use App\Mail\Approvals\ApprovalSubmissionMail;
use App\Models\Approvals\ApprovalNotificationSetting;
use App\Models\Attendance;
use App\Models\Client;
use App\Models\TravelAllowance;
use App\Models\User;
use App\Models\UserType;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Mail::fake();
    Notification::fake();
    $workerType = UserType::query()->firstOrCreate(['user_type_name' => 'Contractor']);
    $this->worker = User::factory()->create(['user_type_id' => $workerType->id]);
    $this->company = Client::factory()->create();
    $this->company->forceFill(['is_active' => true])->save();
    $this->actingAs($this->worker);
});

function attendanceForApproval(User $worker, Client $company, string $date): Attendance
{
    return Attendance::query()->create([
        'employee_id' => $worker->id,
        'client_id' => $company->id,
        'check_in_date' => $date,
        'check_in_time' => '09:00:00',
        'check_out_time' => '17:00:00',
        'total_working_seconds' => 28800,
    ]);
}

test('email is off by default while attendance submission still works', function () {
    $record = attendanceForApproval($this->worker, $this->company, '2026-12-21');

    $this->postJson('/attendance/submit-for-approval', ['attendance_ids' => [$record->id]])->assertOk();

    expect($record->fresh()->approval_status)->toBe('pending');
    Mail::assertNothingOutgoing();
});

test('one attendance submission sends one company email with exact nonconsecutive dates', function () {
    ApprovalNotificationSetting::query()->findOrFail(1)->update([
        'email_enabled' => true,
        'send_to_specific_emails' => true,
        'specific_emails' => ['approvals@example.com'],
    ]);
    $dates = ['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-25'];
    $records = collect($dates)->map(fn ($date) => attendanceForApproval($this->worker, $this->company, $date));

    $this->postJson('/attendance/submit-for-approval', ['attendance_ids' => $records->pluck('id')->all()])->assertOk();

    Mail::assertQueued(ApprovalSubmissionMail::class, 1);
    Mail::assertQueued(ApprovalSubmissionMail::class, function (ApprovalSubmissionMail $mail) use ($dates) {
        $html = $mail->render();

        return $mail->hasTo('approvals@example.com')
            && $mail->dates === $dates
            && count($mail->rows) === 4
            && str_contains($html, '25 Dec 2026')
            && ! str_contains($html, '24 Dec 2026');
    });
    $this->postJson('/attendance/submit-for-approval', ['attendance_ids' => $records->pluck('id')->all()])
        ->assertUnprocessable();
    Mail::assertQueued(ApprovalSubmissionMail::class, 1);
});

test('attendance email includes calculated summary and a company-specific timesheet PDF', function () {
    ApprovalNotificationSetting::query()->findOrFail(1)->update([
        'email_enabled' => true,
        'send_to_specific_emails' => true,
        'specific_emails' => ['approvals@example.com'],
    ]);
    $this->worker->companyWorkDetails()->create([
        'client_id' => $this->company->id,
        'salary' => '18.00',
    ]);
    $first = attendanceForApproval($this->worker, $this->company, '2026-12-21');
    $first->update(['covering_for' => 'Another employee', 'total_working_seconds' => 30780]);
    $second = attendanceForApproval($this->worker, $this->company, '2026-12-23');

    $this->postJson('/attendance/submit-for-approval', [
        'attendance_ids' => [$first->id, $second->id],
    ])->assertOk();

    Mail::assertQueued(ApprovalSubmissionMail::class, function (ApprovalSubmissionMail $mail) {
        $html = $mail->render();
        $timesheet = $mail->timesheet;
        $attachment = $mail->attachments()[0];
        $pdf = $attachment->attachWith(fn () => null, fn ($data) => $data());

        return count($mail->attachments()) === 1
            && str_ends_with($attachment->as, '_Timesheet.pdf')
            && $attachment->mime === 'application/pdf'
            && $timesheet['show_covering_for']
            && $timesheet['rows'][0]['rate_cents'] === 1800
            && $timesheet['rows'][0]['log_hours'] === 8
            && $timesheet['rows'][0]['log_minutes'] === 33
            && $timesheet['rows'][0]['total_hours'] === 8.55
            && $timesheet['total_cost_cents'] === 29790
            && $mail->totalCost === 297.90
            && str_contains($html, 'Total Hours')
            && str_contains($html, '$297.90')
            && ! str_contains($html, '<th style="border:1px solid #dbe3eb;">Details</th>')
            && str_starts_with($pdf, '%PDF-');
    });
});

test('timesheet omits Covering For when no record has a value', function () {
    ApprovalNotificationSetting::query()->findOrFail(1)->update([
        'email_enabled' => true,
        'send_to_specific_emails' => true,
        'specific_emails' => ['approvals@example.com'],
    ]);
    $record = attendanceForApproval($this->worker, $this->company, '2026-12-21');

    $this->postJson('/attendance/submit-for-approval', ['attendance_ids' => [$record->id]])->assertOk();

    Mail::assertQueued(ApprovalSubmissionMail::class, function (ApprovalSubmissionMail $mail) {
        $html = view('pdf.approvals.attendance-timesheet', ['timesheet' => $mail->timesheet])->render();

        return $mail->timesheet['show_covering_for'] === false
            && $mail->timesheet['total_cost_cents'] === null
            && ! str_contains($html, '>Covering For</th>')
            && count($mail->attachments()) === 1;
    });
});

test('an older queued approval email without new PDF fields still renders', function () {
    $reflection = new ReflectionClass(ApprovalSubmissionMail::class);
    $mail = $reflection->newInstanceWithoutConstructor();
    foreach ([
        'kind' => 'Attendance',
        'company' => 'Example Company',
        'submittedBy' => 'Example Worker',
        'dates' => ['2026-12-21'],
        'rows' => [['date' => '2026-12-21', 'site' => 'Example Company', 'details' => '8h 0m']],
        'approvalUrl' => 'https://example.com/approvals',
    ] as $property => $value) {
        $reflection->getProperty($property)->setValue($mail, $value);
    }

    expect($mail->render())->toContain('Total Cost')
        ->and($mail->attachments())->toBe([]);
});

test('mixed-company travel submission queues separate company emails', function () {
    $otherCompany = Client::factory()->create();
    $otherCompany->forceFill(['is_active' => true])->save();
    ApprovalNotificationSetting::query()->findOrFail(1)->update([
        'email_enabled' => true,
        'send_to_specific_emails' => true,
        'specific_emails' => ['approvals@example.com'],
        'cc_enabled' => true,
        'cc_emails' => ['copy@example.com'],
    ]);
    $makeRecord = fn (Client $company) => TravelAllowance::query()->create([
        'user_id' => $this->worker->id,
        'client_id' => $company->id,
        'date' => '2026-12-27',
        'name' => 'Client visit',
        'rate' => '10.00',
        'quantity' => 1,
        'amount' => '10.00',
    ]);
    $first = $makeRecord($this->company);
    $second = $makeRecord($otherCompany);

    $this->postJson('/travel-allowance/submit-for-approval', [
        'travel_allowance_ids' => [$first->id, $second->id],
    ])->assertOk();

    Mail::assertQueued(ApprovalSubmissionMail::class, 2);
    Mail::assertQueued(ApprovalSubmissionMail::class, fn (ApprovalSubmissionMail $mail) => $mail->company === $this->company->company_name && count($mail->rows) === 1
            && $mail->hasTo('approvals@example.com') && $mail->hasCc('copy@example.com'));
    Mail::assertQueued(ApprovalSubmissionMail::class, fn (ApprovalSubmissionMail $mail) => $mail->company === $otherCompany->company_name && count($mail->rows) === 1);
});

test('automatic Client Admin recipients see only their company submission', function () {
    $otherCompany = Client::factory()->create();
    $otherCompany->forceFill(['is_active' => true])->save();
    $adminType = UserType::query()->firstOrCreate(['user_type_name' => 'Client Admin']);
    $firstAdmin = User::factory()->create([
        'user_type_id' => $adminType->id,
        'client_id' => $this->company->id,
        'email' => 'first-admin@example.com',
    ]);
    $secondAdmin = User::factory()->create([
        'user_type_id' => $adminType->id,
        'client_id' => $otherCompany->id,
        'email' => 'second-admin@example.com',
    ]);
    $firstAdmin->forceFill(['status' => 'active'])->save();
    $secondAdmin->forceFill(['status' => 'active'])->save();
    ApprovalNotificationSetting::query()->findOrFail(1)->update([
        'email_enabled' => true,
        'send_to_client_admins' => true,
    ]);
    $first = attendanceForApproval($this->worker, $this->company, '2026-12-21');
    $second = attendanceForApproval($this->worker, $otherCompany, '2026-12-22');

    $this->postJson('/attendance/submit-for-approval', [
        'attendance_ids' => [$first->id, $second->id],
    ])->assertOk();

    Mail::assertQueued(ApprovalSubmissionMail::class, 2);
    Mail::assertQueued(ApprovalSubmissionMail::class, fn (ApprovalSubmissionMail $mail) => $mail->company === $this->company->company_name
        && $mail->hasTo('first-admin@example.com')
        && ! $mail->hasTo('second-admin@example.com')
        && $mail->timesheet['company'] === $this->company->company_name
        && count($mail->timesheet['rows']) === 1);
    Mail::assertQueued(ApprovalSubmissionMail::class, fn (ApprovalSubmissionMail $mail) => $mail->company === $otherCompany->company_name
        && $mail->hasTo('second-admin@example.com')
        && ! $mail->hasTo('first-admin@example.com')
        && $mail->timesheet['company'] === $otherCompany->company_name
        && count($mail->timesheet['rows']) === 1);
});

test('notification settings are limited to Superadmin and SOS Admin', function () {
    $this->get('/settings/notifications')->assertForbidden();
    $adminType = UserType::query()->firstOrCreate(['user_type_name' => 'SOS Admin']);
    $admin = User::factory()->create(['user_type_id' => $adminType->id]);

    $this->actingAs($admin)->get('/settings/notifications')->assertOk();
    $this->put('/settings/notifications', [
        'email_enabled' => true,
        'send_to_client_admins' => false,
        'send_to_specific_emails' => true,
        'specific_emails' => ['one@example.com', 'two@example.com'],
        'cc_enabled' => true,
        'cc_emails' => ['copy@example.com'],
    ])->assertRedirect();
    expect(ApprovalNotificationSetting::query()->findOrFail(1)->specific_emails)
        ->toBe(['one@example.com', 'two@example.com']);
});

test('notification settings reject missing To recipients and malformed email lists', function () {
    $adminType = UserType::query()->firstOrCreate(['user_type_name' => 'SOS Admin']);
    $this->actingAs(User::factory()->create(['user_type_id' => $adminType->id]));

    $this->putJson('/settings/notifications', [
        'email_enabled' => true,
        'send_to_client_admins' => false,
        'send_to_specific_emails' => false,
        'specific_emails' => [],
        'cc_enabled' => false,
        'cc_emails' => [],
    ])->assertUnprocessable()->assertJsonValidationErrors('email_enabled');

    $this->putJson('/settings/notifications', [
        'email_enabled' => true,
        'send_to_client_admins' => false,
        'send_to_specific_emails' => true,
        'specific_emails' => 'bad@example.com',
        'cc_enabled' => true,
        'cc_emails' => ['invalid-email'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['specific_emails', 'cc_emails.0']);

    expect(ApprovalNotificationSetting::query()->findOrFail(1)->email_enabled)->toBeFalse();
});
