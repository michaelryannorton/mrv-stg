import { CollectionPicker } from '@/components/admin/collection-picker';
import { RolePicker, roleLabel } from '@/components/admin/role-picker';
import { ArtistSelect } from '@/components/arts/artist-select';
import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/layout/page';
import { DangerZone, Panel, Row, RowList } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface ManagedUser {
    id: number;
    name: string;
    email: string;
    roles: string[];
    status: 'active' | 'invited' | 'suspended';
    invited_at: string | null;
    invited_by: string | null;
    suspension: { since: string; by: string | null; reason: string | null } | null;
}

interface Assignment {
    channel_id: number;
    channel_name: string;
    channel_status: string;
    role: string;
    status: 'active' | 'ended';
    started_at: string | null;
    ended_at: string | null;
}

/** What an administrator can give a person on top of their roles. The box text is here; the names are the server's. */
const GROUP_POWERS: { name: string; label: string; help: string }[] = [
    {
        name: 'groups.set-access',
        label: 'May change who can see a group and who can join it',
        help: 'Hidden, Listed or Public, and whether people join by invitation or on their own. Without this, a group leader sees these settings but cannot change them.',
    },
    {
        name: 'groups.use-waivers',
        label: 'May add or change a waiver on an event',
        help: 'A waiver already on an event stays in force whoever may change it. Without this, a leader can edit everything else about the event.',
    },
    {
        name: 'groups.note-attendance',
        label: 'The people who run this person’s groups are asked who came, after each event',
        help: 'Held by the group’s owner. The answers are read only by administrators, under Attendance. Leaders are not shown them.',
    },
];

/** Who may review held posts and change the safety settings. The names are the server's. */
const SAFETY_POWERS: { name: string; label: string; help: string }[] = [
    {
        name: 'moderation.review',
        label: 'May review held posts and read the safety history',
        help: 'Sees the posts of new accounts that the site holds, with the person, the group and the reason, and can approve or not approve them. Asked for the emailed sign-in code, as administrators are.',
    },
    {
        name: 'moderation.configure',
        label: 'May change the safety settings',
        help: 'The posting limits and the patterns that hold a post. Includes reviewing.',
    },
];

interface EditUserProps {
    safety_powers: string[];
    collection_options: Record<string, string>;
    collections_granted: string[];
    group_powers: { granted: string[]; leads: { name: string; role: string }[] };
    markets: { market_id: number; name: string; city: string }[];
    organizations: { organization_id: number; name: string }[];
    available_organizations: { id: number; name: string }[];
    available_markets: { id: number; name: string; city: string }[];
    user: ManagedUser;
    roles: string[];
    assignments: Assignment[];
    available_channels: { id: number; name: string }[];
    assignment_roles: string[];
    artists: { id: number; name: string }[];
    artist_id: number | null;
}

const capitalize = roleLabel;

function formatDate(iso: string | null): string {
    return iso ? new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '';
}

