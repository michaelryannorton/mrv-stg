import { Acceptance } from '@/components/groups/acceptance';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
import { rich, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function AcceptTerms() {
    const form = useForm({ adult: false, terms: false });
    const breadcrumbs: BreadcrumbItem[] = [{ title: t('nav.groups'), href: '/groups' }];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.accept.store'));
    };

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('accept.title')} />
            <PageBody className="max-w-md">
                <PageHeader title={t('accept.title')} />
                <form onSubmit={submit} className="bg-card border-border flex flex-col gap-4 rounded-xl border p-4">
                    <p className="text-sm">{t('accept.intro')}</p>
                    <Acceptance
                        adult={form.data.adult}
                        terms={form.data.terms}
                        onChange={(key, value) => form.setData((data) => ({ ...data, [key]: value }))}
                        errors={form.errors}
                        hasRules={false}
                    />
                    <div>
                        <Button type="submit" disabled={form.processing}>
                            {t('common.continue')}
                        </Button>
                    </div>
                    <p className="text-muted-foreground text-sm">
                        {rich('accept.decline', {
                            link: (
                                <Link href={route('profile.edit')} className="underline underline-offset-4">
                                    {t('accept.declineLink')}
                                </Link>
                            ),
                        })}
                    </p>
                </form>
            </PageBody>
        </MemberLayout>
    );
}
