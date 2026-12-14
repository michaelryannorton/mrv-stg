import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

interface Member {
    id: number;
    name: string;
    role: string;
    joined: string | null;
    you: boolean;
    removable: boolean;
    offered: boolean;
}

interface MembersProps {
    group: { name: string; slug: string };
    assignsRoles: boolean;
    offeredTo: number | null;
    roles: Record<string, string>;
    members: Member[];
    banned: { id: number; name: string; when: string | null }[];
    exportUrl: string | null;
    downloads: { id: number; name: string | null; kind: 'members' | 'event'; when: string }[];
}

type Pending = { kind: 'remove' | 'ban' | 'offer'; member: Member };

export default function Members({ group, assignsRoles, offeredTo, roles, members, banned, exportUrl, downloads }: MembersProps) {
    const [pending, setPending] = useState<Pending | null>(null);
    const options = { preserveScroll: true };
    const youOwnIt = members.some((m) => m.you && m.role === 'owner');

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('manage.breadcrumb'), href: `/groups/${group.slug}/members` },
    ];

    const wording = {
        remove: { title: t('manage.removeTitle'), confirm: t('common.remove'), warning: 'manage.removeWarning' },
        ban: { title: t('manage.banTitle'), confirm: t('manage.ban'), warning: 'manage.banWarning' },
        offer: { title: t('manage.offerTitle'), confirm: t('manage.offerConfirm'), warning: 'manage.offerWarning' },
    } as const;

    const act = ({ kind, member }: Pending) => {
        if (kind === 'remove') {
            router.delete(route('groups.members.remove', [group.slug, member.id]), options);
        } else {
            router.post(route(kind === 'ban' ? 'groups.members.ban' : 'groups.members.offer', [group.slug, member.id]), {}, options);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('manage.title', { group: group.name })} />
            <div className="flex w-full max-w-3xl flex-col gap-6 p-4">
                <Flash />
                <h1 className="text-xl font-semibold">{t('manage.title', { group: group.name })}</h1>

                <ul className="border-sidebar-border/70 divide-sidebar-border/50 divide-y rounded-md border text-sm">
                    {members.map((member) => (
                        <li key={member.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                            <div>
                                <div className="font-medium">
                                    {member.name}
                                    {member.you && <span className="text-muted-foreground font-normal"> {t('manage.you')}</span>}
                                </div>
                                <div className="text-muted-foreground text-xs">
                                    {[roles[member.role], member.joined && t('manage.joined', { date: member.joined })].filter(Boolean).join(' · ')}
                                </div>
                                {member.offered && <Badge variant="outline">{t('manage.offered')}</Badge>}
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {assignsRoles && member.role !== 'owner' && (
                                    <Select
                                        value={member.role}
                                        onValueChange={(role) =>
                                            router.put(route('groups.members.update', [group.slug, member.id]), { role }, options)
                                        }
                                    >
                                        <SelectTrigger className="h-8 w-40" aria-label={t('manage.roleOf', { name: member.name })}>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {(['co_organizer', 'moderator', 'member'] as const).map((value) => (
                                                <SelectItem key={value} value={value}>
                                                    {roles[value]}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                )}
                                {youOwnIt && !member.you && !member.offered && (
                                    <Button variant="ghost" size="sm" onClick={() => setPending({ kind: 'offer', member })}>
                                        {t('manage.makeOwner')}
                                    </Button>
                                )}
                                {member.removable && (
                                    <>
                                        <Button variant="ghost" size="sm" onClick={() => setPending({ kind: 'remove', member })}>
                                            {t('common.remove')}
                                        </Button>
                                        <Button variant="ghost" size="sm" onClick={() => setPending({ kind: 'ban', member })}>
                                            {t('manage.ban')}
                                        </Button>
                                    </>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>

                {youOwnIt && offeredTo !== null && (
                    <div>
                        <Button variant="outline" size="sm" onClick={() => router.delete(route('groups.ownership.withdraw', group.slug), options)}>
                            {t('manage.withdrawOffer')}
                        </Button>
                    </div>
                )}

                {exportUrl && (
                    <section className="flex flex-col gap-2">
                        <div>
                            {/* A file to download, so a plain link rather than a visit within the site. */}
                            <Button variant="outline" size="sm" asChild>
                                <a href={exportUrl}>{t('export.members')}</a>
                            </Button>
                        </div>
                        <p className="text-muted-foreground text-xs">{t('export.care')}</p>
                        {downloads.length > 0 && (
                            <details className="text-sm">
                                <summary>{t('export.recent')}</summary>
                                <ul className="text-muted-foreground mt-1 flex flex-col gap-1 text-xs">
                                    {downloads.map((row) => (
                                        <li key={row.id}>
                                            {t('export.who', {
                                                name: row.name ?? t('topic.someone'),
                                                what: t(row.kind === 'members' ? 'export.kindMembers' : 'export.kindEvent'),
                                                when: row.when,
                                            })}
                                        </li>
                                    ))}
                                </ul>
                            </details>
                        )}
                    </section>
                )}

                {banned.length > 0 && (
                    <section className="flex flex-col gap-2">
                        <h2 className="text-lg font-medium">{t('manage.banned')}</h2>
                        <ul className="border-sidebar-border/70 divide-sidebar-border/50 divide-y rounded-md border text-sm">
                            {banned.map((person) => (
                                <li key={person.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                    <span>
                                        {person.name} <span className="text-muted-foreground text-xs">{person.when}</span>
                                    </span>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => router.delete(route('groups.members.unban', [group.slug, person.id]), options)}
                                    >
                                        {t('manage.liftBan')}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>

            <ConfirmDialog
                open={pending !== null}
                title={pending ? wording[pending.kind].title : ''}
                description={pending ? t(wording[pending.kind].warning, { name: pending.member.name }) : ''}
                confirmLabel={pending ? wording[pending.kind].confirm : ''}
                destructive={pending?.kind !== 'offer'}
                onCancel={() => setPending(null)}
                onConfirm={() => {
                    if (pending) {
                        act(pending);
                    }
                    setPending(null);
                }}
            />
        </AppLayout>
    );
}
