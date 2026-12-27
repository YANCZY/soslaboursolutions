<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Requests\TravelAllowance\MobileStoreTravelAllowanceRequest;
use App\Http\Requests\TravelAllowance\MobileTravelAllowanceIndexRequest;
use App\Models\TravelAllowance;
use App\Services\UserLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TravelAllowanceController extends Controller
{
    public function options(MobileTravelAllowanceIndexRequest $request, UserLocationService $locations): JsonResponse
    {
        $options = $locations->options($request->user())->map(fn (array $option): array => [
            'id' => $option['id'],
            'label' => $option['label'],
            'travel_allowance' => $option['travel_allowance'],
            'travel_allowance_currency' => $option['travel_allowance_currency'],
        ]);

        return response()->json(['locations' => $options]);
    }

    public function index(MobileTravelAllowanceIndexRequest $request, UserLocationService $locations): JsonResponse
    {
        $input = $request->validated();
        $query = TravelAllowance::query()->where('user_id', $request->user()->id);

        if (! empty($input['search'])) {
            $search = addcslashes(strtolower(trim($input['search'])), '%_\\');
            $query->where(function ($builder) use ($search): void {
                $builder->whereRaw('LOWER(description) LIKE ?', ["%{$search}%"])
                    ->orWhereHas('client', fn ($client) => $client->whereRaw('LOWER(company_name) LIKE ?', ["%{$search}%"]))
                    ->orWhereHas('site', fn ($site) => $site->whereRaw('LOWER(site_name) LIKE ?', ["%{$search}%"]));
            });
        }
        if (isset($input['date_from'])) $query->whereDate('date', '>=', $input['date_from']);
        if (isset($input['date_to'])) $query->whereDate('date', '<=', $input['date_to']);
        if (isset($input['status'])) {
            $input['status'] === 'not_submitted'
                ? $query->whereNull('approval_status')
                : $query->where('approval_status', $input['status']);
        }
        if (isset($input['location_assignment_id'])) {
            $selected = $locations->options($request->user())
                ->firstWhere('id', (int) $input['location_assignment_id']);
            if (! $selected) {
                throw ValidationException::withMessages([
                    'location_assignment_id' => 'Select an active location assigned to this user.',
                ]);
            }
            $query->where('client_id', $selected['client_id']);
            $selected['site_id'] === null
                ? $query->whereNull('site_id')
                : $query->where('site_id', $selected['site_id']);
        }

        $cursor = isset($input['cursor']) ? Cursor::fromEncoded($input['cursor']) : null;
        if (isset($input['cursor']) && (! $cursor || Validator::make($cursor->toArray(), [
            'date' => ['required', 'date_format:Y-m-d'],
            'id' => ['required', 'integer', 'min:1'],
            '_pointsToNextItems' => ['accepted'],
        ])->fails())) {
            throw ValidationException::withMessages(['cursor' => 'Invalid travel allowance cursor. Refresh the records.']);
        }

        $page = $query->with(['client:id,company_name', 'site:id,site_name'])
            ->orderByDesc('date')->orderByDesc('id')
            ->cursorPaginate(15, ['*'], 'cursor', $cursor);

        return response()->json([
            'data' => $page->getCollection()->map(fn (TravelAllowance $record) => $this->record($record))->values(),
            'next_cursor' => $page->nextCursor()?->encode(),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    public function store(MobileStoreTravelAllowanceRequest $request, UserLocationService $locations): JsonResponse
    {
        $input = $request->validated();
        $rateCents = (int) round((float) $input['rate'] * 100);
        $quantity = (int) $input['quantity'];
        if ($rateCents * $quantity > 9999999999) {
            throw ValidationException::withMessages(['quantity' => 'Amount exceeds the allowed maximum.']);
        }

        $user = $request->user();
        $record = DB::transaction(function () use ($user, $locations, $input, $rateCents, $quantity): TravelAllowance {
            $location = $locations->resolve($user, (int) $input['location_assignment_id']);

            return TravelAllowance::query()->create([
                'user_id' => $user->id,
                'client_id' => $location->client_id,
                'site_id' => $location->site_id,
                'date' => $input['date'],
                'name' => trim(implode(' ', array_filter([$user->first_name, $user->last_name]))),
                'description' => $input['description'] ?? null,
                'rate' => number_format($rateCents / 100, 2, '.', ''),
                'quantity' => $quantity,
                'amount' => number_format($rateCents * $quantity / 100, 2, '.', ''),
            ]);
        });
        $record->load(['client:id,company_name', 'site:id,site_name']);

        return response()->json(['data' => $this->record($record)], 201);
    }

    private function record(TravelAllowance $record): array
    {
        return [
            'id' => $record->id,
            'date' => $record->date,
            'name' => $record->name,
            'company' => $record->client?->company_name ?? '',
            'site' => $record->site?->site_name,
            'description' => $record->description,
            'rate' => (string) $record->rate,
            'quantity' => (int) $record->quantity,
            'amount' => (string) $record->amount,
            'approval_status' => $record->approval_status,
        ];
    }
}
