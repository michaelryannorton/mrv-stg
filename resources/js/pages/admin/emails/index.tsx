import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';

interface Email {
    key: string;
    number: string;
    title: string;
    subjects: string[];
    recipient: string;
    timing: string;
    edited: boolean;
    draft: boolean;
    off: { by: string; at: string } | null;
}

interface Section {
    title: string;
    intro: string;
    emails: Email[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Emails', href: '/admin/emails' }];

export default function Emails({ sections }: { sections: Section[] }) {
    const [search, setSearch] = useState('');
    const words = search.toLowerCase().split(/\s+/).filter(Boolean);
    const matches = (email: Email) => {
        const text = [email.number, email.title, email.recipient, ...email.subjects].join(' ').toLowerCase();
        return words.every((word) => text.includes(word));
    };
    const found = sections.map((section) => ({ ...section, emails: section.emails.filter(matches) })).filter((section) => section.emails.length > 0);
    const count = found.reduce((total, section) => total + section.emails.length, 0);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Emails" />
            <PageBody width="wide">
                <PageHeader title="Emails" facts="The emails this site sends. Open one to see how it arrives or to change its words.">
                    <Button asChild variant="outline">
                        <Link href={route('admin.emails.phrases')}>Shared phrases</Link>
                    </Button>
                    <Button asChild variant="outline">
                        <a href={route('admin.emails.export')}>Download changed words</a>
                    </Button>
                </PageHeader>

                <div role="search" className="grid gap-1">
                    <label htmlFor="email-search" className="text-sm font-medium">
                        Search by name, subject or who gets it
                    </label>
                    <Input id="email-search" type="search" value={search} onChange={(e) => setSearch(e.target.value)} className="max-w-md" />
                    <p role="status" className="text-muted-foreground text-sm">
                        {count === 1 ? '1 email' : `${count} emails`}
                    </p>
                </div>

                {found.length === 0 && <EmptyState title="No email matches" />}
                {found.map((section) => (
                    <Panel key={section.title} title={section.title} description={section.intro}>
                        <ul className="divide-border divide-y">
                            {section.emails.map((email) => (
                                <li key={email.key} className="grid gap-x-4 gap-y-1 py-3 sm:grid-cols-[3rem_1fr_14rem]">
                                    <span className="text-muted-foreground text-sm">{email.number}</span>
                                    <div className="min-w-0">
                                        <Link href={route('admin.emails.show', email.key)} className="font-medium underline underline-offset-4">
                                            {email.title}
                                        </Link>
                                        {email.edited && (
                                            <Badge variant="secondary" className="ml-2">
                                                Changed
                                            </Badge>
                                        )}
                                        {email.draft && (
                                            <Badge variant="outline" className="ml-2">
                                                Draft
                                            </Badge>
                                        )}
                                        {email.off && (
                                            <>
                                                <Badge variant="destructive" className="ml-2">
                                                    Off
                                                </Badge>
                                                <p className="text-sm">
                                                    Switched off by {email.off.by}, {email.off.at}
                                                </p>
                                            </>
                                        )}
                                        <p className="text-sm break-words">
                                            Subject: {email.subjects[0]}
                                            {email.subjects.length > 1 && (
                                                <span className="text-muted-foreground"> and {email.subjects.length - 1} more</span>
                                            )}
                                        </p>
                                        <p className="text-muted-foreground text-sm">To: {email.recipient.replace(/\.$/, '')}</p>
                                    </div>
                                    <span className="text-muted-foreground text-sm">{email.timing}</span>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                ))}
            </PageBody>
        </AppLayout>
    );
}
