import { ArtistSelect } from '@/components/arts/artist-select';
import InputError from '@/components/input-error';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler } from 'react';

const ROLE_HELP: Record<string, string> = {
    curator: 'Picks events for the channels they are assigned to. Cannot approve or edit events.',
    editor: 'Curates like a curator, edits pages, pictures and the art section (including approving what artists send), and reviews Holiday Lights signups.',
    artist: 'Looks after one artist page. What they send shows only after it is approved.',
    resident: 'Uses the community groups only: sees them, answers public events and asks organizers questions. Not added to any group.',
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Users', href: '/admin/users' },
    { title: 'Invite user', href: '/admin/users/create' },
];

export default function InviteUser({ roles, artists }: { roles: string[]; artists: { id: number; name: string }[] }) {
    const { flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors } = useForm({ name: '', email: '', role: 'curator', artist_id: '' });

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
                        <div className="grid gap-2">
                            <Label htmlFor="role">Role</Label>
                            <Select value={data.role} onValueChange={(value) => setData('role', value)}>
                                <SelectTrigger id="role">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {roles.map((role) => (
                                        <SelectItem key={role} value={role}>
                                            {role === 'resident' ? 'Community member' : role.charAt(0).toUpperCase() + role.slice(1)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <p className="text-muted-foreground text-xs">{ROLE_HELP[data.role]}</p>
                            <InputError message={errors.role} />
                        </div>

                        {data.role === 'artist' && (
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
