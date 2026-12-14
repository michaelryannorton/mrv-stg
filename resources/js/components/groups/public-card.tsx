import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { type Picture } from './types';

export interface PublicCardData {
    slug: string;
    name: string;
    summary: string;
    city: string | null;
    categories: string[];
    picture: Picture | null;
}

/** A group on the public directory, in the public site's design. `marks` are the viewer's own: a role, a draft. */
export function PublicGroupCard({ group, note, marks, preview }: { group: PublicCardData; note?: string; marks?: string[]; preview?: boolean }) {
    return (
        <Link
            href={preview ? route('groups.show', { group: group.slug, view: 'public' }) : route('groups.show', group.slug)}
            className="card market-card"
        >
            {group.picture && (
                <img
                    src={group.picture.src}
                    srcSet={group.picture.srcSet}
                    sizes="(min-width: 900px) 320px, 90vw"
                    alt=""
                    style={{ width: '100%', height: '180px', objectFit: 'cover', borderRadius: 'var(--radius)', marginBottom: '12px' }}
                />
            )}
            <h3>{group.name}</h3>
            <p className="card-note">{[group.city, ...group.categories, note].filter(Boolean).join(' · ')}</p>
            <p>{group.summary}</p>
            {marks && marks.length > 0 && <p className="card-note">{marks.join(' · ')}</p>}
        </Link>
    );
}

/** The marks a member sees on their own group's card. */
export const marksFor = (role: string | null, status: string): string[] => [
    ...(role && role !== 'member' ? [t(role === 'owner' ? 'badge.owner' : 'badge.leader')] : []),
    ...(status !== 'active' ? [t(status === 'draft' ? 'status.draft' : 'status.archived')] : []),
];
