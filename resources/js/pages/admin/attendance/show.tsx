import { PageBody, PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Props {
    event: { id: number; title: string; group: string | null; when: string };
    noted: string;
    others: number | null;
    came: string[];
    did_not_come: string[];
}

export default function AttendanceEvent({ event, noted, others, came, did_not_come }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Attendance', href: '/admin/attendance' },
        { title: event.title, href: `/admin/attendance/event/${event.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Attendance: ${event.title}`} />
            <PageBody>
                <PageHeader title={event.title} />
                <p className="text-muted-foreground text-sm">
                    {event.group}, {event.when}. Noted {noted}.
                </p>
                <h2 className="text-base font-semibold">Came ({came.length})</h2>
                {came.length === 0 ? <p className="text-sm">No one.</p> : <p className="text-sm">{came.join(', ')}</p>}
                <h2 className="text-base font-semibold">Said Going and did not come ({did_not_come.length})</h2>
                {did_not_come.length === 0 ? <p className="text-sm">No one.</p> : <p className="text-sm">{did_not_come.join(', ')}</p>}
                <p className="text-sm">Others who came and were not on the list: {others ?? 'not given'}.</p>
                <Button asChild variant="outline" size="sm" className="w-fit">
                    <Link href={route('admin.attendance.index')}>Back to Attendance</Link>
                </Button>
            </PageBody>
        </AppLayout>
    );
}
