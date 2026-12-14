import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { t } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { useState } from 'react';

interface Row {
    id: number;
    name: string;
    nameHidden: boolean;
    guests: string[];
}

export interface Rsvp {
    canAnswer: boolean;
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
}

/** "with 2 guests: Sam, no name given" */
export function guestText(guests: string[]): string {
    return t(guests.length === 1 ? 'rsvp.withGuest' : 'rsvp.withGuests', {
        count: guests.length,
        names: guests.map((name) => name || t('rsvp.unnamed')).join(', '),
    });
}

/** The person's own answer, and as much of who else is coming as they are told. */
export function RsvpSection({ group, uuid, rsvp, adultsOnly }: { group: string; uuid: string; rsvp: Rsvp; adultsOnly: boolean }) {
    const [hide, setHide] = useState(rsvp.hideName);
    const [guests, setGuests] = useState(rsvp.guests);
    const [removing, setRemoving] = useState<Row | null>(null);
    const options = { preserveScroll: true, preserveState: true };

    const answer = (choice: string, hideName: boolean, withGuests: string[] = guests) =>
        router.post(route('groups.events.respond', [group, uuid]), { answer: choice, hide_name: hideName, guests: withGuests }, options);
    const approve = (row: Row, approved: boolean) =>
        router.put(route('groups.events.responses.update', [group, uuid, row.id]), { approve: approved }, options);

    // Someone on the waitlist, or waiting to be approved, has asked to go, so that is the button shown as chosen.
    const chosen = rsvp.mine === 'waitlisted' || rsvp.mine === 'requested' ? 'going' : rsvp.mine === 'not_approved' ? null : rsvp.mine;
    const holds = rsvp.mine === 'going' || rsvp.mine === 'waitlisted' || rsvp.mine === 'requested';
    const choices =
        rsvp.window === 'after'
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
              { heading: t('rsvp.rosterRequested'), rows: rsvp.roster.requested, approves: ['yes', 'no'] },
              { heading: t('rsvp.rosterGoing'), rows: rsvp.roster.going },
              { heading: t('rsvp.rosterWaiting'), rows: rsvp.roster.waiting },
              { heading: t('rsvp.rosterInterested'), rows: rsvp.roster.interested },
              { heading: t('rsvp.rosterDeclined'), rows: rsvp.roster.declined },
              { heading: t('rsvp.rosterNotApproved'), rows: rsvp.roster.notApproved, approves: ['yes'] },
          ].filter((part) => part.rows.length > 0)
        : [];

    return (
        <>
            {rsvp.canAnswer && (
                <section className="border-sidebar-border/70 flex flex-col gap-3 rounded-lg border p-4">
                    <h2 className="text-lg font-medium">{t('rsvp.title')}</h2>
                    {rsvp.window === 'before' && <p className="text-sm">{t('rsvp.opens', { when: rsvp.opens ?? '' })}</p>}
                    {rsvp.window === 'after' && <p className="text-sm">{t('rsvp.closed', { when: rsvp.closes ?? '' })}</p>}
                    {rsvp.window === 'open' && rsvp.closes !== null && <p className="text-sm">{t('rsvp.closes', { when: rsvp.closes })}</p>}
                    {rsvp.approval && !holds && rsvp.mine !== 'not_approved' && <p className="text-sm">{t('rsvp.approvalNote')}</p>}
                    {rsvp.window !== 'before' && (rsvp.guestLimit > 0 || guests.length > 0) && (rsvp.window === 'open' || holds) && (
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
                    <label className="flex items-center gap-2 text-sm">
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
                        {t('rsvp.hideName')}
                    </label>
                </section>
            )}

            {(count !== null || rsvp.names !== null || rsvp.roster !== null) && (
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
                                            {row.nameHidden && <span className="text-muted-foreground"> ({t('rsvp.nameHidden')})</span>}
                                            {row.guests.length > 0 && <span className="text-muted-foreground block">{guestText(row.guests)}</span>}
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
        </>
    );
}
