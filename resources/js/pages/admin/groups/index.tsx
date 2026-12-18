import { Flash } from '@/components/groups/flash';
import { ListCard } from '@/components/layout/data-list';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';

interface GroupRow {
    id: number;
    name: string;
    slug: string;
    city: string | null;
    status: string;
    members: number;
    owner: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Manage groups', href: '/admin/groups' }];

export default function AdminGroups({ groups }: { groups: GroupRow[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Manage groups" />
            <PageBody width="wide">
                <Flash />
                <PageHeader title="Manage groups">
                    <Button variant="outline" asChild>
                        <Link href={route('admin.groups.applications.index')}>Join requests</Link>
                    </Button>
                    <Button asChild>
                        <Link href={route('admin.groups.create')}>
                            <Plus className="size-4" />
                            New group
                        </Link>
                    </Button>
                </PageHeader>

                {groups.length === 0 ? (
                    <EmptyState title="No groups yet" />
                ) : (
                    <ListCard>
                        <table className="stack-table w-full text-left text-sm">
                            <thead className="border-border bg-muted/40 text-muted-foreground border-b text-xs">
                                <tr>
                                    <th className="px-3 py-2 font-medium">Group</th>
                                    <th className="px-3 py-2 font-medium">Status</th>
                                    <th className="px-3 py-2 font-medium">Owner</th>
                                    <th className="px-3 py-2 text-right font-medium">Members</th>
                                    <th className="px-3 py-2" />
                                </tr>
                            </thead>
                            <tbody>
                                {groups.map((group) => (
                                    <tr key={group.id} className="border-border border-b last:border-0">
                                        <td className="px-3 py-2">
                                            <div className="font-medium">{group.name}</div>
                                            <div className="text-muted-foreground text-xs">{group.city}</div>
                                        </td>
                                        <td data-label="Status" className="px-3 py-2">
                                            <Badge variant={group.status === 'active' ? 'default' : 'secondary'}>{group.status}</Badge>
                                        </td>
                                        <td data-label="Owner" className="px-3 py-2">
                                            {group.owner ?? <span className="text-muted-foreground">None</span>}
                                        </td>
                                        <td data-label="Members" className="px-3 py-2 text-right tabular-nums">
                                            {group.members}
                                        </td>
                                        <td className="px-3 py-2">
                                            <div className="flex justify-end gap-2">
                                                <Button variant="ghost" size="sm" asChild>
                                                    <Link href={route('groups.show', group.slug)}>View</Link>
                                                </Button>
                                                <Button variant="outline" size="sm" asChild>
                                                    <Link href={route('admin.groups.edit', group.id)}>Edit</Link>
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </ListCard>
                )}
            </PageBody>
        </AppLayout>
    );
}
