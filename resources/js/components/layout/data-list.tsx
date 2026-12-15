import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** The surface a list or table sits on. A table inside takes `stack-table` so that it fits a phone. */
export function ListCard({ className, children }: { className?: string; children: React.ReactNode }) {
    return <div className={cn('bg-card @container overflow-x-auto rounded-xl border', className)}>{children}</div>;
}

/**
 * What can be done to the ticked rows. It goes above the list, so that the keyboard reaches it the same way the eye does,
 * and stays in view at the head of the window while the list is scrolled.
 */
export function SelectionBar({ label, onClear, children }: { label: string; onClear: () => void; children: React.ReactNode }) {
    return (
        <div data-selection-bar className="bg-tools sticky top-0 z-10 flex flex-wrap items-center gap-2 rounded-xl border px-4 py-3">
            <p role="status" className="mr-auto text-sm font-medium">
                {label}
            </p>
            {children}
            <Button type="button" size="sm" variant="ghost" onClick={onClear}>
                Clear
            </Button>
        </div>
    );
}
