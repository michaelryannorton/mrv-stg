import { ArtistCardLink } from '@/components/mrv/art';
import { DirectoryHero } from '@/components/mrv/directory-hero';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import { matchesWords, type ArtistCard } from '@/lib/mrv/art';
import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const DESCRIPTION = 'The artists behind public art across the Mojave River Valley region.';

export default function ArtistsIndex({ artists, preview = false }: { artists: ArtistCard[]; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const [query, setQuery] = useState('');
    const [sort, setSort] = useState<'works' | 'name'>('works');

    const shown = useMemo(
        () =>
            artists
                .filter((a) => matchesWords([a.name, a.role, a.basedIn, ...a.towns].join(' '), query))
                .sort((a, b) => (sort === 'works' ? b.workCount - a.workCount : 0) || a.name.localeCompare(b.name)),
        [artists, query, sort],
    );

    return (
        <PublicLayout activeId="artists" pages={pages} account={account}>
            <Head title="Local Artists — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>

            <DirectoryHero eyebrow="Local Arts" title="Artists of the valley">
                The painters, sculptors, sign makers and groups behind the region&rsquo;s <Link href={route('art.index')}>public art</Link>.
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    <div className="control-row event-filters">
                        <label className="event-filter event-search">
                            <span className="control-row-label">Search</span>
                            <input
                                className="select"
                                type="search"
                                placeholder="Name, town or kind of work"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                            />
                        </label>
                        <label className="event-filter">
                            <span className="control-row-label">Sort</span>
                            <select className="select" value={sort} onChange={(e) => setSort(e.target.value as 'works' | 'name')}>
                                <option value="works">Most public works</option>
                                <option value="name">Name</option>
                            </select>
                        </label>
                    </div>

                    <p className="event-count" role="status">
                        {shown.length === artists.length ? `${shown.length} artists and groups` : `${shown.length} of ${artists.length}`}
                    </p>

                    <div className="arts-grid">
                        {shown.map((artist) => (
                            <ArtistCardLink key={artist.code} artist={artist} />
                        ))}
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
