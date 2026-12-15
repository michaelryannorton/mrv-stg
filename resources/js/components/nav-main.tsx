import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuBadge, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { activeUrl } from '@/lib/nav';
import { type NavGroup } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function NavMain({ groups }: { groups: NavGroup[] }) {
    const page = usePage();
    const active = activeUrl(groups, page.url);

    return (
        <>
            {groups.map((group) => (
                <SidebarGroup key={group.label ?? ''} className="px-2 py-0">
                    {group.label && <SidebarGroupLabel>{group.label}</SidebarGroupLabel>}
                    <SidebarMenu>
                        {group.items.map((item) => (
                            <SidebarMenuItem key={item.url}>
                                <SidebarMenuButton asChild isActive={item.url === active}>
                                    {item.reload ? (
                                        <a href={item.url} aria-current={item.url === active ? 'page' : undefined}>
                                            {item.icon && <item.icon />}
                                            <span>{item.title}</span>
                                        </a>
                                    ) : (
                                        <Link href={item.url} prefetch aria-current={item.url === active ? 'page' : undefined}>
                                            {item.icon && <item.icon />}
                                            <span>{item.title}</span>
                                        </Link>
                                    )}
                                </SidebarMenuButton>
                                {item.count ? (
                                    <SidebarMenuBadge>
                                        {item.count > 999 ? '999+' : item.count}
                                        <span className="sr-only"> waiting</span>
                                    </SidebarMenuBadge>
                                ) : null}
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </>
    );
}
