import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { t } from '@/lib/i18n';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    Brush,
    CalendarCheck,
    CircleUser,
    FileText,
    Files,
    Flag,
    Image as ImageIcon,
    Inbox,
    Layers,
    LayoutGrid,
    Lightbulb,
    Link2,
    ListTree,
    MapPin,
    Palette,
    PanelBottom,
    Rss,
    Settings,
    Sparkles,
    Store,
    Users,
    UsersRound,
} from 'lucide-react';
import AppLogo from './app-logo';

const groupsNavItem: NavItem = {
    title: 'Groups',
    url: '/groups',
    icon: UsersRound,
};

// For an account that came in through a group, which cannot open the whole manual.
const groupsHelpNavItem: NavItem = {
    title: 'Help',
    url: '/groups/help',
    icon: BookOpen,
};

// Creating groups and appointing leaders: administrators only.
const manageGroupsNavItem: NavItem = {
    title: 'Manage groups',
    url: '/admin/groups',
    icon: UsersRound,
};

const reportsNavItem: NavItem = {
    title: 'Reports',
    url: '/admin/reports',
    icon: Flag,
};

const dashboardNavItem: NavItem = {
    title: 'Dashboard',
    url: '/dashboard',
    icon: LayoutGrid,
};

// The site's manual, for everyone who signs in; it shows each role's own help.
const manualNavItem: NavItem = {
    title: 'Manual',
    url: '/manual',
    icon: BookOpen,
};

// Shown to anyone who holds the channels.curate permission (editors, curators, administrators).
const curateNavItem: NavItem = {
    title: 'Curate',
    url: '/curate',
    icon: Sparkles,
};

// Shown to anyone who holds profile.edit (editors, curators, administrators).
const profileNavItem: NavItem = {
    title: 'Public profile',
    url: '/curate/profile',
    icon: CircleUser,
};

// Page content: administrators and editors (every /content route needs one of those roles).
const contentNavItems: NavItem[] = [
    {
        title: 'Pages',
        url: '/content/pages',
        icon: FileText,
    },
    {
        title: 'Pictures',
        url: '/content/media',
        icon: ImageIcon,
    },
    {
        title: 'Header menu',
        url: '/content/menu',
        icon: ListTree,
        reload: true,
    },
    {
        title: 'Footer',
        url: '/content/footer',
        icon: PanelBottom,
        reload: true,
    },
    {
        title: 'Site settings',
        url: '/content/settings',
        icon: Settings,
        reload: true,
    },
];

// The art section: anyone with art.manage (administrators and editors).
const artsNavItem: NavItem = {
    title: 'Art',
    url: '/manage/arts/artworks',
    icon: Palette,
};

// Holiday Lights signups: administrators and editors.
const holidayNavItem: NavItem = {
    title: 'Holiday Lights',
    url: '/manage/holiday',
    icon: Lightbulb,
};

// Farmers markets: administrators and editors.
const marketsNavItem: NavItem = {
    title: 'Farmers Markets',
    url: '/manage/markets',
    icon: Store,
};

// An artist's own page.
const artistPageNavItem: NavItem = {
    title: 'My artist page',
    url: '/my-artist-page',
    icon: Brush,
};

// Shown only to administrators; the server enforces this too (every /admin route needs the role).
const adminNavItems: NavItem[] = [
    {
        title: 'Review queue',
        url: '/admin/events',
        icon: CalendarCheck,
    },
    {
        title: 'Places',
        url: '/admin/places',
        icon: MapPin,
    },
    {
        title: 'Feeds',
        url: '/admin/sources',
        icon: Rss,
    },
    {
        title: 'Channels',
        url: '/admin/channels',
        icon: Layers,
    },
    {
        title: 'Users',
        url: '/admin/users',
        icon: Users,
    },
    {
        title: 'Submissions',
        url: '/admin/submissions',
        icon: Inbox,
    },
    {
        title: 'Clip an event',
        url: '/admin/clip',
        icon: Link2,
    },
    {
        title: 'My drafts',
        url: '/admin/drafts',
        icon: Files,
    },
];

export function AppSidebar() {
    const { auth } = usePage<SharedData>().props;
    const staffNavItems = [
        dashboardNavItem,
        manualNavItem,
        ...(auth.groups ? [groupsNavItem] : []),
        ...(auth.permissions.includes('channels.curate') ? [curateNavItem] : []),
        ...(auth.permissions.includes('profile.edit') ? [profileNavItem] : []),
        ...(auth.roles.includes('administrator') || auth.roles.includes('editor') ? contentNavItems : []),
        ...(auth.permissions.includes('art.manage') ? [artsNavItem] : []),
        ...(auth.roles.includes('administrator') || auth.roles.includes('editor') ? [holidayNavItem, marketsNavItem] : []),
        ...(auth.roles.includes('artist') ? [artistPageNavItem] : []),
        ...(auth.groups && auth.roles.includes('administrator') ? [manageGroupsNavItem, reportsNavItem] : []),
        ...(auth.roles.includes('administrator') ? adminNavItems : []),
    ];
    const mainNavItems = auth.limited
        ? auth.groups
            ? [
                  { ...groupsNavItem, title: t('nav.groups') },
                  { ...groupsHelpNavItem, title: t('nav.help') },
              ]
            : []
        : staffNavItems;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={auth.limited ? '/groups' : '/dashboard'} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
