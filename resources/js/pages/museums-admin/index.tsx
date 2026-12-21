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
    community: string;
    visit: string;
    pictures: number;
    hidden: boolean;
    checked: string;
    attention: string[];
}

function Museums({ title, tone, museums }: { title: string; tone?: PanelTone; museums: Row[] }) {
    if (museums.length === 0) return null;

    return (
        <Panel tone={tone} title={`${title} (${museums.length})`}>
            <RowList>
                {museums.map((m) => (
                    <li key={m.id} className="flex flex-col items-start gap-3 py-3 text-sm first:pt-0 last:pb-0 sm:flex-row sm:justify-between">
                        <div className="flex w-full min-w-0 flex-col gap-1 sm:flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <Link
                                    href={route('museums.manage.edit', m.id)}
                                    className="inline-flex min-h-6 items-center font-medium break-words underline underline-offset-4"
                                >
                                    {m.name}
                                </Link>
                                <span className="text-muted-foreground">{m.community}</span>
                                {m.hidden && <Badge variant="secondary">Hidden</Badge>}
                                {m.attention.map((reason) => (
                                    <Badge key={reason} variant="outline">
                                        {reason}
                                    </Badge>
                                ))}
                            </div>
                            <span className="text-muted-foreground">
                                {m.visit} · {m.pictures} {m.pictures === 1 ? 'picture' : 'pictures'} · Last checked: {m.checked}
                            </span>
                        </div>
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => router.post(route('museums.manage.checked', m.id), {}, { preserveScroll: true })}
                        >
                            Mark as checked today
                        </Button>
                    </li>
                ))}
            </RowList>
        </Panel>
    );
}

export default function MuseumsAdminIndex({ museums }: { museums: Row[] }) {
    return (
        <AppLayout breadcrumbs={[{ title: 'Museums', href: '/manage/museums' }]}>
            <Head title="Museums" />
            <PageBody>
                <PageHeader title={`Museums (${museums.length})`} facts="Saving a change puts it on the page at once.">
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('museums.index')} target="_blank" rel="noopener">
                            View the page
                        </a>
                    </Button>
                    <Button size="sm" asChild>
                        <Link href={route('museums.manage.create')}>Add a museum</Link>
                    </Button>
                </PageHeader>
                <Flash />
                {museums.length === 0 && <EmptyState title="There are no museums yet." />}
                <Museums title="Needs attention" tone="attention" museums={museums.filter((m) => !m.hidden && m.attention.length > 0)} />
                <Museums title="Up to date" museums={museums.filter((m) => !m.hidden && m.attention.length === 0)} />
                <Museums title="Hidden from the page" museums={museums.filter((m) => m.hidden)} />
            </PageBody>
        </AppLayout>
    );
}
