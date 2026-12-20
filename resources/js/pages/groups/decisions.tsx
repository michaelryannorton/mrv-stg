import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface Decision {
    id: number;
    what: string;
    group: string;
    when: string;
    title: string | null;
    text: string | null;
    picture: string | null;
    status: string | null;
    note: string | null;
    canAppeal: boolean;
}

function Appeal({ decision }: { decision: Decision }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ body: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.decisions.appeal', decision.id), { preserveScroll: true });
    };

    if (!open) {
        return (
            <div>
                <Button variant="outline" size="sm" onClick={() => setOpen(true)}>
                    {t('appeal.start')}
                </Button>
            </div>
        );
    }

    return (
        <form onSubmit={submit} className="flex flex-col gap-2">
            <Label htmlFor={`appeal-${decision.id}`}>{t('appeal.why')}</Label>
            <Textarea
                id={`appeal-${decision.id}`}
                rows={4}
                maxLength={2000}
                required
                autoFocus
                value={form.data.body}
                onChange={(e) => form.setData('body', e.target.value)}
            />
            <InputError message={form.errors.body} />
            <p className="text-muted-foreground text-xs">{t('appeal.once')}</p>
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    {t('appeal.send')}
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => setOpen(false)}>
                    {t('common.cancel')}
                </Button>
            </div>
        </form>
    );
}

export default function Decisions({ decisions }: { decisions: Decision[] }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: t('decisions.title'), href: '/groups/decisions' },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('decisions.title')} />
            <PageBody>
                <Flash />
                <PageHeader title={t('decisions.title')} />
                {decisions.length === 0 ? (
                    <p className="text-sm">{t('decisions.none')}</p>
                ) : (
                    <ul className="flex flex-col gap-3">
                        {decisions.map((decision) => (
                            <li key={decision.id} className="bg-card border-border flex flex-col gap-2 rounded-xl border p-4 text-sm">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <h2 className="font-medium">{decision.what}</h2>
                                    {decision.status && <Badge variant="outline">{decision.status}</Badge>}
                                </div>
                                <p className="text-muted-foreground text-xs">{[decision.group, decision.when].filter(Boolean).join(' · ')}</p>
                                {decision.picture && (
                                    <img src={decision.picture} alt={t('photo.inQuestion')} className="max-h-48 self-start rounded-md" />
                                )}
                                {decision.title && <p className="font-medium break-words">{decision.title}</p>}
                                {decision.text && <p className="break-words whitespace-pre-line">{decision.text}</p>}
                                {decision.note && <p className="whitespace-pre-line">{t('decisions.note', { note: decision.note })}</p>}
                                {decision.canAppeal && <Appeal decision={decision} />}
                            </li>
                        ))}
                    </ul>
                )}
            </PageBody>
        </MemberLayout>
    );
}
