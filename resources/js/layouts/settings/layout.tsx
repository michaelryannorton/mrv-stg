import { PageBody, PageHeader } from '@/components/layout/page';
import { TabNav } from '@/components/layout/tab-nav';
import { t } from '@/lib/i18n';
import { usePage } from '@inertiajs/react';

/** The three account screens: one title, a tab for each, and their panels. */
export default function SettingsLayout({ children }: { children: React.ReactNode }) {
    const path = usePage().url.split('?')[0];
    const tabs = [
        { label: t('account.tabProfile'), href: '/settings/profile' },
        { label: t('account.tabPassword'), href: '/settings/password' },
        { label: t('account.tabAppearance'), href: '/settings/appearance' },
    ].map((tab) => ({ ...tab, current: tab.href === path }));

    return (
        <PageBody>
            <PageHeader title={t('account.settings')} facts={t('account.settingsNote')} />
            <TabNav label={t('account.settings')} tabs={tabs} />
            {children}
        </PageBody>
    );
}
