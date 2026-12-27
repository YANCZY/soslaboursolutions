<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        href: '/settings/profile',
    },
    {
        title: 'Security',
        href: '/settings/security',
    },
    {
        title: 'Appearance',
        href: '/settings/appearance',
    },
    {
        title: 'Notifications',
        href: '/settings/notifications',
    },
    {
        title: 'Company',
        href: '/settings/company'
    },
    {
        title: 'Users',
        href: '/settings/employee',
    },
    {
        title: 'All Users',
        href: '/settings/users',
    },
];

const page = usePage();

const visibleSidebarNavItems = computed(() => {
    const userType = page.props.auth.user_type;

    if (['Superadmin', 'SOS Admin'].includes(userType ?? '')) {
        return sidebarNavItems;
    }

    if (userType === 'Client Admin') {
        return sidebarNavItems.filter((item) =>
            ['Profile', 'Security', 'Appearance', 'Company', 'Users'].includes(item.title),
        );
    }

    return sidebarNavItems.filter((item) =>
        ['Profile', 'Security', 'Appearance'].includes(item.title),
    );
});

const { isCurrentOrParentUrl } = useCurrentUrl();
</script>

<template>
    <div class="px-4 py-6">
        <Heading
            title="Settings"
            description="Manage your profile and account settings"
        />

        <div class="flex flex-col lg:flex-row lg:space-x-12">
            <aside class="w-full max-w-xl lg:w-48">
                <nav
                    class="flex flex-col space-y-1 space-x-0"
                    aria-label="Settings"
                >
                    <Button
                        v-for="item in visibleSidebarNavItems"
                        :key="toUrl(item.href)"
                        variant="ghost"
                        :class="[
                            'w-full justify-start',
                            { 'bg-muted': isCurrentOrParentUrl(item.href) },
                        ]"
                        as-child
                    >
                        <Link :href="item.href">
                            <component :is="item.icon" class="h-4 w-4" />
                            {{ item.title }}
                        </Link>
                    </Button>
                </nav>
            </aside>

            <Separator class="my-6 lg:hidden" />

            <div class="min-w-0 flex-1">
                <section class="w-full max-w-5xl space-y-12">
                    <slot />
                </section>
            </div>
        </div>
    </div>
</template>
