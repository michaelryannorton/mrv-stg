import { NO_POLL, PollDraft, PollFields, pollData } from '@/components/groups/poll-fields';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
}

export function TopicList({ group, topics }: { group: string; topics: TopicCard[] }) {
    return (
        <ul className="flex flex-col gap-2">
            {topics.map((topic) => (
                <li key={topic.uuid} className="border-sidebar-border/70 flex flex-col gap-1 rounded-lg border p-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <Link
                            href={route('groups.topics.show', [group, topic.uuid])}
                            className="font-medium break-words underline underline-offset-4"
                        >
                            {topic.title}
                        </Link>
                        {topic.unread && <Badge>{t('topic.unread')}</Badge>}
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
export function NewTopic({ group, event }: { group: string; event?: string }) {
    const [open, setOpen] = useState(false);
    const [poll, setPoll] = useState<PollDraft>(NO_POLL);
    const form = useForm({ title: '', body: '', event: event ?? null });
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
            <PollFields draft={poll} dates={!event} onChange={setPoll} />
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
