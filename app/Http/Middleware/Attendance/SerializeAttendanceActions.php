<?php

namespace App\Http\Middleware\Attendance;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class SerializeAttendanceActions
{
    public function handle(Request $request, Closure $next): Response
    {
        return DB::transaction(function () use ($request, $next): Response {
            // Web and mobile actions for one employee must not race each other.
            $request->user()->newQuery()->whereKey($request->user()->getKey())
                ->lockForUpdate()->firstOrFail();

            return $next($request);
        });
    }
}
