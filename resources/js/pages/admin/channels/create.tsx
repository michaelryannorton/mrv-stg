import ChannelForm, { type CategoryOption } from '@/components/channel-form';
import { PageBody, PageHeader } from '@/components/layout/page';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

interface CreateChannelProps {
    categories: CategoryOption[];
    statuses: string[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Channels', href: '/admin/channels' },
    { title: 'New channel', href: '/admin/channels/create' },
];

export default function CreateChannel({ categories, statuses }: CreateChannelProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="New channel" />

            <PageBody>
                <PageHeader title="New channel" />
                <ChannelForm
                    initial={{ name: '', slug: '', short_description: '', description: '', status: 'draft', sort_order: 0, category_ids: [] }}
                    categories={categories}
                    statuses={statuses}
                    submitLabel="Create channel"
                    slugEditable={false}
                    onSubmit={(form) => form.post(route('admin.channels.store'))}
                />
            </PageBody>
        </AppLayout>
    );
}
