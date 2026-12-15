import { selectClass } from '@/components/arts/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';

/** The artists of a work or a show: each chosen one can be taken off, and another added from the list. */
export function ArtistPicker({
    artists,
    value,
    onChange,
    error,
    help,
}: {
    artists: { id: number; name: string }[];
    value: number[];
    onChange: (ids: number[]) => void;
    error?: string;
    help?: React.ReactNode;
}) {
    const name = (id: number) => artists.find((a) => a.id === id)?.name ?? `Artist ${id}`;

    return (
        <div className="grid gap-2">
            <Label htmlFor="add-artist">Artists</Label>
            {value.length > 0 && (
                <div className="flex flex-wrap gap-2">
                    {value.map((id) => (
                        <Button
                            key={id}
                            type="button"
                            size="sm"
                            variant="secondary"
                            aria-label={`Take off ${name(id)}`}
                            onClick={() => onChange(value.filter((a) => a !== id))}
                        >
                            {name(id)} &times;
                        </Button>
                    ))}
                </div>
            )}
            <select id="add-artist" className={selectClass} value="" onChange={(e) => e.target.value && onChange([...value, Number(e.target.value)])}>
                <option value="">Add an artist…</option>
                {artists
                    .filter((a) => !value.includes(a.id))
                    .map((a) => (
                        <option key={a.id} value={a.id}>
                            {a.name}
                        </option>
                    ))}
            </select>
            {help}
            <InputError message={error} />
        </div>
    );
}
