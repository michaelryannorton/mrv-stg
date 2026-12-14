import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/**
 * The result of the last thing done, said where the person is looking. Both areas stay on the page when empty: a screen
 * reader reliably announces a change inside an area it already knows about, and may miss an area that arrives already
 * filled. Empty, they are taken out of the layout without being hidden from the screen reader.
 */
export function Flash() {
    const { flash } = usePage<SharedData>().props;

    return (
        <>
            <div
                role="status"
                className={flash?.success ? 'border-success/40 bg-success/10 text-success rounded-md border px-4 py-2 text-sm' : 'sr-only'}
            >
                {flash?.success}
            </div>
            <div
                role="alert"
                className={flash?.error ? 'border-destructive/30 bg-destructive/10 text-destructive rounded-md border px-4 py-2 text-sm' : 'sr-only'}
            >
                {flash?.error}
            </div>
        </>
    );
}
