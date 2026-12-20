import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

interface AppealRow {
    id: number;
    name: string;
    group: string;
    what: string;
    decided: string;
    title: string | null;
    text: string | null;
    picture: string | null;
    body: string;
    made: string;
}

function Row({ appeal }: { appeal: AppealRow }) {
    const [note, setNote] = useState('');
    const decide = (outcome: 'upheld' | 'overturned') =>
        router.put(route('groups.appeals.update', appeal.id), { outcome, note }, { preserveScroll: true });

    return (
        <li className="bg-card border-border flex flex-col gap-2 rounded-xl border p-4 text-sm">
            <h2 className="font-medium">{t('appeal.from', { name: appeal.name })}</h2>
            <p className="text-muted-foreground text-xs">{[appeal.group, appeal.what, appeal.decided].join(' · ')}</p>
            {appeal.picture && <img src={appeal.picture} alt={t('photo.inQuestion')} className="max-h-48 self-start rounded-md" />}
            {appeal.title && <p className="font-medium break-words">{appeal.title}</p>}
            {appeal.text && <p className="bg-muted/30 rounded-md p-2 break-words whitespace-pre-line">{appeal.text}</p>}
            <p className="break-words whitespace-pre-line">{appeal.body}</p>
            <Label htmlFor={`note-${appeal.id}`}>{t('appeal.note')}</Label>
            <Textarea id={`note-${appeal.id}`} rows={2} maxLength={1000} value={note} onChange={(e) => setNote(e.target.value)} />
            <div className="flex flex-wrap gap-2">
                <Button size="sm" onClick={() => decide('overturned')}>
                    {t('appeal.undo')}
                    <span className="sr-only"> {appeal.name}</span>
                </Button>
                <Button variant="outline" size="sm" onClick={() => decide('upheld')}>
                    {t('appeal.keep')}
                    <span className="sr-only"> {appeal.name}</span>
                </Button>
            </div>
        </li>
    );
}

export default function Appeals({ appeals }: { appeals: AppealRow[] }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: t('appeal.title'), href: '/groups/appeals' },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('appeal.title')} />
            <PageBody>
                <Flash />
                <PageHeader title={t('appeal.title')} />
                {appeals.length === 0 ? (
                    <p className="text-sm">{t('appeal.none')}</p>
                ) : (
                    <ul className="flex flex-col gap-3">
                        {appeals.map((appeal) => (
                            <Row key={appeal.id} appeal={appeal} />
                        ))}
                    </ul>
                )}
            </PageBody>
        </MemberLayout>
    );
}
