import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { GroupFrame } from '@/components/groups/group-frame';
import { ReportDialog } from '@/components/groups/report-dialog';
import InputError from '@/components/input-error';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

interface Question {
    id: number;
    name: string;
    event: string | null;
    asked: string;
    body: string;
    reply: string | null;
}

interface QuestionsProps {
    group: { name: string; slug: string };
    questions: Question[];
    reportCategories: Record<string, string>;
}

/** Questions from people outside the group, for its owner and co-organizers. */
export default function Questions({ group, questions, reportCategories }: QuestionsProps) {
    const [replies, setReplies] = useState<Record<number, string>>({});
    const [blocking, setBlocking] = useState<Question | null>(null);
    const [reporting, setReporting] = useState<Question | null>(null);
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const options = { preserveScroll: true, preserveState: true };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('questions.breadcrumb'), href: `/groups/${group.slug}/questions` },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('questions.title', { group: group.name })} />
            <GroupFrame current="manage" above={<Flash />}>
                <Panel title={t('questions.breadcrumb')} description={t('questions.intro')}>
                    <div className="flex flex-col gap-4">
                        <InputError message={errors.reply} />
                        {questions.length === 0 && <p className="text-sm">{t('questions.none')}</p>}

                        <ul className="divide-border divide-y">
                            {questions.map((question) => (
                                <li key={question.id} className="flex flex-col gap-2 py-4 text-sm first:pt-0 last:pb-0">
                                    <p className="text-muted-foreground">
                                        <span className="text-foreground font-medium">{question.name}</span>
                                        {' · '}
                                        {question.asked}
                                        {question.event && ` · ${question.event}`}
                                    </p>
                                    <p className="whitespace-pre-line">{question.body}</p>
                                    {question.reply ? (
                                        <div>
                                            <p className="text-muted-foreground">{t('questions.answered')}</p>
                                            <p className="whitespace-pre-line">{question.reply}</p>
                                        </div>
                                    ) : (
                                        <form
                                            onSubmit={(submitted) => {
                                                submitted.preventDefault();
                                                router.put(
                                                    route('groups.questions.update', [group.slug, question.id]),
                                                    { reply: replies[question.id] ?? '' },
                                                    options,
                                                );
                                            }}
                                            className="flex flex-col gap-2"
                                        >
                                            <label htmlFor={`reply-${question.id}`}>{t('questions.reply', { name: question.name })}</label>
                                            <textarea
                                                id={`reply-${question.id}`}
                                                rows={3}
                                                maxLength={2000}
                                                required
                                                value={replies[question.id] ?? ''}
                                                onChange={(typed) => setReplies({ ...replies, [question.id]: typed.target.value })}
                                                className="border-input bg-card rounded-md border px-3 py-2"
                                            />
                                            <div>
                                                <Button type="submit" size="sm">
                                                    {t('questions.send')}
                                                </Button>
                                            </div>
                                        </form>
                                    )}
                                    <p className="flex gap-4">
                                        <button
                                            type="button"
                                            className="text-muted-foreground underline underline-offset-4"
                                            onClick={() => setReporting(question)}
                                        >
                                            {t('questions.report')}
                                        </button>
                                        <button
                                            type="button"
                                            className="text-muted-foreground underline underline-offset-4"
                                            onClick={() => setBlocking(question)}
                                        >
                                            {t('questions.block')}
                                        </button>
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </div>
                </Panel>
            </GroupFrame>

            {reporting && (
                <ReportDialog
                    title={t('questions.reportTitle')}
                    action={route('groups.questions.report', [group.slug, reporting.id])}
                    categories={reportCategories}
                    hides
                    onClose={() => setReporting(null)}
                />
            )}
            <ConfirmDialog
                open={blocking !== null}
                title={t('rsvp.blockTitle')}
                description={blocking ? t('rsvp.blockWarning', { name: blocking.name }) : ''}
                confirmLabel={t('questions.block')}
                destructive
                onCancel={() => setBlocking(null)}
                onConfirm={() => {
                    if (blocking) {
                        router.post(route('groups.questions.block', [group.slug, blocking.id]), {}, options);
                    }
                    setBlocking(null);
                }}
            />
        </MemberLayout>
    );
}
