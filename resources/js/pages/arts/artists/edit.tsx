import { ArtsPage, Field, Pictures, Tick, type PictureRow } from '@/components/arts/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Link, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type Values = {
    name: string;
    role: string;
    based_in: string;
    website: string;
    links: string;
    bio: string;
    is_group: boolean;
    is_memorial: boolean;
    is_hidden: boolean;
    is_withheld: boolean;
};

const BLANK: Values = {
    name: '',
    role: '',
    based_in: '',
    website: '',
    links: '',
    bio: '',
    is_group: false,
    is_memorial: false,
    is_hidden: false,
    is_withheld: false,
};

interface Props {
    artist: (Values & { id: number; code: string; account: string | null; works: { id: number; title: string; town: string }[] }) | null;
    pictures: PictureRow[];
    shows: { id: number; title: string; venue: string; dates: string }[];
}

export default function EditArtist({ artist, pictures, shows }: Props) {
    const { data, setData, post, put, processing, errors } = useForm<Values>(
        artist ? (Object.fromEntries(Object.keys(BLANK).map((key) => [key, artist[key as keyof Values]])) as Values) : BLANK,
    );
    const text = (key: keyof Values) => ({ id: key, value: data[key] as string, onChange: (v: string) => setData(key, v), error: errors[key] });

    const save = (e: FormEvent) => {
        e.preventDefault();
        if (artist) put(route('arts.artists.update', artist.id), { preserveScroll: true });
        else post(route('arts.artists.store'));
    };

    return (
        <ArtsPage
            title={artist ? artist.name : 'Add artist'}
            crumbs={[
                { title: 'Artists', href: '/manage/arts/artists' },
                { title: artist ? artist.code : 'Add', href: '#' },
            ]}
            action={
                artist ? (
                    <Button size="sm" variant="outline" asChild>
                        <a href={route('artists.show', artist.code)} target="_blank" rel="noopener">
                            View the public page
                        </a>
                    </Button>
                ) : undefined
            }
        >
            {artist && (
                <p className="text-muted-foreground text-sm">
                    {artist.account
                        ? `This page is looked after by ${artist.account}.`
                        : 'No account is tied to this page. An administrator can invite the artist from Users.'}
                </p>
            )}
            <form onSubmit={save} className="flex flex-col gap-4">
                <Field label="Name" {...text('name')} required />
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Kind of artist" {...text('role')} />
                    <Field label="Based in" {...text('based_in')} />
                </div>
                <Field label="Biography" rows={8} {...text('bio')} />
                <Field label="Website" inputMode="url" {...text('website')} />
                <Field label="Other links" rows={3} help="One to a line: Instagram | https://…" {...text('links')} />
                <Tick id="group" label="A group rather than one person" checked={data.is_group} onChange={(v) => setData('is_group', v)} />
                <Tick id="memorial" label="In memoriam" checked={data.is_memorial} onChange={(v) => setData('is_memorial', v)} />
                <Tick
                    id="withheld"
                    label="Withhold: do not show this once the site is public"
                    checked={data.is_withheld}
                    onChange={(v) => setData('is_withheld', v)}
                />
                <Tick id="hidden" label="Hide: do not show this now" checked={data.is_hidden} onChange={(v) => setData('is_hidden', v)} />
                <Button type="submit" className="w-fit" disabled={processing}>
                    {artist ? 'Save artist' : 'Add artist'}
                </Button>
                {Object.keys(errors).length > 0 && <InputError message="Not saved. Check the boxes marked above." />}
            </form>

            {artist && artist.works.length > 0 && (
                <section className="flex flex-col gap-2 border-t pt-6">
                    <h2 className="text-lg font-semibold">Works</h2>
                    <p className="text-muted-foreground text-xs">Add or remove this artist on the artwork's own page.</p>
                    <ul className="text-sm">
                        {artist.works.map((work) => (
                            <li key={work.id}>
                                <Link href={route('arts.artworks.edit', work.id)} className="underline-offset-2 hover:underline">
                                    {work.title}
                                </Link>{' '}
                                <span className="text-muted-foreground">· {work.town}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {artist && (
                <section className="flex flex-col items-start gap-2 border-t pt-6">
                    <h2 className="text-lg font-semibold">Shows</h2>
                    <ul className="text-sm">
                        {shows.map((show) => (
                            <li key={show.id}>
                                <Link href={route('arts.shows.edit', show.id)} className="underline-offset-2 hover:underline">
                                    {show.title}
                                </Link>{' '}
                                <span className="text-muted-foreground">· {[show.venue, show.dates].filter(Boolean).join(' · ')}</span>
                            </li>
                        ))}
                    </ul>
                    <Button size="sm" variant="outline" asChild>
                        <Link href={route('arts.shows.create', { artist: artist.id })}>Add a show</Link>
                    </Button>
                </section>
            )}

            {artist && <Pictures pictures={pictures} owner={{ artist_id: artist.id }} />}
        </ArtsPage>
    );
}
