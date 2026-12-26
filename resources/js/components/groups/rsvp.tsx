import { ConfirmDialog } from '@/components/confirm-dialog';
import { type Question } from '@/components/groups/event-questions';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
    /** On the waitlist with a place held until this time. */
    offeredUntil: string | null;
    /** The kind of place, where the event has kinds. */
    admission: string | null;
    mode?: 'in_person' | 'online';
    guestAnswers: { question: string; answer: string }[][];
}

export interface Rsvp {
    canAnswer: boolean;
    /** For a person outside the group whom it no longer takes answers from: they can give theirs up. */
    onlyDecline: boolean;
    canBlock: boolean;
    mine: 'going' | 'waitlisted' | 'requested' | 'not_approved' | 'interested' | 'declined' | null;
    hideName: boolean;
    waitlistPlace: number | null;
    waitlistMode: 'auto' | 'offer' | 'manual';
    /** Kinds of place, with the places left in each; empty where the event has none. */
    admissions: { id: string; name: string; left: number | null; full: boolean; membersOnly: boolean }[];
    /** Every kind of place is for members and the person is not one. */
    noPlaceForYou: boolean;
    admission: string | null;
    /** Where the event offers the room and an online place: the person's choice, what is left of each, and how many are going online. */
    hybrid: {
        mine: 'in_person' | 'online';
        onlineGoing: number;
        room: { left: number | null; full: boolean };
        online: { left: number | null; full: boolean };
    } | null;
    guestAdmissions: (string | null)[];
    guestQuestions: boolean;
    guestAnswers: Record<string, string>[];
    /** A place held for this person, and until when. */
    offer: { until: string } | null;
    capacity: number | null;
    full: boolean;
    goingCount: number | null;
    names: string[] | null;
    roster: { requested: Row[]; notApproved: Row[]; going: Row[]; waiting: Row[]; interested: Row[]; declined: Row[] } | null;
    /** People a leader put on the list by name; null for anyone who is not a leader of the event. */
    added: { id: number; name: string; walkIn: boolean }[] | null;
    /** Where the event lets a member mark themselves present and check-in is open. */
    selfCheckIn: { done: boolean; needsCode: boolean } | null;
    canRemove: boolean;
    canRemindWaiver: boolean;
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
    const [doorCode, setDoorCode] = useState('');
    const [mode, setMode] = useState<'in_person' | 'online'>(rsvp.hybrid?.mine ?? 'in_person');
    const online = rsvp.hybrid !== null && mode === 'online';
    const [hide, setHide] = useState(rsvp.hideName);
    const [guests, setGuests] = useState(rsvp.guests);
    const [admission, setAdmission] = useState(rsvp.admission ?? '');
    const [guestKinds, setGuestKinds] = useState<string[]>(rsvp.guests.map((_, at) => rsvp.guestAdmissions[at] ?? ''));
    const [guestAnswers, setGuestAnswers] = useState<Record<string, string>[]>(rsvp.guests.map((_, at) => rsvp.guestAnswers[at] ?? {}));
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
                guests: online ? [] : withGuests,
                ...(rsvp.hybrid !== null && choice === 'going' ? { mode } : {}),
                ...(rsvp.admissions.length > 0 && choice === 'going' && !online ? { admission, guest_admissions: guestKinds } : {}),
                ...(rsvp.guestQuestions && choice === 'going' ? { guest_answers: guestAnswers } : {}),
                ...(withForm && rsvp.questions.length > 0 ? { answers } : {}),
                ...(choice === 'going' && accepts && rsvp.waiver ? { waiver: rsvp.waiver.version } : {}),
            },
            options,
        );
    // The questions go with signing up; someone already signed up saves changes to them with their own button.
    const answer = (choice: string, hideName: boolean, withGuests: string[] = guests) =>
        send(choice, hideName, withGuests, choice === 'going' && !holds);
    const [newGuest, setNewGuest] = useState('');
    const [newKind, setNewKind] = useState('');
    const addGuest = () => {
        if (newGuest.trim() === '') {
            return;
        }
        router.post(
            route('groups.events.guests.store', [group, uuid]),
            { name: newGuest, admission: newKind },
            { ...options, onSuccess: () => setNewGuest('') },
        );
    };
    const move = (row: Row, how: 'up' | 'down' | 'top') =>
        router.post(route('groups.events.responses.move', [group, uuid, row.id]), { move: how }, options);
    const admit = (row: Row) => router.post(route('groups.events.responses.admit', [group, uuid, row.id]), {}, options);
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
    const guestsChanged =
        JSON.stringify(guests) !== JSON.stringify(rsvp.guests) ||
        (rsvp.admissions.length > 0 &&
            (admission !== (rsvp.admission ?? '') ||
                JSON.stringify(guestKinds) !== JSON.stringify(rsvp.guests.map((_, at) => rsvp.guestAdmissions[at] ?? '')))) ||
        (rsvp.guestQuestions && JSON.stringify(guestAnswers) !== JSON.stringify(rsvp.guests.map((_, at) => rsvp.guestAnswers[at] ?? {})));
    // Where the event offers the room and an online place, each has its own waitlist; the others in a row's line are those on its side.
    const sideRows = (rows: Row[], row: Row) =>
        rsvp.hybrid === null ? rows : rows.filter((other) => (other.mode ?? 'in_person') === (row.mode ?? 'in_person'));
    const placeLabel = (kind: Rsvp['admissions'][number]) =>
        kind.left === null
            ? kind.name
            : kind.full
              ? t('rsvp.admissionFull', { name: kind.name })
              : t('rsvp.admissionLeft', { name: kind.name, left: kind.left });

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
              { heading: t('rsvp.rosterWaiting'), rows: rsvp.roster.waiting, signs: true, line: true },
              { heading: t('rsvp.rosterInterested'), rows: rsvp.roster.interested },
              { heading: t('rsvp.rosterDeclined'), rows: rsvp.roster.declined },
              { heading: t('rsvp.rosterNotApproved'), rows: rsvp.roster.notApproved, approves: ['yes'] },
          ].filter((part) => part.rows.length > 0)
        : [];

    return (
        <>
            {part !== 'people' && rsvp.offer !== null && (
                <section className="bg-card border-border flex flex-col gap-2 rounded-xl border p-4" role="status">
                    <h2 className="text-lg font-medium">{t('rsvp.offerTitle')}</h2>
                    <p className="text-sm">{t('rsvp.offerText', { until: rsvp.offer.until })}</p>
                    <div className="flex gap-2">
                        <Button type="button" onClick={() => router.post(route('groups.events.offer.claim', [group, uuid]), {}, options)}>
                            {t('rsvp.offerTake')}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => router.post(route('groups.events.respond', [group, uuid]), { answer: 'declined' }, options)}
                        >
                            {t('rsvp.offerLeave')}
                        </Button>
                    </div>
                </section>
            )}

            {part !== 'people' && rsvp.selfCheckIn !== null && (
                <section className="bg-card border-border flex flex-col gap-2 rounded-xl border p-4">
                    {rsvp.selfCheckIn.done ? (
                        <p className="text-sm" role="status">
                            {t('checkin.youAreHere')}
                        </p>
                    ) : (
                        <form
                            className="flex flex-wrap items-end gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post(
                                    route('groups.events.check-in.self', [group, uuid]),
                                    { code: doorCode },
                                    { ...options, onSuccess: () => setDoorCode('') },
                                );
                            }}
                        >
                            {rsvp.selfCheckIn.needsCode && (
                                <div className="grid gap-1">
                                    <Label htmlFor="door-code">{t('checkin.codeLabel')}</Label>
                                    <Input
                                        id="door-code"
                                        inputMode="numeric"
                                        autoComplete="off"
                                        maxLength={6}
                                        className="w-32"
                                        value={doorCode}
                                        onChange={(e) => setDoorCode(e.target.value)}
                                    />
                                </div>
                            )}
                            <Button type="submit">{t('checkin.imHere')}</Button>
                        </form>
                    )}
                </section>
            )}

            {part !== 'people' && rsvp.canAnswer && (
                <section className="bg-card border-border flex flex-col gap-3 rounded-xl border p-4">
                    <h2 className="text-lg font-medium">{t('rsvp.title')}</h2>
                    {rsvp.window === 'before' && <p className="text-sm">{t('rsvp.opens', { when: rsvp.opens ?? '' })}</p>}
                    {rsvp.window === 'after' && <p className="text-sm">{t('rsvp.closed', { when: rsvp.closes ?? '' })}</p>}
                    {rsvp.window === 'open' && rsvp.closes !== null && <p className="text-sm">{t('rsvp.closes', { when: rsvp.closes })}</p>}
                    {rsvp.approval && !holds && rsvp.mine !== 'not_approved' && <p className="text-sm">{t('rsvp.approvalNote')}</p>}
                    {rsvp.window !== 'before' && rsvp.hybrid !== null && asks && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">{t('rsvp.howTakePart')}</legend>
                            {(['in_person', 'online'] as const).map((choice) => {
                                const side = choice === 'online' ? rsvp.hybrid!.online : rsvp.hybrid!.room;
                                const mineNow = rsvp.hybrid!.mine === choice && holds;
                                return (
                                    <label key={choice} className="flex items-center gap-2 text-sm">
                                        <input
                                            type="radio"
                                            name="mode"
                                            checked={mode === choice}
                                            disabled={side.full && !mineNow && rsvp.mine === 'going'}
                                            onChange={() => setMode(choice)}
                                        />
                                        {choice === 'online' ? t('rsvp.online') : t('rsvp.inPerson')}
                                        {side.left !== null && (
                                            <span className="text-muted-foreground">
                                                {side.full
                                                    ? t('rsvp.sideFull')
                                                    : side.left === 1
                                                      ? t('rsvp.sideLeftOne')
                                                      : t('rsvp.sideLeft', { left: side.left })}
                                            </span>
                                        )}
                                    </label>
                                );
                            })}
                            <InputError message={errors.mode} />
                            {holds && mode !== rsvp.hybrid.mine && (
                                <div>
                                    <Button type="button" size="sm" onClick={() => answer('going', hide)}>
                                        {t('rsvp.saveMode')}
                                    </Button>
                                </div>
                            )}
                        </fieldset>
                    )}
                    {rsvp.window !== 'before' && rsvp.admissions.length > 0 && asks && !online && (
                        <div className="grid gap-1">
                            <Label htmlFor="admission-own">{t('rsvp.admission')}</Label>
                            <select
                                id="admission-own"
                                value={admission}
                                onChange={(picked) => setAdmission(picked.target.value)}
                                className="border-input bg-card h-9 rounded-md border px-3 text-sm"
                            >
                                <option value="">{t('rsvp.choose')}</option>
                                {rsvp.admissions.map((kind) => (
                                    <option key={kind.id} value={kind.id} disabled={kind.full && kind.id !== rsvp.admission}>
                                        {placeLabel(kind)}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.admission} />
                            {holds && guests.length === 0 && admission !== (rsvp.admission ?? '') && (
                                <div>
                                    <Button type="button" size="sm" onClick={() => answer('going', hide)}>
                                        {t('rsvp.saveGuests')}
                                    </Button>
                                </div>
                            )}
                        </div>
                    )}
                    {rsvp.window !== 'before' && (rsvp.guestLimit > 0 || guests.length > 0) && asks && !online && (
                        <fieldset className="grid gap-2">
                            <legend className="mb-1 text-sm font-medium">{t('rsvp.guests')}</legend>
                            {guests.map((name, index) => (
                                <div key={index} className="grid gap-2">
                                    <div className="flex items-center gap-2">
                                        <Input
                                            value={name}
                                            maxLength={80}
                                            aria-label={t('rsvp.guestName', { number: index + 1 })}
                                            placeholder={t('rsvp.guestName', { number: index + 1 })}
                                            onChange={(change) => setGuests(guests.map((was, at) => (at === index ? change.target.value : was)))}
                                        />
                                        {rsvp.admissions.length > 0 && (
                                            <select
                                                value={guestKinds[index] ?? ''}
                                                aria-label={t('rsvp.admissionFor', { name: name || t('rsvp.guestName', { number: index + 1 }) })}
                                                onChange={(picked) =>
                                                    setGuestKinds(guestKinds.map((was, at) => (at === index ? picked.target.value : was)))
                                                }
                                                className="border-input bg-card h-9 rounded-md border px-2 text-sm"
                                            >
                                                <option value="">{t('rsvp.guestOwnKind')}</option>
                                                {rsvp.admissions
                                                    .filter((kind) => !kind.membersOnly)
                                                    .map((kind) => (
                                                        <option
                                                            key={kind.id}
                                                            value={kind.id}
                                                            disabled={kind.full && kind.id !== rsvp.guestAdmissions[index]}
                                                        >
                                                            {placeLabel(kind)}
                                                        </option>
                                                    ))}
                                            </select>
                                        )}
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => {
                                                setGuests(guests.filter((_, at) => at !== index));
                                                setGuestKinds(guestKinds.filter((_, at) => at !== index));
                                                setGuestAnswers(guestAnswers.filter((_, at) => at !== index));
                                            }}
                                        >
                                            {t('common.remove')}
                                            <span className="sr-only"> {t('rsvp.guestName', { number: index + 1 })}</span>
                                        </Button>
                                    </div>
                                    {rsvp.guestQuestions &&
                                        rsvp.questions.map((question) => {
                                            const id = question.id ?? '';
                                            const set = (typed: string) =>
                                                setGuestAnswers(guestAnswers.map((was, at) => (at === index ? { ...was, [id]: typed } : was)));
                                            const value = guestAnswers[index]?.[id] ?? '';

                                            return (
                                                <div key={id} className="grid gap-1 pl-3">
                                                    <label htmlFor={`guest-${index}-answer-${id}`} className="text-sm">
                                                        {question.label}
                                                        {question.required && <span className="text-muted-foreground"> ({t('rsvp.required')})</span>}
                                                        <span className="sr-only">
                                                            {' '}
                                                            {t('rsvp.guestAnswers', { name: name || t('rsvp.guestName', { number: index + 1 }) })}
                                                        </span>
                                                    </label>
                                                    {question.kind === 'choice' ? (
                                                        <select
                                                            id={`guest-${index}-answer-${id}`}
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
                                                        <Input
                                                            id={`guest-${index}-answer-${id}`}
                                                            value={value}
                                                            maxLength={500}
                                                            onChange={(typed) => set(typed.target.value)}
                                                        />
                                                    )}
                                                    <InputError message={errors[`guest_answers.${index}.${id}`]} />
                                                </div>
                                            );
                                        })}
                                    <InputError message={errors[`guest_admissions.${index}`]} />
                                </div>
                            ))}
                            {addsGuests && (
                                <div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => {
                                            setGuests([...guests, '']);
                                            setGuestKinds([...guestKinds, '']);
                                            setGuestAnswers([...guestAnswers, {}]);
                                        }}
                                    >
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
                    {rsvp.waitlistPlace !== null && rsvp.offer === null && (
                        <p className="text-sm">
                            {t(
                                rsvp.waitlistMode === 'manual'
                                    ? 'rsvp.waitingManual'
                                    : rsvp.waitlistMode === 'offer'
                                      ? 'rsvp.waitingOffer'
                                      : 'rsvp.waiting',
                                {
                                    place: rsvp.waitlistPlace,
                                },
                            )}
                        </p>
                    )}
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
                    {count !== null && <p className="text-sm">{rsvp.hybrid !== null ? `${t('rsvp.inPerson')}: ${count}` : count}</p>}
                    {rsvp.hybrid !== null && rsvp.goingCount !== null && (
                        <p className="text-sm">
                            {t('rsvp.online')}:{' '}
                            {rsvp.hybrid.online.left === null
                                ? rsvp.hybrid.onlineGoing
                                : `${rsvp.hybrid.onlineGoing} / ${rsvp.hybrid.onlineGoing + rsvp.hybrid.online.left}`}
                        </p>
                    )}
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
                    {rsvp.added !== null && (
                        <div className="flex flex-col gap-1">
                            <h3 className="text-sm font-medium">{t('rsvp.added')}</h3>
                            {rsvp.added.length > 0 && (
                                <ul className="flex flex-col gap-1 text-sm">
                                    {rsvp.added.map((guest) => (
                                        <li key={guest.id} className="flex items-center justify-between gap-3">
                                            <span>
                                                {guest.name}
                                                {guest.walkIn && <span className="text-muted-foreground"> ({t('rsvp.walkIn')})</span>}
                                            </span>
                                            <button
                                                type="button"
                                                className="text-muted-foreground text-xs underline underline-offset-4"
                                                onClick={() => router.delete(route('groups.events.guests.destroy', [group, uuid, guest.id]), options)}
                                            >
                                                {t('common.remove')}
                                                <span className="sr-only"> {guest.name}</span>
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            <form
                                className="flex items-end gap-2"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    addGuest();
                                }}
                            >
                                <div className="grid flex-1 gap-1">
                                    <label htmlFor="added-guest" className="text-muted-foreground text-xs">
                                        {t('rsvp.addedName')}
                                    </label>
                                    <Input id="added-guest" maxLength={80} value={newGuest} onChange={(change) => setNewGuest(change.target.value)} />
                                </div>
                                {rsvp.admissions.length > 0 && (
                                    <select
                                        value={newKind}
                                        aria-label={t('rsvp.admission')}
                                        onChange={(picked) => setNewKind(picked.target.value)}
                                        className="border-input bg-card h-9 rounded-md border px-2 text-sm"
                                    >
                                        <option value="">{t('rsvp.admission')}</option>
                                        {rsvp.admissions.map((kind) => (
                                            <option key={kind.id} value={kind.id}>
                                                {placeLabel(kind)}
                                            </option>
                                        ))}
                                    </select>
                                )}
                                <Button type="submit" variant="outline" size="sm">
                                    {t('rsvp.addByName')}
                                </Button>
                            </form>
                            <p className="text-muted-foreground text-xs">{t('rsvp.addedHelp')}</p>
                        </div>
                    )}
                    {rsvp.canRemindWaiver && (
                        <div className="flex flex-col gap-1">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="w-fit"
                                onClick={() => router.post(route('groups.events.waiver-reminder', [group, uuid]), {}, options)}
                            >
                                {t('rsvp.waiverRemind')}
                            </Button>
                        </div>
                    )}
                    {rosterParts.map((part) => (
                        <div key={part.heading} className="flex flex-col gap-1">
                            <h3 className="text-sm font-medium">{part.heading}</h3>
                            <ul className="flex flex-col gap-1 text-sm">
                                {part.rows.map((row) => (
                                    <li key={row.id} className="flex items-center justify-between gap-3">
                                        <span>
                                            {part.line && (
                                                <span className="text-muted-foreground">{sideRows(part.rows, row).indexOf(row) + 1}. </span>
                                            )}
                                            {row.name}
                                            {row.offeredUntil && (
                                                <span className="text-muted-foreground block">
                                                    {t('rsvp.offeredUntil', { until: row.offeredUntil })}
                                                </span>
                                            )}
                                            {!row.member && <span className="text-muted-foreground"> ({t('rsvp.notMember')})</span>}
                                            {row.nameHidden && <span className="text-muted-foreground"> ({t('rsvp.nameHidden')})</span>}
                                            {row.admission && <span className="text-muted-foreground"> ({row.admission})</span>}
                                            {row.mode === 'online' && <span className="text-muted-foreground"> ({t('rsvp.online')})</span>}
                                            {row.guests.length > 0 && <span className="text-muted-foreground block">{guestText(row.guests)}</span>}
                                            {row.guestAnswers.map((given, at) =>
                                                given.map((line) => (
                                                    <span key={`${at}-${line.question}`} className="text-muted-foreground block">
                                                        {row.guests[at] || t('rsvp.unnamed')} · {line.question}: {line.answer}
                                                    </span>
                                                )),
                                            )}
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
                                                {part.line && (
                                                    <>
                                                        <Button type="button" variant="outline" size="sm" onClick={() => admit(row)}>
                                                            {t('rsvp.letIn')}
                                                            <span className="sr-only"> {row.name}</span>
                                                        </Button>
                                                        {sideRows(part.rows, row).indexOf(row) > 0 && (
                                                            <button
                                                                type="button"
                                                                className="text-muted-foreground text-xs underline underline-offset-4"
                                                                onClick={() => move(row, 'up')}
                                                            >
                                                                {t('rsvp.moveUp')}
                                                                <span className="sr-only"> {row.name}</span>
                                                            </button>
                                                        )}
                                                        {sideRows(part.rows, row).indexOf(row) < sideRows(part.rows, row).length - 1 && (
                                                            <button
                                                                type="button"
                                                                className="text-muted-foreground text-xs underline underline-offset-4"
                                                                onClick={() => move(row, 'down')}
                                                            >
                                                                {t('rsvp.moveDown')}
                                                                <span className="sr-only"> {row.name}</span>
                                                            </button>
                                                        )}
                                                    </>
                                                )}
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
