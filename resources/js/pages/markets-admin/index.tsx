import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel, RowList, type PanelTone } from '@/components/layout/panel';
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
    by_manager: boolean;
}

function Markets({ title, tone, markets }: { title: string; tone?: PanelTone; markets: Row[] }) {
    if (markets.length === 0) return null;

    return (
        <Panel tone={tone} title={`${title} (${markets.length})`}>
            <RowList>
                {markets.map((m) => (
                    <li key={m.id} className="flex flex-col items-start gap-3 py-3 text-sm first:pt-0 last:pb-0 sm:flex-row sm:justify-between">
                        <div className="flex w-full min-w-0 flex-col gap-1 sm:flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <Link href={route('markets.manage.edit', m.id)} className="font-medium break-words underline underline-offset-4">
                                    {m.name}
                                </Link>
                                <span className="text-muted-foreground">{m.city}</span>
                                {m.hidden && <Badge variant="secondary">Hidden</Badge>}
                                {m.by_manager && <Badge variant="secondary">Last saved by its manager</Badge>}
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
            </RowList>
        </Panel>
    );
}

export default function MarketsAdminIndex({ markets }: { markets: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Farmers Markets', href: '/manage/markets' }]}>
            <Head title="Farmers Markets" />
            <PageBody>
                <PageHeader title={`Farmers Markets (${markets.length})`} facts="Saving a change puts it on the page at once.">
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('markets.index')} target="_blank" rel="noopener">
                            View the page
                        </a>
                    </Button>
                    <Button size="sm" asChild>
                        <Link href={route('markets.manage.create')}>Add a market</Link>
                    </Button>
                </PageHeader>
                <Flash />
                {markets.length === 0 && <EmptyState title="There are no markets yet." />}
                <Markets title="Needs attention" tone="attention" markets={markets.filter((m) => m.attention.length > 0)} />
                <Markets title="Up to date" markets={markets.filter((m) => m.attention.length === 0)} />
            </PageBody>
        </AppLayout>
    );
}
