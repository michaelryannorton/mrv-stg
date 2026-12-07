import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';

/** Which artist page an artist account looks after. */
export function ArtistSelect({
    artists,
    value,
    onChange,
    error,
}: {
    artists: { id: number; name: string }[];
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="artist_id">Their artist page</Label>
            <select
                id="artist_id"
                className="border-input bg-background h-9 w-full min-w-0 rounded-md border px-3 text-sm"
                value={value}
                onChange={(e) => onChange(e.target.value)}
            >
                <option value="">Choose the artist…</option>
                {artists.map((artist) => (
                    <option key={artist.id} value={artist.id}>
                        {artist.name}
                    </option>
                ))}
            </select>
            <p className="text-muted-foreground text-xs">
                Only pages that no other account looks after are listed. Add a missing artist under Art first.
            </p>
            <InputError message={error} />
        </div>
    );
}
