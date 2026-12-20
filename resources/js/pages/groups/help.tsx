import { PageBody, PageHeader } from '@/components/layout/page';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type ManualPart } from '@/lib/mrv/manual';
import { useSectionJump } from '@/lib/use-section-jump';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';

/** The parts of the site manual about Groups, inside the signed-in layout that a member of a group sees. */
export default function GroupsHelp({ parts }: { parts: ManualPart[] }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: t('nav.help'), href: '/groups/help' },
    ];
    useSectionJump();

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('help.title')} />
            <PageBody>
                <PageHeader title={t('help.title')} />
                <nav aria-label={t('help.contents')} className="flex flex-col gap-3 text-sm">
                    {parts.map((part) => (
                        <div key={part.title}>
                            <p className="font-medium">{part.title}</p>
                            <ul className="mt-1 flex flex-col gap-1">
                                {part.sections.map((section) => (
                                    <li key={section.id}>
                                        <a href={`#${section.id}`} className="underline underline-offset-4">
                                            {section.title}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                </nav>

                {parts.map((part) => (
                    <div key={part.title} className="flex flex-col gap-6">
                        <h2 className="text-xl font-semibold">{part.title}</h2>
                        {part.sections.map((section) => (
                            <section key={section.id} id={section.id} className="flex flex-col gap-2">
                                <h3 className="text-lg font-medium">{section.title}</h3>
                                {/* The manual's own files, rendered by the server with raw HTML stripped. */}
                                <div
                                    className="flex flex-col gap-2 text-sm leading-relaxed [&_a]:underline [&_li]:mt-1 [&_ul]:list-disc [&_ul]:pl-5"
                                    dangerouslySetInnerHTML={{ __html: section.html }}
                                />
                            </section>
                        ))}
                    </div>
                ))}
            </PageBody>
        </MemberLayout>
    );
}
