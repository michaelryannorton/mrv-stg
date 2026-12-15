import { RolePicker } from '@/components/admin/role-picker';
import { ArtistSelect } from '@/components/arts/artist-select';
import InputError from '@/components/input-error';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Users', href: '/admin/users' },
    { title: 'Invite user', href: '/admin/users/create' },
];

export default function InviteUser({ roles, artists }: { roles: string[]; artists: { id: number; name: string }[] }) {
    const { flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors } = useForm({ name: '', email: '', roles: ['curator'] as string[], artist_id: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('admin.users.store'));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Invite user" />

            <PageBody>
                <PageHeader
                    title="Invite user"
                    facts="They receive an email with a link, valid for 7 days, to choose their own password. You never see it."
                />

                {flash?.error && (
                    <div className="border-destructive/40 bg-destructive/10 text-destructive rounded-md border px-4 py-2 text-sm">{flash.error}</div>
                )}

                <form onSubmit={submit} className="flex flex-col gap-4">
                    <FormSection title="Person">
                        <div className="grid gap-2">
                            <Label htmlFor="name">Name</Label>
                            <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} required autoFocus />
                            <InputError message={errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="email">Email</Label>
                            <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} required />
                            <InputError message={errors.email} />
                        </div>
                    </FormSection>

                    <FormSection title="Access">
                        <RolePicker
                            roles={roles}
                            value={data.roles}
                            onChange={(value) => setData('roles', value)}
                            error={errors.roles ?? (errors as Record<string, string>)['roles.0']}
                        />

                        {data.roles.includes('artist') && (
                            <ArtistSelect
                                artists={artists}
                                value={data.artist_id}
                                onChange={(value) => setData('artist_id', value)}
                                error={errors.artist_id}
                            />
                        )}
                    </FormSection>

                    <SaveBar>
                        <Button variant="outline" asChild>
                            <Link href={route('admin.users.index')}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={processing}>
                            Send invitation
                        </Button>
                    </SaveBar>
                </form>
            </PageBody>
        </AppLayout>
    );
}
