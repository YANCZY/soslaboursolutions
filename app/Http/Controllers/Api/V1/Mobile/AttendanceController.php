<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\MobileAttendanceIndexRequest;
use App\Http\Resources\Attendance\MobileAttendanceResource;
use App\Models\Attendance;
use App\Services\UserLocationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    public function state(Request $request, UserLocationService $locations): JsonResponse
    {
        $user = $request->user();
        $assignments = $user->locationAssignments()->with(['company', 'site'])->get()->keyBy('id');
        $options = $locations->options($user)->map(function (array $option) use ($assignments): array {
            $assignment = $assignments->get($option['id']);

            return [
                'id' => $option['id'],
                'client_id' => $option['client_id'],
                'site_id' => $option['site_id'],
                'company' => $assignment->company->company_name,
                'site' => $assignment->site?->site_name,
                'start_shift' => $option['start_shift'],
                'end_shift' => $option['end_shift'],
            ];
        })->values();

        $base = Attendance::query()->with(['client:id,company_name', 'site:id,site_name'])
            ->where('employee_id', $user->id)->whereNotNull('check_in_time');
        $active = (clone $base)->whereNull('check_out_time')
            ->orderByDesc('check_in_date')->orderByDesc('check_in_time')->orderByDesc('id')->first();
        $latest = $active ?? (clone $base)
            ->whereDate('check_in_date', now($this->timezone($request))->toDateString())
            ->orderByDesc('check_in_time')->orderByDesc('id')->first();

        return response()->json([
            'server_now' => now()->toIso8601String(),
            'timezone' => $this->timezone($request),
            'locations' => $options,
            'attendance' => $latest ? (new MobileAttendanceResource($latest))->resolve($request) : null,
        ]);
    }

    public function index(MobileAttendanceIndexRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $week = CarbonImmutable::parse($validated['week_start'] ?? now($this->timezone($request))->toDateString(), $this->timezone($request))->startOfWeek();
        $query = Attendance::query()->where('employee_id', $request->user()->id)->whereNotNull('check_in_time')
            ->whereBetween('check_in_date', [$week->toDateString(), $week->addDays(6)->toDateString()]);
        $cursor = isset($validated['cursor']) ? Cursor::fromEncoded($validated['cursor']) : null;
        if (isset($validated['cursor']) && ! $cursor) {
            throw ValidationException::withMessages(['cursor' => 'Invalid attendance cursor. Refresh the records.']);
        }
        if ($cursor && Validator::make($cursor->toArray(), [
            'check_in_date' => ['required', 'date'],
            'check_in_time' => ['required', 'date_format:H:i:s'],
            'id' => ['required', 'integer', 'min:1'],
            '_pointsToNextItems' => ['accepted'],
        ])->fails()) {
            throw ValidationException::withMessages(['cursor' => 'Invalid attendance cursor. Refresh the records.']);
        }

        $total = (clone $query)->count();
        $seconds = (clone $query)->whereNotNull('check_out_time')->sum('total_working_seconds');
        $page = $query->with(['client:id,company_name', 'site:id,site_name'])
            ->orderByDesc('check_in_date')->orderByDesc('check_in_time')->orderByDesc('id')
            ->cursorPaginate(3, ['*'], 'cursor', $cursor);

        return response()->json([
            'data' => $page->getCollection()->map(fn ($record) => (new MobileAttendanceResource($record))->resolve($request)),
            'next_cursor' => $page->nextCursor()?->encode(),
            'has_more' => $page->hasMorePages(),
            'total' => $total,
            'completed_seconds' => (int) $seconds,
        ]);
    }

    private function timezone(Request $request): string
    {
        $timezone = $request->header('X-Timezone');

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : config('app.timezone');
    }
}
