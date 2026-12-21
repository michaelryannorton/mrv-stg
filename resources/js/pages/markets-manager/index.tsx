import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel, RowList } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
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

export default function MyMarkets({ markets }: { markets: Row[] }) {
    return (
        <MemberLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'My markets', href: '/my-markets' },
            ]}
            activeId="account"
        >
            <Head title="My markets" />
            <PageBody>
                <PageHeader
                    title="My markets"
                    facts="You can change what visitors read about the markets listed here. Saving puts it on the page at once."
                />
                <Flash />
                {markets.length === 0 ? (
                    <EmptyState title="No market is assigned to you yet." description="Ask an administrator to assign the market you look after." />
                ) : (
                    <Panel title={`Markets (${markets.length})`}>
                        <RowList>
                            {markets.map((m) => (
                                <li
                                    key={m.id}
                                    className="flex flex-col items-start gap-3 py-3 text-sm first:pt-0 last:pb-0 sm:flex-row sm:justify-between"
                                >
                                    <div className="flex w-full min-w-0 flex-col gap-1 sm:flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Link
                                                href={route('my-markets.edit', m.id)}
                                                className="font-medium break-words underline underline-offset-4"
                                            >
                                                {m.name}
                                            </Link>
                                            <span className="text-muted-foreground">{m.city}</span>
                                            {m.hidden && <Badge variant="secondary">Hidden by an editor</Badge>}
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
                                        onClick={() => router.post(route('my-markets.checked', m.id), {}, { preserveScroll: true })}
                                    >
                                        Mark as checked today
                                    </Button>
                                </li>
                            ))}
                        </RowList>
                    </Panel>
                )}
            </PageBody>
        </MemberLayout>
    );
}
