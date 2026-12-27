<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\LocationEnrichmentController;
use Laravel\Passport\Http\Middleware\EnsureClientIsResourceOwner;
use App\Http\Controllers\Api\V1\MobileAuthController;
use App\Http\Middleware\Mobile\EnsureMobileAccess;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\SiteController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\Mobile\AttendanceController as MobileAttendanceController;
use App\Http\Controllers\Api\V1\Mobile\TravelAllowanceController as MobileTravelAllowanceController;
use App\Http\Controllers\Api\V1\Mobile\ForApprovalController as MobileForApprovalController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\TravelAllowance\TravelAllowanceController;
use App\Http\Middleware\Attendance\SerializeAttendanceActions;
use App\Http\Middleware\PrepareAttendanceWorkplace;

Route::get('/user', [MobileAuthController::class, 'me'])
    ->middleware(['auth:api', EnsureMobileAccess::class]);

Route::prefix('v1')
    ->name('api.v1.')
    ->group(function (): void {
        Route::prefix('mobile/for-approvals')->name('mobile.for-approvals.')
            ->middleware([
                'auth:api', EnsureMobileAccess::class,
                'user-type:Superadmin,SOS Admin,Client Admin',
                'throttle:60,1',
            ])->group(function (): void {
                Route::get('/', [MobileForApprovalController::class, 'index'])->name('index');
                Route::patch('attendance/{attendance}/approve', [AttendanceController::class, 'approve'])
                    ->middleware('active-company:attendance')->name('attendance.approve');
                Route::patch('attendance/{attendance}/reject', [AttendanceController::class, 'reject'])
                    ->middleware('active-company:attendance')->name('attendance.reject');
                Route::patch('travel-allowance/{travelAllowance}/approve', [TravelAllowanceController::class, 'approve'])
                    ->middleware('active-company:travel')->name('travel-allowance.approve');
                Route::patch('travel-allowance/{travelAllowance}/reject', [TravelAllowanceController::class, 'reject'])
                    ->middleware('active-company:travel')->name('travel-allowance.reject');
            });

        Route::prefix('mobile/travel-allowance')->name('mobile.travel-allowance.')
            ->middleware([
                'auth:api', EnsureMobileAccess::class,
                'user-type:Superadmin,SOS Admin,SOS Standard,Client Admin,Client Standard,Contractor',
                'throttle:60,1',
            ])->group(function (): void {
                Route::get('options', [MobileTravelAllowanceController::class, 'options'])->name('options');
                Route::get('/', [MobileTravelAllowanceController::class, 'index'])->name('index');
                Route::post('/', [MobileTravelAllowanceController::class, 'store'])->name('store');
                Route::post('submit-for-approval', [TravelAllowanceController::class, 'submitForApproval'])
                    ->middleware('active-company:travel')->name('submit-for-approval');
            });

        Route::prefix('mobile/attendance')->name('mobile.attendance.')
            ->middleware([
                'auth:api', EnsureMobileAccess::class,
                'user-type:Superadmin,SOS Admin,SOS Standard,Client Admin,Client Standard,Contractor',
                'throttle:60,1',
            ])->group(function (): void {
                Route::get('state', [MobileAttendanceController::class, 'state'])->name('state');
                Route::get('/', [MobileAttendanceController::class, 'index'])->name('index');
                Route::post('check-in', [AttendanceController::class, 'checkIn'])
                    ->middleware([PrepareAttendanceWorkplace::class, SerializeAttendanceActions::class, 'active-company:attendance'])->name('check-in');
                Route::post('lunch/start', [AttendanceController::class, 'startLunch'])
                    ->middleware([PrepareAttendanceWorkplace::class, SerializeAttendanceActions::class, 'active-company:attendance'])->name('lunch.start');
                Route::post('lunch/end', [AttendanceController::class, 'endLunch'])
                    ->middleware([PrepareAttendanceWorkplace::class, SerializeAttendanceActions::class, 'active-company:attendance'])->name('lunch.end');
                Route::post('check-out', [AttendanceController::class, 'checkOut'])
                    ->middleware([SerializeAttendanceActions::class, 'active-company:attendance'])->name('check-out');
                Route::post('forgot-check-out', [AttendanceController::class, 'storeForgotCheckOut'])
                    ->middleware([SerializeAttendanceActions::class, 'active-company:attendance'])->name('forgot-check-out');
                Route::post('/', [AttendanceController::class, 'store'])
                    ->middleware([SerializeAttendanceActions::class, 'active-company:attendance'])->name('store');
                Route::post('submit-for-approval', [AttendanceController::class, 'submitForApproval'])
                    ->middleware('active-company:attendance')->name('submit-for-approval');
            });

        Route::prefix('mobile/auth')
        ->name('mobile.auth.')
        ->group(function (): void {
            Route::post('login', [MobileAuthController::class, 'login'])
                ->middleware('throttle:mobile-login')
                ->name('login');

            Route::post('two-factor', [MobileAuthController::class, 'twoFactor'])
                ->middleware('throttle:mobile-two-factor')
                ->name('two-factor');

            Route::middleware([
                'auth:api',
                EnsureMobileAccess::class,
                'throttle:60,1',
            ])->group(function (): void {
                Route::get('me', [MobileAuthController::class, 'me'])
                    ->name('me');

                Route::post('logout', [MobileAuthController::class, 'logout'])
                    ->name('logout');
            });
        });

        Route::post('/location-enrichment', LocationEnrichmentController::class)->middleware(EnsureClientIsResourceOwner::using('location-enrichment:write',),)->name('location-enrichment.store');
        Route::post('companies', [CompanyController::class, 'store'])
            ->middleware([EnsureClientIsResourceOwner::using('companies:create'),'throttle:60,1',])->name('companies.store');
        Route::post('sites', [SiteController::class, 'store'])
            ->middleware([EnsureClientIsResourceOwner::using('sites:create'),'throttle:60,1',])->name('sites.store');
        Route::post('users', [UserController::class, 'store'])
            ->middleware([EnsureClientIsResourceOwner::using('users:create'),'throttle:60,1',])->name('users.store');

});
