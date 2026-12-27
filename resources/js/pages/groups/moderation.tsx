import { Flash } from '@/components/groups/flash';
import { GroupFrame } from '@/components/groups/group-frame';
import InputError from '@/components/input-error';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { plural, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface Held {
    key: string;
    kind: 'topic' | 'reply' | 'photo';
    id: string | number;
    topic: string | null;
    title: string;
    body: string | null;
    picture: string | null;
    author: string | null;
    made: string;
    reason: string;
}

// A type, not an interface: the form helper takes only a type.
type Rules = {
    post_approval: string;
    event_topics: string;
    slow_mode_minutes: number;
    held_words: string;
    topic_tags: string;
    require_topic_tag: boolean;
    history_days: string;
    anonymous_posting: boolean;
    everyone_mention: string;
};

interface SiteHeld {
    id: number;
    kind: string;
    author: string | null;
    made: string;
    reason: string;
    text: string;
}

interface ModerationProps {
    group: { name: string; slug: string };
    held: Held[];
    siteHeld: SiteHeld[];
    repeated: { id: number; name: string; hits: number; last: string }[];
    flagDays: number;
    paused: { id: number; name: string; until: string; mayLift: boolean }[];
    pausable: { id: number; name: string }[];
    days: number[];
    rules: Rules | null;
    mayChooseEveryone: boolean;
    slowChoices: number[];
    groupPause: { joins: boolean; posting: boolean; messages: boolean } | null;
    appeals: number;
}

function Choice({
    id,
    label,
    value,
    options,
    onChange,
    disabled = false,
    note,
}: {
    id: string;
    label: string;
    value: string;
    options: [string, string][];
    onChange: (value: string) => void;
    disabled?: boolean;
    note?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Select value={value} onValueChange={onChange} disabled={disabled}>
                <SelectTrigger id={id}>
                    <SelectValue placeholder={t('mod.choose')} />
                </SelectTrigger>
                <SelectContent>
                    {options.map(([option, text]) => (
                        <SelectItem key={option} value={option}>
                            {text}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {note && <p className="text-muted-foreground text-sm">{note}</p>}
        </div>
    );
}

/** What can be paused for a whole group, with the words for each state and each button. */
const PAUSES = [
    ['joins', 'mod.joinsOpen', 'mod.joinsPaused', 'mod.pauseJoins', 'mod.resumeJoins'],
    ['posting', 'mod.postingOpen', 'mod.postingPaused', 'mod.pausePosting', 'mod.resumePosting'],
    ['messages', 'mod.messagesOpen', 'mod.messagesPaused', 'mod.pauseMessages', 'mod.resumeMessages'],
] as const;

function PostingRules({
    group,
    rules,
    slowChoices,
    mayChooseEveryone,
}: {
    group: string;
    rules: Rules;
    slowChoices: number[];
    mayChooseEveryone: boolean;
}) {
    const form = useForm(rules);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.put(route('groups.moderation.rules', group), { preserveScroll: true });
    };

    return (
        <Panel title={t('mod.rules')}>
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Choice
                    id="post-approval"
                    label={t('mod.approval')}
                    value={form.data.post_approval}
                    options={[
                        ['off', t('mod.approvalOff')],
                        ['new', t('mod.approvalNew')],
                        ['all', t('mod.approvalAll')],
                    ]}
                    onChange={(value) => form.setData('post_approval', value)}
                />
                <Choice
                    id="slow-mode"
                    label={t('mod.slow')}
                    value={String(form.data.slow_mode_minutes)}
                    options={slowChoices.map((minutes) => [String(minutes), minutes === 0 ? t('mod.slowOff') : plural('mod.slowEvery', minutes)])}
                    onChange={(value) => form.setData('slow_mode_minutes', Number(value))}
                />
                <Choice
                    id="event-topics"
                    label={t('mod.eventTopics')}
                    value={form.data.event_topics}
                    options={[
                        ['members', t('mod.eventTopicsMembers')],
                        ['hosts', t('mod.eventTopicsHosts')],
                    ]}
                    onChange={(value) => form.setData('event_topics', value)}
                />
                <div className="grid gap-2">
                    <Label htmlFor="held-words">{t('mod.words')}</Label>
                    <Textarea
                        id="held-words"
                        rows={4}
                        maxLength={2000}
                        value={form.data.held_words}
                        onChange={(e) => form.setData('held_words', e.target.value)}
                        aria-describedby="held-words-help"
                    />
                    <p id="held-words-help" className="text-muted-foreground text-xs">
                        {t('mod.wordsHelp')}
                    </p>
                    <InputError message={form.errors.held_words} />
                </div>
                <div className="grid gap-2">
                    <Label htmlFor="topic-tags">{t('mod.tags')}</Label>
                    <Textarea
                        id="topic-tags"
                        rows={3}
                        maxLength={600}
                        value={form.data.topic_tags}
                        onChange={(e) => form.setData('topic_tags', e.target.value)}
                        aria-describedby="topic-tags-help"
                    />
                    <p id="topic-tags-help" className="text-muted-foreground text-xs">
                        {t('mod.tagsHelp')}
                    </p>
                    <InputError message={form.errors.topic_tags} />
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.require_topic_tag} onCheckedChange={(on) => form.setData('require_topic_tag', on === true)} />
                        {t('mod.tagRequired')}
                    </label>
                </div>
                <Choice
                    id="history-days"
                    label={t('mod.history')}
                    value={form.data.history_days}
                    options={[
                        ['all', t('mod.historyAll')],
                        ['90', t('mod.history90')],
                        ['30', t('mod.history30')],
                        ['0', t('mod.history0')],
                    ]}
                    onChange={(value) => form.setData('history_days', value)}
                />
                <Choice
                    id="everyone-mention"
                    label={t('mod.everyone')}
                    value={form.data.everyone_mention}
                    options={[
                        ['off', t('mod.everyoneOff')],
                        ['owner', t('mod.everyoneOwner')],
                        ['owners', t('mod.everyoneOwners')],
                        ['leaders', t('mod.everyoneLeaders')],
                    ]}
                    onChange={(value) => form.setData('everyone_mention', value)}
                    disabled={!mayChooseEveryone}
                    note={mayChooseEveryone ? undefined : t('mod.everyoneOwnerNote')}
                />
                <label className="flex items-start gap-2 text-sm">
                    <Checkbox
                        className="mt-0.5"
                        checked={form.data.anonymous_posting}
                        onCheckedChange={(on) => form.setData('anonymous_posting', on === true)}
                    />
                    <span>
                        {t('mod.anonymous')}
                        <span className="text-muted-foreground block text-xs">{t('mod.anonymousHelp')}</span>
                    </span>
                </label>
                <div>
                    <Button type="submit" size="sm" disabled={form.processing}>
                        {t('common.save')}
                    </Button>
                </div>
            </form>
        </Panel>
    );
}

export default function Moderation({
    group,
    held,
    siteHeld,
    repeated,
    flagDays,
    paused,
    pausable,
    days,
    rules,
    mayChooseEveryone,
    slowChoices,
    groupPause,
    appeals,
}: ModerationProps) {
    const [member, setMember] = useState('');
    const [length, setLength] = useState(String(days[0]));
    const options = { preserveScroll: true };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('mod.breadcrumb'), href: `/groups/${group.slug}/moderation` },
    ];

    const settle = (post: Held, approve: boolean) =>
        router.put(
            route({ topic: 'groups.moderation.topics', reply: 'groups.moderation.replies', photo: 'groups.moderation.photos' }[post.kind], [
                group.slug,
                post.id,
            ]),
            { approve },
            options,
        );

    const settleSite = (hold: SiteHeld, approve: boolean) =>
        router.put(route('groups.moderation.site-holds', [group.slug, hold.id]), { approve }, options);

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('mod.title', { group: group.name })} />
            <GroupFrame current="manage" above={<Flash />}>
                <div className="flex w-full max-w-3xl flex-col gap-6">
                    {appeals > 0 && (
                        <p className="text-sm">
                            <Link href={route('groups.appeals.index')} className="underline underline-offset-4">
                                {t('appeal.waiting', { count: appeals })}
                            </Link>
                        </p>
                    )}

                    <Panel tone={held.length > 0 ? 'attention' : 'plain'} title={t('mod.held')}>
                        {held.length === 0 ? (
                            <p className="text-muted-foreground text-sm">{t('mod.heldNone')}</p>
                        ) : (
                            <ul className="divide-border divide-y">
                                {held.map((post) => (
                                    <li key={post.key} className="flex flex-col gap-2 py-3 text-sm first:pt-0 last:pb-0">
                                        <p className="font-medium break-words">
                                            {post.topic === null ? (
                                                t('mod.newPhoto')
                                            ) : (
                                                <Link
                                                    href={route('groups.topics.show', [group.slug, post.topic])}
                                                    className="underline underline-offset-4"
                                                >
                                                    {t(post.kind === 'topic' ? 'mod.newTopic' : 'mod.newReply', { title: post.title })}
                                                </Link>
                                            )}
                                        </p>
                                        <p className="text-muted-foreground text-xs">
                                            {[post.author, post.made, post.reason].filter(Boolean).join(' · ')}
                                        </p>
                                        {post.picture && (
                                            <img
                                                src={post.picture}
                                                alt={post.title || t('mod.newPhoto')}
                                                className="max-h-48 self-start rounded-md"
                                            />
                                        )}
                                        <p className="break-words whitespace-pre-line">{post.picture ? post.title : post.body}</p>
                                        <div className="flex gap-2">
                                            <Button size="sm" onClick={() => settle(post, true)}>
                                                {t('mod.approve')}
                                                <span className="sr-only"> {post.title}</span>
                                            </Button>
                                            <Button variant="outline" size="sm" onClick={() => settle(post, false)}>
                                                {t('mod.refuse')}
                                                <span className="sr-only"> {post.title}</span>
                                            </Button>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    {siteHeld.length > 0 && (
                        <Panel tone="attention" title={t('mod.siteHeld')} description={t('mod.siteHeldHelp')}>
                            <ul className="divide-border divide-y">
                                {siteHeld.map((hold) => (
                                    <li key={hold.id} className="flex flex-col gap-2 py-3 text-sm first:pt-0 last:pb-0">
                                        <p className="font-medium break-words">{hold.kind}</p>
                                        <p className="text-muted-foreground text-xs">
                                            {[hold.author, hold.made, hold.reason].filter(Boolean).join(' · ')}
                                        </p>
                                        <p className="break-words whitespace-pre-line">{hold.text}</p>
                                        <div className="flex gap-2">
                                            <Button size="sm" onClick={() => settleSite(hold, true)}>
                                                {t('mod.approve')}
                                                <span className="sr-only"> {hold.kind}</span>
                                            </Button>
                                            <Button variant="outline" size="sm" onClick={() => settleSite(hold, false)}>
                                                {t('mod.refuse')}
                                                <span className="sr-only"> {hold.kind}</span>
                                            </Button>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}

                    {repeated.length > 0 && (
                        <Panel tone="caution" title={t('mod.repeated')} description={t('mod.repeatedHelp', { days: flagDays })}>
                            <ul className="flex flex-col gap-2 text-sm">
                                {repeated.map((person) => (
                                    <li key={person.id} className="flex flex-wrap justify-between gap-2">
                                        <span className="font-medium">{person.name}</span>
                                        <span className="text-muted-foreground">
                                            {t('mod.repeatedTimes', { count: person.hits, when: person.last })}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}

                    {rules && <PostingRules group={group.slug} rules={rules} slowChoices={slowChoices} mayChooseEveryone={mayChooseEveryone} />}

                    <Panel tone="caution" title={t('mod.pauses')}>
                        <div className="flex flex-col gap-5">
                            <section className="flex flex-col gap-3">
                                <h3 className="text-sm font-semibold">{t('mod.paused')}</h3>
                                {paused.length === 0 && <p className="text-muted-foreground text-sm">{t('mod.pausedNone')}</p>}
                                <ul className="flex flex-col gap-2 text-sm">
                                    {paused.map((person) => (
                                        <li key={person.id} className="flex flex-wrap items-center justify-between gap-2">
                                            <span>
                                                {person.name}{' '}
                                                <span className="text-muted-foreground text-xs">{t('mod.until', { date: person.until })}</span>
                                            </span>
                                            {person.mayLift && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        router.delete(route('groups.moderation.members.resume', [group.slug, person.id]), options)
                                                    }
                                                >
                                                    {t('mod.lift')}
                                                    <span className="sr-only"> {person.name}</span>
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                                {pausable.length > 0 && (
                                    <div className="grid items-end gap-2 sm:grid-cols-[minmax(0,1fr)_10rem_auto]">
                                        <Choice
                                            id="pause-member"
                                            label={t('mod.pauseWho')}
                                            value={member}
                                            options={pausable.map((person) => [String(person.id), person.name])}
                                            onChange={setMember}
                                        />
                                        <Choice
                                            id="pause-days"
                                            label={t('mod.pauseFor')}
                                            value={length}
                                            options={days.map((count) => [String(count), plural('mod.days', count)])}
                                            onChange={setLength}
                                        />
                                        <Button
                                            variant="outline"
                                            disabled={member === ''}
                                            onClick={() => {
                                                router.post(
                                                    route('groups.moderation.members.pause', [group.slug, member]),
                                                    { days: Number(length) },
                                                    options,
                                                );
                                                setMember('');
                                            }}
                                        >
                                            {t('mod.pause')}
                                        </Button>
                                    </div>
                                )}
                            </section>

                            {groupPause && (
                                <section className="border-caution-border flex flex-col gap-3 border-t pt-4">
                                    <h3 className="text-sm font-semibold">{t('mod.groupPause')}</h3>
                                    <p className="text-muted-foreground text-sm">{t('mod.groupPauseNote')}</p>
                                    {PAUSES.map(([what, open, paused, pause, resume]) => (
                                        <div key={what} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                            <span>{t(groupPause[what] ? paused : open)}</span>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    router.put(route('groups.moderation.pause', group.slug), { what, on: !groupPause[what] }, options)
                                                }
                                            >
                                                {t(groupPause[what] ? resume : pause)}
                                            </Button>
                                        </div>
                                    ))}
                                </section>
                            )}
                        </div>
                    </Panel>
                </div>
            </GroupFrame>
        </MemberLayout>
    );
}
