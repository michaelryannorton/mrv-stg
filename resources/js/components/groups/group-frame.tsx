import { PageBody, PageHeader } from '@/components/layout/page';
import { TabNav } from '@/components/layout/tab-nav';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Link, usePage } from '@inertiajs/react';
import { memberCount } from './types';

/** Shared by every screen of a group, from App\Support\Groups\GroupFrame. */
export interface GroupFrameData {
    name: string;
    slug: string;
    city: string | null;
    categories: string[];
    memberCount: number;
    role: string | null;
    status: string;
    closing: string | null;
    scheduleUrl: string | null;
    announceUrl: string | null;
    inviteUrl: string | null;
    manages: boolean;
    waiting: { held: number; reports: number; questions: number; joins: number };
}

export type GroupTab = 'overview' | 'events' | 'conversations' | 'members' | 'library' | 'manage';

/** The part of a screen named in its address, or the first one. */
export function useTab<T extends string>(parts: readonly T[]): T {
    const asked = new URLSearchParams(usePage().url.split('?')[1]).get('tab');

    return parts.find((part) => part === asked) ?? parts[0];
}

/** A named route's address as text, which is what a tab holds. */
const address = (name: string, params: string | Record<string, string>) => String(route(name, params));

/** A group's name, facts, main action and tabs, above whatever the screen holds. */
export function GroupFrame({ current, above, children }: { current: GroupTab; above?: React.ReactNode; children: React.ReactNode }) {
    const group = usePage().props.groupFrame as GroupFrameData | null;
    if (!group) {
        return <PageBody width="wide">{children}</PageBody>;
    }
    const to = (tab?: GroupTab) => address('groups.show', tab ? { group: group.slug, tab } : group.slug);
    const waiting = group.waiting.held + group.waiting.reports + group.waiting.questions + group.waiting.joins;
    const tab = (name: GroupTab, label: string, href: string, count?: number) => ({ label, href, count, current: current === name });
    const tabs = [
        tab('overview', t('tabs.overview'), to()),
        tab('events', t('tabs.events'), to('events')),
        tab('conversations', t('tabs.conversations'), address('groups.topics.index', group.slug)),
        tab('members', t('group.members'), to('members')),
        tab('library', t('tabs.library'), address('groups.photos.index', group.slug)),
        ...(group.manages ? [tab('manage', t('tabs.manage'), to('manage'), waiting)] : []),
    ];

    return (
        <PageBody width="wide" className="gap-4 md:gap-5">
            {above}
            <PageHeader
                title={group.name}
                facts={[group.city, ...group.categories, memberCount(group.memberCount)].filter(Boolean).join(' · ')}
                badge={
                    <>
                        {group.status !== 'active' && (
                            <Badge variant="outline">{t(group.status === 'draft' ? 'status.draft' : 'status.archived')}</Badge>
                        )}
                        {group.role && <Badge variant="secondary">{group.role}</Badge>}
                    </>
                }
            >
                {group.scheduleUrl ? (
                    <>
                        <Button size="sm" asChild>
                            <Link href={group.scheduleUrl}>{t('event.schedule')}</Link>
                        </Button>
                        {group.announceUrl && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={group.announceUrl}>{t('message.write')}</Link>
                            </Button>
                        )}
                    </>
                ) : (
                    group.inviteUrl && (
                        <Button size="sm" asChild>
                            <Link href={group.inviteUrl}>{t('group.invite')}</Link>
                        </Button>
                    )
                )}
            </PageHeader>
            {group.closing && (
                <p role="status" className="bg-muted rounded-md px-3 py-2 text-sm">
                    {t('closing.banner', { day: group.closing })}
                </p>
            )}
            <TabNav label={t('tabs.group')} tabs={tabs} />
            {children}
        </PageBody>
    );
}

/** The three parts of a group's library. */
export function LibraryNav({ slug, current }: { slug: string; current: 'photos' | 'files' | 'guides' }) {
    const parts = [
        { key: 'photos', label: t('photo.title'), href: address('groups.photos.index', slug) },
        { key: 'files', label: t('file.title'), href: address('groups.files.index', slug) },
        { key: 'guides', label: t('guide.title'), href: address('groups.guides.index', slug) },
    ];

    return (
        <nav aria-label={t('library.title')}>
            <ul className="flex flex-wrap gap-2">
                {parts.map((part) => (
                    <li key={part.key}>
                        <Link
                            href={part.href}
                            aria-current={part.key === current ? 'page' : undefined}
                            className={cn(
                                'inline-flex min-h-9 items-center rounded-full border px-4 text-sm',
                                part.key === current ? 'bg-muted border-foreground font-semibold' : 'border-border text-muted-foreground',
                            )}
                        >
                            {part.label}
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
