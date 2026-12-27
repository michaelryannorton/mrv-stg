import { editsSite } from '@/lib/audience';
import { t } from '@/lib/i18n';
import { type Auth, type NavGroup, type NavItem } from '@/types';
import {
    BookOpen,
    Brush,
    Building2,
    CalendarCheck,
    CircleUser,
    ClipboardCheck,
    FileText,
    Files,
    Flag,
    Frame,
    GraduationCap,
    Image as ImageIcon,
    ImageOff,
    Images,
    Inbox,
    Landmark,
    Layers,
    LayoutGrid,
    LifeBuoy,
    Link2,
    ListTree,
    Mail,
    MapPin,
    Palette,
    PanelBottom,
    Rss,
    Settings,
    ShieldCheck,
    Sparkles,
    Store,
    Trees,
    Users,
    UsersRound,
} from 'lucide-react';

/** How much waits in each queue the signed-in person works; the server sends only those. */
export type WaitingCounts = Partial<Record<'events' | 'submissions' | 'reports' | 'held' | 'art', number>>;

/**
 * The sidebar for one account: its entries in groups, and only those it can use. The server enforces access; this
 * only decides what is offered.
 */
export function sidebarGroups(auth: Auth, waiting: WaitingCounts = {}): NavGroup[] {
    // For an account that came in through a group, which cannot open the rest of the site while it is private.
    if (auth.limited) {
        return auth.groups
            ? [
                  {
                      items: [
                          { title: t('nav.groups'), url: '/groups', icon: UsersRound },
                          { title: t('nav.help'), url: '/groups/help', icon: BookOpen },
                          ...(auth.permissions.includes('moderation.review')
                              ? [{ title: 'Safety', url: '/admin/safety/queue', under: '/admin/safety', icon: ShieldCheck, count: waiting.held }]
                              : []),
                      ],
                  },
              ]
            : [];
    }

    const admin = auth.roles.includes('administrator');
    const staff = editsSite(auth);
    const can = (permission: string) => auth.permissions.includes(permission);
    const items = (...entries: (NavItem | false)[]) => entries.filter((entry): entry is NavItem => entry !== false);

    return [
        {
            items: items(
                { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
                auth.groups && { title: 'Groups', url: '/groups', icon: UsersRound },
                { title: 'Manual', url: '/manual', icon: BookOpen },
            ),
        },
        {
            label: 'My work',
            items: items(
                can('channels.curate') && { title: 'Curate', url: '/curate', icon: Sparkles },
                can('profile.edit') && { title: 'Public profile', url: '/curate/profile', icon: CircleUser },
                auth.roles.includes('artist') && { title: 'My artist page', url: '/my-artist-page', icon: Brush },
                auth.roles.includes('market_manager') && { title: 'My markets', url: '/my-markets', icon: Store },
                auth.roles.includes('organization_manager') && { title: 'My organization', url: '/my-organization', icon: Building2 },
            ),
        },
        {
            label: 'Events',
            items: items(
                admin && { title: 'Review queue', url: '/admin/events', icon: CalendarCheck, count: waiting.events },
                admin && { title: 'Submissions', url: '/admin/submissions', icon: Inbox, count: waiting.submissions },
                admin && { title: 'Clip an event', url: '/admin/clip', icon: Link2 },
                admin && { title: 'My drafts', url: '/admin/drafts', icon: Files },
                admin && { title: 'Feeds', url: '/admin/sources', icon: Rss },
                admin && { title: 'Places', url: '/admin/places', icon: MapPin },
                admin && { title: 'Channels', url: '/admin/channels', icon: Layers },
            ),
        },
        // The last three are opened with a full page load: they then warn before the Back button drops unsaved changes.
        {
            label: 'Site content',
            items: items(
                staff && { title: 'Pages', url: '/content/pages', icon: FileText },
                staff && { title: 'Pictures', url: '/content/media', icon: ImageIcon },
                staff && { title: 'Header menu', url: '/content/menu', icon: ListTree, reload: true },
                staff && { title: 'Footer', url: '/content/footer', icon: PanelBottom, reload: true },
                staff && { title: 'Site settings', url: '/content/settings', icon: Settings, reload: true },
                admin && { title: 'Emails', url: '/admin/emails', icon: Mail },
            ),
        },
        {
            label: 'Listings',
            items: items(
                (can('art.manage') || can('collection.public-art.edit')) && {
                    title: 'Art',
                    url: '/manage/arts/artworks',
                    under: '/manage/arts',
                    icon: Palette,
                    count: waiting.art,
                },
                can('collection.markets.edit') && { title: 'Farmers Markets', url: '/manage/markets', icon: Store },
                can('collection.museums.edit') && { title: 'Museums', url: '/manage/museums', icon: Landmark },
                can('collection.outdoors.edit') && { title: 'Outdoors', url: '/manage/outdoors', icon: Trees },
                can('collection.galleries.edit') && { title: 'Art galleries', url: '/manage/galleries', icon: Frame },
                can('collection.find-help.edit') && { title: 'Find Help', url: '/manage/find-help', icon: LifeBuoy },
                can('collection.lead-a-group.edit') && { title: 'Lead a Group', url: '/manage/lead-a-group', icon: GraduationCap },
                admin && { title: 'Picture rights', url: '/admin/picture-rights', icon: Images },
            ),
        },
        {
            label: 'People and safety',
            items: items(
                admin && { title: 'Users', url: '/admin/users', icon: Users },
                admin && auth.groups && { title: 'Manage groups', url: '/admin/groups', icon: UsersRound },
                admin && auth.groups && { title: 'Reports', url: '/admin/reports', icon: Flag, count: waiting.reports },
                (admin || can('moderation.review')) &&
                    auth.groups && { title: 'Safety', url: '/admin/safety/queue', under: '/admin/safety', icon: ShieldCheck, count: waiting.held },
                admin && auth.groups && { title: 'Removed photos', url: '/admin/photos', icon: ImageOff },
                admin && auth.groups && { title: 'Attendance', url: '/admin/attendance', icon: ClipboardCheck },
            ),
        },
    ].filter((group) => group.items.length > 0);
}

/** The entry to mark for an address: the one it is, or the closest one it sits under. */
export function activeUrl(groups: NavGroup[], address: string): string | null {
    const path = address.split(/[?#]/)[0];
    let found: { url: string; length: number } | null = null;
    for (const item of groups.flatMap((group) => group.items)) {
        const under = item.under ?? item.url;
        if ((path === under || path.startsWith(`${under}/`)) && under.length > (found?.length ?? 0)) {
            found = { url: item.url, length: under.length };
        }
    }

    return found?.url ?? null;
}
