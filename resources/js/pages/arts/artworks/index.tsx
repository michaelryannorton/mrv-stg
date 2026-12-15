import { ArtsPage, Flags } from '@/components/arts/shared';
import { EmptyState, Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { matchesWords } from '@/lib/mrv/art';
import { Link } from '@inertiajs/react';
import { useState } from 'react';

interface Row {
    id: number;
    code: string;
    title: string;
    town: string;
    type: string;
    artists: string;
    pictures: number;
    hidden: boolean;
    withheld: boolean;
}

export default function ManageArtworks({ artworks }: { artworks: Row[] }) {
    const [query, setQuery] = useState('');
    const found = artworks.filter((a) => matchesWords([a.title, a.town, a.type, a.artists, a.code].join(' '), query));

    return (
        <ArtsPage
            title="Artworks"
            crumbs={[{ title: 'Artworks', href: '/manage/arts/artworks' }]}
            action={
                <Button size="sm" asChild>
                    <Link href={route('arts.artworks.create')}>Add artwork</Link>
                </Button>
            }
        >
            <Panel tone="tools">
                <div className="flex flex-col gap-2">
                    <Input
                        aria-label="Search artworks"
                        type="search"
                        placeholder="Search by title, town, artist or code"
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                    />
                    <p className="text-muted-foreground text-sm">
                        {found.length} of {artworks.length}
                        {found.length > 100 ? '. The first 100 are listed; search to find the rest.' : ''}
                    </p>
                </div>
            </Panel>
            {found.length === 0 && <EmptyState title="Nothing matches that search." />}
            <ul className={found.length > 0 ? 'bg-card divide-border divide-y rounded-xl border' : 'hidden'}>
                {found.slice(0, 100).map((work) => (
                    <li key={work.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                        <div>
                            <Link href={route('arts.artworks.edit', work.id)} className="font-medium underline-offset-2 hover:underline">
                                {work.title}
                            </Link>
                            <p className="text-muted-foreground text-xs">
                                {[work.code, work.type, work.town, work.artists, work.pictures ? `${work.pictures} pictures` : 'no picture']
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                        <div className="flex gap-1">
                            <Flags hidden={work.hidden} withheld={work.withheld} />
                        </div>
                    </li>
                ))}
            </ul>
        </ArtsPage>
    );
}
