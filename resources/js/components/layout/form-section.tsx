import { cn } from '@/lib/utils';
import { useEffect, useRef, useState } from 'react';
import { PANEL_TONES, Panel } from './panel';

/**
 * One group of fields in a long form. An optional group is `collapsible`: it stays closed, saying what it holds in
 * `summary`. Open it (`open`) when it already has values or an error, so that neither is hidden. It is never closed
 * again by the form, and a field the browser finds missing opens it.
 */
export function FormSection({
    title,
    description,
    collapsible = false,
    open = false,
    errors,
    summary,
    children,
}: {
    title: string;
    description?: React.ReactNode;
    collapsible?: boolean;
    open?: boolean;
    /** The form's errors. A closed section that shows one after the form is refused is opened, each time. */
    errors?: object;
    summary?: React.ReactNode;
    children: React.ReactNode;
}) {
    // Only the first state is given to React: what the person opens or closes afterwards stays as they left it.
    const [openAtFirst] = useState(open);
    const details = useRef<HTMLDetailsElement>(null);
    useEffect(() => {
        if (open && details.current) {
            details.current.open = true;
        }
    }, [open]);
    useEffect(() => {
        if (details.current?.querySelector('[role="alert"]')) {
            details.current.open = true;
        }
    }, [errors]);

    if (!collapsible) {
        return (
            <Panel title={title} description={description}>
                <div className="flex flex-col gap-4">{children}</div>
            </Panel>
        );
    }

    return (
        <details
            ref={details}
            open={openAtFirst}
            // Fires before the browser moves to the field, which it can only do once the section is open.
            onInvalidCapture={(invalid) => {
                invalid.currentTarget.open = true;
            }}
            className={cn('group rounded-xl border', PANEL_TONES.plain)}
        >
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

/**
 * A form's buttons, kept in view at the foot of the window while the form is scrolled. `problem` says that something
 * further up was not accepted.
 */
export function SaveBar({ note, problem, children }: { note?: React.ReactNode; problem?: React.ReactNode; children: React.ReactNode }) {
    return (
        <div data-save-bar className="bg-card sticky bottom-0 z-10 flex flex-wrap items-center justify-end gap-3 rounded-xl border px-4 py-3">
            {problem && (
                <p role="alert" className="text-destructive w-full text-sm">
                    {problem}
                </p>
            )}
            {/* An empty status line stays for screen readers to watch, and takes no room. */}
            {note && <p className="text-muted-foreground mr-auto text-xs has-[>span:empty]:sr-only sm:text-sm">{note}</p>}
            {/* One group, so that the buttons move to a new line together. */}
            <div className="ml-auto flex w-full flex-wrap items-center justify-end gap-3 sm:w-auto">{children}</div>
        </div>
    );
}
