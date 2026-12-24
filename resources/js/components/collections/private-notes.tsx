import { Textarea } from '@/components/ui/textarea';
import { type ReviewProps } from '@/lib/collections';
import { Lock } from 'lucide-react';

/**
 * The private notes of a record. The line under the label says who can read them (counted by the server from the real access rules),
 * so an editor knows what they are writing for. Never shown on a public page.
 */
export function PrivateNotes({
    value,
    onChange,
    error,
    notes,
}: {
    value: string;
    onChange: (value: string) => void;
    error?: string;
    notes: ReviewProps['notes'];
}) {
    return (
        <section aria-labelledby="private-notes-title" className="border-caution-border bg-caution flex flex-col gap-2 rounded-xl border p-4">
            <h2 id="private-notes-title" className="flex items-center gap-2 text-base font-semibold">
                <Lock className="size-4" aria-hidden="true" />
                Private notes
            </h2>
            <p className="text-sm">{notes.text}</p>
            <details className="text-sm">
                <summary className="cursor-pointer underline underline-offset-4">Who is that?</summary>
                <ul className="mt-2 list-disc pl-5">
                    {notes.names.map((name) => (
                        <li key={name}>{name}</li>
                    ))}
                </ul>
            </details>
            <Textarea id="internal_notes" rows={4} value={value} onChange={(e) => onChange(e.target.value)} aria-describedby="private-notes-title" />
            {error && <p className="text-destructive text-sm">{error}</p>}
        </section>
    );
}
