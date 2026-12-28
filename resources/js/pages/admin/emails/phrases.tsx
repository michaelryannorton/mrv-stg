import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel, Row, RowList } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

interface Phrase {
    entry: string;
    label: string;
    text: string;
    edited: boolean;
    draft: boolean;
    guarded: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Emails', href: '/admin/emails' },
    { title: 'Shared phrases', href: '/admin/emails/phrases' },
];

export default function Phrases({ phrases }: { phrases: Phrase[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Shared phrases" />
            <PageBody>
                <PageHeader
                    title="Shared phrases"
                    facts="Short pieces that several emails use, or that depend on a number. A change here shows in each email that uses it."
                />
                <Panel>
                    <RowList>
                        {phrases.map((phrase) => (
                            <Row
                                key={phrase.entry}
                                title={
                                    <>
                                        {phrase.label} {phrase.edited && <Badge variant="secondary">Changed</Badge>}{' '}
                                        {phrase.draft && <Badge variant="outline">Draft</Badge>}{' '}
                                        {phrase.guarded && <Badge variant="outline">Protected</Badge>}
                                    </>
                                }
                                description={phrase.text}
                            >
                                <Button asChild variant="outline" size="sm">
                                    <a href={route('admin.emails.wording.edit', phrase.entry)} aria-label={`Change: ${phrase.label}`}>
                                        Change
                                    </a>
                                </Button>
                            </Row>
                        ))}
                    </RowList>
                </Panel>
            </PageBody>
        </AppLayout>
    );
}
