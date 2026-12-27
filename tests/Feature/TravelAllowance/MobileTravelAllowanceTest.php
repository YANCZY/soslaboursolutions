<?php

use App\Models\Client;
use App\Models\TravelAllowance;
use App\Models\User;
use App\Models\UserType;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $type = UserType::query()->firstOrCreate(['user_type_name' => 'Contractor']);
    $this->worker = User::factory()->create(['user_type_id' => $type->id]);
    $this->company = Client::factory()->create();
    $this->company->forceFill(['is_active' => true])->save();
    $this->assignment = $this->worker->locationAssignments()->create([
        'client_id' => $this->company->id, 'site_id' => null,
    ]);
    Passport::actingAs($this->worker, ['mobile:access']);
    $this->base = '/api/v1/mobile/travel-allowance';
});

test('mobile travel requires a mobile token', function () {
    Passport::actingAs($this->worker, []);
    $this->getJson($this->base)->assertForbidden();
    auth('api')->forgetUser();
    $this->getJson($this->base)->assertUnauthorized();
});

test('mobile travel options expose only assigned location rate fields', function () {
    $this->getJson($this->base.'/options')->assertOk()
        ->assertJsonCount(1, 'locations')
        ->assertJsonPath('locations.0.id', $this->assignment->id)
        ->assertJsonMissingPath('locations.0.salary')
        ->assertJsonMissingPath('locations.0.job_role');
});

test('mobile save uses the signed in user and computes amount on the server', function () {
    $this->postJson($this->base, [
        'date' => '2026-12-27',
        'location_assignment_id' => $this->assignment->id,
        'name' => 'Forged Name',
        'rate' => '12.50',
        'quantity' => 3,
        'amount' => '0.01',
        'description' => 'Client meeting',
    ])->assertCreated()->assertJsonPath('data.amount', '37.50')
        ->assertJsonPath('data.approval_status', null);

    $record = TravelAllowance::query()->sole();
    expect($record->user_id)->toBe($this->worker->id);
    expect($record->name)->toBe(trim($this->worker->first_name.' '.$this->worker->last_name));
    expect((string) $record->amount)->toBe('37.50');
});

test('mobile travel rejects another users assignment and an overflowing amount', function () {
    $other = User::factory()->create();
    $otherAssignment = $other->locationAssignments()->create([
        'client_id' => $this->company->id, 'site_id' => null,
    ]);
    $payload = [
        'date' => '2026-12-27', 'location_assignment_id' => $otherAssignment->id,
        'rate' => '10.00', 'quantity' => 1,
    ];
    $this->postJson($this->base, $payload)->assertUnprocessable()
        ->assertJsonValidationErrors('location_assignment_id');
    $this->postJson($this->base, [
        ...$payload, 'location_assignment_id' => $this->assignment->id,
        'rate' => '99999999.99', 'quantity' => 2,
    ])->assertUnprocessable()->assertJsonValidationErrors('quantity');
    expect(TravelAllowance::count())->toBe(0);
});

test('mobile travel list is owned paginated and filtered', function () {
    for ($i = 0; $i < 17; $i++) {
        TravelAllowance::query()->create([
            'user_id' => $this->worker->id,
            'client_id' => $this->company->id,
            'date' => '2026-12-27',
            'name' => 'Worker',
            'description' => $i === 0 ? 'Airport trip' : 'Site visit',
            'rate' => '10.00', 'quantity' => 1, 'amount' => '10.00',
            'approval_status' => $i === 0 ? 'approved' : null,
        ]);
    }
    TravelAllowance::query()->create([
        'user_id' => User::factory()->create()->id,
        'client_id' => $this->company->id,
        'date' => '2026-12-27', 'name' => 'Other',
        'rate' => '10.00', 'quantity' => 1, 'amount' => '10.00',
    ]);

    $first = $this->getJson($this->base)->assertOk()
        ->assertJsonCount(15, 'data')->assertJsonPath('has_more', true);
    $cursor = $first->json('next_cursor');
    $this->getJson($this->base.'?cursor='.urlencode($cursor))->assertOk()
        ->assertJsonCount(2, 'data')->assertJsonPath('has_more', false);
    $this->getJson($this->base.'?search=airport&status=approved')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.description', 'Airport trip');
    $this->getJson($this->base.'?status=not_submitted')->assertOk()
        ->assertJsonCount(15, 'data');
});

test('mobile travel submits only owned unsubmitted records for approval', function () {
    Notification::fake();
    $make = fn (int $userId) => TravelAllowance::query()->create([
        'user_id' => $userId, 'client_id' => $this->company->id,
        'date' => '2026-12-27', 'name' => 'Worker',
        'rate' => '10.00', 'quantity' => 1, 'amount' => '10.00',
    ]);
    $first = $make($this->worker->id);
    $second = $make($this->worker->id);
    $other = $make(User::factory()->create()->id);

    $this->postJson($this->base.'/submit-for-approval', [
        'travel_allowance_ids' => [$first->id, $second->id],
    ])->assertOk()->assertJsonPath('message', 'Travel allowance submitted for approval successfully.');
    expect($first->fresh()->approval_status)->toBe('pending');
    expect($second->fresh()->submitted_for_approval_at)->not->toBeNull();
    expect($other->fresh()->approval_status)->toBeNull();

    $this->postJson($this->base.'/submit-for-approval', [
        'travel_allowance_ids' => [$first->id],
    ])->assertUnprocessable();
    $this->postJson($this->base.'/submit-for-approval', [
        'travel_allowance_ids' => [$other->id],
    ])->assertForbidden();
});
