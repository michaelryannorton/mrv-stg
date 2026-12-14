import { Badge } from '@/components/ui/badge';
import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { GroupPicture } from './group-picture';
import { type GroupCardData, memberCount } from './types';

export function GroupCard({ group }: { group: GroupCardData }) {
    return (
        <Link
            href={route('groups.show', group.slug)}
            className="border-sidebar-border/70 hover:border-foreground/40 focus-visible:ring-ring flex flex-col overflow-hidden rounded-lg border focus-visible:ring-2 focus-visible:outline-none"
        >
            <GroupPicture picture={group.picture} sizes="(min-width: 1024px) 320px, (min-width: 640px) 45vw, 90vw" />
            <div className="flex flex-1 flex-col gap-2 p-4">
                <h3 className="font-semibold">{group.name}</h3>
                <p className="text-muted-foreground text-xs">
                    {[group.city, ...group.categories, memberCount(group.members)].filter(Boolean).join(' · ')}
                </p>
                <p className="text-muted-foreground line-clamp-3 text-sm">{group.summary}</p>
                {(group.status !== 'active' || (group.role && group.role !== 'member')) && (
                    <div className="mt-auto flex gap-2 pt-1">
                        {group.role && group.role !== 'member' && (
                            <Badge variant="secondary">{t(group.role === 'owner' ? 'badge.owner' : 'badge.leader')}</Badge>
                        )}
                        {group.status !== 'active' && (
                            <Badge variant="outline">{t(group.status === 'draft' ? 'status.draft' : 'status.archived')}</Badge>
                        )}
                    </div>
                )}
            </div>
        </Link>
    );
}
