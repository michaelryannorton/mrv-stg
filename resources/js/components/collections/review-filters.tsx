import { selectClass } from '@/components/arts/shared';
import { Label } from '@/components/ui/label';
import { type ReviewProps } from '@/lib/collections';

/** The two selectors every collection list has: what needs attention (with counts) and the review state. */
export function ReviewFilters({
    review,
    attention,
    state,
    onChange,
}: {
    review: ReviewProps;
    attention: string;
    state: string;
    onChange: (next: { attention?: string; state?: string }) => void;
}) {
    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="attention">Needs attention</Label>
                <select id="attention" className={selectClass} value={attention} onChange={(e) => onChange({ attention: e.target.value })}>
                    <option value="">Everything</option>
                    {Object.entries(review.attentionOptions).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label} ({review.attentionCounts[value] ?? 0})
                        </option>
                    ))}
                </select>
            </div>
            <div className="grid gap-2">
                <Label htmlFor="state">Review state</Label>
                <select id="state" className={selectClass} value={state} onChange={(e) => onChange({ state: e.target.value })}>
                    <option value="">Any</option>
                    {Object.entries(review.states).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </select>
            </div>
        </>
    );
}
