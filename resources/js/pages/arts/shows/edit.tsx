import { ArtsPage, selectClass } from '@/components/arts/shared';
import { BLANK_SHOW, ShowFields, type ShowValues } from '@/components/arts/show-fields';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Link, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

interface Props {
    show: ({ [K in keyof ShowValues]: string | null } & { id: number; status: string; waiting: boolean }) | null;
    artistIds: number[];
    artists: { id: number; name: string }[];
}

export default function EditShow({ show, artistIds, artists }: Props) {
    const { data, setData, post, put, processing, errors } = useForm<ShowValues & { artist_ids: number[] }>({
        ...(Object.fromEntries(Object.keys(BLANK_SHOW).map((key) => [key, show?.[key as keyof ShowValues] ?? ''])) as ShowValues),
        artist_ids: artistIds,
    });
    const [confirming, setConfirming] = useState(false);
    const name = (id: number) => artists.find((a) => a.id === id)?.name ?? `Artist ${id}`;

    const save = (e: FormEvent) => {
        e.preventDefault();
        if (show) put(route('arts.shows.update', show.id), { preserveScroll: true });
        else post(route('arts.shows.store'));
    };

    return (
        <ArtsPage
            title={show ? (show.title ?? 'Show') : 'Add show'}
            crumbs={[
                { title: 'Shows', href: '/manage/arts/shows' },
                { title: show ? 'Edit' : 'Add', href: '#' },
            ]}
        >
            {show?.waiting && (
                <p className="text-sm">
                    {show.status === 'waiting' ? 'An artist sent this show; saving it here publishes it. ' : 'The artist has sent a change. '}
                    <Link href={route('arts.changes.index')} className="underline">
                        Waiting for review
                    </Link>
                </p>
            )}
            {show?.status === 'declined' && <p className="text-sm">This show was declined and is not shown. Saving it publishes it.</p>}
            <form onSubmit={save} className="flex flex-col gap-4">
                <div className="grid gap-2">
                    <Label htmlFor="add-artist">Artists</Label>
                    <div className="flex flex-wrap gap-2">
                        {data.artist_ids.map((id) => (
                            <Button
                                key={id}
                                type="button"
                                size="sm"
                                variant="secondary"
                                onClick={() =>
                                    setData(
                                        'artist_ids',
                                        data.artist_ids.filter((a) => a !== id),
                                    )
                                }
                            >
                                {name(id)} &times;
                            </Button>
                        ))}
                    </div>
                    <select
                        id="add-artist"
                        className={selectClass}
                        value=""
                        onChange={(e) => e.target.value && setData('artist_ids', [...data.artist_ids, Number(e.target.value)])}
                    >
                        <option value="">Add an artist…</option>
                        {artists
                            .filter((a) => !data.artist_ids.includes(a.id))
                            .map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.name}
                                </option>
                            ))}
                    </select>
                    <InputError message={errors.artist_ids} />
                </div>
                <ShowFields prefix="show" values={data} errors={errors} onChange={(key, value) => setData(key, value)} />
                <Button type="submit" className="w-fit" disabled={processing}>
                    {show ? 'Save show' : 'Add show'}
                </Button>
                {Object.keys(errors).length > 0 && <InputError message="Not saved. Check the boxes marked above." />}
            </form>

            {show && (
                <div className="flex flex-wrap gap-2 border-t pt-4">
                    {confirming ? (
                        <>
                            <Button size="sm" variant="destructive" onClick={() => router.delete(route('arts.shows.destroy', show.id))}>
                                Yes, delete it
                            </Button>
                            <Button size="sm" variant="ghost" onClick={() => setConfirming(false)}>
                                Keep it
                            </Button>
                        </>
                    ) : (
                        <Button size="sm" variant="ghost" onClick={() => setConfirming(true)}>
                            Delete show
                        </Button>
                    )}
                </div>
            )}
        </ArtsPage>
    );
}
