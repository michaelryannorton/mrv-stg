import { guestText } from '@/components/groups/rsvp';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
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
    noWaiver: boolean;
}

interface CheckInProps {
    group: { name: string; slug: string };
    event: { uuid: string; title: string; when: string };
    people: Person[];
}

export default function CheckIn({ group, event, people }: CheckInProps) {
    const [search, setSearch] = useState('');
    const at = [group.slug, event.uuid];
    const shown = people.filter((person) => person.name.toLowerCase().includes(search.trim().toLowerCase()));
    const answers = { going: t('rsvp.going'), waitlisted: t('rsvp.rosterWaiting'), interested: t('rsvp.interested') };

    const mark = (person: Person) =>
        router.post(
            route('groups.events.check-in.store', at),
            { person: person.id, present: !person.present },
            { preserveScroll: true, preserveState: true },
        );

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: event.title, href: `/groups/${group.slug}/events/${event.uuid}` },
        { title: t('checkin.title'), href: `/groups/${group.slug}/events/${event.uuid}/check-in` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${t('checkin.title')}: ${event.title}`} />
            <PageBody className="gap-4 md:gap-5">
                <PageHeader title={t('checkin.title')} facts={[event.title, event.when].join(' · ')}>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={route('groups.events.show', at)}>{t('checkin.back')}</Link>
                    </Button>
                </PageHeader>

                <Panel tone="tools">
                    <p className="mb-3 text-base font-semibold" role="status">
                        {t('checkin.count', { count: people.filter((person) => person.present).length })}
                    </p>
                    <div className="flex flex-col gap-1">
                        <Label htmlFor="checkin-search">{t('checkin.search')}</Label>
                        <Input id="checkin-search" type="search" value={search} onChange={(change) => setSearch(change.target.value)} />
                    </div>
                </Panel>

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
                                <Button variant={person.present ? 'default' : 'outline'} aria-pressed={person.present} onClick={() => mark(person)}>
                                    {person.present ? t('checkin.here') : t('checkin.mark')}
                                    <span className="sr-only"> {person.name}</span>
                                </Button>
                            </li>
                        ))}
                    </ul>
                </Panel>
            </PageBody>
        </AppLayout>
    );
}
