import GroupForm from '@/components/groups/group-form';
import { PageBody, PageHeader } from '@/components/layout/page';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

interface CreateProps {
    categories: { id: number; name: string }[];
    statuses: string[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Manage groups', href: '/admin/groups' },
    { title: 'New group', href: '/admin/groups/create' },
];

export default function CreateGroup({ categories, statuses }: CreateProps) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="New group" />
            <PageBody>
                <PageHeader title="New group" />
                <GroupForm
                    initial={{
                        name: '',
                        slug: '',
                        summary: '',
                        description: '',
                        welcome_message: '',
                        rules: '',
                        city: '',
                        status: 'draft',
                        show_member_list: true,
                        show_member_count: true,
                        outsiders_can_answer: true,
                        who_for: '',
                        cost_note: '',
                        experience_note: '',
                        access_note: '',
                        languages: '',
                        visibility: 'public',
                        admission: 'open',
                        join_questions: [],
                        moderators_can_remove: false,
                        moderators_can_message: false,
                        members_can_schedule: false,
                        members_may_invite: false,
                        bulk_invites: false,
                        invite_followups: false,
                        links: [],
                        category_ids: [],
                        picture: null,
                    }}
                    categories={categories}
                    statuses={statuses}
                    submitLabel="Create group"
                    onSubmit={(form) => form.post(route('admin.groups.store'))}
                />
            </PageBody>
        </AppLayout>
    );
}
