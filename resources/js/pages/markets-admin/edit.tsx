import { selectClass } from '@/components/arts/shared';
import { HistoryPanel } from '@/components/collections/history-panel';
import { PrivateNotes } from '@/components/collections/private-notes';
import { ReviewPanel } from '@/components/collections/review-panel';
import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageHeader } from '@/components/layout/page';
import { AskManager, type ManagerReminders } from '@/components/markets/ask-manager';
import { ManagerPictures, type ManagerPicture } from '@/components/markets/manager-pictures';
import { SeasonsFields } from '@/components/markets/seasons-fields';
import PictureEditor from '@/components/museums/picture-editor';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type HistoryLine, type ReviewProps, type ReviewRecord } from '@/lib/collections';
import { type MarketOptions, type MarketValues } from '@/lib/mrv/market-form';
import { type PictureRow } from '@/lib/museums-admin';
import { MARKET_PICTURES } from '@/lib/place-pictures';
import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

interface Saved {
    id: number;
    name: string;
    builtLine: string;
    seasonNote: string | null;
    warnings: string[];
    sources: { name: string; url: string }[];
    saved: string | null;
    version?: string | null;
}

/** Set on a market manager's screen: their own addresses, and what stays with editors shown as plain facts. */
interface ManagerScreen {
    listUrl: string;
    updateUrl: string;
    checkedUrl: string;
    checkedOn: string | null;
    due: boolean;
    hidden: boolean;
    flagged: boolean;
    pictureUrl: string;
    pictureWording: string;
    pictures: ManagerPicture[];
}

type TextKey = {
    [K in keyof MarketValues]: MarketValues[K] extends string ? K : never;
}[keyof MarketValues];

function Tick({ id, label, checked, onChange }: { id: string; label: string; checked: boolean; onChange: (v: boolean) => void }) {
    return (
        <div className="flex items-center gap-2">
            <Checkbox id={id} checked={checked} onCheckedChange={(v) => onChange(v === true)} />
            <Label htmlFor={id}>{label}</Label>
        </div>
    );
}

