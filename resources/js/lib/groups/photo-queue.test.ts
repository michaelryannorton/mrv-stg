import { describe, expect, it } from 'vitest';
import { MOST_AT_ONCE, choose, runQueue, type Outcome } from './photo-queue';

const file = (name: string, size = 10) => new File([new Uint8Array(size)], name);

describe('choose', () => {
    it('leaves out a file that is too large and keeps the rest in order', () => {
        const { send, left } = choose([file('a.jpg'), file('big.jpg', 100), file('c.jpg')], 50);
        expect(send.map((f) => f.name)).toEqual(['a.jpg', 'c.jpg']);
        expect(left).toEqual([{ name: 'big.jpg', status: 'refused', message: 'tooLarge' }]);
    });

    it('takes no more than the most at once', () => {
        const many = Array.from({ length: MOST_AT_ONCE + 2 }, (_, at) => file(`${at}.jpg`));
        const { send, left } = choose(many, 50);
        expect(send).toHaveLength(MOST_AT_ONCE);
        expect(left.map((r) => r.name)).toEqual([`${MOST_AT_ONCE}.jpg`, `${MOST_AT_ONCE + 1}.jpg`]);
        expect(left.every((r) => r.status === 'notSent')).toBe(true);
    });
});

describe('runQueue', () => {
    it('sends one file at a time in order', async () => {
        const order: string[] = [];
        let busy = false;
        const results = await runQueue([file('a'), file('b'), file('c')], async (f) => {
            expect(busy).toBe(false);
            busy = true;
            await Promise.resolve();
            order.push(f.name);
            busy = false;

            return { status: 'added' };
        });
        expect(order).toEqual(['a', 'b', 'c']);
        expect(results.map((r) => r.status)).toEqual(['added', 'added', 'added']);
    });

    it('goes on after a refused file', async () => {
        const results = await runQueue(
            [file('a'), file('b'), file('c')],
            async (f): Promise<Outcome> => (f.name === 'b' ? { status: 'refused', message: 'Not a picture' } : { status: 'added' }),
        );
        expect(results.map((r) => r.status)).toEqual(['added', 'refused', 'added']);
        expect(results[1].message).toBe('Not a picture');
    });

    it('stops after a file that stops the batch and reports the rest as not sent', async () => {
        const sent: string[] = [];
        const results = await runQueue([file('a'), file('b'), file('c')], async (f): Promise<Outcome> => {
            sent.push(f.name);

            return f.name === 'b' ? { status: 'stopped', message: 'The album is full.' } : { status: 'added' };
        });
        expect(sent).toEqual(['a', 'b']);
        expect(results.map((r) => r.status)).toEqual(['added', 'stopped', 'notSent']);
    });

    it('counts a request that fails outright as a refusal and goes on', async () => {
        const results = await runQueue([file('a'), file('b')], async (f) => {
            if (f.name === 'a') {
                throw new Error('network');
            }

            return { status: 'added' };
        });
        expect(results.map((r) => r.status)).toEqual(['refused', 'added']);
    });

    it('reports each result as it is known', async () => {
        const seen: string[] = [];
        await runQueue(
            [file('a'), file('b')],
            async () => ({ status: 'added' }),
            (r) => seen.push(r.name),
        );
        expect(seen).toEqual(['a', 'b']);
    });
});
