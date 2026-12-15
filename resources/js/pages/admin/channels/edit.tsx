import ChannelForm, { type CategoryOption } from '@/components/channel-form';
import { PageBody, PageHeader } from '@/components/layout/page';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

interface EditableChannel {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    short_description: string | null;
    status: string;
    sort_order: number;
    category_ids: number[];
    events_count: number;
    published_events_count: number;
}

interface EditChannelProps {
    channel: EditableChannel;
    categories: CategoryOption[];
    statuses: string[];
}

export default function EditChannel({ channel, categories, statuses }: EditChannelProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Channels', href: '/admin/channels' },
        { title: channel.name, href: `/admin/channels/${channel.id}/edit` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit channel: ${channel.name}`} />

            <PageBody>
                <PageHeader
                    title="Edit channel"
                    facts={`${channel.events_count} ${channel.events_count === 1 ? 'event' : 'events'} in this channel, ${channel.published_events_count} published.`}
                />
                <ChannelForm
                    initial={{
                        name: channel.name,
                        slug: channel.slug,
                        short_description: channel.short_description ?? '',
                        description: channel.description ?? '',
                        status: channel.status,
                        sort_order: channel.sort_order,
                        category_ids: channel.category_ids,
                    }}
                    categories={categories}
                    statuses={statuses}
                    submitLabel="Save channel"
                    slugEditable
                    onSubmit={(form) => form.put(route('admin.channels.update', channel.id))}
                />
            </PageBody>
        </AppLayout>
    );
}
