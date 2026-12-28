import { type ReviewProps, type ReviewRecord } from '@/lib/collections';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import { BulkBar } from './bulk-bar';
import { ExportLinks } from './export-links';
import { HistoryPanel } from './history-panel';
import { PrivateNotes } from './private-notes';
import { ReviewFilters } from './review-filters';
import { ReviewPanel } from './review-panel';

vi.mock('@inertiajs/react', () => ({ router: { post: vi.fn() } }));
(globalThis as unknown as { route: (name: string) => string }).route = (name: string) => `/${name}`;

const review: ReviewProps = {
    key: 'outdoors',
    label: 'Outdoors',
    canPublish: false,
    canExport: false,
    states: { in_progress: 'In progress', complete: 'Complete, awaiting review' },
    attentionOptions: { never_checked: 'Never checked' },
    attentionCounts: { never_checked: 12 },
    people: [],
    notes: {
        count: 3,
        text: 'Private. Visible to administrators and to editors of Outdoors (3 people). Never shown to visitors.',
        names: ['Ana', 'Ben', 'Cy'],
    },
    me: 1,
};

const record: ReviewRecord & { id: number } = {
    id: 5,
    state: 'in_progress',
    stateLabel: 'In progress',
    assignee: null,
    assigneeId: null,
    checkedBy: null,
    version: null,
    unmet: ['Write the visitor wording.'],
    blockers: [],
    visibility: 'Visitors cannot see it.',
};

describe('PrivateNotes', () => {
    it('says who can read the notes, names them, and says they are never public', () => {
        const html = renderToStaticMarkup(<PrivateNotes value="" onChange={() => {}} notes={review.notes} />);

        expect(html).toContain('Private notes');
        expect(html).toContain('Visible to administrators and to editors of Outdoors (3 people). Never shown to visitors.');
        expect(html).toContain('Ana');
        expect(html).toContain('Cy');
    });
});

describe('ReviewFilters', () => {
    it('shows the counts beside each attention choice', () => {
        const html = renderToStaticMarkup(<ReviewFilters review={review} attention="" state="" onChange={() => {}} />);

        expect(html).toContain('Never checked (12)');
        expect(html).toContain('Complete, awaiting review');
    });
});

describe('ReviewPanel', () => {
    it('lists what is missing, offers Complete (and says it is not public), and hides the administrator actions from an editor', () => {
        const html = renderToStaticMarkup(<ReviewPanel review={review} record={record} routeName="outdoors.manage.review" />);

        expect(html).toContain('Write the visitor wording.');
        expect(html).toContain('Visitors cannot see it.');
        expect(html).toContain('Mark Complete (not public yet)');
        expect(html).not.toContain('Make Public');
        expect(html).not.toContain('Assign to');
    });

    it('offers an administrator Make Public, Return and Assign', () => {
        const admin = { ...review, canPublish: true, people: [{ id: 2, name: 'Dana' }] };
        const html = renderToStaticMarkup(
            <ReviewPanel
                review={admin}
                record={{ ...record, state: 'complete', stateLabel: 'Complete, awaiting review', unmet: [] }}
                routeName="x"
            />,
        );

        expect(html).toContain('Make Public');
        expect(html).toContain('Return to the editor');
        expect(html).toContain('Dana');
    });
});

describe('BulkBar and ExportLinks', () => {
    it('says how many are selected and offers publishing only to a publisher', () => {
        const html = renderToStaticMarkup(
            <BulkBar review={review} routeName="outdoors.manage.bulk" ids={[1, 2]} selected={[1, 2]} onSelect={() => {}} total={100} filters={{}} />,
        );

        expect(html).toContain('2 selected.');
        expect(html).toContain('Select all 100 that match the filters');
        expect(html).not.toContain('Make Public');
    });

    it('shows downloads to an administrator only', () => {
        expect(renderToStaticMarkup(<ExportLinks review={review} filters={{}} />)).toBe('');
        expect(renderToStaticMarkup(<ExportLinks review={{ ...review, canExport: true }} filters={{}} />)).toContain('Download everything (CSV)');
    });
});

describe('HistoryPanel', () => {
    it('lists who changed what and when', () => {
        const html = renderToStaticMarkup(
            <HistoryPanel
                history={[
                    {
                        id: 1,
                        action: 'updated',
                        who: 'Ana',
                        when: 'Dec 24, 2026 9:00 am',
                        note: null,
                        batch: null,
                        changes: [{ field: 'summary', from: '(empty)', to: 'Words' }],
                    },
                ]}
            />,
        );

        expect(html).toContain('Saved');
        expect(html).toContain('Ana');
        expect(html).toContain('summary');
    });
});