export default function MarketEdit({
    market,
    values,
    options,
    manager = null,
    review,
    history,
    pictures = [],
    reminders = null,
}: {
    market: (Saved & Partial<ReviewRecord>) | null;
    values: Omit<MarketValues, 'version'>;
    options: MarketOptions;
    manager?: ManagerScreen | null;
    review?: ReviewProps;
    history?: HistoryLine[];
    pictures?: PictureRow[];
    reminders?: ManagerReminders | null;
}) {
    const form = useForm<MarketValues>({ ...values, version: market?.version ?? '' });
    // The review panel, private notes and history are for editors; a market's manager sees none of them.
    const reviewed = !manager && market && review && market.state !== undefined ? (market as Saved & ReviewRecord) : null;
    const { data, setData, processing } = form;
    const errors = form.errors as Record<string, string>;
    const [ownWording, setOwnWording] = useState(values.schedule_text !== '');

    const save = (e: FormEvent) => {
        e.preventDefault();
        // A saved form is drawn again from the stored record, so a looked-up map point shows.
        const visit = { preserveState: 'errors' as const };
        if (manager) form.put(manager.updateUrl, visit);
        else if (market) form.put(route('markets.manage.update', market.id), visit);
        else form.post(route('markets.manage.store'), visit);
    };

    const field = (key: TextKey, label: string, extra: { long?: boolean; type?: string; hint?: string; mode?: 'decimal' } = {}) => (
        <div className="flex min-w-0 flex-col gap-1">
            <Label htmlFor={key}>{label}</Label>
            {extra.long ? (
                <Textarea id={key} value={data[key]} onChange={(e) => setData(key, e.target.value)} />
            ) : (
                <Input id={key} type={extra.type} inputMode={extra.mode} value={data[key]} onChange={(e) => setData(key, e.target.value)} />
            )}
            {extra.hint && <p className="text-muted-foreground text-xs">{extra.hint}</p>}
            <InputError message={errors[key]} />
        </div>
    );

    const title = market ? market.name : 'Add a market';
    // The boxes in the closed section: it opens when one of them has something or was refused.
    const extra = ['why_visit', 'location_notes', 'parking_notes', 'phone', 'email', 'operator_name'] as const;

    return (
        <AppLayout
            breadcrumbs={
                manager
                    ? [
                          { title: 'My markets', href: manager.listUrl },
                          { title, href: manager.updateUrl },
                      ]
                    : [
                          { title: 'Farmers Markets', href: '/manage/markets' },
                          { title, href: market ? `/manage/markets/${market.id}` : '/manage/markets/create' },
                      ]
            }
        >
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 md:p-6">
                <PageHeader title={title}>
                    {market && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.post(
                                    manager ? manager.checkedUrl : route('markets.manage.checked', market.id),
                                    {},
                                    { preserveState: 'errors' },
                                )
                            }
                        >
                            Mark as checked today
                        </Button>
                    )}
                </PageHeader>
                <Flash />
                {manager?.due && market && (
                    <div
                        className="flex flex-col gap-3 rounded-md border p-4 sm:flex-row sm:items-center sm:justify-between"
                        role="region"
                        aria-label="Are the details current?"
                    >
                        <p className="text-sm">
                            <strong>Are these details still current?</strong> They were last checked {manager.checkedOn ?? 'never'}. Look them over
                            below. If something has changed, change it and save, then confirm.
                        </p>
                        <Button type="button" onClick={() => router.post(manager.checkedUrl, {}, { preserveState: 'errors', preserveScroll: true })}>
                            Confirm current
                        </Button>
                    </div>
                )}
                {market?.saved && <p className="text-muted-foreground text-sm">{market.saved}</p>}
                {!market && !manager && (
                    <p className="text-muted-foreground text-xs">
                        A new record starts In progress and is not on the page. Fill it in, then mark it Complete so an administrator can review it.
                    </p>
                )}
                {reviewed && review && <ReviewPanel review={review} record={reviewed} routeName="markets.manage.review" />}

                <form onSubmit={save} className="flex flex-col gap-6">
                    <FormSection title="Who and where">
                        {field('name', 'Market name')}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {field('city', 'City or town')}
                            <div className="flex flex-col gap-1">
                                <Label htmlFor="region">Region (the pin color)</Label>
                                <select id="region" className={selectClass} value={data.region} onChange={(e) => setData('region', e.target.value)}>
                                    {options.regions.map((region) => (
                                        <option key={region}>{region}</option>
                                    ))}
                                </select>
                                <InputError message={errors.region} />
                            </div>
                        </div>
                        {field('venue_name', 'Venue')}
                        {field('address', 'Street address')}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {field('latitude', 'Latitude', { mode: 'decimal' })}
                            {field('longitude', 'Longitude', { mode: 'decimal' })}
                        </div>
                        <p className="text-muted-foreground text-xs">
                            Leave both empty, or change the address, and saving looks the address up. Numbers you type are kept.
                        </p>
                        {field('description', 'Short description (on the card)', { long: true })}
                    </FormSection>

                    <FormSection title="Days, hours and seasons">
                        {market?.warnings.map((warning) => (
                            <p key={warning} className="text-warning text-sm">
                                {warning}
                            </p>
                        ))}
                        <SeasonsFields seasons={data.seasons} options={options} errors={errors} onChange={(seasons) => setData('seasons', seasons)} />

                        <div className="flex flex-col gap-2">
                            <Label>Closed dates</Label>
                            {data.closed_dates.map((date, i) => (
                                <div key={i} className="flex items-center gap-2">
                                    <Input
                                        aria-label={`Closed date ${i + 1}`}
                                        className="w-48"
                                        type="date"
                                        value={date}
                                        onChange={(e) =>
                                            setData(
                                                'closed_dates',
                                                data.closed_dates.map((d, n) => (n === i ? e.target.value : d)),
                                            )
                                        }
                                    />
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            setData(
                                                'closed_dates',
                                                data.closed_dates.filter((_, n) => n !== i),
                                            )
                                        }
                                    >
                                        Remove
                                    </Button>
                                    <InputError message={errors[`closed_dates.${i}`]} />
                                </div>
                            ))}
                            <div>
                                <Button type="button" variant="outline" size="sm" onClick={() => setData('closed_dates', [...data.closed_dates, ''])}>
                                    Add a closed date
                                </Button>
                            </div>
                        </div>

                        <div className="bg-muted flex flex-col gap-2 rounded-lg p-3 text-sm">
                            <p className="font-medium">The days-and-hours line on the card</p>
                            {market && (
                                <p>
                                    Built from the saved seasons: <strong>{market.builtLine}</strong>
                                </p>
                            )}
                            {market?.seasonNote && <p>Season note visitors see today: {market.seasonNote}</p>}
                            <Tick
                                id="own-wording"
                                label="Use my own wording instead"
                                checked={ownWording}
                                onChange={(on) => {
                                    setOwnWording(on);
                                    setData('schedule_text', on ? (market?.builtLine ?? '') : '');
                                }}
                            />
                            {ownWording && (
                                <>
                                    {field('schedule_text', 'Your wording', {
                                        hint: 'It does not change when you change the seasons above.',
                                    })}
                                </>
                            )}
                        </div>
                    </FormSection>

                    {manager ? (
                        <FormSection title="Checking">
                            <p className="text-sm">
                                Details last checked: <strong>{manager.checkedOn ?? 'never'}</strong>. If nothing needs changing, use “Mark as checked
                                today” at the top. Saving changes does not count as a check.
                            </p>
                            {manager.flagged && (
                                <p className="text-warning text-sm">
                                    Visitors see “Verify before visiting” on this market. An editor turns it off after the details are confirmed.
                                </p>
                            )}
                            {manager.hidden && <p className="text-warning text-sm">An editor has hidden this market from the public page.</p>}
                        </FormSection>
                    ) : (
                        <FormSection title="Checking">
                            <Tick
                                id="needs_check"
                                label="Show “Verify before visiting”"
                                checked={data.needs_check}
                                onChange={(v) => setData('needs_check', v)}
                            />
                            {data.needs_check && field('check_note', 'The reason visitors see')}
                            {field('checked_on', 'Details last checked', { type: 'date' })}
                        </FormSection>
                    )}

                    <FormSection title="Links">
                        {field('website', 'Official website')}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {Object.entries(options.platforms).map(([key, label]) => (
                                <div key={key} className="flex min-w-0 flex-col gap-1">
                                    <Label htmlFor={`link-${key}`}>{label}</Label>
                                    <Input
                                        id={`link-${key}`}
                                        value={data.links[key] ?? ''}
                                        onChange={(e) => setData('links', { ...data.links, [key]: e.target.value })}
                                    />
                                    <InputError message={errors[`links.${key}`]} />
                                </div>
                            ))}
                        </div>
                    </FormSection>

                    <FormSection title="Shopping">
                        {field('products', 'Products, separated by commas', { long: true, hint: 'The card shows the first five.' })}
                        <div className="grid gap-3 sm:grid-cols-3">
                            {Object.entries(options.programs).map(([key, label]) => (
                                <div key={key} className="flex flex-col gap-1">
                                    <Label htmlFor={`program-${key}`}>{label}</Label>
                                    <select
                                        id={`program-${key}`}
                                        className={selectClass}
                                        value={data.programs[key] ?? 'no'}
                                        onChange={(e) => setData('programs', { ...data.programs, [key]: e.target.value })}
                                    >
                                        {Object.entries(options.programAnswers).map(([value, answer]) => (
                                            <option key={value} value={value}>
                                                {answer}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            ))}
                        </div>
                    </FormSection>

                    <FormSection
                        title="Extra detail"
                        description="Kept for later. The public page does not show these."
                        collapsible
                        errors={errors}
                        open={extra.some((key) => data[key] !== '' || errors[key] !== undefined)}
                    >
                        {field('why_visit', 'Why visit', { long: true })}
                        {field('location_notes', 'Finding the spot')}
                        {field('parking_notes', 'Parking')}
                        <div className="grid gap-3 sm:grid-cols-2">
                            {field('phone', 'Phone')}
                            {field('email', 'Email')}
                        </div>
                        {field('operator_name', 'Who runs it')}
                    </FormSection>

                    {!manager && review && (
                        <>
                            <PrivateNotes
                                value={data.internal_notes}
                                onChange={(v) => setData('internal_notes', v)}
                                error={errors.internal_notes}
                                notes={review.notes}
                            />
                            {market && market.sources.length > 0 && (
                                <FormSection title="Research sources" description="Read only. Never shown to the public.">
                                    <ul className="list-disc pl-5 text-sm">
                                        {market.sources.map((source) => (
                                            <li key={source.url + source.name}>
                                                {/^https?:\/\//i.test(source.url) ? (
                                                    <a className="underline" href={source.url} target="_blank" rel="noopener noreferrer">
                                                        {source.name || source.url}
                                                    </a>
                                                ) : (
                                                    source.name
                                                )}
                                            </li>
                                        ))}
                                    </ul>
                                </FormSection>
                            )}
                        </>
                    )}

                    <SaveBar problem={Object.keys(errors).length > 0 ? 'Not saved. Correct the answers marked above.' : undefined}>
                        <Button type="submit" disabled={processing}>
                            {market ? 'Save' : 'Add the market'}
                        </Button>
                    </SaveBar>
                </form>

                {manager && market && <ManagerPictures pictures={manager.pictures} url={manager.pictureUrl} wording={manager.pictureWording} />}

                {reviewed && market && <PictureEditor pictures={pictures} ownerId={market.id} setup={MARKET_PICTURES} />}

                {reviewed && market && reminders && <AskManager marketId={market.id} reminders={reminders} />}

                {reviewed && <HistoryPanel history={history ?? []} />}
            </div>
        </AppLayout>
    );
}
