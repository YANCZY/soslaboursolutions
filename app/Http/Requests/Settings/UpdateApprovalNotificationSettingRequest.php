<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateApprovalNotificationSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->userType?->user_type_name, ['Superadmin', 'SOS Admin'], true);
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (['specific_emails', 'cc_emails'] as $field) {
            $value = $this->input($field, []);
            if (is_array($value)) {
                $normalized[$field] = array_values(array_map(
                    fn ($email) => is_string($email) ? mb_strtolower(trim($email)) : $email,
                    $value,
                ));
            }
        }
        $this->merge($normalized);
    }

    public function rules(): array
    {
        return [
            'email_enabled' => ['required', 'boolean'],
            'send_to_client_admins' => ['required', 'boolean'],
            'send_to_specific_emails' => ['required', 'boolean'],
            'specific_emails' => ['required', 'array', 'max:30'],
            'specific_emails.*' => ['required', 'email:rfc', 'max:254', 'distinct'],
            'cc_enabled' => ['required', 'boolean'],
            'cc_emails' => ['required', 'array', 'max:30'],
            'cc_emails.*' => ['required', 'email:rfc', 'max:254', 'distinct'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $specific = $this->input('specific_emails', []);
            $cc = $this->input('cc_emails', []);
            $specific = is_array($specific) ? array_filter($specific, 'is_string') : [];
            $cc = is_array($cc) ? array_filter($cc, 'is_string') : [];

            if (! $this->boolean('email_enabled')) {
                return;
            }

            if (! $this->boolean('send_to_client_admins') && ! $this->boolean('send_to_specific_emails')) {
                $validator->errors()->add('email_enabled', 'Select at least one To recipient option.');
            }
            if ($this->boolean('send_to_specific_emails') && count($specific) === 0) {
                $validator->errors()->add('specific_emails', 'Enter at least one recipient email.');
            }
            if ($this->boolean('cc_enabled') && count($cc) === 0) {
                $validator->errors()->add('cc_emails', 'Enter at least one CC email.');
            }
            if (array_intersect($specific, $cc)) {
                $validator->errors()->add('cc_emails', 'An address cannot appear in both To and CC.');
            }
        }];
    }
}
