<?php

namespace App\Http\Resources\Attendance;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MobileAttendanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $timezone = $request->header('X-Timezone');
        if (! in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = config('app.timezone');
        }

        $date = $this->check_in_date->format('Y-m-d');
        $checkIn = $this->check_in_time
            ? CarbonImmutable::parse($date.' '.$this->check_in_time, $timezone) : null;
        $checkOut = $this->check_out_time
            ? CarbonImmutable::parse($date.' '.$this->check_out_time, $timezone) : null;
        if ($checkOut && $checkIn && $checkOut->lessThanOrEqualTo($checkIn)) {
            $checkOut = $checkOut->addDay();
        }
        $lunchStart = $this->lunch_start_time
            ? CarbonImmutable::parse($date.' '.$this->lunch_start_time, $timezone) : null;
        if ($lunchStart && $checkIn && $lunchStart->lessThan($checkIn)) {
            $lunchStart = $lunchStart->addDay();
        }
        $lunchEnd = $this->lunch_end_time
            ? CarbonImmutable::parse(($lunchStart?->toDateString() ?? $date).' '.$this->lunch_end_time, $timezone) : null;
        if ($lunchEnd && $lunchStart && $lunchEnd->lessThan($lunchStart)) {
            $lunchEnd = $lunchEnd->addDay();
        }

        return [
            'id' => $this->id,
            'check_in_date' => $date,
            'status' => $this->status,
            'approval_status' => $this->approval_status,
            'location' => [
                'client_id' => $this->client_id,
                'site_id' => $this->site_id,
                'company' => $this->client?->company_name ?? 'Unavailable company',
                'site' => $this->site?->site_name,
            ],
            'check_in_at' => $checkIn?->toIso8601String(),
            'check_out_at' => $checkOut?->toIso8601String(),
            'lunch_start_at' => $lunchStart?->toIso8601String(),
            'lunch_end_at' => $lunchEnd?->toIso8601String(),
            'lunch_seconds' => $lunchStart && $lunchEnd
                ? max(0, (int) $lunchStart->diffInSeconds($lunchEnd)) : 0,
            'total_working_seconds' => $this->total_working_seconds,
            'covering_for' => $this->covering_for,
        ];
    }
}
