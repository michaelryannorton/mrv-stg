import { plural } from '@/lib/i18n';

export interface Picture {
    src: string;
    srcSet: string;
}

export interface GroupCardData {
    slug: string;
    name: string;
    summary: string;
    city: string | null;
    categories: string[];
    members: number;
    picture: Picture | null;
    status: string;
    role: string | null;
    /** On a person's own groups: how many conversations have something new for them. */
    unread?: number;
}

export const memberCount = (n: number) => plural('members.count', n);
