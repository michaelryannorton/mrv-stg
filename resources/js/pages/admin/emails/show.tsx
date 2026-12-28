import { ConfirmButton } from '@/components/confirm-button';
import { EmailView, ValueTable, VersionSelect } from '@/components/emails/email-view';
import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';

interface ShowProps {
    email: { key: string; number: string; title: string; section: string; facts: { label: string; text: string }[] };
    switch: { on: boolean; lost: string; history: { on: boolean; by: string; at: string }[] } | null;
    versions: { id: string; label: string }[];
    version: string;
    preview: { subject: string; html: string; text: string; unsubscribe: boolean };
    wording: { entry: string; locked: boolean; guarded: boolean; edited: boolean; draft: boolean; phrases: { entry: string; label: string }[] };
    values: { name: string; about: string; sample: string }[];
}

export default function ShowEmail({ email, switch: site, versions, version, preview, wording, values }: ShowProps) {
    const wordsNow = wording.locked
        ? 'The words of this email cannot be changed, so that it can be relied on.'
        : `${wording.edited ? 'Changed words are in use.' : 'The original words are in use.'}${wording.draft ? ' There is a draft that is not published.' : ''}${wording.guarded ? ' This email is protected: publishing a change takes your password, and the other administrators are told by email.' : ''}`;
    const turn = (on: boolean) => router.put(route('admin.emails.switch', email.key), { on }, { preserveScroll: true });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Emails', href: '/admin/emails' },
        { title: email.title, href: `/admin/emails/${email.key}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={email.title} />
            <PageBody width="wide">
                <PageHeader title={email.title} facts={`${email.number} · ${email.section}`} />
                <Flash />

                <Panel title="About this email">
                    <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                        {email.facts.map((fact) => (
                            <div key={fact.label} className="contents">
                                <dt className="font-medium">{fact.label}</dt>
                                <dd className="text-muted-foreground mb-2 sm:mb-0">{fact.text}</dd>
                            </div>
                        ))}
                    </dl>
                </Panel>

                {site && (
                    <Panel
                        title={site.on ? 'This email is on' : 'This email is off'}
                        description={
                            site.on
                                ? 'You can switch it off for the whole site. While it is off:'
                                : 'It is not sent, by itself or in a daily summary. While it is off:'
                        }
                    >
                        <p className="mb-3 text-sm">{site.lost}</p>
                        {site.on ? (
                            <ConfirmButton
                                title={`Switch off “${email.title}”?`}
                                description={`While it is off: ${site.lost} What is waiting to be sent is dropped.`}
                                confirmLabel="Switch it off"
                                onConfirm={() => turn(false)}
                            >
                                Switch it off
                            </ConfirmButton>
                        ) : (
                            <Button type="button" onClick={() => turn(true)}>
                                Switch it on
                            </Button>
                        )}
                        {site.history.length > 0 && (
                            <div className="mt-4 text-sm">
                                <h3 className="font-medium">History</h3>
                                <ul className="text-muted-foreground mt-1 grid gap-1">
                                    {site.history.map((change, index) => (
                                        <li key={index}>
                                            Switched {change.on ? 'on' : 'off'} by {change.by}, {change.at}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </Panel>
                )}

                <Panel title="How it arrives" description="Made with sample names, dates and codes. The links do nothing here.">
                    <EmailView title={email.title} subject={preview.subject} html={preview.html} text={preview.text}>
                        <VersionSelect
                            value={version}
                            versions={versions}
                            onChange={(id) =>
                                router.get(
                                    route('admin.emails.show', email.key),
                                    { version: id },
                                    { preserveState: true, preserveScroll: true, replace: true },
                                )
                            }
                        />
                    </EmailView>
                    {preview.unsubscribe && (
                        <p className="text-muted-foreground mt-3 text-sm">
                            Mail programs can show their own unsubscribe button for this email. It opens the person’s email choices.
                        </p>
                    )}
                </Panel>

                <Panel title="Words" description={wordsNow}>
                    {!wording.locked && (
                        // A plain link: a full page load, so that the Back button asks before changes are lost.
                        <Button asChild>
                            <a href={route('admin.emails.wording.edit', wording.entry)}>{wording.draft ? 'Open the draft' : 'Change the words'}</a>
                        </Button>
                    )}
                    {!wording.locked && wording.phrases.length > 0 && (
                        <div className="mt-4 text-sm">
                            <p className="font-medium">Phrases in it that other emails can share</p>
                            <ul className="mt-1 list-disc pl-5">
                                {wording.phrases.map((phrase) => (
                                    <li key={phrase.entry}>
                                        <a href={route('admin.emails.wording.edit', phrase.entry)} className="underline underline-offset-4">
                                            {phrase.label}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </Panel>

                {values.length > 0 && (
                    <Panel title="What is filled in" description="The parts that change from one email to the next, with the sample used above.">
                        <ValueTable values={values} />
                    </Panel>
                )}
            </PageBody>
        </AppLayout>
    );
}
