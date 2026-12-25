/** The rights record of a picture, as the staff screens show it (App\Support\Pictures\PictureRights). */
export interface RightsInfo {
    status: string;
    basis: string;
    evidence: string;
    expires_on: string;
    restriction: string;
    /** import: cleared from the research file, nobody has looked. person: a person cleared or confirmed it. */
    source: string;
    checked_by: string | null;
    checked_on: string | null;
    shown: boolean;
    confirm: boolean;
}

export const RIGHTS_STATUS: Record<string, string> = {
    not_checked: 'Not checked',
    cleared: 'Cleared',
    waiting: 'Waiting for permission',
    refused: 'Refused or removed',
};

export const RIGHTS_BASES: Record<string, string> = {
    public_domain: 'Public domain',
    cc0: 'CC0',
    open_license: 'Open license (a Creative Commons license)',
    own_work: 'Our own photograph',
    owner_permission: 'The owner gave permission',
    artist_permission: 'The artist gave permission',
    other: 'Other, explained below',
};

/** The bases an editor of the collection may clear; the others need an administrator. */
export const OPEN_BASES = ['public_domain', 'cc0', 'open_license'];

export interface RightsValues {
    rights_status: string;
    rights_basis: string;
    rights_evidence: string;
    rights_expires_on: string;
    rights_confirm: boolean;
}

export const BLANK_RIGHTS: RightsValues = {
    rights_status: 'not_checked',
    rights_basis: '',
    rights_evidence: '',
    rights_expires_on: '',
    rights_confirm: false,
};

export function rightsValues(rights: RightsInfo): RightsValues {
    return {
        rights_status: rights.status,
        rights_basis: rights.basis,
        rights_evidence: rights.evidence,
        rights_expires_on: rights.expires_on,
        rights_confirm: false,
    };
}

const RESTRICTIONS: Record<string, string> = { noncommercial: 'non-commercial only', sharealike: 'share-alike', noderivatives: 'no derivatives' };

/** The restrictions of a license in words, or an empty string. */
export function restrictionText(restriction: string): string {
    return restriction
        .split(',')
        .filter(Boolean)
        .map((part) => RESTRICTIONS[part] ?? part)
        .join(', ');
}

/** Who cleared a picture and when, or that nobody has looked. */
export function clearedLine(rights: RightsInfo): string {
    if (rights.status !== 'cleared') return RIGHTS_STATUS[rights.status] ?? rights.status;
    if (rights.source === 'import' && !rights.checked_by) return 'Cleared at import from the research file. Nobody has looked.';
    const by = rights.checked_by ? ` by ${rights.checked_by}` : '';
    const on = rights.checked_on ? ` on ${rights.checked_on}` : '';
    return `Cleared${by}${on}.`;
}

/** The box on every form that adds an image, and what its "i" explains (the server keeps the wording by number: ImageDeclaration). */
export const NO_AI_LABEL = 'This image was not created or altered by AI tools';

export const NO_AI_EXPLANATION = [
    'We publish only real photographs and images made by people. Tick the box only if the image was not created by AI tools (image generators) and was not changed by them, for example by generated or filled-in content, a replaced sky or face, or a version restored or enlarged by an AI tool.',
    'Traditional editing is fine: cropping, color correction and small adjustments.',
    'Why it matters: visitors use these pictures to decide where to go and to understand real places and people. An AI image can show a place that does not exist or does not look like the real one, and it is often unclear who made it and whether it may be shared.',
];
