import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import AccountLayout from '@/layouts/account-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { rich, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function ConfirmEmail({ email, action }: { email: string | null; action: string }) {
    const form = useForm({});
    const breadcrumbs: BreadcrumbItem[] = [{ title: t('account.title'), href: '/settings/profile' }];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(action);
    };

    return (
        <AccountLayout breadcrumbs={breadcrumbs}>
            <Head title={t('account.confirmTitle')} />
            <SettingsLayout>
                <Panel title={t('account.confirmTitle')}>
                    {email ? (
                        <form onSubmit={submit} className="space-y-4">
                            <p className="text-sm">{t('account.confirmNote', { email })}</p>
                            <Button type="submit" disabled={form.processing}>
                                {t('account.confirmButton')}
                            </Button>
                        </form>
                    ) : (
                        <p className="text-sm">
                            {rich('account.confirmStale', {
                                link: (
                                    <Link href={route('profile.edit')} className="underline underline-offset-4">
                                        {t('account.goToSettings')}
                                    </Link>
                                ),
                            })}
                        </p>
                    )}
                </Panel>
            </SettingsLayout>
        </AccountLayout>
    );
}
