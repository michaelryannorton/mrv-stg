import { ArtsPage } from '@/components/arts/shared';
import { EmptyState } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Link } from '@inertiajs/react';

interface Row {
    id: number;
    title: string;
    venue: string;
    dates: string;
    artists: string;
    status: string;
    waiting: boolean;
}

export default function ManageShows({ shows }: { shows: Row[] }) {
    return (
        <ArtsPage
            title="Shows"
            crumbs={[{ title: 'Shows', href: '/manage/arts/shows' }]}
            action={
                <Button size="sm" asChild>
                    <Link href={route('arts.shows.create')}>Add show</Link>
                </Button>
            }
        >
            {shows.length === 0 ? (
                <EmptyState title="No shows yet." />
            ) : (
                <ul className="bg-card divide-border divide-y rounded-xl border">
                    {shows.map((show) => (
                        <li key={show.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                            <div>
                                <Link href={route('arts.shows.edit', show.id)} className="font-medium underline-offset-2 hover:underline">
                                    {show.title}
                                </Link>
                                <p className="text-muted-foreground text-xs">{[show.venue, show.dates, show.artists].filter(Boolean).join(' · ')}</p>
                            </div>
                            <div className="flex gap-1">
                                {show.waiting && <Badge>Waiting for review</Badge>}
                                {show.status === 'declined' && <Badge variant="secondary">Declined</Badge>}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </ArtsPage>
    );
}
