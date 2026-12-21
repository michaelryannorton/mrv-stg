import { PageBody, PageHeader } from '@/components/layout/page';
import { TabNav } from '@/components/layout/tab-nav';
import { isStaff } from '@/lib/audience';
import { t } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** The three account screens: one title, a tab for each, and their panels. */
export default function SettingsLayout({ children }: { children: React.ReactNode }) {
    const { url, props } = usePage<SharedData>();
    const path = url.split('?')[0];
    const tabs = [
        { label: t('account.tabProfile'), href: '/settings/profile' },
        { label: t('account.tabPassword'), href: '/settings/password' },
        // Dark mode applies to the staff screens only (decisions/2026-12-20-shell-by-audience.md).
        ...(isStaff(props.auth) ? [{ label: t('account.tabAppearance'), href: '/settings/appearance' }] : []),
    ].map((tab) => ({ ...tab, current: tab.href === path }));

    return (
        <PageBody>
            <PageHeader title={t('account.settings')} facts={t('account.settingsNote')} />
            <TabNav label={t('account.settings')} tabs={tabs} />
            {children}
        </PageBody>
    );
}
