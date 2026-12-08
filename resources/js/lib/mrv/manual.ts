// The manual's search: a section matches when every word typed is in its title, its text or its part's title.

export interface ManualSection {
    id: string;
    title: string;
    level: number;
    html: string;
    text: string;
}

export interface ManualPart {
    title: string;
    audience: string;
    sections: ManualSection[];
}

export const searchWords = (query: string): string[] => query.toLowerCase().split(/\s+/).filter(Boolean);

/** The parts holding only the sections that match; parts with none are left out. An empty query keeps everything. */
export function searchManual(parts: ManualPart[], query: string): ManualPart[] {
    const words = searchWords(query);
    if (!words.length) return parts;

    return parts
        .map((part) => ({
            ...part,
            sections: part.sections.filter((section) => {
                const haystack = `${part.title} ${section.title} ${section.text}`.toLowerCase();

                return words.every((word) => haystack.includes(word));
            }),
        }))
        .filter((part) => part.sections.length > 0);
}

export const countSections = (parts: ManualPart[]): number => parts.reduce((total, part) => total + part.sections.length, 0);
