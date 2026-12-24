import { ArtistPicker } from '@/components/arts/artist-picker';
import { ArtsPage } from '@/components/arts/shared';
import { BLANK_SHOW, ShowFields, type ShowValues } from '@/components/arts/show-fields';
import { PrivateNotes } from '@/components/collections/private-notes';
import { ConfirmButton } from '@/components/confirm-button';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { DangerZone, Row } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { type ReviewProps } from '@/lib/collections';
import { Link, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Props {
    show: ({ [K in keyof ShowValues]: string | null } & { id: number; status: string; waiting: boolean; internal_notes: string }) | null;
    notes: ReviewProps['notes'];
    artistIds: number[];
    artists: { id: number; name: string }[];
}

export default function EditShow({ show, artistIds, artists, notes }: Props) {
    const { data, setData, post, put, processing, errors } = useForm<ShowValues & { artist_ids: number[]; internal_notes: string }>({
        ...(Object.fromEntries(Object.keys(BLANK_SHOW).map((key) => [key, show?.[key as keyof ShowValues] ?? ''])) as ShowValues),
        artist_ids: artistIds,
        internal_notes: show?.internal_notes ?? '',
    });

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
            <form onSubmit={save} className="flex flex-col gap-6">
                <FormSection title="The show">
                    <ArtistPicker
                        artists={artists}
                        value={data.artist_ids}
                        onChange={(ids) => setData('artist_ids', ids)}
                        error={errors.artist_ids}
                    />
                    <ShowFields prefix="show" values={data} errors={errors} onChange={(key, value) => setData(key, value)} />
                </FormSection>
                <PrivateNotes
                    value={data.internal_notes}
                    onChange={(v) => setData('internal_notes', v)}
                    error={errors.internal_notes}
                    notes={notes}
                />
                <SaveBar problem={Object.keys(errors).length > 0 ? 'Not saved. Check the boxes marked above.' : undefined}>
                    <Button type="submit" disabled={processing}>
                        {show ? 'Save show' : 'Add show'}
                    </Button>
                </SaveBar>
            </form>

            {show && (
                <DangerZone title="Remove">
                    <Row title="Delete show" description="The show is removed for good.">
                        <ConfirmButton
                            title="Delete this show?"
                            description="It cannot be undone."
                            confirmLabel="Delete it"
                            onConfirm={() => router.delete(route('arts.shows.destroy', show.id))}
                        >
                            Delete show
                        </ConfirmButton>
                    </Row>
                </DangerZone>
            )}
        </ArtsPage>
    );
}
