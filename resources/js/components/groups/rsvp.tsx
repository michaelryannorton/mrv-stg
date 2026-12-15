import { ConfirmDialog } from '@/components/confirm-dialog';
import { type Question } from '@/components/groups/event-questions';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Row {
    id: number;
    name: string;
    nameHidden: boolean;
    guests: string[];
    answers: { question: string; answer: string }[];
    /** Null where the event has no waiver. */
    waiver: boolean | null;
    /** False for a person who answered without being in the group. */
    member: boolean;
}

export interface Rsvp {
    canAnswer: boolean;
    /** For a person outside the group whom it no longer takes answers from: they can give theirs up. */
    onlyDecline: boolean;
    canBlock: boolean;
    mine: 'going' | 'waitlisted' | 'requested' | 'not_approved' | 'interested' | 'declined' | null;
    hideName: boolean;
    waitlistPlace: number | null;
    capacity: number | null;
    full: boolean;
    goingCount: number | null;
    names: string[] | null;
    roster: { requested: Row[]; notApproved: Row[]; going: Row[]; waiting: Row[]; interested: Row[]; declined: Row[] } | null;
    canRemove: boolean;
    guestLimit: number;
    guests: string[];
    approval: boolean;
    window: 'before' | 'open' | 'after';
    opens: string | null;
    closes: string | null;
    questions: Question[];
    answers: Record<string, string>;
    waiver: { text: string; version: string; acceptedAt: string | null } | null;
}

/** "with 2 guests: Sam, no name given" */
export function guestText(guests: string[]): string {
    return t(guests.length === 1 ? 'rsvp.withGuest' : 'rsvp.withGuests', {
        count: guests.length,
        names: guests.map((name) => name || t('rsvp.unnamed')).join(', '),
    });
}

