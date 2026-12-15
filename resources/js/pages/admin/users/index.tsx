import { roleLabel } from '@/components/admin/role-picker';
import { Flash } from '@/components/groups/flash';
import { ListCard } from '@/components/layout/data-list';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';

interface UserRow {
    id: number;
    name: string;
    email: string;
    roles: string[];
    channels: string[];
    markets: string[];
    organizations: string[];
    status: 'active' | 'invited' | 'suspended';
    invited_at: string | null;
    editable: boolean;
    asked_to_delete: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Users', href: '/admin/users' }];

function formatDate(iso: string | null): string {
    return iso ? new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '';
}

export default function UsersIndex({ users }: { users: UserRow[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Users" />

            <PageBody width="wide">
                <Flash />

                <PageHeader title="Users" facts="Invite editors, curators, artists and community members by email. They choose their own password.">
                    <Button asChild>
                        <Link href={route('admin.users.create')}>
                            <UserPlus className="size-4" />
                            Invite user
                        </Link>
                    </Button>
                </PageHeader>

                <ListCard>
                    <table className="stack-table w-full text-left text-sm">
                        <thead className="border-border bg-muted/40 text-muted-foreground border-b text-xs">
                            <tr>
                                <th className="px-3 py-2 font-medium">Name</th>
                                <th className="px-3 py-2 font-medium">Email</th>
                                <th className="px-3 py-2 font-medium">Role</th>
                                <th className="px-3 py-2 font-medium">Channels</th>
                                <th className="px-3 py-2 font-medium">Markets</th>
                                <th className="px-3 py-2 font-medium">Organizations</th>
                                <th className="px-3 py-2 font-medium">Status</th>
                                <th className="px-3 py-2" />
                            </tr>
                        </thead>
                        <tbody>
                            {users.map((user) => (
                                <tr key={user.id} className="border-border border-b last:border-0">
                                    <td className="px-3 py-2 font-medium">{user.name}</td>
                                    <td data-label="Email" className="px-3 py-2 break-all">
                                        {user.email}
                                    </td>
                                    <td data-label="Role" className="px-3 py-2">
                                        {user.roles.length ? (
                                            user.roles.map(roleLabel).join(', ')
                                        ) : (
                                            <span className="text-muted-foreground">none</span>
                                        )}
                                    </td>
                                    <td data-label="Channels" className="px-3 py-2">
                                        {user.channels.length ? user.channels.join(', ') : <span className="text-muted-foreground">none</span>}
                                    </td>
                                    <td data-label="Markets" className="px-3 py-2">
                                        {user.markets.length ? user.markets.join(', ') : <span className="text-muted-foreground">none</span>}
                                    </td>
                                    <td data-label="Organizations" className="px-3 py-2">
                                        {user.organizations.length ? (
                                            user.organizations.join(', ')
                                        ) : (
                                            <span className="text-muted-foreground">none</span>
                                        )}
                                    </td>
                                    <td data-label="Status" className="px-3 py-2">
                                        {user.status === 'invited' ? (
                                            <span className="inline-flex flex-wrap items-center gap-2">
                                                <Badge variant="secondary">Invited</Badge>
                                                <span className="text-muted-foreground text-xs">sent {formatDate(user.invited_at)}</span>
                                            </span>
                                        ) : user.status === 'suspended' ? (
                                            <Badge variant="destructive">Suspended</Badge>
                                        ) : (
                                            <Badge>Active</Badge>
                                        )}
                                        {user.asked_to_delete && (
                                            <Badge variant="destructive" className="ml-2">
                                                Asked to delete
                                            </Badge>
                                        )}
                                    </td>
                                    <td className="px-3 py-2 text-right">
                                        {user.editable && (
                                            <Button variant="outline" size="sm" asChild>
                                                <Link href={route('admin.users.edit', user.id)}>Manage</Link>
                                            </Button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </ListCard>
            </PageBody>
        </AppLayout>
    );
}
