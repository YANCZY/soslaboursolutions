<?php

use App\Models\Attendance;
use App\Models\Client;
use App\Models\TravelAllowance;
use App\Models\User;
use App\Models\UserType;
use Illuminate\Support\Facades\Notification;
use Laravel\Passport\Passport;

beforeEach(function () {
    Notification::fake();
    $adminType = UserType::query()->firstOrCreate(['user_type_name' => 'Client Admin']);
    $this->company = Client::factory()->create();
    $this->company->forceFill(['is_active' => true])->save();
    $this->admin = User::factory()->create([
        'user_type_id' => $adminType->id,
        'client_id' => $this->company->id,
    ]);
    Passport::actingAs($this->admin, ['mobile:access']);
    $this->base = '/api/v1/mobile/for-approvals';
});

test('mobile approvals are restricted to approver roles and assigned companies', function () {
    $worker = User::factory()->create();
    $otherCompany = Client::factory()->create();
    $otherCompany->forceFill(['is_active' => true])->save();
    $record = fn (int $companyId) => TravelAllowance::query()->create([
        'user_id' => $worker->id,
        'client_id' => $companyId,
        'date' => '2026-12-27',
        'name' => 'Worker',
        'rate' => '10.00', 'quantity' => 1, 'amount' => '10.00',
        'approval_status' => 'pending',
        'submitted_for_approval_at' => now(),
    ]);
    $mine = $record($this->company->id);
    $other = $record($otherCompany->id);

    $this->getJson($this->base.'?type=travel-allowance')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine->id)
        ->assertJsonPath('data.0.approval_status', 'pending');
    $this->patchJson($this->base.'/travel-allowance/'.$other->id.'/approve')
        ->assertForbidden();
    expect($other->fresh()->approval_status)->toBe('pending');

    $standardType = UserType::query()->firstOrCreate(['user_type_name' => 'Client Standard']);
    $standard = User::factory()->create([
        'user_type_id' => $standardType->id,
        'client_id' => $this->company->id,
    ]);
    Passport::actingAs($standard, ['mobile:access']);
    $this->getJson($this->base.'?type=travel-allowance')->assertForbidden();
});

test('mobile approver can approve pending attendance and reject pending travel', function () {
    $worker = User::factory()->create();
    $attendance = Attendance::query()->create([
        'employee_id' => $worker->id,
        'client_id' => $this->company->id,
        'check_in_date' => '2026-12-27',
        'check_in_time' => '09:00:00',
        'check_out_time' => '17:00:00',
        'total_working_seconds' => 28800,
        'approval_status' => 'pending',
        'submitted_for_approval_at' => now(),
    ]);
    $travel = TravelAllowance::query()->create([
        'user_id' => $worker->id,
        'client_id' => $this->company->id,
        'date' => '2026-12-27',
        'name' => 'Worker',
        'rate' => '10.00', 'quantity' => 1, 'amount' => '10.00',
        'approval_status' => 'pending',
        'submitted_for_approval_at' => now(),
    ]);

    $this->getJson($this->base.'?type=attendance&status=pending')->assertOk()
        ->assertJsonPath('data.0.id', $attendance->id);
    $this->patchJson($this->base.'/attendance/'.$attendance->id.'/approve')->assertOk();
    $this->patchJson($this->base.'/travel-allowance/'.$travel->id.'/reject')->assertOk();
    expect($attendance->fresh()->approval_status)->toBe('approved');
    expect($travel->fresh()->approval_status)->toBe('rejected');
    $this->patchJson($this->base.'/attendance/'.$attendance->id.'/approve')
        ->assertUnprocessable();
});
