import { cn } from '@/lib/utils';
import { PANEL_TONES, Panel } from './panel';

/**
 * One group of fields in a long form. An optional group is `collapsible`: it stays closed, saying what it holds in
 * `summary`. Open it (`open`) when it already has values or an error, so that neither is hidden.
 */
export function FormSection({
    title,
    description,
    collapsible = false,
    open = false,
    summary,
    children,
}: {
    title: string;
    description?: React.ReactNode;
    collapsible?: boolean;
    open?: boolean;
    summary?: React.ReactNode;
    children: React.ReactNode;
}) {
    if (!collapsible) {
        return (
            <Panel title={title} description={description}>
                <div className="flex flex-col gap-4">{children}</div>
            </Panel>
        );
    }

    return (
        <details open={open} className={cn('group rounded-xl border', PANEL_TONES.plain)}>
            <summary className="flex min-h-11 cursor-pointer flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-xl p-4">
                <h2 className="text-base font-semibold">
                    <span aria-hidden="true" className="text-muted-foreground mr-2 inline-block group-open:rotate-90">
                        ▸
                    </span>
                    {title}
                </h2>
                {summary && <span className="text-muted-foreground text-sm">{summary}</span>}
            </summary>
            <div className="flex flex-col gap-4 px-4 pb-4">
                {description && <p className="text-muted-foreground text-sm">{description}</p>}
                {children}
            </div>
        </details>
    );
}

/** A form's buttons, kept in view at the foot of the window while the form is scrolled. */
export function SaveBar({ note, children }: { note?: React.ReactNode; children: React.ReactNode }) {
    return (
        <div data-save-bar className="bg-card sticky bottom-0 z-10 flex flex-wrap items-center justify-end gap-3 rounded-xl border px-4 py-3">
            {note && <p className="text-muted-foreground mr-auto text-sm">{note}</p>}
            {children}
        </div>
    );
}
