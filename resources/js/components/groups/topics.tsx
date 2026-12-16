import { NO_POLL, PollDraft, PollFields, pollData } from '@/components/groups/poll-fields';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { plural, t } from '@/lib/i18n';
import { Link, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

export interface TopicCard {
    uuid: string;
    title: string;
    author: string | null;
    last: string;
    replies: number;
    pinned: boolean;
    closed: boolean;
    waiting: boolean;
    poll: boolean;
    unread: boolean;
    tag: string | null;
}

/** What a form for a new topic or a reply offers the person. */
export interface PostOptions {
    tags: string[];
    requireTag: boolean;
    anonymous: boolean;
    everyone: boolean;
}

export function TopicList({ group, topics }: { group: string; topics: TopicCard[] }) {
    return (
        <ul className="divide-border divide-y">
            {topics.map((topic) => (
                <li key={topic.uuid} className="flex flex-col gap-1 py-2.5 first:pt-0 last:pb-0">
                    <div className="flex flex-wrap items-center gap-2">
                        <Link
                            href={route('groups.topics.show', [group, topic.uuid])}
                            className="font-medium break-words underline underline-offset-4"
                        >
                            {topic.title}
                        </Link>
                        {topic.unread && <Badge>{t('topic.unread')}</Badge>}
                        {topic.tag && <Badge variant="outline">{topic.tag}</Badge>}
                        {topic.poll && <Badge variant="secondary">{t('poll.badge')}</Badge>}
                        {topic.pinned && <Badge variant="secondary">{t('topic.pinned')}</Badge>}
                        {topic.closed && <Badge variant="outline">{t('topic.closed')}</Badge>}
                        {topic.waiting && <Badge variant="outline">{t('topic.waiting')}</Badge>}
                    </div>
                    <p className="text-muted-foreground text-xs">
                        {[topic.author, plural('topic.replies', topic.replies), topic.last].filter(Boolean).join(' · ')}
                    </p>
                </li>
            ))}
        </ul>
    );
}

/** A button that opens the form for a new topic, in the group or about one event. */
export function NewTopic({ group, event, options }: { group: string; event?: string; options: PostOptions }) {
    const [open, setOpen] = useState(false);
    const [poll, setPoll] = useState<PollDraft>(NO_POLL);
    const form = useForm({ title: '', body: '', event: event ?? null, tag: '', anonymous: false as boolean });
    // The server names a poll's errors by their place in it; the first is enough to show.
    const pollError = Object.entries(form.errors).find(([field]) => field.startsWith('poll'))?.[1];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.transform((data) => ({ ...data, poll: pollData(poll) }));
        form.post(route('groups.topics.store', group), { preserveScroll: true });
    };

    if (!open) {
        return (
            <div>
                <Button variant="outline" size="sm" onClick={() => setOpen(true)}>
                    {t('topic.start')}
                </Button>
            </div>
        );
    }

    return (
        <form onSubmit={submit} className="border-sidebar-border/70 flex flex-col gap-3 rounded-lg border p-4">
            <div className="grid gap-2">
                <Label htmlFor="topic-title">{t('topic.title')}</Label>
                <Input
                    id="topic-title"
                    maxLength={150}
                    required
                    autoFocus
                    value={form.data.title}
                    onChange={(e) => form.setData('title', e.target.value)}
                />
                <InputError message={form.errors.title} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="topic-body">{t(poll.kind === 'none' ? 'topic.body' : 'poll.details')}</Label>
                <Textarea
                    id="topic-body"
                    rows={5}
                    maxLength={4000}
                    required={poll.kind === 'none'}
                    value={form.data.body}
                    onChange={(e) => form.setData('body', e.target.value)}
                />
                <InputError message={form.errors.body} />
            </div>
            {options.tags.length > 0 && (
                <div className="grid gap-2">
                    <Label htmlFor="topic-tag">{t(options.requireTag ? 'topic.tagRequired' : 'topic.tag')}</Label>
                    <Select value={form.data.tag} onValueChange={(value) => form.setData('tag', value === '-' ? '' : value)}>
                        <SelectTrigger id="topic-tag">
                            <SelectValue placeholder={t('topic.tagChoose')} />
                        </SelectTrigger>
                        <SelectContent>
                            {!options.requireTag && <SelectItem value="-">{t('topic.tagNone')}</SelectItem>}
                            {options.tags.map((tag) => (
                                <SelectItem key={tag} value={tag}>
                                    {tag}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.tag} />
                </div>
            )}
            <PollFields draft={poll} dates={!event} onChange={setPoll} />
            {options.anonymous && <AnonymousTick checked={form.data.anonymous} onChange={(on) => form.setData('anonymous', on)} />}
            {options.everyone && <p className="text-muted-foreground text-xs">{t('topic.everyoneHint')}</p>}
            <InputError message={pollError} />
            <p className="text-muted-foreground text-xs">{event ? t('topic.whoSeesEvent') : t('topic.whoSees')}</p>
            <div className="flex gap-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    {t('topic.post')}
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => setOpen(false)}>
                    {t('common.cancel')}
                </Button>
            </div>
        </form>
    );
}

/** The choice to post without a name. Moderators can still see who wrote. */
export function AnonymousTick({ checked, onChange }: { checked: boolean; onChange: (on: boolean) => void }) {
    return (
        <label className="flex items-start gap-2 text-sm">
            <Checkbox checked={checked} onCheckedChange={(on) => onChange(on === true)} className="mt-0.5" />
            <span>
                {t('topic.anonymous')}
                <span className="text-muted-foreground block text-xs">{t('topic.anonymousHelp')}</span>
            </span>
        </label>
    );
}
