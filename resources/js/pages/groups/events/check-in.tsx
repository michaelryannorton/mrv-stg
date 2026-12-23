import { QrCode } from '@/components/groups/qr-code';
import { guestText } from '@/components/groups/rsvp';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

interface Person {
    id: number;
    name: string;
    answer: 'going' | 'waitlisted' | 'interested' | null;
    present: boolean;
    recorded: { by: string | null; at: string } | null;
    openedLink: boolean;
    guests: string[];
    guestsHere: number[];
    noWaiver: boolean;
}

interface Added {
    id: number;
    name: string;
    walkIn: boolean;
    present: boolean;
}

interface CheckInProps {
    group: { name: string; slug: string };
    event: { uuid: string; title: string; when: string };
    people: Person[];
    added: Added[];
    guestByGuest: boolean;
    summary: { present: number; going: number; walkIns: number; absent: string[] } | null;
    online: { id: number; name: string; opened: boolean }[] | null;
    doorCode: string | null;
    groupPage: string | null;
}

export default function CheckIn({ group, event, people, added, guestByGuest, summary, online, doorCode, groupPage }: CheckInProps) {
    const [showPage, setShowPage] = useState(false);
    const [search, setSearch] = useState('');
    const [door, setDoor] = useState('');
    const at = [group.slug, event.uuid];
    const shown = people.filter((person) => person.name.toLowerCase().includes(search.trim().toLowerCase()));
    const answers = { going: t('rsvp.going'), waitlisted: t('rsvp.rosterWaiting'), interested: t('rsvp.interested') };

    const mark = (person: Person) =>
        router.post(
            route('groups.events.check-in.store', at),
            { person: person.id, present: !person.present },
            { preserveScroll: true, preserveState: true },
        );

    const options = { preserveScroll: true, preserveState: true };
    const markGuest = (person: Person, position: number) =>
        router.post(
            route('groups.events.check-in.store', at),
            { person: person.id, guest: position, present: !person.guestsHere.includes(position) },
            options,
        );
    const markAdded = (guest: Added) => router.post(route('groups.events.check-in.store', at), { added: guest.id, present: !guest.present }, options);
    const checkAll = () => router.post(route('groups.events.check-in.all', at), {}, options);
    const addWalkIn = () => {
        if (door.trim() !== '') {
            router.post(route('groups.events.check-in.walk-in', at), { name: door }, { ...options, onSuccess: () => setDoor('') });
        }
    };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: event.title, href: `/groups/${group.slug}/events/${event.uuid}` },
        { title: t('checkin.title'), href: `/groups/${group.slug}/events/${event.uuid}/check-in` },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('checkin.title')}: ${event.title}`} />
            <PageBody className="gap-4 md:gap-5">
                <PageHeader title={t('checkin.title')} facts={[event.title, event.when].join(' · ')}>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={route('groups.events.show', at)}>{t('checkin.back')}</Link>
                    </Button>
                </PageHeader>

                {doorCode && (
                    <Panel title={t('checkin.codeTitle')}>
                        <p className="text-4xl font-bold tracking-widest" aria-label={doorCode.split('').join(' ')}>
                            {doorCode}
                        </p>
                        <p className="text-muted-foreground mt-1 text-xs">{t('checkin.codeHelp')}</p>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="mt-2"
                            onClick={() => router.post(route('groups.events.check-in.code', at), {}, options)}
                        >
                            {t('checkin.codeNew')}
                        </Button>
                    </Panel>
                )}

                <Panel tone="tools">
                    <p className="mb-3 text-base font-semibold" role="status">
                        {t('checkin.count', {
                            count: people.filter((person) => person.present).length + added.filter((guest) => guest.present).length,
                        })}
                    </p>
                    <div className="flex flex-col gap-1">
                        <Label htmlFor="checkin-search">{t('checkin.search')}</Label>
                        <Input id="checkin-search" type="search" value={search} onChange={(change) => setSearch(change.target.value)} />
                    </div>
                    <div className="mt-3">
                        <Button type="button" variant="outline" size="sm" onClick={checkAll}>
                            {t('checkin.all')}
                        </Button>
                        <p className="text-muted-foreground mt-1 text-xs">{t('checkin.allHelp')}</p>
                    </div>
                    <form
                        className="mt-3 flex items-end gap-2"
                        onSubmit={(change) => {
                            change.preventDefault();
                            addWalkIn();
                        }}
                    >
                        <div className="grid flex-1 gap-1">
                            <Label htmlFor="checkin-door">{t('checkin.doorName')}</Label>
                            <Input id="checkin-door" maxLength={80} value={door} onChange={(change) => setDoor(change.target.value)} />
                        </div>
                        <Button type="submit" variant="outline" size="sm">
                            {t('checkin.doorAdd')}
                        </Button>
                    </form>
                    {groupPage && (
                        <div className="mt-3">
                            <Button type="button" variant="outline" size="sm" onClick={() => setShowPage(true)}>
                                {t('checkin.groupPage')}
                            </Button>
                            <p className="text-muted-foreground mt-1 text-xs">{t('checkin.groupPageHelp')}</p>
                        </div>
                    )}
                </Panel>

                {online && (
                    <Panel title={t('checkin.onlineTitle')}>
                        <p className="text-muted-foreground mb-2 text-xs">{t('checkin.onlineHelp')}</p>
                        {online.length === 0 ? (
                            <p className="text-sm">{t('checkin.onlineNone')}</p>
                        ) : (
                            <ul className="text-sm">
                                {online.map((person) => (
                                    <li key={person.id}>
                                        {person.name}
                                        <span className="text-muted-foreground">
                                            {' '}
                                            · {person.opened ? t('checkin.opened') : t('checkin.notOpened')}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                )}

                {summary && (
                    <Panel title={t('checkin.summaryTitle')}>
                        <p className="text-sm">
                            {t('checkin.summary', { present: summary.present, going: summary.going, walkIns: summary.walkIns })}
                        </p>
                        {summary.absent.length > 0 && (
                            <div className="mt-2">
                                <h3 className="text-sm font-medium">{t('checkin.absent')}</h3>
                                <ul className="text-sm">
                                    {summary.absent.map((name) => (
                                        <li key={name}>{name}</li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </Panel>
                )}

                <Panel>
                    {people.length === 0 && <p className="text-muted-foreground text-sm">{t('checkin.none')}</p>}
                    <ul className="divide-border divide-y">
                        {shown.map((person) => (
                            <li key={person.id} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                <span className="flex min-w-0 flex-col break-words">
                                    <span>{person.name}</span>
                                    <span className="text-muted-foreground text-xs">
                                        {[
                                            person.answer && answers[person.answer],
                                            person.guests.length > 0 && guestText(person.guests),
                                            person.noWaiver && t('checkin.noWaiver'),
                                            person.openedLink && t('checkin.opened'),
                                            person.recorded &&
                                                (person.recorded.by === null
                                                    ? t('checkin.at', { time: person.recorded.at })
                                                    : t('checkin.by', { name: person.recorded.by, time: person.recorded.at })),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')}
                                    </span>
                                </span>
                                <span className="flex shrink-0 flex-col items-end gap-1">
                                    <Button
                                        variant={person.present ? 'default' : 'outline'}
                                        aria-pressed={person.present}
                                        onClick={() => mark(person)}
                                    >
                                        {person.present ? t('checkin.here') : t('checkin.mark')}
                                        <span className="sr-only"> {person.name}</span>
                                    </Button>
                                    {guestByGuest &&
                                        person.guests.map((guest, position) => (
                                            <Button
                                                key={position}
                                                size="sm"
                                                variant={person.guestsHere.includes(position) ? 'default' : 'outline'}
                                                aria-pressed={person.guestsHere.includes(position)}
                                                onClick={() => markGuest(person, position)}
                                            >
                                                {guest || t('rsvp.unnamed')}
                                                <span className="sr-only"> {t('checkin.guestOf', { name: person.name })}</span>
                                            </Button>
                                        ))}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Panel>

                {added.length > 0 && (
                    <Panel title={t('checkin.addedTitle')}>
                        <ul className="divide-border divide-y">
                            {added.map((guest) => (
                                <li key={guest.id} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                    <span>
                                        {guest.name}
                                        {guest.walkIn && <span className="text-muted-foreground text-xs"> ({t('rsvp.walkIn')})</span>}
                                    </span>
                                    <Button
                                        variant={guest.present ? 'default' : 'outline'}
                                        aria-pressed={guest.present}
                                        onClick={() => markAdded(guest)}
                                    >
                                        {guest.present ? t('checkin.here') : t('checkin.mark')}
                                        <span className="sr-only"> {guest.name}</span>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}
            </PageBody>
            {showPage && groupPage && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-label={group.name}
                    className="fixed inset-0 z-50 flex flex-col items-center justify-center gap-4 bg-white p-6 text-black"
                >
                    <h2 className="text-center text-2xl font-bold">{group.name}</h2>
                    <div className="[&_button]:hidden [&_img]:size-72 [&_img]:sm:size-96">
                        <QrCode address={groupPage} label={group.name} filename={group.slug} />
                    </div>
                    <p className="text-lg break-all">{groupPage}</p>
                    <Button type="button" onClick={() => setShowPage(false)}>
                        {t('checkin.close')}
                    </Button>
                </div>
            )}
        </MemberLayout>
    );
}
