import { Flash } from '@/components/groups/flash';
import { Badge } from '@/components/ui/badge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';

interface GroupReport {
    id: number;
    about: string;
    category: string;
    description: string | null;
    status: string;
    made: string;
    url: string | null;
    picture: string | null;
}

interface ReportsProps {
    group: { name: string; slug: string };
    statuses: Record<string, string>;
    reports: GroupReport[];
}

export default function GroupReports({ group, statuses, reports }: ReportsProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('reports.breadcrumb'), href: `/groups/${group.slug}/reports` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('reports.title', { group: group.name })} />
            <div className="flex w-full max-w-3xl flex-col gap-4 p-4">
                <Flash />
                <h1 className="text-xl font-semibold">{t('reports.title', { group: group.name })}</h1>
                <p className="text-muted-foreground text-sm">{t('reports.intro')}</p>
                {reports.length === 0 ? (
                    <p className="text-sm">{t('reports.none')}</p>
                ) : (
                    <ul className="flex flex-col gap-3">
                        {reports.map((report) => (
                            <li key={report.id} className="border-sidebar-border/70 flex flex-col gap-2 rounded-md border p-3 text-sm">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="font-medium">{report.about}</span>
                                    <span className="text-muted-foreground text-xs">{report.made}</span>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="outline">{report.category}</Badge>
                                    <Select
                                        value={report.status}
                                        onValueChange={(status) =>
                                            router.put(route('groups.reports.update', [group.slug, report.id]), { status }, { preserveScroll: true })
                                        }
                                    >
                                        <SelectTrigger className="h-8 w-40" aria-label={t('reports.statusOf', { number: report.id })}>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {Object.entries(statuses).map(([value, label]) => (
                                                <SelectItem key={value} value={value}>
                                                    {label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                {report.description && <p className="whitespace-pre-line">{report.description}</p>}
                                {report.picture && (
                                    <img src={report.picture} alt={t('photo.inQuestion')} className="max-h-48 self-start rounded-md" />
                                )}
                                {report.url && (
                                    <p>
                                        <Link href={report.url} className="underline underline-offset-4">
                                            {t('reports.openPost')}
                                        </Link>
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </AppLayout>
    );
}
