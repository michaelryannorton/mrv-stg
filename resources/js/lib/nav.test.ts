import { type Auth } from '@/types';
import { describe, expect, it } from 'vitest';
import { activeUrl, sidebarGroups } from './nav';

const auth = (changes: Partial<Auth>): Auth => ({ user: {} as Auth['user'], roles: [], permissions: [], limited: false, groups: true, ...changes });

const shown = (changes: Partial<Auth>) => sidebarGroups(auth(changes)).map((group) => [group.label ?? '', group.items.map((item) => item.title)]);

describe('sidebarGroups', () => {
    it('gives an administrator every group, in order', () => {
        const all = shown({ roles: ['administrator'], permissions: ['channels.curate', 'profile.edit', 'art.manage'] });

        expect(all.map(([label]) => label)).toEqual(['', 'My work', 'Events', 'Site content', 'Listings', 'People and safety']);
        expect(all[0][1]).toEqual(['Dashboard', 'Groups', 'Manual']);
        expect(all[5][1]).toEqual(['Users', 'Manage groups', 'Reports', 'Safety', 'Removed photos', 'Attendance']);
    });

    it('leaves out a group with nothing in it', () => {
        expect(shown({ roles: ['curator'], permissions: ['channels.curate', 'profile.edit'] })).toEqual([
            ['', ['Dashboard', 'Groups', 'Manual']],
            ['My work', ['Curate', 'Public profile']],
        ]);
        expect(shown({ roles: ['artist'] })).toEqual([
            ['', ['Dashboard', 'Groups', 'Manual']],
            ['My work', ['My artist page']],
        ]);
        expect(shown({ roles: ['editor'], permissions: ['art.manage'] }).map(([label]) => label)).toEqual(['', 'Site content', 'Listings']);
    });

    it('lists a collection only to a person who may edit it', () => {
        const listings = (changes: Partial<Auth>) => shown(changes).find(([label]) => label === 'Listings')?.[1] ?? [];
        const all = [
            'collection.outdoors.edit',
            'collection.galleries.edit',
            'collection.find-help.edit',
            'collection.lead-a-group.edit',
            'collection.museums.edit',
            'collection.markets.edit',
            'collection.public-art.edit',
        ];

        expect(listings({ roles: ['editor'], permissions: ['art.manage', ...all] })).toEqual([
            'Art',
            'Farmers Markets',
            'Museums',
            'Outdoors',
            'Art galleries',
            'Find Help',
            'Lead a Group',
        ]);
        // A member given Outdoors alone sees that one entry, and none of the site-editing groups.
        expect(shown({ roles: ['resident', 'collection_editor'], permissions: ['collection.outdoors.edit'] })).toEqual([
            ['', ['Dashboard', 'Groups', 'Manual']],
            ['Listings', ['Outdoors']],
        ]);
        expect(
            listings({ roles: ['resident', 'collection_editor'], permissions: ['collection.galleries.edit', 'collection.lead-a-group.edit'] }),
        ).toEqual(['Art galleries', 'Lead a Group']);
        // Museums, Farmers Markets and Public Art are each their own entry.
        expect(listings({ roles: ['resident', 'collection_editor'], permissions: ['collection.museums.edit'] })).toEqual(['Museums']);
        expect(listings({ roles: ['resident', 'collection_editor'], permissions: ['collection.markets.edit'] })).toEqual(['Farmers Markets']);
        expect(listings({ roles: ['resident', 'collection_editor'], permissions: ['collection.public-art.edit'] })).toEqual(['Art']);
        // A person who manages art but holds no collection permission still sees Art; Museums and Markets need their own.
        expect(listings({ roles: ['editor'], permissions: ['art.manage'] })).toEqual(['Art']);
    });

    it('keeps the short list for a community member', () => {
        expect(shown({ limited: true, roles: ['resident'] })).toEqual([['', ['Groups', 'Help']]]);
        expect(shown({ limited: true, groups: false })).toEqual([]);
    });

    it('puts a count on the queue it belongs to', () => {
        const items = sidebarGroups(auth({ roles: ['administrator'] }), { events: 9, reports: 1 }).flatMap((group) => group.items);

        expect(items.filter((item) => item.count).map((item) => [item.title, item.count])).toEqual([
            ['Review queue', 9],
            ['Reports', 1],
        ]);
    });
});

describe('activeUrl', () => {
    const groups = sidebarGroups(auth({ roles: ['administrator'], permissions: ['channels.curate', 'profile.edit', 'art.manage'] }));

    it('marks the closest entry above the address', () => {
        expect(activeUrl(groups, '/admin/events?status=past')).toBe('/admin/events');
        expect(activeUrl(groups, '/admin/events/12/edit')).toBe('/admin/events');
        expect(activeUrl(groups, '/curate/profile')).toBe('/curate/profile');
        expect(activeUrl(groups, '/curate/channels/x')).toBe('/curate');
        expect(activeUrl(groups, '/manage/arts/shows')).toBe('/manage/arts/artworks');
        expect(activeUrl(groups, '/groups/walkers/members')).toBe('/groups');
        expect(activeUrl(groups, '/settings/profile')).toBeNull();
    });
});
