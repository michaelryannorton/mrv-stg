import { useLibrary } from './library';

/** Chooses a picture from the library for a picture block, or none. */
export default function PictureField({ value, onChange }: { value: number | null | undefined; onChange: (id: number | null) => void }) {
    const { pictures, refresh } = useLibrary();
    const chosen = pictures.find((picture) => picture.id === value);

    return (
        <div style={{ display: 'flex', flexDirection: 'column', gap: 6, fontSize: 13 }}>
            <label htmlFor="library-picture" style={{ fontWeight: 600 }}>
                Picture from the library
            </label>
            <select
                id="library-picture"
                value={value ?? ''}
                onChange={(event) => onChange(event.target.value === '' ? null : Number(event.target.value))}
                style={{ padding: 6, border: '1px solid #ccc', borderRadius: 4 }}
            >
                <option value="">None (use the address below)</option>
                {pictures.map((picture) => (
                    <option key={picture.id} value={picture.id}>
                        {picture.alt || picture.name}
                        {picture.missing.length > 0 ? ' (details missing)' : ''}
                    </option>
                ))}
            </select>
            {chosen ? <img src={chosen.thumbnail} alt={chosen.alt} style={{ maxWidth: 200, borderRadius: 4 }} /> : null}
            {chosen && chosen.missing.length > 0 ? (
                <p role="alert" style={{ color: '#9b2c2c' }}>
                    Before publishing, this picture needs {chosen.missing.join(', ')}.
                </p>
            ) : null}
            <span>
                <a href={route('content.media.index')} target="_blank" rel="noreferrer" style={{ textDecoration: 'underline' }}>
                    Add pictures or edit their details
                </a>
                {' · '}
                <button type="button" onClick={refresh} style={{ textDecoration: 'underline' }}>
                    Reload the list
                </button>
            </span>
        </div>
    );
}
