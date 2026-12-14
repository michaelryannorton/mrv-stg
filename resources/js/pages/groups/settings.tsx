import { Flash } from '@/components/groups/flash';
import GroupForm, { type GroupValues } from '@/components/groups/group-form';
import { GroupPicture } from '@/components/groups/group-picture';
import { type Picture } from '@/components/groups/types';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

interface SettingsProps {
    group: {
        name: string;
        slug: string;
        summary: string | null;
        description: string | null;
        welcome_message: string | null;
        rules: string | null;
        city: string | null;
        status: string;
        show_member_list: boolean;
        show_member_count: boolean;
        outsiders_can_answer: boolean;
        who_for: string | null;
        cost_note: string | null;
        experience_note: string | null;
        access_note: string | null;
        languages: string | null;
        visibility: string;
        moderators_can_remove: boolean;
        moderators_can_message: boolean;
        members_can_schedule: boolean;
        links: { label: string; url: string }[];
        category_ids: number[];
        picture: Picture | null;
    };
    categories: { id: number; name: string }[];
}

export default function GroupSettings({ group, categories }: SettingsProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('settings.breadcrumb'), href: `/groups/${group.slug}/settings` },
    ];

    const initial: GroupValues = {
        name: group.name,
        slug: group.slug,
        summary: group.summary ?? '',
        description: group.description ?? '',
        welcome_message: group.welcome_message ?? '',
        rules: group.rules ?? '',
        city: group.city ?? '',
        status: group.status,
        show_member_list: group.show_member_list,
        show_member_count: group.show_member_count,
        outsiders_can_answer: group.outsiders_can_answer,
        who_for: group.who_for ?? '',
        cost_note: group.cost_note ?? '',
        experience_note: group.experience_note ?? '',
        access_note: group.access_note ?? '',
        languages: group.languages ?? '',
        visibility: group.visibility,
        moderators_can_remove: group.moderators_can_remove,
        moderators_can_message: group.moderators_can_message,
        members_can_schedule: group.members_can_schedule,
        links: group.links,
        category_ids: group.category_ids,
        picture: null,
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('settings.title', { group: group.name })} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4">
                <Flash />
                <h1 className="text-xl font-semibold">{group.name}</h1>
                <p className="text-muted-foreground text-sm">{t('settings.note')}</p>
                <GroupPicture picture={group.picture} sizes="(min-width: 768px) 720px, 95vw" className="max-h-56 rounded-md" />
                <GroupForm
                    key={group.picture?.src ?? group.slug}
                    leader
                    initial={initial}
                    categories={categories}
                    submitLabel={t('common.save')}
                    cancelHref={route('groups.show', group.slug)}
                    onSubmit={(form) => {
                        // A file cannot be sent with PUT, so the method travels as a field.
                        form.transform((data) => ({ ...data, _method: 'put' }));
                        form.post(route('groups.settings.update', group.slug), { forceFormData: true });
                    }}
                />
            </div>
        </AppLayout>
    );
}
