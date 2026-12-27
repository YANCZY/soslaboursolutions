<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';

type Settings = {
    email_enabled: boolean;
    send_to_client_admins: boolean;
    send_to_specific_emails: boolean;
    specific_emails: string[] | null;
    cc_enabled: boolean;
    cc_emails: string[] | null;
};

const props = defineProps<{ settings: Settings }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Settings', href: '/settings' },
            { title: 'Notifications', href: '/settings/notifications' },
        ],
    },
});

const form = useForm({
    email_enabled: props.settings.email_enabled,
    send_to_client_admins: props.settings.send_to_client_admins,
    send_to_specific_emails: props.settings.send_to_specific_emails,
    specific_emails: props.settings.specific_emails ?? [],
    cc_enabled: props.settings.cc_enabled,
    cc_emails: props.settings.cc_emails ?? [],
});

const specificEmailsText = ref(form.specific_emails.join(', '));
const ccEmailsText = ref(form.cc_emails.join(', '));
const parseEmails = (value: string) =>
    value
        .split(/[\s,;]+/)
        .map((email) => email.trim())
        .filter(Boolean);

const save = () => {
    form.specific_emails = parseEmails(specificEmailsText.value);
    form.cc_emails = parseEmails(ccEmailsText.value);
    form.put('/settings/notifications', { preserveScroll: true });
};
</script>

<template>
    <Head title="Notification configuration" />
    <div class="space-y-6">
        <Heading
            variant="small"
            title="Notification configuration"
            description="Choose when approval submissions are also sent by email. In-app notifications remain available."
        />

        <form class="max-w-3xl space-y-5" @submit.prevent="save">
            <div
                class="flex items-center justify-between gap-4 rounded-lg border bg-card p-4"
            >
                <div>
                    <label for="email-enabled" class="font-medium"
                        >Email notifications</label
                    >
                    <p class="text-sm text-muted-foreground">
                        Off by default. Turning this on reveals the email
                        recipient options.
                    </p>
                </div>
                <Switch
                    id="email-enabled"
                    v-model="form.email_enabled"
                    :class="form.email_enabled ? 'bg-primary' : 'bg-muted'"
                />
            </div>
            <InputError :message="form.errors.email_enabled" />

            <div
                v-if="form.email_enabled"
                class="space-y-4 rounded-lg border bg-card p-4 sm:p-6"
            >
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <label for="client-admins" class="font-medium"
                            >Assigned Client Admins</label
                        >
                        <p class="text-sm text-muted-foreground">
                            Email active Client Admins assigned to each record's
                            company. Separate companies receive separate emails.
                        </p>
                    </div>
                    <Switch
                        id="client-admins"
                        v-model="form.send_to_client_admins"
                        :class="
                            form.send_to_client_admins
                                ? 'bg-primary'
                                : 'bg-muted'
                        "
                    />
                </div>

                <div class="space-y-2 border-t pt-4">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <label for="specific-emails" class="font-medium"
                                >Specific To addresses</label
                            >
                            <p class="text-sm text-muted-foreground">
                                These addresses receive submissions for every
                                company.
                            </p>
                        </div>
                        <Switch
                            id="specific-emails"
                            v-model="form.send_to_specific_emails"
                            :class="
                                form.send_to_specific_emails
                                    ? 'bg-primary'
                                    : 'bg-muted'
                            "
                        />
                    </div>
                    <template v-if="form.send_to_specific_emails">
                        <textarea
                            v-model="specificEmailsText"
                            aria-label="Specific To email addresses"
                            rows="3"
                            class="w-full rounded-md border bg-background p-3 text-sm"
                            placeholder="person@example.com, team@example.com"
                        />
                        <p class="text-xs text-muted-foreground">
                            Separate addresses with a comma, semicolon, space,
                            or new line.
                        </p>
                        <InputError :message="form.errors.specific_emails" />
                        <InputError
                            :message="form.errors['specific_emails.0']"
                        />
                    </template>
                </div>

                <div class="space-y-2 border-t pt-4">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <label for="cc-emails" class="font-medium"
                                >CC addresses</label
                            >
                            <p class="text-sm text-muted-foreground">
                                Copy these addresses on each company email.
                            </p>
                        </div>
                        <Switch
                            id="cc-emails"
                            v-model="form.cc_enabled"
                            :class="form.cc_enabled ? 'bg-primary' : 'bg-muted'"
                        />
                    </div>
                    <template v-if="form.cc_enabled">
                        <textarea
                            v-model="ccEmailsText"
                            aria-label="CC email addresses"
                            rows="3"
                            class="w-full rounded-md border bg-background p-3 text-sm"
                            placeholder="manager@example.com, accounts@example.com"
                        />
                        <p class="text-xs text-muted-foreground">
                            Separate addresses with a comma, semicolon, space,
                            or new line.
                        </p>
                        <InputError :message="form.errors.cc_emails" />
                        <InputError :message="form.errors['cc_emails.0']" />
                    </template>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing">{{
                    form.processing ? 'Saving...' : 'Save changes'
                }}</Button>
                <p
                    v-if="form.recentlySuccessful"
                    class="text-sm text-emerald-700"
                >
                    Settings saved.
                </p>
            </div>
        </form>
    </div>
</template>
