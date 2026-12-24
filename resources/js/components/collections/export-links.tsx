import { Button } from '@/components/ui/button';
import { type ReviewProps } from '@/lib/collections';

/** Downloads of a collection. Shown to administrators only; each one asks for the password again and is written to the export log. */
export function ExportLinks({ review, filters }: { review: ReviewProps; filters: Record<string, string> }) {
    if (!review.canExport) return null;
    const link = (extra: Record<string, string>) => route('collections.export', { collection: review.key, ...filters, ...extra });

    return (
        <>
            <Button size="sm" variant="outline" asChild>
                <a href={link({ format: 'csv' })}>Download this list (CSV)</a>
            </Button>
            <Button size="sm" variant="outline" asChild>
                <a href={link({ format: 'json' })}>Download this list (JSON)</a>
            </Button>
            <Button size="sm" variant="outline" asChild>
                <a href={link({ format: 'csv', whole: '1' })}>Download everything (CSV)</a>
            </Button>
        </>
    );
}
