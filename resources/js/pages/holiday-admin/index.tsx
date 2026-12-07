import { Flash } from '@/components/arts/shared';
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

function Rows({ title, rows, empty }: { title: string; rows: Row[]; empty: string }) {
    return (
        <section className="flex flex-col gap-2">
            <h2 className="text-lg font-semibold">
                {title} ({rows.length})
            </h2>
            {rows.length === 0 && <p className="text-muted-foreground text-sm">{empty}</p>}
            {rows.map((row) => (
                <Link
                    key={row.id}
                    href={route('holiday.manage.edit', row.id)}
                    className="hover:bg-accent flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border p-3 text-sm"
                >
                    <Badge variant={row.kind === 'change' ? 'destructive' : 'secondary'}>
                        {row.kind === 'change' && row.action === 'remove' ? 'Removal request' : LABELS[row.kind]}
                    </Badge>
                    <span className="min-w-0 flex-1 font-medium break-words">{row.title}</span>
                    <span className="text-muted-foreground">{[row.town, row.from, row.sent].filter(Boolean).join(' · ')}</span>
                </Link>
            ))}
        </section>
    );
}

export default function HolidayReviewIndex({ waiting, published, closed }: { waiting: Row[]; published: Row[]; closed: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Holiday Lights', href: '/manage/holiday' }]}>
            <Head title="Holiday Lights" />
            <div className="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">Holiday Lights</h1>
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('holiday.index')} target="_blank" rel="noopener">
                            View the page
                        </a>
                    </Button>
                </div>
                <Flash />
                <p className="text-muted-foreground text-sm">
                    Signups from this site show on the page once published. Places in the Google map are edited in Google, not here.
                </p>
                <Rows title="Waiting" rows={waiting} empty="Nothing is waiting." />
                <Rows title="Published" rows={published} empty="No signups are published yet." />
                <Rows title="Closed" rows={closed} empty="Nothing closed." />
            </div>
        </AppLayout>
    );
}
