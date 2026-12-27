<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\TravelAllowance;
use App\Services\UserLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ForApprovalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'type' => ['required', Rule::in(['attendance', 'travel-allowance'])],
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected'])],
            'search' => ['sometimes', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $clientIds = $request->user()->clients()->pluck('clients.id')
            ->push($request->user()->client_id)->filter()->unique()->values();

        $query = $input['type'] === 'attendance'
            ? Attendance::query()->with(['user:id,first_name,last_name', 'client:id,company_name', 'site:id,site_name'])
            : TravelAllowance::query()->with(['user:id,first_name,last_name', 'client:id,company_name', 'site:id,site_name']);

        $query->whereNotNull('approval_status')->whereIn('client_id', $clientIds);
        if (isset($input['status'])) {
            $query->where('approval_status', $input['status']);
        }
        if ($search = trim($input['search'] ?? '')) {
            $like = '%'.addcslashes(strtolower($search), '%_\\').'%';
            $query->where(function ($builder) use ($like, $input): void {
                $builder->whereHas('user', function ($user) use ($like): void {
                    $user->whereRaw('LOWER(first_name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(last_name) LIKE ?', [$like]);
                })->orWhereHas('client', fn ($client) => $client->whereRaw('LOWER(company_name) LIKE ?', [$like]));
                if ($input['type'] === 'travel-allowance') {
                    $builder->orWhereRaw('LOWER(description) LIKE ?', [$like]);
                } else {
                    $builder->orWhereRaw('LOWER(covering_for) LIKE ?', [$like]);
                }
            });
        }

        $dateColumn = $input['type'] === 'attendance' ? 'check_in_date' : 'date';
        $page = $query->orderByDesc('submitted_for_approval_at')
            ->orderByDesc($dateColumn)->orderByDesc('id')->simplePaginate(15);

        return response()->json([
            'data' => $page->getCollection()->map(function ($record) use ($input): array {
                $common = [
                    'id' => $record->id,
                    'date' => $input['type'] === 'attendance'
                        ? $record->check_in_date?->format('Y-m-d') : $record->date,
                    'name' => $input['type'] === 'attendance'
                        ? trim(($record->user?->first_name ?? '').' '.($record->user?->last_name ?? ''))
                        : $record->name,
                    'company' => UserLocationService::label($record->client, $record->site) ?: '-',
                    'approval_status' => $record->approval_status,
                ];

                return $input['type'] === 'attendance' ? [
                    ...$common,
                    'covering_for' => $record->covering_for,
                    'check_in' => $record->check_in_time,
                    'check_out' => $record->check_out_time,
                    'total_work_hours' => (int) $record->total_working_seconds,
                    'total_overtime' => 0,
                ] : [
                    ...$common,
                    'description' => $record->description,
                    'rate' => (string) $record->rate,
                    'quantity' => (int) $record->quantity,
                    'amount' => (string) $record->amount,
                ];
            })->values(),
            'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }
}
