import { BLANK_SHOW, ShowFields, type ShowValues } from '@/components/arts/show-fields';
import { ConfirmButton } from '@/components/confirm-button';
import InputError from '@/components/input-error';
import { Panel } from '@/components/layout/panel';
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
        <form onSubmit={send} className="bg-muted grid gap-4 rounded-lg p-4">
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

    if (editing) return <ShowForm show={show} onDone={() => setEditing(false)} />;

    return (
        <div className="flex flex-col items-start gap-2 rounded-lg border p-3 text-sm">
            <p>
                <span className="font-medium">{show.values.title}</span> · {[show.values.venue, show.dates].filter(Boolean).join(' · ')}
            </p>
            <div className="flex flex-wrap gap-1">
                <Badge variant={show.status === 'waiting' ? 'default' : 'secondary'}>{STATUS[show.status]}</Badge>
                {show.changeWaiting && <Badge>Change waiting for approval</Badge>}
            </div>
            {show.note !== null && (
                <p role="alert" className="border-warning/40 bg-warning/10 rounded-md border px-3 py-1">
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
                    <ConfirmButton
                        size="sm"
                        title="Remove this show?"
                        description="It is taken off your page."
                        confirmLabel="Remove it"
                        onConfirm={() => router.delete(route('artist-page.shows.destroy', show.id), { preserveScroll: true })}
                    >
                        Remove
                    </ConfirmButton>
                </div>
            )}
        </div>
    );
}

export function MyShows({ shows }: { shows: MyShow[] }) {
    return (
        <Panel title="Shows" description="Where your work is on view: a gallery, a café or another venue.">
            <div className="flex flex-col gap-3">
                {shows.map((show) => (
                    <ShowItem key={`${show.id}-${show.status}-${show.changeWaiting}`} show={show} />
                ))}
                <ShowForm />
            </div>
        </Panel>
    );
}
