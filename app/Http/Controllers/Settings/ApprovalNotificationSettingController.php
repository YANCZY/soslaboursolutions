<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateApprovalNotificationSettingRequest;
use App\Models\Approvals\ApprovalNotificationSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalNotificationSettingController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('settings/Notifications', [
            'settings' => ApprovalNotificationSetting::query()->findOrFail(1),
        ]);
    }

    public function update(UpdateApprovalNotificationSettingRequest $request): RedirectResponse
    {
        ApprovalNotificationSetting::query()->findOrFail(1)->update($request->validated());

        return back()->with('success', 'Approval notification settings saved.');
    }
}
