import { ArtsPage, Field, Pictures, Tick, type PictureRow } from '@/components/arts/shared';
import { PrivateNotes } from '@/components/collections/private-notes';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { type ReviewProps } from '@/lib/collections';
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
    internal_notes: string;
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
    internal_notes: '',
};

interface Props {
    artist: (Values & { id: number; code: string; account: string | null; works: { id: number; title: string; town: string }[] }) | null;
    pictures: PictureRow[];
    notes: ReviewProps['notes'];
    shows: { id: number; title: string; venue: string; dates: string }[];
}

export default function EditArtist({ artist, pictures, notes, shows }: Props) {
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
            <form onSubmit={save} className="flex flex-col gap-6">
                <FormSection title="The artist">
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
                </FormSection>
                <FormSection title="Showing on the site">
                    <Tick
                        id="withheld"
                        label="Withhold: do not show this once the site is public"
                        checked={data.is_withheld}
                        onChange={(v) => setData('is_withheld', v)}
                    />
                    <Tick id="hidden" label="Hide: do not show this now" checked={data.is_hidden} onChange={(v) => setData('is_hidden', v)} />
                </FormSection>
                <PrivateNotes
                    value={data.internal_notes}
                    onChange={(v) => setData('internal_notes', v)}
                    error={errors.internal_notes}
                    notes={notes}
                />
                <SaveBar problem={Object.keys(errors).length > 0 ? 'Not saved. Check the boxes marked above.' : undefined}>
                    <Button type="submit" disabled={processing}>
                        {artist ? 'Save artist' : 'Add artist'}
                    </Button>
                </SaveBar>
            </form>

            {artist && artist.works.length > 0 && (
                <Panel title="Works" description="Add or remove this artist on the artwork’s own page.">
                    <ul className="text-sm">
                        {artist.works.map((work) => (
                            <li key={work.id} className="py-1">
                                <Link href={route('arts.artworks.edit', work.id)} className="underline underline-offset-4">
                                    {work.title}
                                </Link>{' '}
                                <span className="text-muted-foreground">· {work.town}</span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}

            {artist && (
                <Panel
                    title="Shows"
                    actions={
                        <Button size="sm" variant="outline" asChild>
                            <Link href={route('arts.shows.create', { artist: artist.id })}>Add a show</Link>
                        </Button>
                    }
                >
                    {shows.length === 0 && <p className="text-muted-foreground text-sm">No shows yet.</p>}
                    <ul className="text-sm">
                        {shows.map((show) => (
                            <li key={show.id} className="py-1">
                                <Link href={route('arts.shows.edit', show.id)} className="underline underline-offset-4">
                                    {show.title}
                                </Link>{' '}
                                <span className="text-muted-foreground">· {[show.venue, show.dates].filter(Boolean).join(' · ')}</span>
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}

            {artist && <Pictures pictures={pictures} owner={{ artist_id: artist.id }} />}
        </ArtsPage>
    );
}
