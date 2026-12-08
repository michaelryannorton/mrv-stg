import { describe, expect, it } from 'vitest';
import { countSections, searchManual, type ManualPart } from './manual';

const section = (id: string, title: string, text: string) => ({ id, title, level: 2, html: `<p>${text}</p>`, text });
const parts: ManualPart[] = [
    { title: 'Weather pages', audience: 'everyone', sections: [section('rose', 'Wind Rose', 'How often the wind came from each direction.')] },
    { title: 'Land and water', audience: 'everyone', sections: [section('wells', 'Groundwater', 'Depth to water in wells.')] },
];

describe('searchManual', () => {
    it('keeps everything when nothing is typed', () => {
        expect(searchManual(parts, '   ')).toBe(parts);
    });

    it('needs every word, in any order and any case, and drops empty parts', () => {
        const found = searchManual(parts, 'DIRECTION wind');
        expect(found.map((p) => p.title)).toEqual(['Weather pages']);
        expect(countSections(found)).toBe(1);
        expect(searchManual(parts, 'wind wells')).toEqual([]);
    });

    it('matches the part title too', () => {
        expect(searchManual(parts, 'land depth')[0].sections[0].id).toBe('wells');
    });
});
