import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Props {
    application: {
        id: number;
        user: string | null;
        group: string;
        status: string;
        answersHidden: boolean;
        note: string | null;
        declineMessage: string | null;
        answers: { question: string; answer: string }[];
    };
}

/** What one person wrote when they asked to join a group. Opening it is logged. */
export default function GroupApplicationAnswers({ application }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Manage groups', href: '/admin/groups' },
        { title: 'Join requests', href: '/admin/groups/applications' },
        { title: `Request ${application.id}`, href: `/admin/groups/applications/${application.id}` },
        { title: 'Answers', href: `/admin/groups/applications/${application.id}/answers` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Answers, request ${application.id}`} />
            <PageBody width="wide">
                <PageHeader title={`${application.user ?? 'Account removed'}: answers to ${application.group}`} />
                <p role="status" className="text-sm">
                    This reading was written to the group’s moderation record. The request is {application.status}
                    {application.answersHidden ? ', and its answers are hidden from the group’s leaders' : ''}.
                </p>
                <Panel title="Answers">
                    {application.answers.length === 0 && <p className="text-sm">No questions were answered.</p>}
                    <dl className="flex flex-col gap-3 text-sm">
                        {application.answers.map((answer, at) => (
                            <div key={at}>
                                <dt className="text-muted-foreground">{answer.question}</dt>
                                <dd className="break-words whitespace-pre-line">{answer.answer}</dd>
                            </div>
                        ))}
                    </dl>
                </Panel>
                {application.note && (
                    <Panel title="Note to the leaders">
                        <p className="text-sm break-words whitespace-pre-line">{application.note}</p>
                    </Panel>
                )}
                {application.declineMessage && (
                    <Panel title="Message from the leaders">
                        <p className="text-sm break-words whitespace-pre-line">{application.declineMessage}</p>
                    </Panel>
                )}
                <p className="text-sm">
                    <Link className="underline underline-offset-4" href={route('admin.groups.applications.show', application.id)}>
                        Back to the request
                    </Link>
                </p>
            </PageBody>
        </AppLayout>
    );
}
