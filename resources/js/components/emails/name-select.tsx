export interface EmailValue {
    name: string;
    about: string;
    sample: string;
    /** It is an address, for a link to go to. */
    address: boolean;
}

/** Puts a {name}, a part of an email that the site fills in, into a box. */
export function NameSelect({ values, onPick }: { values: EmailValue[]; onPick: (name: string) => void }) {
    if (values.length === 0) return null;

    return (
        <select
            aria-label="Insert a part that is filled in"
            value=""
            onChange={(event) => event.target.value && onPick(`{${event.target.value}}`)}
            className="border-input bg-card h-8 max-w-40 rounded-md border px-2 text-sm"
        >
            <option value="">Insert…</option>
            {values.map((value) => (
                <option key={value.name} value={value.name}>
                    {`{${value.name}}`} {value.about}
                </option>
            ))}
        </select>
    );
}
