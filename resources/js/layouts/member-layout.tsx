import { Breadcrumbs } from '@/components/breadcrumbs';
import PublicLayout from '@/layouts/public-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CircleHelp } from 'lucide-react';
import { type PropsWithChildren } from 'react';

interface MemberLayoutProps {
    breadcrumbs?: BreadcrumbItem[];
    /** The page of the public navigation to mark as the current one. */
    activeId?: string;
}

/**
 * The shell of every screen a person who is not site staff uses: a resident in a group they belong to or lead, and a
 * curator working on a channel. The public site's header, footer and light colors, then a path back and a link to
 * the screen's help, then the screen. Site staff screens use AppLayout instead
 * (decisions/2026-12-20-shell-by-audience.md).
 */
export default function MemberLayout({ children, breadcrumbs = [], activeId = 'groups' }: PropsWithChildren<MemberLayoutProps>) {
    const { screen_help: help } = usePage<SharedData>().props;

    return (
        <PublicLayout activeId={activeId}>
            {/* First in the tab order, so a keyboard user can pass the header. Seen only when it has focus. */}
            <a
                href="#content"
                className="bg-background text-foreground ring-ring sr-only z-50 rounded-md px-3 py-2 text-sm focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:ring-2"
            >
                {t('common.skip')}
            </a>
            <div className="member-body">
                {(breadcrumbs.length > 0 || help) && (
                    <div className="mx-auto flex w-full max-w-6xl flex-wrap items-center justify-between gap-2 px-4 pt-4 md:px-6">
                        <Breadcrumbs breadcrumbs={breadcrumbs} />
                        {help && (
                            // A new tab, so that what has been typed into the screen's form is not lost.
                            <a
                                href={help}
                                target="_blank"
                                rel="noopener"
                                className="text-muted-foreground hover:text-foreground ml-auto flex min-h-8 shrink-0 items-center gap-1.5 text-sm underline-offset-4 hover:underline"
                            >
                                <CircleHelp className="size-4" aria-hidden="true" />
                                <span>{t('nav.screenHelp')}</span>
                                <span className="sr-only">{t('nav.newTab')}</span>
                            </a>
                        )}
                    </div>
                )}
                <span id="content" tabIndex={-1} className="sr-only" />
                {children}
            </div>
        </PublicLayout>
    );
}
