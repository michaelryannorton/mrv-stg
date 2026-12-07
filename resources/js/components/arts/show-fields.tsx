import { Field } from '@/components/arts/shared';

export type ShowValues = {
    title: string;
    venue: string;
    town: string;
    address: string;
    starts_on: string;
    ends_on: string;
    details: string;
    url: string;
};

export const BLANK_SHOW: ShowValues = { title: '', venue: '', town: '', address: '', starts_on: '', ends_on: '', details: '', url: '' };

/** The boxes for a show, the same for an editor and an artist. `prefix` keeps the ids apart when there are two forms. */
export function ShowFields({
    prefix,
    values,
    errors,
    onChange,
}: {
    prefix: string;
    values: ShowValues;
    errors: Partial<Record<keyof ShowValues, string>>;
    onChange: (key: keyof ShowValues, value: string) => void;
}) {
    const text = (key: keyof ShowValues) => ({
        id: `${prefix}-${key}`,
        value: values[key],
        onChange: (value: string) => onChange(key, value),
        error: errors[key],
    });

    return (
        <>
            <Field label="Title of the show" {...text('title')} required />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Where (gallery, café or other venue)" {...text('venue')} required />
                <Field label="Town" {...text('town')} />
            </div>
            <Field label="Street address" {...text('address')} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="First day" type="date" {...text('starts_on')} />
                <Field label="Last day" type="date" help="Leave empty if it has no end date." {...text('ends_on')} />
            </div>
            <Field label="A short note (reception, hours)" rows={3} {...text('details')} />
            <Field label="Web link" inputMode="url" {...text('url')} />
        </>
    );
}
