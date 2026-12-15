import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem as BreadcrumbItemType, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CircleHelp } from 'lucide-react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { screen_help: help } = usePage<SharedData>().props;

    return (
        <header className="border-sidebar-border/50 flex h-16 shrink-0 items-center gap-2 border-b px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            {help && (
                // A new tab, so that what has been typed into the screen's form is not lost.
                <a
                    href={help}
                    target="_blank"
                    rel="noopener"
                    className="text-muted-foreground hover:text-foreground -mr-2 ml-auto flex min-h-8 min-w-8 shrink-0 items-center justify-center gap-1.5 px-2 text-sm underline-offset-4 hover:underline"
                >
                    <CircleHelp className="size-4" aria-hidden="true" />
                    <span className="max-sm:sr-only">{t('nav.screenHelp')}</span>
                    <span className="sr-only">{t('nav.newTab')}</span>
                </a>
            )}
        </header>
    );
}