/** The person's own answer, and as much of who else is coming as they are told. */
export function RsvpSection({
    group,
    uuid,
    rsvp,
    adultsOnly,
    outsider = false,
    part,
}: {
    group: string;
    uuid: string;
    rsvp: Rsvp;
    adultsOnly: boolean;
    /** The person answering is not a member of the group. */
    outsider?: boolean;
    /** Only the answer, or only who is going. Left out, both. */
    part?: 'answer' | 'people';
}) {
    const [hide, setHide] = useState(rsvp.hideName);
    const [guests, setGuests] = useState(rsvp.guests);
    const [removing, setRemoving] = useState<Row | null>(null);
    const [blocking, setBlocking] = useState<Row | null>(null);
    const [answers, setAnswers] = useState(rsvp.answers);
    const [accepts, setAccepts] = useState(false);
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const options = { preserveScroll: true, preserveState: true };
    const holds = rsvp.mine === 'going' || rsvp.mine === 'waitlisted' || rsvp.mine === 'requested';
    const answersChanged = rsvp.questions.some((question) => (answers[question.id ?? ''] ?? '') !== (rsvp.answers[question.id ?? ''] ?? ''));
    const unsigned = rsvp.waiver !== null && rsvp.waiver.acceptedAt === null;

    const send = (choice: string, hideName: boolean, withGuests: string[], withForm: boolean) =>
        router.post(
            route('groups.events.respond', [group, uuid]),
            {
                answer: choice,
                hide_name: hideName,
                guests: withGuests,
                ...(withForm && rsvp.questions.length > 0 ? { answers } : {}),
                ...(choice === 'going' && accepts && rsvp.waiver ? { waiver: rsvp.waiver.version } : {}),
            },
            options,
        );
    // The questions go with signing up; someone already signed up saves changes to them with their own button.
    const answer = (choice: string, hideName: boolean, withGuests: string[] = guests) =>
        send(choice, hideName, withGuests, choice === 'going' && !holds);
    const approve = (row: Row, approved: boolean) =>
        router.put(route('groups.events.responses.update', [group, uuid, row.id]), { approve: approved }, options);

    // Someone on the waitlist, or waiting to be approved, has asked to go, so that is the button shown as chosen.
    const chosen = rsvp.mine === 'waitlisted' || rsvp.mine === 'requested' ? 'going' : rsvp.mine === 'not_approved' ? null : rsvp.mine;
    const asks = (rsvp.window === 'open' || holds) && !rsvp.onlyDecline;
    const choices =
        rsvp.window === 'after' || rsvp.onlyDecline
            ? rsvp.mine !== null
                ? [{ value: 'declined', label: t('rsvp.declined') }]
                : []
            : [
                  { value: 'going', label: t('rsvp.going') },
                  { value: 'interested', label: t('rsvp.interested') },
                  { value: 'declined', label: t('rsvp.declined') },
              ];
    // Once sign-up has closed a person can bring fewer people, and no more.
    const addsGuests = rsvp.window === 'open' && guests.length < rsvp.guestLimit;
    const guestsChanged = JSON.stringify(guests) !== JSON.stringify(rsvp.guests);

    const count =
        rsvp.goingCount === null
            ? rsvp.capacity === null
                ? null
                : t('rsvp.places', { capacity: rsvp.capacity })
            : rsvp.capacity === null
              ? t('rsvp.count', { count: rsvp.goingCount })
              : t('rsvp.countOf', { count: rsvp.goingCount, capacity: rsvp.capacity });

    const rosterParts = rsvp.roster
        ? [
              { heading: t('rsvp.rosterRequested'), rows: rsvp.roster.requested, approves: ['yes', 'no'], signs: true },
              { heading: t('rsvp.rosterGoing'), rows: rsvp.roster.going, signs: true },
              { heading: t('rsvp.rosterWaiting'), rows: rsvp.roster.waiting, signs: true },
              { heading: t('rsvp.rosterInterested'), rows: rsvp.roster.interested },
              { heading: t('rsvp.rosterDeclined'), rows: rsvp.roster.declined },
              { heading: t('rsvp.rosterNotApproved'), rows: rsvp.roster.notApproved, approves: ['yes'] },
          ].filter((part) => part.rows.length > 0)
        : [];

    return (
        <>
            {part !== 'people' && rsvp.canAnswer && (
                <section className="bg-card border-border flex flex-col gap-3 rounded-xl border p-4">
                    <h2 className="text-lg font-medium">{t('rsvp.title')}</h2>
                    {rsvp.window === 'before' && <p className="text-sm">{t('rsvp.opens', { when: rsvp.opens ?? '' })}</p>}
                    {rsvp.window === 'after' && <p className="text-sm">{t('rsvp.closed', { when: rsvp.closes ?? '' })}</p>}
                    {rsvp.window === 'open' && rsvp.closes !== null && <p className="text-sm">{t('rsvp.closes', { when: rsvp.closes })}</p>}
                    {rsvp.approval && !holds && rsvp.mine !== 'not_approved' && <p className="text-sm">{t('rsvp.approvalNote')}</p>}
                    {rsvp.window !== 'before' && (rsvp.guestLimit > 0 || guests.length > 0) && asks && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">{t('rsvp.guests')}</legend>
                            {guests.map((name, index) => (
                                <div key={index} className="flex items-center gap-2">
                                    <Input
                                        value={name}
                                        maxLength={80}
                                        aria-label={t('rsvp.guestName', { number: index + 1 })}
                                        placeholder={t('rsvp.guestName', { number: index + 1 })}
                                        onChange={(change) => setGuests(guests.map((was, at) => (at === index ? change.target.value : was)))}
                                    />
                                    <Button type="button" variant="ghost" size="sm" onClick={() => setGuests(guests.filter((_, at) => at !== index))}>
                                        {t('common.remove')}
                                        <span className="sr-only"> {t('rsvp.guestName', { number: index + 1 })}</span>
                                    </Button>
                                </div>
                            ))}
                            {addsGuests && (
                                <div>
                                    <Button type="button" variant="outline" size="sm" onClick={() => setGuests([...guests, ''])}>
                                        {t('rsvp.addGuest')}
                                    </Button>
                                </div>
                            )}
                            <p className="text-muted-foreground text-sm">
                                {t('rsvp.guestsSeen')} {t(adultsOnly ? 'rsvp.guestsAdults' : 'rsvp.guestsChildren')}
                            </p>
                            {holds && guestsChanged && (
                                <div>
                                    <Button type="button" size="sm" onClick={() => answer('going', hide)}>
                                        {t('rsvp.saveGuests')}
                                    </Button>
                                </div>
                            )}
                        </fieldset>
                    )}
                    {asks && rsvp.questions.length > 0 && (
                        <fieldset className="grid gap-3">
                            <legend className="mb-1 text-sm font-medium">{t('rsvp.questions')}</legend>
                            <p className="text-muted-foreground text-sm">{t('rsvp.answersSeen')}</p>
                            {rsvp.questions.map((question) => {
                                const id = question.id ?? '';
                                const value = answers[id] ?? '';
                                const set = (typed: string) => setAnswers({ ...answers, [id]: typed });

                                return (
                                    <div key={id} className="grid gap-1">
                                        <label htmlFor={`answer-${id}`} className="text-sm">
                                            {question.label}
                                            {question.required && <span className="text-muted-foreground"> ({t('rsvp.required')})</span>}
                                        </label>
                                        {question.kind === 'choice' ? (
                                            <select
                                                id={`answer-${id}`}
                                                value={value}
                                                onChange={(picked) => set(picked.target.value)}
                                                className="border-input bg-card h-9 rounded-md border px-3 text-sm"
                                            >
                                                <option value="">{t('rsvp.choose')}</option>
                                                {question.options.map((option) => (
                                                    <option key={option} value={option}>
                                                        {option}
                                                    </option>
                                                ))}
                                            </select>
                                        ) : (
                                            <Input id={`answer-${id}`} value={value} maxLength={500} onChange={(typed) => set(typed.target.value)} />
                                        )}
                                        <InputError message={errors[`answers.${id}`]} />
                                    </div>
                                );
                            })}
                            {holds && answersChanged && (
                                <div>
                                    <Button type="button" size="sm" onClick={() => send('going', hide, rsvp.guests, true)}>
                                        {t('rsvp.saveAnswers')}
                                    </Button>
                                </div>
                            )}
                        </fieldset>
                    )}
                    {asks && rsvp.waiver !== null && (
                        <div className="grid gap-2">
                            <h3 className="text-sm font-medium" id="waiver-heading">
                                {t('rsvp.waiver')}
                            </h3>
                            <div
                                tabIndex={0}
                                role="region"
                                aria-labelledby="waiver-heading"
                                className="border-sidebar-border/70 max-h-48 overflow-y-auto rounded-md border p-3 text-sm whitespace-pre-line"
                            >
                                {rsvp.waiver.text}
                            </div>
                            {unsigned ? (
                                <>
                                    {holds && <p className="text-sm">{t('rsvp.waiverPlease')}</p>}
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox checked={accepts} onCheckedChange={(on) => setAccepts(on === true)} />
                                        {t('rsvp.waiverAccept')}
                                    </label>
                                    <InputError message={errors.waiver} />
                                    {holds && accepts && (
                                        <div>
                                            <Button type="button" size="sm" onClick={() => send('going', hide, rsvp.guests, false)}>
                                                {t('rsvp.waiverSend')}
                                            </Button>
                                        </div>
                                    )}
                                </>
                            ) : (
                                <p className="text-muted-foreground text-sm">{t('rsvp.waiverAccepted', { when: rsvp.waiver.acceptedAt ?? '' })}</p>
                            )}
                        </div>
                    )}
                    <div className="flex flex-wrap gap-2">
                        {rsvp.window !== 'before' &&
                            choices.map((choice) => (
                                <Button
                                    key={choice.value}
                                    variant={chosen === choice.value ? 'default' : 'outline'}
                                    aria-pressed={chosen === choice.value}
                                    onClick={() => answer(choice.value, hide)}
                                >
                                    {choice.label}
                                </Button>
                            ))}
                    </div>
                    {rsvp.mine === 'requested' && <p className="text-sm">{t('rsvp.requested')}</p>}
                    {rsvp.mine === 'not_approved' && <p className="text-sm">{t('rsvp.notApproved')}</p>}
                    {rsvp.waitlistPlace !== null && <p className="text-sm">{t('rsvp.waiting', { place: rsvp.waitlistPlace })}</p>}
                    {rsvp.full && rsvp.mine !== 'going' && rsvp.mine !== 'waitlisted' && <p className="text-sm">{t('rsvp.full')}</p>}
                    {outsider && <p className="text-muted-foreground text-sm">{t('rsvp.outsiderSeen')}</p>}
                    <label className={rsvp.onlyDecline ? 'hidden' : 'flex items-center gap-2 text-sm'}>
                        <Checkbox
                            checked={hide}
                            onCheckedChange={(on) => {
                                setHide(on === true);
                                // Already answered: the change takes effect at once.
                                if (chosen && (rsvp.window === 'open' || holds)) {
                                    answer(chosen, on === true, rsvp.guests);
                                }
                            }}
                        />
                        {t(outsider ? 'rsvp.hideNameOutsider' : 'rsvp.hideName')}
                    </label>
                </section>
            )}

            {part !== 'answer' && (count !== null || rsvp.names !== null || rsvp.roster !== null) && (
                <section className="flex flex-col gap-2">
                    <h2 className="text-lg font-medium">{t('rsvp.whoIsGoing')}</h2>
                    {count !== null && <p className="text-sm">{count}</p>}
                    {rsvp.names !== null && rsvp.names.length > 0 && (
                        <ul className="flex flex-col gap-1 text-sm">
                            {rsvp.names.map((name, index) => (
                                <li key={`${name}-${index}`}>{name}</li>
                            ))}
                        </ul>
                    )}
                    {rsvp.names !== null && rsvp.goingCount !== null && rsvp.goingCount > rsvp.names.length && (
                        <p className="text-muted-foreground text-sm">{t('rsvp.more', { count: rsvp.goingCount - rsvp.names.length })}</p>
                    )}
                    {rsvp.roster !== null && rosterParts.length === 0 && <p className="text-muted-foreground text-sm">{t('rsvp.rosterNone')}</p>}
                    {rosterParts.map((part) => (
                        <div key={part.heading} className="flex flex-col gap-1">
                            <h3 className="text-sm font-medium">{part.heading}</h3>
                            <ul className="flex flex-col gap-1 text-sm">
                                {part.rows.map((row) => (
                                    <li key={row.id} className="flex items-center justify-between gap-3">
                                        <span>
                                            {row.name}
                                            {!row.member && <span className="text-muted-foreground"> ({t('rsvp.notMember')})</span>}
                                            {row.nameHidden && <span className="text-muted-foreground"> ({t('rsvp.nameHidden')})</span>}
                                            {row.guests.length > 0 && <span className="text-muted-foreground block">{guestText(row.guests)}</span>}
                                            {row.answers.map((given) => (
                                                <span key={given.question} className="text-muted-foreground block">
                                                    {given.question}: {given.answer}
                                                </span>
                                            ))}
                                            {part.signs && row.waiver === false && <span className="block">{t('rsvp.waiverMissing')}</span>}
                                            {part.signs && row.waiver === true && (
                                                <span className="text-muted-foreground block">{t('rsvp.waiverDone')}</span>
                                            )}
                                        </span>
                                        {rsvp.canRemove && (
                                            <span className="flex shrink-0 items-center gap-2">
                                                {part.approves?.includes('yes') && (
                                                    <Button type="button" variant="outline" size="sm" onClick={() => approve(row, true)}>
                                                        {t('rsvp.approve')}
                                                        <span className="sr-only"> {row.name}</span>
                                                    </Button>
                                                )}
                                                {part.approves?.includes('no') && (
                                                    <Button type="button" variant="ghost" size="sm" onClick={() => approve(row, false)}>
                                                        {t('rsvp.refuse')}
                                                        <span className="sr-only"> {row.name}</span>
                                                    </Button>
                                                )}
                                                {rsvp.canBlock && !row.member && (
                                                    <button
                                                        type="button"
                                                        className="text-muted-foreground text-xs underline underline-offset-4"
                                                        onClick={() => setBlocking(row)}
                                                    >
                                                        {t('rsvp.block')}
                                                        <span className="sr-only"> {row.name}</span>
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    className="text-muted-foreground text-xs underline underline-offset-4"
                                                    onClick={() => setRemoving(row)}
                                                >
                                                    {t('common.remove')}
                                                    <span className="sr-only"> {row.name}</span>
                                                </button>
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </section>
            )}

            <ConfirmDialog
                open={removing !== null}
                title={t('rsvp.removeTitle')}
                description={removing ? t('rsvp.removeWarning', { name: removing.name }) : ''}
                confirmLabel={t('common.remove')}
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() => {
                    if (removing) {
                        router.delete(route('groups.events.responses.destroy', [group, uuid, removing.id]), options);
                    }
                    setRemoving(null);
                }}
            />
            <ConfirmDialog
                open={blocking !== null}
                title={t('rsvp.blockTitle')}
                description={blocking ? t('rsvp.blockWarning', { name: blocking.name }) : ''}
                confirmLabel={t('rsvp.block')}
                destructive
                onCancel={() => setBlocking(null)}
                onConfirm={() => {
                    if (blocking) {
                        router.delete(route('groups.events.responses.destroy', [group, uuid, blocking.id]), { ...options, data: { block: true } });
                    }
                    setBlocking(null);
                }}
            />
        </>
    );
}
