import { BLANK_SHOW, ShowFields, type ShowValues } from '@/components/arts/show-fields';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

export interface MyShow {
    id: number;
    dates: string;
    status: 'waiting' | 'published' | 'declined';
    changeWaiting: boolean;
    note: string | null;
    shared: boolean;
    values: ShowValues;
}

const STATUS = { waiting: 'Waiting for approval', published: 'Published', declined: 'Not published' };

/** Add a show, or change one of your own. */
function ShowForm({ show, onDone }: { show?: MyShow; onDone?: () => void }) {
    const form = useForm<ShowValues>(show?.values ?? BLANK_SHOW);

    const send = (e: FormEvent) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onDone?.();
            },
        };
        if (show) form.put(route('artist-page.shows.update', show.id), options);
        else form.post(route('artist-page.shows.store'), options);
    };

    return (
        <form onSubmit={send} className="grid gap-4 rounded-md border border-dashed p-3">
            <h3 className="text-sm font-medium">{show ? 'Change this show' : 'Add a show'}</h3>
            <ShowFields
                prefix={show ? `show-${show.id}` : 'new-show'}
                values={form.data}
                errors={form.errors}
                onChange={(key, value) => form.setData(key, value)}
            />
            {Object.keys(form.errors).length > 0 && <InputError message="Not sent. Check the boxes marked above." />}
            <div className="flex flex-wrap gap-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    Send for approval
                </Button>
                {onDone && (
                    <Button type="button" size="sm" variant="ghost" onClick={onDone}>
                        Cancel
                    </Button>
                )}
            </div>
        </form>
    );
}

function ShowItem({ show }: { show: MyShow }) {
    const [editing, setEditing] = useState(false);
    const [confirming, setConfirming] = useState(false);

    if (editing) return <ShowForm show={show} onDone={() => setEditing(false)} />;

    return (
        <div className="flex flex-col items-start gap-2 rounded-md border p-3 text-sm">
            <p>
                <span className="font-medium">{show.values.title}</span> · {[show.values.venue, show.dates].filter(Boolean).join(' · ')}
            </p>
            <div className="flex flex-wrap gap-1">
                <Badge variant={show.status === 'waiting' ? 'default' : 'secondary'}>{STATUS[show.status]}</Badge>
                {show.changeWaiting && <Badge>Change waiting for approval</Badge>}
            </div>
            {show.note !== null && (
                <p role="alert" className="rounded-md border border-amber-600/30 bg-amber-600/10 px-3 py-1">
                    What you last sent was not published.{show.note ? ` Note: ${show.note}` : ''}
                </p>
            )}
            {show.shared ? (
                <p className="text-muted-foreground text-xs">This show lists other artists too. Ask us to change it.</p>
            ) : (
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" onClick={() => setEditing(true)}>
                        Edit
                    </Button>
                    {confirming ? (
                        <>
                            <Button
                                size="sm"
                                variant="destructive"
                                onClick={() => router.delete(route('artist-page.shows.destroy', show.id), { preserveScroll: true })}
                            >
                                Yes, remove it
                            </Button>
                            <Button size="sm" variant="ghost" onClick={() => setConfirming(false)}>
                                Keep it
                            </Button>
                        </>
                    ) : (
                        <Button size="sm" variant="ghost" onClick={() => setConfirming(true)}>
                            Remove
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}

export function MyShows({ shows }: { shows: MyShow[] }) {
    return (
        <section className="flex flex-col gap-3 border-t pt-6">
            <h2 className="text-lg font-semibold">Shows</h2>
            <p className="text-muted-foreground text-sm">Where your work is on view: a gallery, a café or another venue.</p>
            {shows.map((show) => (
                <ShowItem key={`${show.id}-${show.status}-${show.changeWaiting}`} show={show} />
            ))}
            <ShowForm />
        </section>
    );
}
