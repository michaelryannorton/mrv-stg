export interface LibraryPicture {
    id: number;
    name: string;
    thumbnail: string;
    url: string;
    srcSet: string;
    width: number;
    height: number;
    alt: string;
    creditLine: string;
    source_url: string | null;
    missing: string[];
}

export interface PageState {
    token: string | null;
    draftSavedAt: string | null;
    live: { at: string; by: string | null } | null;
    scheduled: { at: string } | null;
    history: { id: number; at: string; by: string | null; title: string }[];
}

export interface EditedPage {
    key: string;
    name: string;
    address: string;
    /** A page made in the editor: it has no built-in version to go back to, only "not found". */
    made: boolean;
}
