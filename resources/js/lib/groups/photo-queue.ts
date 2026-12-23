/** Adding several photos in one go: the files are sent one request at a time, and each has its own result. */

/** The most a person may choose at once. */
export const MOST_AT_ONCE = 10;

export type Outcome =
    /** Added, or held for approval. */
    | { status: 'added' }
    /** This file was refused; the others go on. */
    | { status: 'refused'; message: string }
    /** Nothing more can be added (the album is full, or the person may not post), so the rest are not tried. */
    | { status: 'stopped'; message: string };

export type Result = { name: string; status: 'added' | 'refused' | 'stopped' | 'notSent'; message?: string };

/** Splits what was chosen into what will be sent and what is left out before sending, and why. */
export function choose(files: File[], maxBytes: number): { send: File[]; left: Result[] } {
    const send: File[] = [];
    const left: Result[] = [];
    for (const file of files) {
        if (file.size > maxBytes) {
            left.push({ name: file.name, status: 'refused', message: 'tooLarge' });
        } else if (send.length >= MOST_AT_ONCE) {
            left.push({ name: file.name, status: 'notSent', message: 'tooMany' });
        } else {
            send.push(file);
        }
    }

    return { send, left };
}

/** Sends the files in order. After a file that stops the batch, the rest are reported as not sent. */
export async function runQueue(files: File[], send: (file: File) => Promise<Outcome>, onEach?: (result: Result) => void): Promise<Result[]> {
    const results: Result[] = [];
    let stopped: string | null = null;
    for (const file of files) {
        const result: Result =
            stopped !== null
                ? { name: file.name, status: 'notSent', message: stopped }
                : await send(file).then(
                      (outcome): Result => ({ name: file.name, ...outcome }),
                      (): Result => ({ name: file.name, status: 'refused', message: 'failed' }),
                  );
        if (result.status === 'stopped') {
            stopped = result.message ?? '';
        }
        results.push(result);
        onEach?.(result);
    }

    return results;
}
