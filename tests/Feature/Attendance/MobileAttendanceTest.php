<?php

use App\Models\Attendance;
use App\Models\Client;
use App\Models\User;
use App\Models\UserType;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Http::preventStrayRequests();
    $type = UserType::query()->firstOrCreate(['user_type_name' => 'Contractor']);
    $this->worker = User::factory()->create(['user_type_id' => $type->id]);
    $this->company = Client::factory()->create();
    $this->company->forceFill([
        'is_active' => true, 'geofence_latitude' => -33.8688,
        'geofence_longitude' => 151.2093, 'geofence_radius_meters' => 100,
        'geofence_pinned_at' => now(),
    ])->save();
    $this->assignment = $this->worker->locationAssignments()->create(['client_id' => $this->company->id, 'site_id' => null]);
    Passport::actingAs($this->worker, ['mobile:access']);
    $this->withHeader('X-Timezone', 'Australia/Sydney');
    $this->travelTo(now('Australia/Sydney')->setTime(8, 0));
    $this->position = [
        'latitude' => -33.8688, 'longitude' => 151.2093, 'accuracy' => 5,
        'captured_at' => (int) floor(microtime(true) * 1000),
    ];
    $this->base = '/api/v1/mobile/attendance';
});

test('mobile attendance requires authentication and the mobile token scope', function () {
    Passport::actingAs($this->worker, []);
    $this->getJson($this->base.'/state')->assertForbidden();
    auth('api')->forgetUser();
    $this->getJson($this->base.'/state')->assertUnauthorized();
});

test('mobile attendance rejects unverified users', function () {
    $this->worker->email_verified_at = null;
    $this->getJson($this->base.'/state')->assertForbidden();
});

test('state exposes only assigned locations without payroll fields', function () {
    $this->getJson($this->base.'/state')->assertOk()
        ->assertJsonCount(1, 'locations')
        ->assertJsonPath('locations.0.id', $this->assignment->id)
        ->assertJsonPath('attendance', null)
        ->assertJsonMissingPath('locations.0.salary');
});

test('mobile reuses check in lunch and checkout rules and computes net hours', function () {
    $payload = $this->position + ['location_assignment_id' => $this->assignment->id];
    $this->postJson($this->base.'/check-in', $payload)->assertOk()->assertJsonPath('attendance.status', 'checked_in');
    $this->postJson($this->base.'/check-in', $payload)->assertOk();
    expect(Attendance::where('employee_id', $this->worker->id)->count())->toBe(1);
    $this->travel(4)->hours();
    $this->postJson($this->base.'/lunch/start', $this->position)->assertOk()->assertJsonPath('attendance.status', 'lunch_break');
    $this->travel(30)->minutes();
    $this->postJson($this->base.'/lunch/end', $this->position)->assertOk()->assertJsonPath('attendance.status', 'checked_in');
    $this->postJson($this->base.'/lunch/start', $this->position)->assertUnprocessable();
    $this->travel(210)->minutes();
    // Checkout deliberately does not require GPS, matching the web.
    $this->postJson($this->base.'/check-out')->assertOk()
        ->assertJsonPath('attendance.status', 'checked_out')
        ->assertJsonPath('attendance.total_working_seconds', 27000);
    $this->getJson($this->base.'/state')->assertOk()
        ->assertJsonPath('attendance.lunch_seconds', 1800)
        ->assertJsonPath('attendance.total_working_seconds', 27000);
});

test('gps is required and an outside workplace position cannot check in', function () {
    $this->postJson($this->base.'/check-in', ['location_assignment_id' => $this->assignment->id])
        ->assertUnprocessable()->assertJsonValidationErrors('latitude');
    $position = [...$this->position, 'latitude' => -34.8, 'location_assignment_id' => $this->assignment->id];
    $this->postJson($this->base.'/check-in', $position)->assertUnprocessable()->assertJsonValidationErrors('geolocation');
    expect(Attendance::where('employee_id', $this->worker->id)->count())->toBe(0);
});

