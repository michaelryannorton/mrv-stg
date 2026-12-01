import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { type PageState } from '@/editor/types';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

type Row = PageState & { key: string; name: string; address: string };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pages', href: '/content/pages' }];

export default function PagesIndex({ pages }: { pages: Row[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pages" />

            <div className="flex flex-col gap-4 p-4">
                <h1 className="text-xl font-semibold">Pages</h1>
                <p className="text-muted-foreground max-w-prose text-sm">
                    A page shows the words built into the code until you publish it here. Saving a draft changes nothing a visitor sees.
                </p>

                <ul className="border-sidebar-border/70 dark:border-sidebar-border rounded-md border">
                    {pages.map((page) => (
                        <li
                            key={page.key}
                            className="border-sidebar-border/70 dark:border-sidebar-border flex flex-wrap items-center gap-x-3 gap-y-2 border-b p-3 last:border-b-0"
                        >
                            <span className="font-medium">{page.name}</span>
                            <a href={page.address} className="text-muted-foreground text-sm underline">
                                {page.address}
                            </a>
                            <Badge variant="outline">{page.live ? `Published ${page.live.at}` : 'Built-in page'}</Badge>
                            {page.scheduled && <Badge variant="outline">Scheduled for {page.scheduled.at}</Badge>}
                            {page.token && <Badge variant="outline">Draft saved {page.draftSavedAt}</Badge>}
                            {/* A full page load, not an Inertia visit: the editor then warns before the Back button drops unsaved changes. */}
                            <Button size="sm" asChild className="ml-auto">
                                <a href={route('content.pages.edit', page.key)}>Edit</a>
                            </Button>
                        </li>
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