function RoleSelect({ id, value, options, onChange }: { id?: string; value: string; options: string[]; onChange: (value: string) => void }) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger id={id}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {options.map((option) => (
                    <SelectItem key={option} value={option}>
                        {capitalize(option)}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

export default function EditUser({
    user,
    group_powers,
    safety_powers,
    collection_options,
    collections_granted,
    roles,
    assignments,
    available_channels,
    assignment_roles,
    artists,
    artist_id,
    markets,
    available_markets,
    organizations,
    available_organizations,
}: EditUserProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Users', href: '/admin/users' },
        { title: user.name, href: `/admin/users/${user.id}/edit` },
    ];
    const roleForm = useForm({ roles: user.roles.filter((role) => roles.includes(role)), artist_id: artist_id ? String(artist_id) : '' });
    const powersForm = useForm<{ permissions: string[] }>({ permissions: group_powers.granted });
    const safetyForm = useForm<{ permissions: string[] }>({ permissions: safety_powers });
    const collectionsForm = useForm<{ collections: string[] }>({ collections: collections_granted });
    const assignForm = useForm({ channel_id: '', role: 'curator' });
    const marketForm = useForm({ market_id: '' });
    const organizationForm = useForm({ organization_id: '' });

    const addMarket: FormEventHandler = (e) => {
        e.preventDefault();
        marketForm.post(route('admin.users.markets.store', user.id), { preserveScroll: true, onSuccess: () => marketForm.reset('market_id') });
    };

    const addOrganization: FormEventHandler = (e) => {
        e.preventDefault();
        organizationForm.post(route('admin.users.organizations.store', user.id), {
            preserveScroll: true,
            onSuccess: () => organizationForm.reset('organization_id'),
        });
    };

    const saveSafety: FormEventHandler = (e) => {
        e.preventDefault();
        safetyForm.put(route('admin.users.safety-powers.update', user.id), { preserveScroll: true });
    };

    const savePowers: FormEventHandler = (e) => {
        e.preventDefault();
        powersForm.put(route('admin.users.permissions.update', user.id), { preserveScroll: true });
    };

    const saveRole: FormEventHandler = (e) => {
        e.preventDefault();
        roleForm.put(route('admin.users.update', user.id));
    };

    const assign: FormEventHandler = (e) => {
        e.preventDefault();
        assignForm.post(route('admin.users.assignments.store', user.id), { preserveScroll: true, onSuccess: () => assignForm.reset('channel_id') });
    };

    function changeAssignmentRole(channelId: number, role: string) {
        router.put(route('admin.users.assignments.update', [user.id, channelId]), { role }, { preserveScroll: true });
    }

    function resend() {
        router.post(route('admin.users.resend', user.id), {}, { preserveScroll: true });
    }

    // The three destructive actions share one in-page confirmation (no native dialog).
    const [pending, setPending] = useState<
        { kind: 'end'; assignment: Assignment } | { kind: 'revoke' } | { kind: 'remove' } | { kind: 'suspend' } | null
    >(null);
    const suspendForm = useForm({ reason: '' });

    function runPending() {
        if (!pending) return;
        const action = pending;
        setPending(null);
        if (action.kind === 'end') {
            router.delete(route('admin.users.assignments.destroy', [user.id, action.assignment.channel_id]), { preserveScroll: true });
        } else if (action.kind === 'revoke') {
            router.delete(route('admin.users.destroy', user.id));
        } else if (action.kind === 'suspend') {
            suspendForm.post(route('admin.users.suspend', user.id), { preserveScroll: true, onSuccess: () => suspendForm.reset() });
        } else {
            router.post(route('admin.users.remove', user.id));
        }
    }

    const dialog = {
        end: (a: Assignment) => ({
            title: `End work on "${a.channel_name}"?`,
            description: `${user.name} loses access to this channel immediately. Their earlier picks stay.`,
            confirmLabel: 'End assignment',
        }),
        revoke: () => ({
            title: 'Revoke this invitation?',
            description: `The invitation link for ${user.email} stops working and the pending account is removed.`,
            confirmLabel: 'Revoke invitation',
        }),
        suspend: () => ({
            title: `Suspend ${user.name}'s account?`,
            description: 'They are signed out and cannot sign in until you lift it. Nothing of theirs is deleted.',
            confirmLabel: 'Suspend account',
        }),
        remove: () => ({
            title: `Remove ${user.name}'s account?`,
            description: 'They are logged out everywhere and lose all access. Their picks stay in the channels. This cannot be undone.',
            confirmLabel: 'Remove account',
        }),
    };
    const dialogText = pending === null ? null : pending.kind === 'end' ? dialog.end(pending.assignment) : dialog[pending.kind]();

    const active = assignments.filter((a) => a.status === 'active');
    const ended = assignments.filter((a) => a.status === 'ended');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Manage ${user.name}`} />

            <PageBody>
                <Flash />

                <PageHeader
                    title={user.name}
                    facts={user.email}
                    badge={
                        <Badge variant={user.status === 'invited' ? 'secondary' : user.status === 'suspended' ? 'destructive' : 'default'}>
                            {user.status === 'invited' ? 'Invited' : user.status === 'suspended' ? 'Suspended' : 'Active'}
                        </Badge>
                    }
                >
                    <Button variant="outline" size="sm" asChild>
                        <Link href={route('admin.users.index')}>Back to users</Link>
                    </Button>
                </PageHeader>

                {user.suspension && (
                    <Panel
                        tone="caution"
                        title="Suspended"
                        actions={
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => router.delete(route('admin.users.unsuspend', user.id), { preserveScroll: true })}
                            >
                                Lift the suspension
                            </Button>
                        }
                    >
                        <p className="text-sm">
                            Since {user.suspension.since}
                            {user.suspension.by ? ` by ${user.suspension.by}` : ''}.
                            {user.suspension.reason ? ` Reason: ${user.suspension.reason}` : ''}
                        </p>
                    </Panel>
                )}

                {user.status === 'invited' && (
                    <Panel
                        title="Invitation"
                        description="This person has not set a password yet. Resending sends a new link and cancels the old one."
                    >
                        <Button type="button" variant="outline" onClick={resend}>
                            Resend invitation
                        </Button>
                    </Panel>
                )}

                <Panel title="Access" description={user.invited_by ? `Invited by ${user.invited_by}.` : undefined}>
                    <form onSubmit={saveRole} className="flex flex-col gap-4">
                        <RolePicker
                            roles={roles}
                            value={roleForm.data.roles}
                            onChange={(value) => roleForm.setData('roles', value)}
                            error={roleForm.errors.roles ?? (roleForm.errors as Record<string, string>)['roles.0']}
                        />
                        {roleForm.data.roles.includes('artist') && (
                            <ArtistSelect
                                artists={artists}
                                value={roleForm.data.artist_id}
                                onChange={(value) => roleForm.setData('artist_id', value)}
                                error={roleForm.errors.artist_id}
                            />
                        )}
                        <div>
                            <Button type="submit" disabled={roleForm.processing}>
                                Save roles
                            </Button>
                        </div>
                    </form>
                </Panel>

                <Panel
                    title="Collection access"
                    description={`Which collections ${user.name} may work on, on top of their roles. Without a tick they see none of them.`}
                >
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            collectionsForm.put(route('admin.users.collections.update', user.id), { preserveScroll: true });
                        }}
                        className="flex flex-col gap-4"
                    >
                        <CollectionPicker
                            options={collection_options}
                            value={collectionsForm.data.collections}
                            onChange={(value) => collectionsForm.setData('collections', value)}
                        />
                        {(user.roles.includes('editor') || user.roles.includes('administrator')) && (
                            <p className="text-muted-foreground text-xs">The Editor role already reaches every collection.</p>
                        )}
                        <InputError message={collectionsForm.errors.collections} />
                        <div>
                            <Button type="submit" disabled={collectionsForm.processing}>
                                Save collection access
                            </Button>
                        </div>
                    </form>
                </Panel>

                <Panel
                    title="Group powers"
                    description={`Given to ${user.name} on top of their roles. A power is used only in the groups they lead.`}
                >
                    <form onSubmit={savePowers} className="flex flex-col gap-4">
                        <div className="flex flex-col gap-3">
                            {GROUP_POWERS.map((power) => (
                                <label key={power.name} className="flex items-start gap-2 text-sm">
                                    <Checkbox
                                        className="mt-0.5"
                                        checked={powersForm.data.permissions.includes(power.name)}
                                        onCheckedChange={(on) =>
                                            powersForm.setData(
                                                'permissions',
                                                on === true
                                                    ? [...powersForm.data.permissions.filter((name) => name !== power.name), power.name]
                                                    : powersForm.data.permissions.filter((name) => name !== power.name),
                                            )
                                        }
                                    />
                                    <span className="grid gap-0.5">
                                        <span>{power.label}</span>
                                        <span className="text-muted-foreground text-xs">{power.help}</span>
                                    </span>
                                </label>
                            ))}
                        </div>
                        <p className="text-muted-foreground text-xs">
                            {group_powers.leads.length === 0
                                ? `${user.name} does not lead a group now, so this has no effect until they do.`
                                : `${user.name} leads: ${group_powers.leads.map((group) => `${group.name} (${group.role})`).join(', ')}.`}
                        </p>
                        <InputError message={powersForm.errors.permissions ?? (powersForm.errors as Record<string, string>)['permissions.0']} />
                        <div>
                            <Button type="submit" disabled={powersForm.processing}>
                                Save group powers
                            </Button>
                        </div>
                    </form>
                </Panel>

                <Panel
                    title="Held posts and safety settings"
                    description={`Given to ${user.name} on top of their roles. An administrator holds both already.`}
                >
                    <form onSubmit={saveSafety} className="flex flex-col gap-4">
                        <div className="flex flex-col gap-3">
                            {SAFETY_POWERS.map((power) => (
                                <label key={power.name} className="flex items-start gap-2 text-sm">
                                    <Checkbox
                                        className="mt-0.5"
                                        checked={safetyForm.data.permissions.includes(power.name)}
                                        onCheckedChange={(on) =>
                                            safetyForm.setData(
                                                'permissions',
                                                on === true
                                                    ? [...safetyForm.data.permissions.filter((name) => name !== power.name), power.name]
                                                    : safetyForm.data.permissions.filter((name) => name !== power.name),
                                            )
                                        }
                                    />
                                    <span className="grid gap-0.5">
                                        <span>{power.label}</span>
                                        <span className="text-muted-foreground text-xs">{power.help}</span>
                                    </span>
                                </label>
                            ))}
                        </div>
                        <InputError message={safetyForm.errors.permissions} />
                        <div>
                            <Button type="submit" disabled={safetyForm.processing}>
                                Save
                            </Button>
                        </div>
                    </form>
                </Panel>

                {/* Only editors and curators work in channels. */}
                {(user.roles.includes('editor') || user.roles.includes('curator')) && (
                    <Panel
                        title="Channels"
                        description={`${user.name} can feature and exclude events only in the channels listed here. The role in a channel only orders the public byline.`}
                    >
                        <div className="flex flex-col gap-3">
                            {active.length === 0 ? (
                                <p className="text-muted-foreground text-sm">Not assigned to any channel.</p>
                            ) : (
                                <RowList>
                                    {active.map((assignment) => (
                                        <Row
                                            key={assignment.channel_id}
                                            title={assignment.channel_name}
                                            description={`since ${formatDate(assignment.started_at)}`}
                                        >
                                            <div className="w-36">
                                                <RoleSelect
                                                    value={assignment.role}
                                                    options={assignment_roles}
                                                    onChange={(value) => changeAssignmentRole(assignment.channel_id, value)}
                                                />
                                            </div>
                                            <Button type="button" variant="outline" size="sm" onClick={() => setPending({ kind: 'end', assignment })}>
                                                End
                                            </Button>
                                        </Row>
                                    ))}
                                </RowList>
                            )}

                            {available_channels.length > 0 ? (
                                <form onSubmit={assign} className="border-border flex flex-col gap-2 border-t pt-3">
                                    <div className="flex flex-wrap items-end gap-2">
                                        <div className="grid min-w-40 flex-1 gap-1">
                                            <Label htmlFor="channel">Add a channel</Label>
                                            <Select
                                                value={assignForm.data.channel_id}
                                                onValueChange={(value) => assignForm.setData('channel_id', value)}
                                            >
                                                <SelectTrigger id="channel">
                                                    <SelectValue placeholder="Choose a channel" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {available_channels.map((channel) => (
                                                        <SelectItem key={channel.id} value={String(channel.id)}>
                                                            {channel.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <div className="grid w-36 gap-1">
                                            <Label htmlFor="assignment-role">Role</Label>
                                            <RoleSelect
                                                id="assignment-role"
                                                value={assignForm.data.role}
                                                options={assignment_roles}
                                                onChange={(value) => assignForm.setData('role', value)}
                                            />
                                        </div>
                                        <Button type="submit" disabled={assignForm.processing || assignForm.data.channel_id === ''}>
                                            Assign
                                        </Button>
                                    </div>
                                    <InputError message={assignForm.errors.channel_id ?? assignForm.errors.role} />
                                </form>
                            ) : (
                                <p className="border-border text-muted-foreground border-t pt-3 text-xs">
                                    No other channel is available to assign. Create channels under Channels.
                                </p>
                            )}

                            {ended.length > 0 && (
                                <div className="border-border text-muted-foreground border-t pt-3 text-xs">
                                    Ended: {ended.map((a) => `${a.channel_name} (until ${formatDate(a.ended_at)})`).join(', ')}
                                </div>
                            )}
                        </div>
                    </Panel>
                )}

                {user.roles.includes('market_manager') && (
                    <Panel
                        title="Markets"
                        description={`${user.name} can change the page of each market listed here, and no other market. Removing one only ends their access to it.`}
                    >
                        <div className="flex flex-col gap-3">
                            {markets.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No market is assigned yet.</p>
                            ) : (
                                <RowList>
                                    {markets.map((market) => (
                                        <Row key={market.market_id} title={market.name} description={market.city}>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    router.delete(route('admin.users.markets.destroy', [user.id, market.market_id]), {
                                                        preserveScroll: true,
                                                    })
                                                }
                                            >
                                                End
                                            </Button>
                                        </Row>
                                    ))}
                                </RowList>
                            )}
                            {available_markets.length > 0 && (
                                <form onSubmit={addMarket} className="border-border flex flex-wrap items-end gap-2 border-t pt-3">
                                    <div className="grid min-w-40 flex-1 gap-1">
                                        <Label htmlFor="market">Add a market</Label>
                                        <Select value={marketForm.data.market_id} onValueChange={(value) => marketForm.setData('market_id', value)}>
                                            <SelectTrigger id="market">
                                                <SelectValue placeholder="Choose a market" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {available_markets.map((market) => (
                                                    <SelectItem key={market.id} value={String(market.id)}>
                                                        {market.name}, {market.city}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <Button type="submit" disabled={marketForm.processing || marketForm.data.market_id === ''}>
                                        Assign
                                    </Button>
                                    <InputError message={marketForm.errors.market_id} />
                                </form>
                            )}
                        </div>
                    </Panel>
                )}

                {user.roles.includes('organization_manager') && (
                    <Panel
                        title="Organizations"
                        description={`${user.name} can change the events and profile of each organization listed here, and no other organization. Removing one only ends their access to it.`}
                    >
                        <div className="flex flex-col gap-3">
                            {organizations.length === 0 ? (
                                <p className="text-muted-foreground text-sm">No organization is assigned yet.</p>
                            ) : (
                                <RowList>
                                    {organizations.map((organization) => (
                                        <Row key={organization.organization_id} title={organization.name}>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    router.delete(
                                                        route('admin.users.organizations.destroy', [user.id, organization.organization_id]),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                End
                                            </Button>
                                        </Row>
                                    ))}
                                </RowList>
                            )}
                            {available_organizations.length > 0 && (
                                <form onSubmit={addOrganization} className="border-border flex flex-wrap items-end gap-2 border-t pt-3">
                                    <div className="grid min-w-40 flex-1 gap-1">
                                        <Label htmlFor="organization">Add an organization</Label>
                                        <Select
                                            value={organizationForm.data.organization_id}
                                            onValueChange={(value) => organizationForm.setData('organization_id', value)}
                                        >
                                            <SelectTrigger id="organization">
                                                <SelectValue placeholder="Choose an organization" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {available_organizations.map((organization) => (
                                                    <SelectItem key={organization.id} value={String(organization.id)}>
                                                        {organization.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <Button type="submit" disabled={organizationForm.processing || organizationForm.data.organization_id === ''}>
                                        Assign
                                    </Button>
                                    <InputError message={organizationForm.errors.organization_id} />
                                </form>
                            )}
                        </div>
                    </Panel>
                )}

                {/* The action that can be undone comes first. */}
                <DangerZone title="Restrict or remove">
                    {user.status === 'invited' ? (
                        <Row title="Revoke invitation" description="The link stops working and the pending account is removed.">
                            <Button type="button" variant="destructiveOutline" onClick={() => setPending({ kind: 'revoke' })}>
                                Revoke invitation
                            </Button>
                        </Row>
                    ) : (
                        <>
                            {!user.suspension && (
                                <li className="flex flex-col gap-2 py-3 first:pt-0 last:pb-0">
                                    <p className="text-sm font-medium">Suspend account</p>
                                    <p className="text-muted-foreground text-sm">
                                        The person cannot sign in, gets no group email and is not named on public pages. Their memberships, answers
                                        and posts stay: remove those separately. You can lift it.
                                    </p>
                                    <div className="flex flex-wrap items-end gap-2">
                                        <div className="grid min-w-48 flex-1 gap-1">
                                            <Label htmlFor="suspend-reason">Reason (only administrators see it)</Label>
                                            <Input
                                                id="suspend-reason"
                                                className="bg-card"
                                                maxLength={200}
                                                value={suspendForm.data.reason}
                                                onChange={(e) => suspendForm.setData('reason', e.target.value)}
                                            />
                                        </div>
                                        <Button type="button" variant="destructiveOutline" onClick={() => setPending({ kind: 'suspend' })}>
                                            Suspend account
                                        </Button>
                                    </div>
                                    <InputError message={suspendForm.errors.reason} />
                                </li>
                            )}
                            <Row
                                title="Remove account"
                                description="Deletes the account and signs the person out everywhere. Their assignments end with it. Picks they made stay in the channels, with no author recorded. This cannot be undone."
                            >
                                <Button type="button" variant="destructiveOutline" onClick={() => setPending({ kind: 'remove' })}>
                                    Remove account
                                </Button>
                            </Row>
                        </>
                    )}
                </DangerZone>
            </PageBody>

            <ConfirmDialog
                open={pending !== null}
                title={dialogText?.title ?? ''}
                description={dialogText?.description ?? ''}
                confirmLabel={dialogText?.confirmLabel ?? 'Confirm'}
                destructive
                onConfirm={runPending}
                onCancel={() => setPending(null)}
            />
        </AppLayout>
    );
}
