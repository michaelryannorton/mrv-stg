import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { GroupFrame } from '@/components/groups/group-frame';
import { Panel } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { MoreHorizontal } from 'lucide-react';
import { useState } from 'react';

interface Member {
    id: number;
    name: string;
    role: string;
    title: string | null;
    nickname: string | null;
    tag: string | null;
    inactive: boolean;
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
    inactiveDays: number;
    banned: { id: number; name: string; when: string | null }[];
    exportUrl: string | null;
    downloads: { id: number; name: string | null; kind: 'members' | 'event'; when: string }[];
}

/** The name of what a person does in the group, which gives no access. */
function TitleField({ name, value, onSave }: { name: string; value: string; onSave: (title: string) => void }) {
    const [text, setText] = useState(value);

    return (
        <Input
            className="mt-1 h-8 w-36 text-xs sm:w-40"
            value={text}
            maxLength={60}
            placeholder={t('manage.titlePlaceholder')}
            aria-label={t('manage.titleOf', { name })}
            onChange={(event) => setText(event.target.value)}
            onBlur={() => text !== value && onSave(text)}
        />
    );
}

type Pending = { kind: 'remove' | 'ban' | 'offer'; member: Member };

export default function Members({ group, assignsRoles, offeredTo, roles, members, inactiveDays, banned, exportUrl, downloads }: MembersProps) {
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
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('manage.title', { group: group.name })} />
            <GroupFrame current="members" above={<Flash />}>
                <Panel title={t('group.members')}>
                    {members.some((m) => m.inactive) && (
                        <p className="text-muted-foreground mb-3 text-xs">{t('manage.inactiveNote', { days: inactiveDays })}</p>
                    )}
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="text-muted-foreground border-border border-b text-left text-xs">
                                <th scope="col" className="py-2 pr-2 font-medium">
                                    {t('manage.name')}
                                </th>
                                <th scope="col" className="hidden py-2 pr-2 font-medium sm:table-cell">
                                    {t('manage.since')}
                                </th>
                                <th scope="col" className="py-2 pr-2 font-medium">
                                    {t('manage.role')}
                                </th>
                                <th scope="col" className="w-10 py-2">
                                    <span className="sr-only">{t('manage.more')}</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-border divide-y">
                            {members.map((member) => {
                                const offers = youOwnIt && !member.you && !member.offered;

                                return (
                                    <tr key={member.id}>
                                        <th scope="row" className="py-2 pr-2 text-left font-medium break-words">
                                            {member.name}
                                            {member.you && <span className="text-muted-foreground font-normal"> {t('manage.you')}</span>}
                                            {member.offered && (
                                                <Badge variant="outline" className="ml-2">
                                                    {t('manage.offered')}
                                                </Badge>
                                            )}
                                            {member.nickname && (
                                                <span className="text-muted-foreground font-normal">
                                                    {' '}
                                                    {t('profile.knownAs', { nickname: member.nickname })}
                                                </span>
                                            )}
                                            {member.tag && (
                                                <Badge variant="outline" className="ml-2">
                                                    {member.tag}
                                                </Badge>
                                            )}
                                            {member.inactive && (
                                                <Badge variant="outline" className="ml-2">
                                                    {t('manage.inactive')}
                                                </Badge>
                                            )}
                                            {!assignsRoles && member.title && (
                                                <span className="text-muted-foreground block text-xs font-normal">{member.title}</span>
                                            )}
                                            {member.joined && (
                                                <span className="text-muted-foreground block text-xs font-normal sm:hidden">
                                                    {t('manage.joined', { date: member.joined })}
                                                </span>
                                            )}
                                        </th>
                                        <td className="text-muted-foreground hidden py-2 pr-2 sm:table-cell">{member.joined}</td>
                                        <td className="py-2 pr-2">
                                            {assignsRoles && member.role !== 'owner' ? (
                                                <Select
                                                    value={member.role}
                                                    onValueChange={(role) =>
                                                        router.put(route('groups.members.update', [group.slug, member.id]), { role }, options)
                                                    }
                                                >
                                                    <SelectTrigger
                                                        className="h-9 w-36 sm:w-40"
                                                        aria-label={t('manage.roleOf', { name: member.name })}
                                                    >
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
                                            ) : (
                                                roles[member.role]
                                            )}
                                            {assignsRoles && (
                                                <TitleField
                                                    key={`${member.id}-${member.title ?? ''}`}
                                                    name={member.name}
                                                    value={member.title ?? ''}
                                                    onSave={(title) =>
                                                        router.put(route('groups.members.title', [group.slug, member.id]), { title }, options)
                                                    }
                                                />
                                            )}
                                        </td>
                                        <td className="py-2 text-right">
                                            {(offers || member.removable) && (
                                                // Not modal, so that the confirmation that may follow gets the focus.
                                                <DropdownMenu modal={false}>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={t('manage.actions', { name: member.name })}>
                                                            <MoreHorizontal />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        {offers && (
                                                            <DropdownMenuItem onSelect={() => setPending({ kind: 'offer', member })}>
                                                                {t('manage.makeOwner')}
                                                            </DropdownMenuItem>
                                                        )}
                                                        {member.removable && (
                                                            <>
                                                                <DropdownMenuItem
                                                                    className="text-destructive"
                                                                    onSelect={() => setPending({ kind: 'remove', member })}
                                                                >
                                                                    {t('common.remove')}
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    className="text-destructive"
                                                                    onSelect={() => setPending({ kind: 'ban', member })}
                                                                >
                                                                    {t('manage.ban')}
                                                                </DropdownMenuItem>
                                                            </>
                                                        )}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </Panel>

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
                    <Panel tone="danger" title={t('manage.banned')}>
                        <ul className="divide-border divide-y text-sm">
                            {banned.map((person) => (
                                <li key={person.id} className="flex flex-wrap items-center justify-between gap-2 py-2 first:pt-0 last:pb-0">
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
                    </Panel>
                )}
            </GroupFrame>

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
        </MemberLayout>
    );
}
