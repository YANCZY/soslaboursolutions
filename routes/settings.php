<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\Settings\UserSettingsController;
use App\Http\Controllers\Admin\Settings\CompanySettingsController;
use App\Http\Controllers\Admin\Settings\EmployeeSettingsController;
use App\Http\Controllers\Settings\ProfileImageController;
use App\Http\Controllers\Settings\ProfileDocumentController;
use App\Http\Controllers\Settings\ApprovalNotificationSettingController;



Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');
    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile',[ProfileController::class, 'update'],)->name('profile.update');
    Route::post('settings/profile/image',[ProfileImageController::class, 'store'],)->middleware('throttle:10,1')->name('profile.image.store');
    Route::post('settings/profile/documents', [ProfileDocumentController::class, 'store'],)->middleware('throttle:10,1')->name('profile.documents.store');
    Route::get('settings/profile/documents/{document}',[ProfileDocumentController::class, 'show'],)->whereNumber('document')->name('profile.documents.show');
    Route::delete('settings/profile/documents/{document}',[ProfileDocumentController::class, 'destroy'],)->whereNumber('document')->name('profile.documents.destroy');

});

Route::middleware(['auth', 'verified'])->group(function () {

        // Profile
        Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

        // Security
        Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

        // Passowrd
        Route::put('settings/password', [SecurityController::class, 'update'])
            ->middleware('throttle:6,1')
            ->name('user-password.update');

        // Appearance
        Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

        // ROUTE SUPERADMIN , SOS ADMIN, CLIENT ADMIN
        Route::middleware(['user-type:Superadmin,SOS Admin,Client Admin'])->group(function () {
            Route::get('settings/company', [CompanySettingsController::class, 'index'])
                ->name('settings.company.index');

            Route::get('settings/employee', [EmployeeSettingsController::class, 'index'])
                ->name('settings.employee.index');

            Route::post('settings/employee', [EmployeeSettingsController::class, 'store'])
                ->middleware('active-company:employee')
                ->name('settings.employee.store');

            Route::post(
                'settings/employee/{user}/resend-invitation',
                [EmployeeSettingsController::class, 'resendInvitation']
            )
                ->middleware('throttle:3,1')
                ->middleware('active-company:employee')
                ->name('settings.employee.resend-invitation');

            Route::patch('settings/employee/{user}/toggle-status', [EmployeeSettingsController::class, 'toggleStatus'])
                ->middleware('active-company:employee')
                ->name('settings.employee.toggle-status');

            Route::delete(
                    'settings/employee/{user}',
                    [EmployeeSettingsController::class, 'destroy'],
                )
                    ->whereNumber('user')
                    ->name('settings.employee.destroy');
        });


        // ROUTE SUPERADMIN & SOS ADMIN
        Route::middleware(['user-type:Superadmin,SOS Admin'])->group(function () {
            Route::get('settings/notifications', [ApprovalNotificationSettingController::class, 'edit'])
                ->name('settings.notifications.edit');
            Route::put('settings/notifications', [ApprovalNotificationSettingController::class, 'update'])
                ->name('settings.notifications.update');

            Route::get('settings/users', [UserSettingsController::class, 'index'])
                ->name('settings.users.index');

            Route::post('settings/users', [UserSettingsController::class, 'store'])
                ->middleware('active-company:assignments')
                ->name('settings.users.store');

            Route::post(
                'settings/users/{user}/resend-invitation',
                [UserSettingsController::class, 'resendInvitation']
            )
                ->middleware('throttle:3,1')
                ->name('settings.users.resend-invitation');

            Route::patch('settings/users/{user}', [UserSettingsController::class, 'update'])
                ->name('settings.users.update');

            Route::patch('settings/users/{user}/toggle-status', [UserSettingsController::class, 'toggleStatus'])
                ->name('settings.users.toggle-status');

            Route::patch('settings/company/{client}', [CompanySettingsController::class, 'updateCompany'],)->name('settings.company.update');

            Route::delete('settings/company/{client}',[CompanySettingsController::class, 'destroy'])->name('settings.company.destroy');

            Route::patch('settings/company/{client}/status', [CompanySettingsController::class, 'updateStatus'])->name('settings.company.status');

            Route::patch('settings/company/sites/{site}', [CompanySettingsController::class, 'updateSite'],)->name('settings.company.sites.update');

            Route::patch('settings/company/sites/{site}/status', [CompanySettingsController::class, 'updateSiteStatus'],)->name('settings.company.sites.status');
            Route::patch('settings/company/sites/{site}/location', [CompanySettingsController::class, 'pinSiteLocation'],)->name('settings.company.sites.location');
            Route::get('settings/company/{client}/location',[CompanySettingsController::class, 'companyLocation'],)->name('settings.company.location.show');

            Route::patch('settings/company/{client}/location',[CompanySettingsController::class, 'pinCompanyLocation'],)->name('settings.company.location.update');

            Route::delete(
                'settings/users/{user}',
                [UserSettingsController::class, 'destroy'],
            )
                ->whereNumber('user')
                ->name('settings.users.destroy');
        });


});
