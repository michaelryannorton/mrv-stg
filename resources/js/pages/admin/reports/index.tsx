import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Row {
    id: number;
    about: string;
    group: string | null;
    category: string;
    urgent: boolean;
    status: string;
    made: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Reports', href: '/admin/reports' }];

export default function Reports({ reports, all }: { reports: Row[]; all: boolean }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Reports" />
            <div className="flex w-full max-w-3xl flex-col gap-4 p-4">
                <div className="flex items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">Reports</h1>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={route('admin.reports.index', all ? {} : { all: 1 })}>{all ? 'Waiting only' : 'Show all'}</Link>
                    </Button>
                </div>
                {reports.length === 0 ? (
                    <p className="text-sm">{all ? 'There are no reports.' : 'No report is waiting.'}</p>
                ) : (
                    <ul className="border-sidebar-border/70 divide-sidebar-border/50 divide-y rounded-md border text-sm">
                        {reports.map((report) => (
                            <li key={report.id}>
                                <Link href={route('admin.reports.show', report.id)} className="hover:bg-muted/50 flex flex-col gap-1 px-3 py-2">
                                    <span className="flex flex-wrap items-center gap-2">
                                        {report.urgent && <Badge variant="destructive">Urgent</Badge>}
                                        <span className="font-medium">{report.category}</span>
                                        <Badge variant="outline">{report.status}</Badge>
                                    </span>
                                    <span className="text-muted-foreground text-xs">
                                        {[report.about, report.group, report.made].filter(Boolean).join(' · ')}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
