import { MarketCard } from '@/components/mrv/markets';
import { renderToStaticMarkup } from 'react-dom/server';
import { describe, expect, it } from 'vitest';
import { dayOf, monthDay, monthOf, newSeason, withKind } from './market-form';
import { marketPopupHtml, parseMarket } from './markets';

const row = { name: 'Test Market', city: 'Hesperia', region: 'Victor Valley', schedule_summary: 'Saturdays · 9 AM–1 PM' };

describe('market cards from the app', () => {
    it('show the season sentence and the date last checked only when sent', () => {
        const plain = renderToStaticMarkup(<MarketCard market={parseMarket(row)} />);
        expect(plain).not.toContain('market-season');
        expect(plain).not.toContain('market-checked');

        const card = parseMarket({ ...row, season_note: 'Season starts April 2, 2027.', checked_label: 'Details last checked September 2026' });
        const markup = renderToStaticMarkup(<MarketCard market={card} />);
        expect(markup).toContain('<p class="market-season">Season starts April 2, 2027.</p>');
        expect(markup).toContain('Details last checked September 2026');
    });

    it('put the season sentence in the map popup, escaped', () => {
        const popup = marketPopupHtml(parseMarket({ ...row, season_note: 'Closed <today>.' }));
        expect(popup).toContain('<div class="market-popup-season">Closed &lt;today&gt;.</div>');
        expect(marketPopupHtml(parseMarket(row))).not.toContain('market-popup-season');
    });
});

describe('the season form', () => {
    it('writes a month and day, taking the first or last day when none is typed', () => {
        expect(monthDay('04', '', 'from')).toBe('04-01');
        expect(monthDay('09', '', 'to')).toBe('09-30');
        expect(monthDay('02', '', 'to')).toBe('02-28');
        expect(monthDay('04', '25', 'from')).toBe('04-25');
        expect(monthDay('', '25', 'from')).toBe('');
        expect([monthOf('04-05'), dayOf('04-05'), dayOf('')]).toEqual(['04', '5', '']);
    });

    it('clears the dates when the kind changes and keeps the days', () => {
        const season = { ...newSeason(['Monday']), from: '04-01', to: '09-30' };
        expect(withKind(season, 'yearly')).toBe(season);
        expect(withKind(season, 'dated')).toMatchObject({ kind: 'dated', from: '', to: '', days: season.days });
    });
});
