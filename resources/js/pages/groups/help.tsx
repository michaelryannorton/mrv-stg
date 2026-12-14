import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type ManualPart } from '@/lib/mrv/manual';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

/** The parts of the site manual about Groups, inside the signed-in layout that a member of a group sees. */
export default function GroupsHelp({ parts }: { parts: ManualPart[] }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: t('nav.help'), href: '/groups/help' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('help.title')} />
            <div className="flex w-full max-w-3xl flex-col gap-8 p-4">
                <h1 className="text-2xl font-semibold">{t('help.title')}</h1>

                <nav aria-label={t('help.contents')}>
                    <ul className="flex flex-col gap-1 text-sm">
                        {parts.flatMap((part) =>
                            part.sections.map((section) => (
                                <li key={section.id}>
                                    <a href={`#${section.id}`} className="underline underline-offset-4">
                                        {section.title}
                                    </a>
                                </li>
                            )),
                        )}
                    </ul>
                </nav>

                {parts.flatMap((part) =>
                    part.sections.map((section) => (
                        <section key={section.id} id={section.id} className="flex flex-col gap-2">
                            <h2 className="text-lg font-medium">{section.title}</h2>
                            {/* The manual's own files, rendered by the server with raw HTML stripped. */}
                            <div
                                className="flex flex-col gap-2 text-sm leading-relaxed [&_a]:underline [&_li]:mt-1 [&_ul]:list-disc [&_ul]:pl-5"
                                dangerouslySetInnerHTML={{ __html: section.html }}
                            />
                        </section>
                    )),
                )}
            </div>
        </AppLayout>
    );
}
