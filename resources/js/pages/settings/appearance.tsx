import { Head } from '@inertiajs/react';

import AppearanceTabs from '@/components/appearance-tabs';
import { Panel } from '@/components/layout/panel';
import { type BreadcrumbItem } from '@/types';

import AccountLayout from '@/layouts/account-layout';
import SettingsLayout from '@/layouts/settings/layout';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Appearance settings',
        href: '/settings/appearance',
    },
];

export default function Appearance() {
    return (
        <AccountLayout breadcrumbs={breadcrumbs}>
            <Head title="Appearance settings" />

            <SettingsLayout>
                <Panel title="Appearance settings" description="Update your account's appearance settings">
                    <AppearanceTabs />
                </Panel>
            </SettingsLayout>
        </AccountLayout>
    );
}
