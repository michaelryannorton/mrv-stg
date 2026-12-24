import { CollectionPicker } from '@/components/admin/collection-picker';
import { RolePicker } from '@/components/admin/role-picker';
import { ArtistSelect } from '@/components/arts/artist-select';
import InputError from '@/components/input-error';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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

export default function InviteUser({
    roles,
    collection_options,
    artists,
    markets,
    organizations,
}: {
    roles: string[];
    collection_options: Record<string, string>;
    artists: { id: number; name: string }[];
    markets: { id: number; name: string; city: string }[];
    organizations: { id: number; name: string }[];
}) {
    const { flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        roles: [] as string[],
        collections: [] as string[],
        artist_id: '',
        market_ids: [] as number[],
        organization_ids: [] as number[],
    });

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

                        <CollectionPicker options={collection_options} value={data.collections} onChange={(value) => setData('collections', value)} />

                        {data.roles.includes('market_manager') && (
                            <fieldset className="grid gap-2">
                                <legend className="text-sm font-medium">Markets they look after</legend>
                                {markets.map((market) => (
                                    <label key={market.id} className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={data.market_ids.includes(market.id)}
                                            onCheckedChange={() =>
                                                setData(
                                                    'market_ids',
                                                    data.market_ids.includes(market.id)
                                                        ? data.market_ids.filter((id) => id !== market.id)
                                                        : [...data.market_ids, market.id],
                                                )
                                            }
                                        />
                                        {market.name}, {market.city}
                                    </label>
                                ))}
                                <p className="text-muted-foreground text-xs">Choose at least one. You can add or end markets later on their page.</p>
                                <InputError message={errors.market_ids} />
                            </fieldset>
                        )}

                        {data.roles.includes('organization_manager') && (
                            <fieldset className="grid gap-2">
                                <legend className="text-sm font-medium">Organizations they look after</legend>
                                {organizations.map((organization) => (
                                    <label key={organization.id} className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={data.organization_ids.includes(organization.id)}
                                            onCheckedChange={() =>
                                                setData(
                                                    'organization_ids',
                                                    data.organization_ids.includes(organization.id)
                                                        ? data.organization_ids.filter((id) => id !== organization.id)
                                                        : [...data.organization_ids, organization.id],
                                                )
                                            }
                                        />
                                        {organization.name}
                                    </label>
                                ))}
                                <p className="text-muted-foreground text-xs">
                                    Choose at least one. You can add or end organizations later on their page.
                                </p>
                                <InputError message={errors.organization_ids} />
                            </fieldset>
                        )}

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
