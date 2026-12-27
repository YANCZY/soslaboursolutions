<?php

namespace App\Models\Approvals;

use Illuminate\Database\Eloquent\Model;

class ApprovalNotificationSetting extends Model
{
    protected $fillable = [
        'email_enabled',
        'send_to_client_admins',
        'send_to_specific_emails',
        'specific_emails',
        'cc_enabled',
        'cc_emails',
    ];

    protected function casts(): array
    {
        return [
            'email_enabled' => 'boolean',
            'send_to_client_admins' => 'boolean',
            'send_to_specific_emails' => 'boolean',
            'specific_emails' => 'array',
            'cc_enabled' => 'boolean',
            'cc_emails' => 'array',
        ];
    }
}
