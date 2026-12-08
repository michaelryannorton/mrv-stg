import { Flash } from '@/components/arts/shared';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';

interface Row {
    id: number;
    name: string;
    city: string;
    line: string;
    season: string;
    checked: string;
    hidden: boolean;
    attention: string[];
}

export default function MarketsAdminIndex({ markets }: { markets: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Farmers Markets', href: '/manage/markets' }]}>
            <Head title="Farmers Markets" />
            <div className="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">Farmers Markets ({markets.length})</h1>
                    <div className="flex gap-2">
                        <Button size="sm" variant="outline" asChild>
                            <a href={route('markets.index')} target="_blank" rel="noopener">
                                View the page
                            </a>
                        </Button>
                        <Button size="sm" asChild>
                            <Link href={route('markets.manage.create')}>Add a market</Link>
                        </Button>
                    </div>
                </div>
                <Flash />
                <p className="text-muted-foreground text-sm">Those needing attention come first. Saving a change puts it on the page at once.</p>
                {markets.length === 0 && <p className="text-sm">There are no markets yet.</p>}
                <ul className="flex flex-col gap-2">
                    {markets.map((m) => (
                        <li key={m.id} className="flex flex-col items-start gap-3 rounded-md border p-3 text-sm sm:flex-row sm:justify-between">
                            <div className="flex w-full min-w-0 flex-col gap-1 sm:flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link href={route('markets.manage.edit', m.id)} className="font-medium break-words underline">
                                        {m.name}
                                    </Link>
                                    <span className="text-muted-foreground">{m.city}</span>
                                    {m.hidden && <Badge variant="secondary">Hidden</Badge>}
                                    {m.attention.map((reason) => (
                                        <Badge key={reason} variant="outline">
                                            {reason}
                                        </Badge>
                                    ))}
                                </div>
                                <span className="break-words">{m.line}</span>
                                <span className="text-muted-foreground">
                                    {m.season} · Last checked: {m.checked}
                                </span>
                            </div>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => router.post(route('markets.manage.checked', m.id), {}, { preserveScroll: true })}
                            >
                                Mark as checked today
                            </Button>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
