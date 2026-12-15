import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type PageState } from '@/editor/types';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { type FormEventHandler } from 'react';

type Row = PageState & { key: string; name: string; address: string; made: boolean };

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Pages', href: '/content/pages' }];

export default function PagesIndex({ pages, copyable }: { pages: Row[]; copyable: { key: string; name: string }[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Pages" />

            <PageBody width="wide">
                <PageHeader
                    title="Pages"
                    facts="A built-in page shows the words built into the code until you publish it here. A page you make here is not on the site until you publish it. Saving a draft changes nothing a visitor sees."
                />

                <Flash />

                <ul className="bg-card divide-border divide-y rounded-xl border">
                    {pages.map((page) => (
                        <li key={page.key} className="flex flex-wrap items-center gap-x-3 gap-y-2 p-3">
                            <span className="font-medium">{page.name}</span>
                            <a href={page.address} className="text-muted-foreground text-sm underline">
                                {page.address}
                            </a>
                            <Badge variant="outline">{page.live ? `Published ${page.live.at}` : page.made ? 'Not published' : 'Built-in page'}</Badge>
                            {page.scheduled && <Badge variant="outline">Scheduled for {page.scheduled.at}</Badge>}
                            {page.token && <Badge variant="outline">Draft saved {page.draftSavedAt}</Badge>}
                            {/* A full page load, not an Inertia visit: the editor then warns before the Back button drops unsaved changes. */}
                            <Button size="sm" variant="outline" asChild className="ml-auto">
                                <a href={route('content.pages.edit', page.key)}>Edit</a>
                            </Button>
                            {page.made && <ChangeAddress key={page.address} page={page} />}
                        </li>
                    ))}
                </ul>

                <NewPage copyable={copyable} />
            </PageBody>
        </AppLayout>
    );
}

function NewPage({ copyable }: { copyable: { key: string; name: string }[] }) {
    const { data, setData, post, processing, errors } = useForm({ title: '', address: '', copy: '' });
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        post(route('content.pages.store'));
    };

    return (
        <Panel title="New page">
            <form onSubmit={submit} className="flex max-w-xl flex-col gap-3">
                <div className="grid gap-1">
                    <Label htmlFor="new-title">Title</Label>
                    <Input id="new-title" value={data.title} onChange={(event) => setData('title', event.target.value)} required maxLength={255} />
                    {errors.title && <p className="text-destructive text-sm">{errors.title}</p>}
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="new-address">Address on the site</Label>
                    <Input
                        id="new-address"
                        value={data.address}
                        onChange={(event) => setData('address', event.target.value)}
                        placeholder="hiking or activities/hiking"
                        required
                        maxLength={200}
                        aria-describedby="new-address-help"
                    />
                    <p id="new-address-help" className="text-muted-foreground text-sm">
                        Lower-case letters, digits and hyphens; up to three parts separated by a slash. The page will be at{' '}
                        {data.address ? '/' + data.address.replace(/^\/+/, '').toLowerCase() : '/your-address'}. Changing it later keeps the old
                        address working.
                    </p>
                    {errors.address && <p className="text-destructive text-sm">{errors.address}</p>}
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="new-copy">Start from</Label>
                    <select
                        id="new-copy"
                        value={data.copy}
                        onChange={(event) => setData('copy', event.target.value)}
                        className="border-input bg-card h-9 w-full min-w-0 rounded-md border px-3 text-sm"
                    >
                        <option value="">A blank page</option>
                        {copyable.map((page) => (
                            <option key={page.key} value={page.key}>
                                A copy of {page.name}
                            </option>
                        ))}
                    </select>
                    {errors.copy && <p className="text-destructive text-sm">{errors.copy}</p>}
                </div>
                <div>
                    <Button type="submit" disabled={processing}>
                        Make the page
                    </Button>
                </div>
            </form>
        </Panel>
    );
}

function ChangeAddress({ page }: { page: Row }) {
    const { data, setData, put, processing, errors } = useForm({ address: page.address.replace(/^\//, '') });
    const submit: FormEventHandler = (event) => {
        event.preventDefault();
        put(route('content.pages.address', page.key), { preserveScroll: true });
    };

    return (
        <details className="basis-full text-sm">
            <summary className="cursor-pointer underline">Change address</summary>
            <form onSubmit={submit} className="mt-2 flex max-w-xl flex-wrap items-end gap-2">
                <div className="grid gap-1">
                    <Label htmlFor={`address-${page.key}`}>New address for {page.name}</Label>
                    <Input
                        id={`address-${page.key}`}
                        value={data.address}
                        onChange={(event) => setData('address', event.target.value)}
                        maxLength={200}
                    />
                </div>
                <Button type="submit" variant="secondary" disabled={processing}>
                    Change
                </Button>
                <p className="text-muted-foreground basis-full">The old address will send visitors to the new one.</p>
                {errors.address && <p className="text-destructive basis-full">{errors.address}</p>}
            </form>
        </details>
    );
}
