import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

interface ShowProps {
    email: { key: string; number: string; title: string; section: string; facts: { label: string; text: string }[] };
    versions: { id: string; label: string }[];
    version: string;
    preview: { subject: string; html: string; text: string; unsubscribe: boolean };
    values: { name: string; about: string; sample: string }[];
}

type View = 'computer' | 'phone' | 'text';

const VIEWS: { id: View; label: string }[] = [
    { id: 'computer', label: 'Computer' },
    { id: 'phone', label: 'Phone' },
    { id: 'text', label: 'Plain text' },
];

export default function ShowEmail({ email, versions, version, preview, values }: ShowProps) {
    const [view, setView] = useState<View>('computer');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Emails', href: '/admin/emails' },
        { title: email.title, href: `/admin/emails/${email.key}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={email.title} />
            <PageBody width="wide">
                <PageHeader title={email.title} facts={`${email.number} · ${email.section}`} />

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

                <Panel title="How it arrives" description="Made with sample names, dates and codes. The links do nothing here.">
                    <div className="mb-4 flex flex-wrap items-end gap-4">
                        {versions.length > 1 && (
                            <label className="grid gap-1 text-sm">
                                <span className="font-medium">Version</span>
                                <select
                                    value={version}
                                    onChange={(e) =>
                                        router.get(
                                            route('admin.emails.show', email.key),
                                            { version: e.target.value },
                                            { preserveState: true, preserveScroll: true, replace: true },
                                        )
                                    }
                                    className="border-input bg-card h-10 max-w-full rounded-md border px-2 text-sm"
                                >
                                    {versions.map((option) => (
                                        <option key={option.id} value={option.id}>
                                            {option.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        <div role="group" aria-label="Show as" className="flex flex-wrap gap-2">
                            {VIEWS.map((option) => (
                                <Button
                                    key={option.id}
                                    type="button"
                                    variant={view === option.id ? 'default' : 'outline'}
                                    aria-pressed={view === option.id}
                                    onClick={() => setView(option.id)}
                                >
                                    {option.label}
                                </Button>
                            ))}
                        </div>
                    </div>
                    <p className="mb-3 text-sm break-words">
                        <span className="font-medium">Subject:</span> {preview.subject}
                    </p>
                    {view === 'text' ? (
                        <pre className="bg-muted max-h-160 overflow-auto rounded-lg p-4 text-sm break-words whitespace-pre-wrap">{preview.text}</pre>
                    ) : (
                        // No permissions: the email cannot run scripts, open a window or reach this page.
                        <iframe
                            key={version}
                            sandbox=""
                            srcDoc={preview.html}
                            title={`${email.title}, as it arrives`}
                            className="block h-160 max-w-full rounded-lg border bg-white"
                            style={{ width: view === 'phone' ? 375 : '100%' }}
                        />
                    )}
                    {preview.unsubscribe && (
                        <p className="text-muted-foreground mt-3 text-sm">
                            Mail programs can show their own unsubscribe button for this email. It opens the person’s email choices.
                        </p>
                    )}
                </Panel>

                {values.length > 0 && (
                    <Panel title="What is filled in" description="The parts that change from one email to the next, with the sample used above.">
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted text-xs">
                                    <tr>
                                        <th scope="col" className="px-3 py-2">
                                            Name
                                        </th>
                                        <th scope="col" className="px-3 py-2">
                                            What it is
                                        </th>
                                        <th scope="col" className="px-3 py-2">
                                            Sample
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-border divide-y">
                                    {values.map((value) => (
                                        <tr key={value.name} className="align-top">
                                            <td className="px-3 py-2 font-mono text-xs">{`{${value.name}}`}</td>
                                            <td className="px-3 py-2">{value.about}</td>
                                            <td className="text-muted-foreground px-3 py-2 break-words">
                                                {value.sample === '' ? 'Nothing in this version' : value.sample}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </Panel>
                )}
            </PageBody>
        </AppLayout>
    );
}
