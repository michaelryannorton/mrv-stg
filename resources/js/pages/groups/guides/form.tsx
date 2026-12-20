import InputError from '@/components/input-error';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface FormProps {
    group: { name: string; slug: string };
    guide: { uuid: string; title: string; body: string } | null;
}

export default function GuideForm({ group, guide }: FormProps) {
    const form = useForm({ title: guide?.title ?? '', body: guide?.body ?? '' });
    const back = guide ? route('groups.guides.show', [group.slug, guide.uuid]) : route('groups.guides.index', group.slug);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('guide.title'), href: `/groups/${group.slug}/guides` },
        { title: t(guide ? 'guide.edit' : 'guide.write'), href: '' },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (guide) {
            form.put(route('groups.guides.update', [group.slug, guide.uuid]));
        } else {
            form.post(route('groups.guides.store', group.slug));
        }
    };

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t(guide ? 'guide.edit' : 'guide.write')} />
            <PageBody className="gap-4 md:gap-5">
                <PageHeader title={t(guide ? 'guide.edit' : 'guide.write')} facts={group.name} />
                <form onSubmit={submit} className="flex flex-col gap-4">
                    <FormSection title={t('guide.title')}>
                        <div className="grid gap-2">
                            <Label htmlFor="guide-title">{t('guide.name')}</Label>
                            <Input
                                id="guide-title"
                                maxLength={150}
                                required
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                            />
                            <InputError message={form.errors.title} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="guide-body">{t('guide.body')}</Label>
                            <Textarea
                                id="guide-body"
                                rows={16}
                                maxLength={20000}
                                required
                                value={form.data.body}
                                onChange={(e) => form.setData('body', e.target.value)}
                                aria-describedby="guide-help"
                            />
                            <p id="guide-help" className="text-muted-foreground text-xs">
                                {t('guide.help')}
                            </p>
                            <InputError message={form.errors.body} />
                        </div>
                    </FormSection>
                    <SaveBar>
                        <Button variant="outline" asChild>
                            <Link href={back}>{t('common.cancel')}</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {t('common.save')}
                        </Button>
                    </SaveBar>
                </form>
            </PageBody>
        </MemberLayout>
    );
}
