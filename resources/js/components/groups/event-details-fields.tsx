import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t, type MessageKey } from '@/lib/i18n';

export const YES_NO = ['step_free', 'restroom', 'parking', 'seating', 'shade'] as const;
export const WORDS = ['noise', 'languages', 'notes'] as const;

export type Access = Record<(typeof YES_NO)[number] | (typeof WORDS)[number], string>;

export const NO_ACCESS: Access = { step_free: '', restroom: '', parking: '', seating: '', shade: '', noise: '', languages: '', notes: '' };

export const accessLabel = (key: keyof Access) => t(`accessItem.${key}` as MessageKey);

const SELECT = 'border-input bg-card h-9 w-full min-w-0 rounded-md border px-3 text-sm';

export interface Places {
    own: { name: string; address: string; venue_id: number | null; access: Access }[];
    venues: { id: number; name: string; address: string; access: Access }[];
}

export interface Picked {
    place: string;
    address: string;
    venue_id: number | null;
    access?: Access;
}

/** Fills the place from one the group has used, or from the site's venue records. */
export function PlacePicker({ places, onPick }: { places: Places; onPick: (picked: Picked) => void }) {
    if (places.own.length === 0 && places.venues.length === 0) {
        return null;
    }

    const pick = (value: string) => {
        const [kind, key] = value.split(':');
        if (kind === 'own') {
            const place = places.own[Number(key)];
            onPick({ place: place.name, address: place.address, venue_id: place.venue_id, access: { ...NO_ACCESS, ...place.access } });
        } else if (kind === 'venue') {
            const venue = places.venues.find((one) => one.id === Number(key));
            if (venue) {
                onPick({
                    place: venue.name,
                    address: venue.address,
                    venue_id: venue.id,
                    ...(Object.values(venue.access ?? {}).some(Boolean) ? { access: { ...NO_ACCESS, ...venue.access } } : {}),
                });
            }
        }
    };

    return (
        <div className="grid grid-cols-1 gap-2">
            <Label htmlFor="event-known-place">{t('place.known')}</Label>
            {/* Choosing fills the fields below; the box itself goes back to its first line. */}
            <select id="event-known-place" value="" onChange={(change) => pick(change.target.value)} className={SELECT}>
                <option value="">{t('place.choose')}</option>
                {places.own.length > 0 && (
                    <optgroup label={t('place.own')}>
                        {places.own.map((place, index) => (
                            <option key={`${place.name}-${index}`} value={`own:${index}`}>
                                {[place.name, place.address].filter(Boolean).join(', ')}
                            </option>
                        ))}
                    </optgroup>
                )}
                {places.venues.length > 0 && (
                    <optgroup label={t('place.listed')}>
                        {places.venues.map((venue) => (
                            <option key={venue.id} value={`venue:${venue.id}`}>
                                {venue.name}
                            </option>
                        ))}
                    </optgroup>
                )}
            </select>
        </div>
    );
}

export function AccessFields({ value, onChange }: { value: Access; onChange: (value: Access) => void }) {
    return (
        <fieldset>
            <legend className="text-sm font-medium">{t('access.title')}</legend>
            <p className="text-muted-foreground mt-2 text-sm">{t('access.help')}</p>
            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                {YES_NO.map((key) => (
                    <div key={key} className="grid gap-1">
                        <Label htmlFor={`access-${key}`}>{accessLabel(key)}</Label>
                        <select
                            id={`access-${key}`}
                            value={value[key]}
                            onChange={(change) => onChange({ ...value, [key]: change.target.value })}
                            className={SELECT}
                        >
                            <option value="">{t('access.unsaid')}</option>
                            <option value="yes">{t('access.yes')}</option>
                            <option value="no">{t('access.no')}</option>
                        </select>
                    </div>
                ))}
                {WORDS.map((key) => (
                    <div key={key} className="grid gap-1 sm:col-span-2">
                        <Label htmlFor={`access-${key}`}>{accessLabel(key)}</Label>
                        <Input
                            id={`access-${key}`}
                            value={value[key]}
                            maxLength={key === 'notes' ? 500 : key === 'noise' ? 200 : 100}
                            onChange={(change) => onChange({ ...value, [key]: change.target.value })}
                        />
                    </div>
                ))}
            </div>
        </fieldset>
    );
}

export function TopicFields({
    categories,
    value,
    onChange,
}: {
    categories: { id: number; name: string }[];
    value: number[];
    onChange: (value: number[]) => void;
}) {
    if (categories.length === 0) {
        return null;
    }

    return (
        <fieldset>
            <legend className="text-sm font-medium">{t('event.topics')}</legend>
            <div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">
                {categories.map((category) => (
                    <label key={category.id} className="flex items-center gap-1.5 text-sm">
                        <Checkbox
                            checked={value.includes(category.id)}
                            onCheckedChange={(on) => onChange(on === true ? [...value, category.id] : value.filter((id) => id !== category.id))}
                        />
                        {category.name}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}
