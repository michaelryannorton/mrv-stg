import { Badge } from '@/components/ui/badge';
import { type ReviewRow } from '@/lib/collections';

/** The state of a record in a list row, who has it, and who checked it last. The state is written out: color is never the only sign. */
export function ReviewBadges({ row }: { row: ReviewRow }) {
    return (
        <>
            <Badge variant={row.state === 'public' ? 'default' : row.state === 'complete' ? 'outline' : 'secondary'}>{row.stateLabel}</Badge>
            {row.assignee && <Badge variant="outline">Assigned to {row.assignee}</Badge>}
        </>
    );
}
