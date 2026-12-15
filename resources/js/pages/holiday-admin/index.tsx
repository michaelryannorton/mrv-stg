import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel, RowList, type PanelTone } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';

interface Row {
    id: number;
    kind: 'display' | 'event' | 'change' | 'question';
    title: string;
    town: string;
    action: string;
    from: string;
    sent: string;
}

const LABELS = { display: 'Light display', event: 'Holiday event', change: 'Change request', question: 'Question' } as const;

function Rows({ title, rows, empty, tone }: { title: string; rows: Row[]; empty: string; tone?: PanelTone }) {
    return (
        <Panel tone={rows.length > 0 ? tone : undefined} title={`${title} (${rows.length})`}>
            {rows.length === 0 ? (
                <p className="text-muted-foreground text-sm">{empty}</p>
            ) : (
                <RowList>
                    {rows.map((row) => (
                        <li key={row.id}>
                            <Link
                                href={route('holiday.manage.edit', row.id)}
                                className="hover:bg-accent -mx-2 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md px-2 py-3 text-sm"
                            >
                                <Badge variant={row.kind === 'change' ? 'destructive' : 'secondary'}>
                                    {row.kind === 'change' && row.action === 'remove' ? 'Removal request' : LABELS[row.kind]}
                                </Badge>
                                <span className="min-w-0 flex-1 font-medium break-words">{row.title}</span>
                                <span className="text-muted-foreground">{[row.town, row.from, row.sent].filter(Boolean).join(' · ')}</span>
                            </Link>
                        </li>
                    ))}
                </RowList>
            )}
        </Panel>
    );
}

export default function HolidayReviewIndex({ waiting, published, closed }: { waiting: Row[]; published: Row[]; closed: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Holiday Lights', href: '/manage/holiday' }]}>
            <Head title="Holiday Lights" />
            <PageBody>
                <PageHeader
                    title="Holiday Lights"
                    facts="Signups from this site show on the page once published. Places in the Google map are edited in Google, not here."
                >
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('holiday.index')} target="_blank" rel="noopener">
                            View the page
                        </a>
                    </Button>
                </PageHeader>
                <Flash />
                <Rows title="Waiting" rows={waiting} empty="Nothing is waiting." tone="attention" />
                <Rows title="Published" rows={published} empty="No signups are published yet." />
                <Rows title="Closed" rows={closed} empty="Nothing closed." />
            </PageBody>
        </AppLayout>
    );
}
