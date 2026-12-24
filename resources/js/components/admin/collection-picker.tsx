import { Checkbox } from '@/components/ui/checkbox';

/**
 * The collections a person may work on, one tick each. A collection editor can edit that collection's records, read its private notes and mark
 * records Complete. They cannot make a record Public, and they cannot export or download any data.
 */
export function CollectionPicker({
    options,
    value,
    onChange,
}: {
    options: Record<string, string>;
    value: string[];
    onChange: (value: string[]) => void;
}) {
    return (
        <fieldset className="grid gap-2">
            <legend className="text-sm font-medium">Collections this person may work on</legend>
            {Object.entries(options).map(([key, label]) => (
                <label key={key} className="flex items-center gap-2 text-sm">
                    <Checkbox
                        checked={value.includes(key)}
                        onCheckedChange={(on) => onChange(on === true ? [...value.filter((k) => k !== key), key] : value.filter((k) => k !== key))}
                    />
                    {label}
                </label>
            ))}
            <p className="text-muted-foreground text-xs">
                They can edit those records, read their private notes and mark records Complete. An administrator reviews each one before visitors see
                it. They cannot download any data.
            </p>
        </fieldset>
    );
}
