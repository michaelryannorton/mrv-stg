import { ArtsPage, Thumbnail, type PictureRow } from '@/components/arts/shared';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Change {
    id: number;
    artist: { id: number; name: string };
    by: string | null;
    sent: string;
    fields: { label: string; before: string; after: string }[];
}

function ChangeCard({ change }: { change: Change }) {
    const [note, setNote] = useState('');

    return (
        <div className="flex flex-col gap-3 rounded-md border p-3">
            <p className="text-sm">
                <Link href={route('arts.artists.edit', change.artist.id)} className="font-medium underline">
                    {change.artist.name}
                </Link>{' '}
                <span className="text-muted-foreground">
                    sent by {change.by ?? 'a removed account'} on {new Date(change.sent).toLocaleDateString()}
                </span>
            </p>
            <dl className="grid gap-3 text-sm">
                {change.fields.map((field) => (
                    <div key={field.label}>
                        <dt className="font-medium">{field.label}</dt>
                        <dd className="text-muted-foreground whitespace-pre-line line-through">{field.before || '(empty)'}</dd>
                        <dd className="whitespace-pre-line">{field.after || '(empty)'}</dd>
                    </div>
                ))}
            </dl>
            <div className="flex flex-wrap items-center gap-2">
                <Button size="sm" onClick={() => router.post(route('arts.changes.approve', change.id), {}, { preserveScroll: true })}>
                    Approve and publish
                </Button>
                <Input
                    aria-label="Note to the artist"
                    placeholder="Why not (the artist sees this)"
                    className="max-w-xs"
                    value={note}
                    onChange={(e) => setNote(e.target.value)}
                />
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => router.post(route('arts.changes.decline', change.id), { note }, { preserveScroll: true })}
                >
                    Decline
                </Button>
            </div>
        </div>
    );
}

export default function Changes({ changes, pictures }: { changes: Change[]; pictures: (PictureRow & { of: string })[] }) {
    return (
        <ArtsPage title="Waiting for review" crumbs={[{ title: 'Waiting for review', href: '/manage/arts/changes' }]}>
            {changes.length === 0 && pictures.length === 0 && <p className="text-muted-foreground text-sm">Nothing is waiting.</p>}
            {changes.map((change) => (
                <ChangeCard key={change.id} change={change} />
            ))}
            {pictures.map((picture) => (
                <div key={picture.id} className="flex flex-col gap-3 rounded-md border p-3 sm:flex-row">
                    <Thumbnail url={picture.url} />
                    <div className="flex flex-col gap-2 text-sm">
                        <p>
                            <span className="font-medium">{picture.of}</span> · credit: {picture.credit}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <Button
                                size="sm"
                                onClick={() =>
                                    router.put(
                                        route('arts.pictures.update', picture.id),
                                        { credit: picture.credit, license: picture.license, link: picture.link, approved: true },
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                Approve and publish
                            </Button>
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => router.delete(route('arts.pictures.destroy', picture.id), { preserveScroll: true })}
                            >
                                Decline and delete
                            </Button>
                        </div>
                    </div>
                </div>
            ))}
        </ArtsPage>
    );
}
