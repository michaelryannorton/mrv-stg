import { cn } from '@/lib/utils';

/**
 * The column a signed-in screen sits in. Two widths only: `reading` for forms and text, `wide` for object pages and
 * tables. Panels are 24px apart.
 */
export function PageBody({ width = 'reading', className, children }: { width?: 'reading' | 'wide'; className?: string; children: React.ReactNode }) {
    return (
        <div className={cn('mx-auto flex w-full flex-col gap-6 p-4 md:p-6', width === 'wide' ? 'max-w-6xl' : 'max-w-3xl', className)}>{children}</div>
    );
}

/** A screen's title, its facts, and the main action for the person looking at it (the children). */
export function PageHeader({
    title,
    facts,
    badge,
    children,
}: {
    title: string;
    facts?: React.ReactNode;
    badge?: React.ReactNode;
    children?: React.ReactNode;
}) {
    return (
        <header className="flex flex-wrap items-end justify-between gap-3">
            <div className="min-w-0 flex-1 basis-72">
                <h1 className="text-2xl font-semibold break-words">{title}</h1>
                {(facts || badge) && (
                    // Not a paragraph: a badge is a block element.
                    <div className="text-muted-foreground mt-1 flex max-w-prose flex-wrap items-center gap-2 text-sm">
                        {facts && <span>{facts}</span>}
                        {badge}
                    </div>
                )}
            </div>
            {children && <div className="flex flex-wrap items-center gap-2">{children}</div>}
        </header>
    );
}
