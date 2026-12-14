import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import GroupForm, { type GroupValues } from '@/components/groups/group-form';
import { GroupPicture } from '@/components/groups/group-picture';
import { type Picture } from '@/components/groups/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface Member {
    id: number;
    name: string;
    email: string;
    role: string;
}

interface EditProps {
    group: {
        id: number;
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
    members: Member[];
    categories: { id: number; name: string }[];
    statuses: string[];
    roles: Record<string, string>;
}

export default function EditGroup({ group, members, categories, statuses, roles }: EditProps) {
    const [removing, setRemoving] = useState<Member | null>(null);
    const appoint = useForm({ email: '', role: 'member' });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Manage groups', href: '/admin/groups' },
        { title: group.name, href: `/admin/groups/${group.id}` },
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

    const add: FormEventHandler = (e) => {
        e.preventDefault();
        appoint.post(route('admin.groups.members.store', group.id), { preserveScroll: true, onSuccess: () => appoint.reset() });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${group.name}`} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4">
                <Flash />
                <div className="flex items-center justify-between gap-3">
                    <h1 className="text-xl font-semibold">{group.name}</h1>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={route('groups.show', group.slug)}>View group</Link>
                    </Button>
                </div>

                <section className="flex flex-col gap-3">
                    <h2 className="text-lg font-medium">Members and leaders</h2>
                    {members.length > 0 && (
                        <ul className="border-sidebar-border/70 divide-sidebar-border/50 divide-y rounded-md border text-sm">
                            {members.map((member) => (
                                <li key={member.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                    <div>
                                        <div className="font-medium">{member.name}</div>
                                        <div className="text-muted-foreground text-xs">{member.email}</div>
                                    </div>
                                    <div className="flex items-center gap-3">
                                        <span className="text-muted-foreground text-xs">{roles[member.role]}</span>
                                        <Button variant="ghost" size="sm" onClick={() => setRemoving(member)}>
                                            Remove
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    <form onSubmit={add} className="grid gap-2 sm:grid-cols-[minmax(0,1fr)_11rem_auto] sm:items-end">
                        <div className="grid gap-2">
                            <Label htmlFor="member-email">Email of an existing account</Label>
                            <Input
                                id="member-email"
                                type="email"
                                required
                                value={appoint.data.email}
                                onChange={(e) => appoint.setData('email', e.target.value)}
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="member-role">Role</Label>
                            <Select value={appoint.data.role} onValueChange={(value) => appoint.setData('role', value)}>
                                <SelectTrigger id="member-role">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {Object.entries(roles).map(([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <Button type="submit" disabled={appoint.processing}>
                            Save role
                        </Button>
                    </form>
                    <InputError message={appoint.errors.email ?? appoint.errors.role} />
                </section>

                <section className="flex flex-col gap-4">
                    <h2 className="text-lg font-medium">Details</h2>
                    <GroupPicture picture={group.picture} sizes="(min-width: 768px) 720px, 95vw" className="max-h-56 rounded-md" />
                    <GroupForm
                        // A saved form starts again from what was stored.
                        key={group.picture?.src ?? group.slug}
                        initial={initial}
                        categories={categories}
                        statuses={statuses}
                        submitLabel="Save group"
                        onSubmit={(form) => {
                            // A file cannot be sent with PUT, so the method travels as a field.
                            form.transform((data) => ({ ...data, _method: 'put' }));
                            form.post(route('admin.groups.update', group.id), { forceFormData: true });
                        }}
                    />
                </section>
            </div>

            <ConfirmDialog
                open={removing !== null}
                title="Remove from the group?"
                description={removing ? `${removing.name} will no longer be able to open this group.` : ''}
                confirmLabel="Remove"
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() => {
                    if (removing) {
                        router.delete(route('admin.groups.members.destroy', [group.id, removing.id]), { preserveScroll: true });
                    }
                    setRemoving(null);
                }}
            />
        </AppLayout>
    );
}
