import { cn } from '@/lib/utils';
import { useId } from 'react';

/** What a panel's shade says. The meaning is also in the panel's title: color is never the only sign. */
export const PANEL_TONES = {
    plain: 'bg-card border-border',
    tools: 'bg-tools border-border',
    attention: 'bg-attention border-attention-border',
    caution: 'bg-caution border-caution-border',
    danger: 'bg-danger border-danger-border',
} as const;

export type PanelTone = keyof typeof PANEL_TONES;

/** One group of related things. A panel is not put inside a panel: use Inset for detail within one. */
export function Panel({
    title,
    description,
    tone = 'plain',
    actions,
    className,
    children,
}: {
    title?: string;
    description?: React.ReactNode;
    tone?: PanelTone;
    actions?: React.ReactNode;
    className?: string;
    children?: React.ReactNode;
}) {
    const id = useId();

    return (
        <section aria-labelledby={title ? id : undefined} data-tone={tone} className={cn('rounded-xl border p-4', PANEL_TONES[tone], className)}>
            {(title || actions) && (
                <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                    <div className="min-w-0">
                        {title && (
                            <h2 id={id} className="text-base font-semibold">
                                {title}
                            </h2>
                        )}
                        {description && <p className="text-muted-foreground mt-1 text-sm">{description}</p>}
                    </div>
                    {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
                </div>
            )}
            {children}
        </section>
    );
}

/** Secondary detail inside a panel. */
export function Inset({ className, children }: { className?: string; children: React.ReactNode }) {
    return <div className={cn('bg-muted rounded-lg px-3 py-2.5', className)}>{children}</div>;
}

/** Rows divided by thin lines, for actions and settings. */
export function RowList({ children }: { children: React.ReactNode }) {
    return <ul className="divide-border divide-y">{children}</ul>;
}

/** What something is, how it stands now (`description`), and the control that changes it (the children). */
export function Row({ title, description, children }: { title: React.ReactNode; description?: React.ReactNode; children?: React.ReactNode }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3 first:pt-0 last:pb-0">
            <div className="min-w-0 flex-1 basis-56">
                <p className="text-sm font-medium break-words">{title}</p>
                {description && <p className="text-muted-foreground text-sm">{description}</p>}
            </div>
            {children && <div className="flex flex-wrap items-center gap-2">{children}</div>}
        </li>
    );
}

/** Actions that restrict or remove. It goes at the foot of a page, the reversible actions first. */
export function DangerZone({ title, description, children }: { title: string; description?: React.ReactNode; children: React.ReactNode }) {
    return (
        <Panel tone="danger" title={title} description={description}>
            <RowList>{children}</RowList>
        </Panel>
    );
}

/** A list with nothing in it yet: what would be here, and the action that adds it (the children). */
export function EmptyState({ title, description, children }: { title: string; description?: React.ReactNode; children?: React.ReactNode }) {
    return (
        <div className="bg-muted flex flex-col items-center gap-2 rounded-lg px-4 py-8 text-center">
            <p className="text-sm font-medium">{title}</p>
            {description && <p className="text-muted-foreground max-w-prose text-sm">{description}</p>}
            {children && <div className="mt-1 flex flex-wrap justify-center gap-2">{children}</div>}
        </div>
    );
}
