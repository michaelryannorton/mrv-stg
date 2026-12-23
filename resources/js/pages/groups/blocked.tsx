import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

const kindLabel = (kind: string): string =>
    kind === 'topic'
        ? t('blocked.kind.topic')
        : kind === 'reply'
          ? t('blocked.kind.reply')
          : kind === 'photo'
            ? t('blocked.kind.photo')
            : kind === 'message'
              ? t('blocked.kind.message')
              : kind === 'feedback'
                ? t('blocked.kind.feedback')
                : kind === 'question'
                  ? t('blocked.kind.question')
                  : t('blocked.kind.event');

type Hidden = { id: number; kind: string; text: string; group: string | null; reported: string };

export default function Blocked({ blocked, hidden }: { blocked: { id: number; name: string }[]; hidden: Hidden[] }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: t('blocked.breadcrumb'), href: '/groups/blocked' },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('blocked.title')} />
            <PageBody>
                <Flash />
                <PageHeader title={t('blocked.title')} />
                <Panel>
                    <div className="flex flex-col gap-4">
                        {blocked.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('blocked.none')}</p>
                        ) : (
                            <ul className="divide-border divide-y text-sm">
                                {blocked.map((person) => (
                                    <li key={person.id} className="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                        <span>{person.name}</span>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => router.delete(route('groups.blocked.destroy', person.id), { preserveScroll: true })}
                                        >
                                            {t('blocked.unblock')}
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </Panel>
                <PageHeader title={t('blocked.hiddenTitle')} />
                <Panel>
                    <div className="flex flex-col gap-4">
                        <p className="text-muted-foreground text-sm">{t('blocked.hiddenNote')}</p>
                        {hidden.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('blocked.hiddenNone')}</p>
                        ) : (
                            <ul className="divide-border divide-y text-sm">
                                {hidden.map((item) => (
                                    <li key={item.id} className="flex items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
                                        <span>
                                            {kindLabel(item.kind)}
                                            {item.group ? `, ${item.group}` : ''}
                                            {item.text ? `: ${item.text}` : ''}
                                        </span>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => router.post(route('groups.hidden.show', item.id), {}, { preserveScroll: true })}
                                        >
                                            {t('blocked.showAgain')}
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </Panel>
            </PageBody>
        </MemberLayout>
    );
}
