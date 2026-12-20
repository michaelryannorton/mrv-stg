import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { GroupFrame } from '@/components/groups/group-frame';
import InputError from '@/components/input-error';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface Schedule {
    id: number;
    title: string;
    body: string;
    tag: string | null;
    frequency: string;
    next: string;
    ends: string | null;
    author: string | null;
}

interface Props {
    group: { name: string; slug: string };
    schedules: Schedule[];
    tags: string[];
    requireTag: boolean;
    most: number;
    from: string;
}

const FREQUENCIES = ['once', 'weekly', 'fortnightly', 'monthly'] as const;

export default function ScheduledTopics({ group, schedules, tags, requireTag, most, from }: Props) {
    const [removing, setRemoving] = useState<Schedule | null>(null);
    const form = useForm({ title: '', body: '', tag: '', frequency: 'once', first: from, ends_on: '' });

    const every: Record<string, string> = {
        once: t('schedule.every.once'),
        weekly: t('schedule.every.weekly'),
        fortnightly: t('schedule.every.fortnightly'),
        monthly: t('schedule.every.monthly'),
    };
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('topic.conversations'), href: `/groups/${group.slug}/topics` },
        { title: t('schedule.title'), href: `/groups/${group.slug}/topics/scheduled` },
    ];

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.topics.scheduled.store', group.slug), {
            preserveScroll: true,
            onSuccess: () => form.reset('title', 'body', 'tag', 'ends_on'),
        });
    };

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('schedule.pageTitle', { group: group.name })} />
            <GroupFrame current="conversations" above={<Flash />}>
                <div className="flex w-full max-w-3xl flex-col gap-6">
                    <Panel title={t('schedule.title')}>
                        <p className="text-muted-foreground mb-3 text-sm">{t('schedule.about', { most })}</p>
                        {schedules.length === 0 ? (
                            <p className="text-sm">{t('schedule.none')}</p>
                        ) : (
                            <ul className="divide-border divide-y">
                                {schedules.map((schedule) => (
                                    <li
                                        key={schedule.id}
                                        className="flex flex-wrap items-start justify-between gap-2 py-3 text-sm first:pt-0 last:pb-0"
                                    >
                                        <div>
                                            <p className="font-medium break-words">{schedule.title}</p>
                                            <p className="text-muted-foreground text-xs">
                                                {[
                                                    every[schedule.frequency],
                                                    t('schedule.next', { when: schedule.next }),
                                                    schedule.ends && t('schedule.ends', { date: schedule.ends }),
                                                    schedule.tag,
                                                    schedule.author && t('schedule.by', { name: schedule.author }),
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ')}
                                            </p>
                                        </div>
                                        <Button variant="ghost" size="sm" onClick={() => setRemoving(schedule)}>
                                            {t('schedule.remove')}
                                            <span className="sr-only"> {schedule.title}</span>
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    <Panel title={t('schedule.new')}>
                        <form onSubmit={submit} className="flex flex-col gap-3">
                            <div className="grid gap-2">
                                <Label htmlFor="schedule-title">{t('topic.title')}</Label>
                                <Input
                                    id="schedule-title"
                                    maxLength={150}
                                    required
                                    value={form.data.title}
                                    onChange={(e) => form.setData('title', e.target.value)}
                                />
                                <InputError message={form.errors.title} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="schedule-body">{t('topic.body')}</Label>
                                <Textarea
                                    id="schedule-body"
                                    rows={5}
                                    maxLength={4000}
                                    required
                                    value={form.data.body}
                                    onChange={(e) => form.setData('body', e.target.value)}
                                />
                                <InputError message={form.errors.body} />
                            </div>
                            {tags.length > 0 && (
                                <div className="grid gap-2">
                                    <Label htmlFor="schedule-tag">{t(requireTag ? 'topic.tagRequired' : 'topic.tag')}</Label>
                                    <Select value={form.data.tag} onValueChange={(value) => form.setData('tag', value === '-' ? '' : value)}>
                                        <SelectTrigger id="schedule-tag">
                                            <SelectValue placeholder={t('topic.tagChoose')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {!requireTag && <SelectItem value="-">{t('topic.tagNone')}</SelectItem>}
                                            {tags.map((tag) => (
                                                <SelectItem key={tag} value={tag}>
                                                    {tag}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={form.errors.tag} />
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="schedule-frequency">{t('schedule.frequency')}</Label>
                                <Select value={form.data.frequency} onValueChange={(value) => form.setData('frequency', value)}>
                                    <SelectTrigger id="schedule-frequency">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {FREQUENCIES.map((frequency) => (
                                            <SelectItem key={frequency} value={frequency}>
                                                {every[frequency]}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="schedule-first">{t('schedule.first')}</Label>
                                <Input
                                    id="schedule-first"
                                    type="datetime-local"
                                    required
                                    value={form.data.first}
                                    min={from}
                                    onChange={(e) => form.setData('first', e.target.value)}
                                />
                                <p className="text-muted-foreground text-xs">{t('schedule.firstHelp')}</p>
                                <InputError message={form.errors.first} />
                            </div>
                            {form.data.frequency !== 'once' && (
                                <div className="grid gap-2">
                                    <Label htmlFor="schedule-ends">{t('schedule.endsOn')}</Label>
                                    <Input
                                        id="schedule-ends"
                                        type="date"
                                        value={form.data.ends_on}
                                        onChange={(e) => form.setData('ends_on', e.target.value)}
                                    />
                                    <InputError message={form.errors.ends_on} />
                                </div>
                            )}
                            <div>
                                <Button type="submit" disabled={form.processing}>
                                    {t('schedule.save')}
                                </Button>
                            </div>
                        </form>
                    </Panel>
                </div>
            </GroupFrame>

            <ConfirmDialog
                open={removing !== null}
                title={t('schedule.removeTitle')}
                description={removing ? t('schedule.removeWarning', { title: removing.title }) : ''}
                confirmLabel={t('schedule.remove')}
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() => {
                    if (removing) {
                        router.delete(route('groups.topics.scheduled.destroy', [group.slug, removing.id]), { preserveScroll: true });
                    }
                    setRemoving(null);
                }}
            />
        </MemberLayout>
    );
}
