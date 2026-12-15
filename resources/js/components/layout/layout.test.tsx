import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it, vi } from 'vitest';
import { CountCard } from './count-card';
import { ListCard, SelectionBar } from './data-list';
import { FormSection, SaveBar } from './form-section';
import { PageBody, PageHeader } from './page';
import { DangerZone, EmptyState, Panel, Row, RowList } from './panel';
import { TabNav } from './tab-nav';

vi.mock('@inertiajs/react', () => ({
    Link: ({ children, ...props }: { children: unknown }) => createElement('a', props, children as never),
}));

const html = (element: React.ReactElement) => renderToStaticMarkup(element);

describe('the page and its header', () => {
    it('has one main heading and puts the actions after the facts', () => {
        const out = html(
            <PageHeader title="Walkers" facts="24 members">
                <button>Schedule</button>
            </PageHeader>,
        );

        expect(out.match(/<h1/g)).toHaveLength(1);
        expect(out.indexOf('24 members')).toBeLessThan(out.indexOf('Schedule'));
    });

    it('is one of two widths', () => {
        expect(html(<PageBody>x</PageBody>)).toContain('max-w-3xl');
        expect(html(<PageBody width="wide">x</PageBody>)).toContain('max-w-6xl');
    });
});

describe('a panel', () => {
    it('is a section named by its own heading', () => {
        const out = html(<Panel title="Conversations">list</Panel>);
        const id = out.match(/<h2 id="([^"]+)"/)?.[1];

        expect(id).toBeTruthy();
        expect(out).toContain(`aria-labelledby="${id}"`);
        expect(out).toContain('bg-card');
    });

    it('takes the shade of its tone', () => {
        for (const tone of ['tools', 'attention', 'caution', 'danger'] as const) {
            expect(html(<Panel tone={tone}>x</Panel>)).toContain(`bg-${tone}`);
        }
    });

    it('lists rows with their present state and control', () => {
        const out = html(
            <RowList>
                <Row title="Email" description="Everything">
                    <button>Change</button>
                </Row>
            </RowList>,
        );

        expect(out).toMatch(/<ul[^>]*><li/);
        expect(out).toContain('Everything');
        expect(out).toContain('Change');
    });

    it('can be a danger zone or an empty list', () => {
        const zone = html(
            <DangerZone title="Restrict or remove">
                <Row title="Suspend" />
            </DangerZone>,
        );
        const empty = html(
            <EmptyState title="No events yet">
                <button>Add one</button>
            </EmptyState>,
        );

        expect(zone).toContain('data-tone="danger"');
        expect(empty).toContain('Add one');
    });
});

describe('a form section', () => {
    it('is a panel unless it is optional', () => {
        expect(html(<FormSection title="Where">fields</FormSection>)).toMatch(/^<section/);
    });

    it('stays closed when optional, saying what it holds, and opens when asked', () => {
        const closed = html(
            <FormSection title="Extras" collapsible summary="Picture, weather">
                fields
            </FormSection>,
        );
        const open = html(
            <FormSection title="Extras" collapsible open>
                fields
            </FormSection>,
        );

        expect(closed).toMatch(/^<details(?![^>]* open)/);
        expect(closed).toContain('Picture, weather');
        expect(open).toMatch(/^<details[^>]* open/);
    });

    it('says when something further up was not accepted', () => {
        const out = html(
            <SaveBar problem="Look above">
                <button>Save</button>
            </SaveBar>,
        );

        expect(out).toContain('role="alert"');
        expect(out).toContain('Look above');
    });

    it('keeps its buttons in view and marks the bar for scroll spacing', () => {
        const out = html(
            <SaveBar note="Members are emailed">
                <button>Publish</button>
            </SaveBar>,
        );

        expect(out).toContain('data-save-bar');
        expect(out).toContain('sticky');
        expect(out).toContain('Members are emailed');
    });
});

describe('a count card', () => {
    const card = (count: number, waiting: boolean) =>
        html(<CountCard count={count} waiting={waiting} label="events to review" href="/admin/events" action="Open the queue" />);

    it('is shaded only while something waits', () => {
        expect(card(9, true)).toContain('data-tone="attention"');
        expect(card(0, true)).toContain('data-tone="plain"');
        expect(card(9, false)).toContain('data-tone="plain"');
        expect(card(1210, true)).toContain('1,210');
    });
});

describe('the tabs', () => {
    const out = html(
        <TabNav
            label="Parts of the group"
            tabs={[
                { label: 'Overview', href: '/g', current: true },
                { label: 'Members', href: '/g/members', count: 2 },
                { label: 'Library', href: '/g/library', count: 0 },
            ]}
        />,
    );

    it('are named links with the current one marked', () => {
        expect(out).toContain('aria-label="Parts of the group"');
        expect(out.match(/aria-current="page"/g)).toHaveLength(1);
    });

    it('show a number only where something waits', () => {
        expect(out).toContain('>2</span>');
        expect(out).not.toContain('>0</span>');
    });
});

describe('a list and its ticked rows', () => {
    it('says how many are ticked, with the actions and a way to untick', () => {
        const out = html(
            <SelectionBar label="3 selected" onClear={() => {}}>
                <button>Approve</button>
            </SelectionBar>,
        );

        expect(out).toContain('role="status"');
        expect(out.indexOf('3 selected')).toBeLessThan(out.indexOf('Approve'));
        expect(out.indexOf('Approve')).toBeLessThan(out.indexOf('Clear'));
    });

    it('lets a table inside stack by the width it has', () => {
        expect(html(<ListCard>x</ListCard>)).toContain('@container');
    });
});