test('a shift started on the web is restored and checked out on mobile', function () {
    $this->actingAs($this->worker, 'web');
    $this->postJson('/attendance/check-in', $this->position + ['location_assignment_id' => $this->assignment->id])
        ->assertOk()->assertJsonPath('attendance.status', 'checked_in');
    Passport::actingAs($this->worker, ['mobile:access']);
    $this->getJson($this->base.'/state')->assertOk()->assertJsonPath('attendance.status', 'checked_in');
    $this->travel(1)->hours();
    $this->postJson($this->base.'/check-out')->assertOk()->assertJsonPath('attendance.total_working_seconds', 3600);
});

test('stale gps and unpinned workplaces are rejected', function () {
    $this->postJson($this->base.'/check-in', [...$this->position,
        'captured_at' => (int) floor(microtime(true) * 1000) - 120000,
        'location_assignment_id' => $this->assignment->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('geolocation');
    $this->company->forceFill(['geofence_pinned_at' => null])->save();
    $this->postJson($this->base.'/check-in', $this->position + ['location_assignment_id' => $this->assignment->id])
        ->assertUnprocessable()->assertJsonValidationErrors('geolocation');
});

test('another employee assignment is not accepted', function () {
    $other = User::factory()->create();
    $assignment = $other->locationAssignments()->create(['client_id' => $this->company->id, 'site_id' => null]);
    $this->postJson($this->base.'/check-in', $this->position + ['location_assignment_id' => $assignment->id])
        ->assertUnprocessable();
    expect(Attendance::count())->toBe(0);
});

test('lunch actions use the active workplace and enforce geofencing', function () {
    $this->postJson($this->base.'/check-in', $this->position + ['location_assignment_id' => $this->assignment->id])->assertOk();
    $this->postJson($this->base.'/lunch/start', [...$this->position, 'latitude' => -34.8])->assertUnprocessable();
    expect(Attendance::first()->status)->toBe('checked_in');
    $this->postJson($this->base.'/lunch/end', $this->position)->assertUnprocessable();
});

test('checkout closes an unfinished lunch', function () {
    $this->postJson($this->base.'/check-in', $this->position + ['location_assignment_id' => $this->assignment->id])->assertOk();
    $this->travel(4)->hours();
    $this->postJson($this->base.'/lunch/start', $this->position)->assertOk();
    $this->travel(30)->minutes();
    $this->postJson($this->base.'/check-out')->assertOk()->assertJsonPath('attendance.total_working_seconds', 14400);
    expect(Attendance::first()->lunch_end_time)->not->toBeNull();
});

test('overdue shifts require actual checkout and cannot alter another employee record', function () {
    $this->postJson($this->base.'/check-in', $this->position + ['location_assignment_id' => $this->assignment->id])->assertOk();
    $this->travel(22)->hours();
    $response = $this->postJson($this->base.'/check-out')->assertUnprocessable()
        ->assertJsonPath('requires_forgot_logout_modal', true);
    $id = $response->json('attendance.id');
    $this->postJson($this->base.'/forgot-check-out', ['attendance_id' => $id, 'check_out_time' => '17:00'])
        ->assertOk()->assertJsonPath('attendance.total_working_seconds', 32400);
    Passport::actingAs(User::factory()->create(['user_type_id' => $this->worker->user_type_id]), ['mobile:access']);
    $this->postJson($this->base.'/forgot-check-out', ['attendance_id' => $id, 'check_out_time' => '17:00'])->assertNotFound();
});

test('records are scoped to the employee and fetched three at a time', function () {
    $day = now('Australia/Sydney')->startOfWeek()->toDateString();
    foreach (range(1, 7) as $hour) {
        Attendance::create([
            'employee_id' => $this->worker->id, 'client_id' => $this->company->id,
            'check_in_date' => $day, 'check_in_time' => sprintf('%02d:00:00', $hour),
            'check_out_time' => sprintf('%02d:00:00', $hour + 1), 'status' => 'checked_out', 'total_working_seconds' => 3600,
        ]);
    }
    Attendance::create([
        'employee_id' => User::factory()->create()->id, 'client_id' => $this->company->id,
        'check_in_date' => $day, 'check_in_time' => '08:00:00', 'status' => 'checked_in',
    ]);
    $first = $this->getJson($this->base.'?week_start='.$day)->assertOk()->assertJsonCount(3, 'data')
        ->assertJsonPath('total', 7)->assertJsonPath('completed_seconds', 25200)->assertJsonPath('has_more', true);
    $second = $this->getJson($this->base.'?week_start='.$day.'&cursor='.urlencode($first->json('next_cursor')))
        ->assertOk()->assertJsonCount(3, 'data');
    $last = $this->getJson($this->base.'?week_start='.$day.'&cursor='.urlencode($second->json('next_cursor')))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('has_more', false);
    $ids = array_merge(array_column($first->json('data'), 'id'), array_column($second->json('data'), 'id'), array_column($last->json('data'), 'id'));
    expect(count(array_unique($ids)))->toBe(7);
});

test('malformed cursors fail validation instead of producing a server error', function () {
    $this->getJson($this->base.'?cursor=invalid')->assertUnprocessable();
    $cursor = rtrim(strtr(base64_encode(json_encode(['_pointsToNextItems' => true])), '+/', '-_'), '=');
    $this->getJson($this->base.'?cursor='.$cursor)->assertUnprocessable();
});

test('manual shifts reuse the web calculation and assigned workplace validation', function () {
    $payload = [
        'check_in_date' => now('Australia/Sydney')->toDateString(),
        'check_in_time' => '08:00', 'check_out_time' => '17:00',
        'location_assignment_id' => $this->assignment->id, 'covering_for' => 'Colleague',
    ];
    $this->postJson($this->base, $payload)->assertOk()
        ->assertJsonPath('attendance.total_working_seconds', 32400)
        ->assertJsonPath('attendance.covering_for', 'Colleague');
    $other = User::factory()->create();
    $assignment = $other->locationAssignments()->create(['client_id' => $this->company->id, 'site_id' => null]);
    $this->postJson($this->base, [...$payload, 'location_assignment_id' => $assignment->id])->assertUnprocessable();
    expect(Attendance::count())->toBe(1);
});

test('an active shift can finish after company deactivation but cannot start another', function () {
    $this->postJson($this->base.'/check-in', $this->position + ['location_assignment_id' => $this->assignment->id])->assertOk();
    $this->company->forceFill(['is_active' => false])->save();
    $this->travel(1)->hours();
    $this->postJson($this->base.'/check-out')->assertOk()->assertJsonPath('attendance.total_working_seconds', 3600);
    $this->postJson($this->base.'/check-in', $this->position + ['location_assignment_id' => $this->assignment->id])->assertUnprocessable();
    expect(Attendance::count())->toBe(1);
});

test('mobile attendance submits only owned checked out records for approval', function () {
    Notification::fake();
    $day = now('Australia/Sydney')->toDateString();
    $make = fn (int $userId, ?string $checkout) => Attendance::query()->create([
        'employee_id' => $userId, 'client_id' => $this->company->id,
        'check_in_date' => $day, 'check_in_time' => '08:00:00',
        'check_out_time' => $checkout,
        'status' => $checkout ? 'checked_out' : 'checked_in',
    ]);
    $completed = $make($this->worker->id, '17:00:00');
    $active = $make($this->worker->id, null);
    $other = $make(User::factory()->create()->id, '17:00:00');

    $this->postJson($this->base.'/submit-for-approval', [
        'attendance_ids' => [$active->id],
    ])->assertUnprocessable();
    $this->postJson($this->base.'/submit-for-approval', [
        'attendance_ids' => [$completed->id],
    ])->assertOk()->assertJsonPath('message', 'Attendance submitted for approval successfully.');
    expect($completed->fresh()->approval_status)->toBe('pending');
    expect($completed->fresh()->submitted_for_approval_at)->not->toBeNull();
    expect($other->fresh()->approval_status)->toBeNull();

    $this->postJson($this->base.'/submit-for-approval', [
        'attendance_ids' => [$completed->id],
    ])->assertUnprocessable();
    $this->postJson($this->base.'/submit-for-approval', [
        'attendance_ids' => [$other->id],
    ])->assertForbidden();
});
