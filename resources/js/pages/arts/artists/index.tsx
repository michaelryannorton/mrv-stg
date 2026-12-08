import { ArtsPage, Flags } from '@/components/arts/shared';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { matchesWords } from '@/lib/mrv/art';
import { Link } from '@inertiajs/react';
import { useState } from 'react';

interface Row {
    id: number;
    code: string;
    name: string;
    role: string;
    works: number;
    account: string | null;
    hidden: boolean;
    withheld: boolean;
}

export default function ManageArtists({ artists }: { artists: Row[] }) {
    const [query, setQuery] = useState('');
    const found = artists.filter((a) => matchesWords([a.name, a.role, a.code].join(' '), query));

    return (
        <ArtsPage
            title="Artists"
            crumbs={[{ title: 'Artists', href: '/manage/arts/artists' }]}
            action={
                <Button size="sm" asChild>
                    <Link href={route('arts.artists.create')}>Add artist</Link>
                </Button>
            }
        >
            <Input
                aria-label="Search artists"
                type="search"
                placeholder="Search by name, kind or code"
                value={query}
                onChange={(e) => setQuery(e.target.value)}
            />
            <p className="text-muted-foreground text-sm">
                {found.length} of {artists.length}
            </p>
            <ul className="divide-y rounded-md border">
                {found.map((artist) => (
                    <li key={artist.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                        <div>
                            <Link href={route('arts.artists.edit', artist.id)} className="font-medium underline-offset-2 hover:underline">
                                {artist.name}
                            </Link>
                            <p className="text-muted-foreground text-xs">
                                {[artist.code, artist.role, `${artist.works} works`, artist.account ? `account: ${artist.account}` : '']
                                    .filter(Boolean)
                                    .join(' · ')}
                            </p>
                        </div>
                        <div className="flex gap-1">
                            <Flags hidden={artist.hidden} withheld={artist.withheld} />
                        </div>
                    </li>
                ))}
            </ul>
        </ArtsPage>
    );
}
