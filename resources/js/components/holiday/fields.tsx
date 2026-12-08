// The questions of the Holiday Light Tour signup form (App\Support\HolidayForm), shared by the public form and the
// review screen so a reviewer corrects exactly what was asked.

import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { type HolidayOptions, type HolidayValues } from '@/lib/mrv/holiday-form';
import { type ReactNode } from 'react';

interface Props {
    kind: string;
    options: HolidayOptions;
    values: HolidayValues;
    errors: Partial<Record<string, string>>;
    set: (key: keyof HolidayValues, value: HolidayValues[keyof HolidayValues]) => void;
}

type TextKey = Exclude<keyof HolidayValues, 'features' | 'wants_reply'>;

function Field({ id, label, help, error, children }: { id: string; label: string; help?: string; error?: string; children: ReactNode }) {
    return (
        <div className="form-field">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {help ? <p className="card-note">{help}</p> : null}
            {error ? <p className="field-error">{error}</p> : null}
        </div>
    );
}

function Choices({
    name,
    legend,
    options,
    value,
    onChange,
    error,
}: {
    name: string;
    legend: string;
    options: Record<string, string>;
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <fieldset className="form-field">
            <legend>{legend}</legend>
            {Object.entries(options).map(([key, label]) => (
                <label key={key} className="form-check">
                    <input type="radio" name={name} value={key} checked={value === key} onChange={() => onChange(key)} />
                    <span>{label}</span>
                </label>
            ))}
            {error ? <p className="field-error">{error}</p> : null}
        </fieldset>
    );
}

export function HolidayFields({ kind, options, values, errors, set }: Props) {
    const text = (
        key: TextKey,
        label: string,
        extra: { help?: string; type?: string; inputMode?: 'url'; placeholder?: string; rows?: number; maxLength?: number } = {},
    ) => {
        const { help, rows, ...input } = extra;
        return (
            <Field id={key} label={label} help={help} error={errors[key]}>
                {rows ? (
                    <Textarea id={key} rows={rows} value={values[key]} onChange={(e) => set(key, e.target.value)} {...input} />
                ) : (
                    <Input id={key} value={values[key]} onChange={(e) => set(key, e.target.value)} {...input} />
                )}
            </Field>
        );
    };

    const pick = (key: TextKey, label: string, list: string[], blank: string) => (
        <Field id={key} label={label} error={errors[key]}>
            <select id={key} className="select" value={values[key]} onChange={(e) => set(key, e.target.value)}>
                <option value="">{blank}</option>
                {list.map((item) => (
                    <option key={item} value={item}>
                        {item}
                    </option>
                ))}
            </select>
        </Field>
    );

    /** Pahrump is in Nevada and the listed towns are in California, so choosing a town fills in the state. */
    const town = (value: string) => {
        set('town', value);
        if (value !== 'Other' && value !== '') set('state', value === 'Pahrump' ? 'NV' : 'CA');
    };

    const where = (addressLabel: string, help?: string) => (
        <>
            {text('address', addressLabel, { help, maxLength: 200 })}
            <div className="form-pair">
                <Field id="town" label="Town" error={errors.town}>
                    <select id="town" className="select" value={values.town} onChange={(e) => town(e.target.value)}>
                        <option value="">Choose a town</option>
                        {options.towns.map((item) => (
                            <option key={item} value={item}>
                                {item}
                            </option>
                        ))}
                    </select>
                </Field>
                <Field id="state" label="State" error={errors.state}>
                    <select id="state" className="select" value={values.state} onChange={(e) => set('state', e.target.value)}>
                        {Object.entries(options.states).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                </Field>
            </div>
            {values.town === 'Other' ? text('town_other', 'Which town?', { maxLength: 60 }) : null}
        </>
    );

    const photo = (label: string) =>
        text('photo_url', label, {
            // Not type="url": the browser would refuse an address typed without https://, which the server adds.
            inputMode: 'url',
            placeholder: 'Paste a link',
            help: 'A link from Google Photos, Google Drive, Facebook or Instagram. No link? Send the form anyway, then send the picture to the HD Holiday Light Tour page on Messenger with the name of your listing.',
        });

    if (kind === 'display') {
        const toggle = (feature: string, on: boolean) =>
            set('features', on ? [...values.features, feature] : values.features.filter((f) => f !== feature));

        return (
            <>
                <section className="card form-section">
                    <h2>Your display</h2>
                    {text('title', 'Display name', { maxLength: 100, placeholder: 'What should we call it?' })}
                    {where('Street address', 'This address will be on the public map.')}
                </section>
                <section className="card form-section">
                    <h2>When to visit</h2>
                    <div className="form-pair">
                        {text('first_date', 'First night', { type: 'date' })}
                        {text('last_date', 'Last night', { type: 'date' })}
                    </div>
                    {text('hours', 'Hours the lights are on', { maxLength: 200, placeholder: 'Every night, 5 to 10 pm' })}
                </section>
                <section className="card form-section">
                    <h2>What visitors will see</h2>
                    {text('about', 'Describe your display', { rows: 4, maxLength: 2000 })}
                    <fieldset className="form-field">
                        <legend>Special features</legend>
                        {options.features.map((feature) => (
                            <label key={feature} className="form-check">
                                <input
                                    type="checkbox"
                                    checked={values.features.includes(feature)}
                                    onChange={(e) => toggle(feature, e.target.checked)}
                                />
                                <span>{feature}</span>
                            </label>
                        ))}
                    </fieldset>
                    {text('features_other', 'Something else?', { maxLength: 100 })}
                    {values.features.includes('Music-synced lights')
                        ? text('radio', 'Radio station for the music', { maxLength: 40, placeholder: '98.9 FM' })
                        : null}
                    <Choices
                        name="walk_up"
                        legend="Can visitors get out and walk up?"
                        options={options.walkUp}
                        value={values.walk_up}
                        onChange={(v) => set('walk_up', v)}
                        error={errors.walk_up}
                    />
                    {photo('Photo of your display (optional)')}
                    {text('notes', 'Anything else people should know?', { rows: 3, maxLength: 2000, help: 'Parking, headlights, pets and so on.' })}
                </section>
            </>
        );
    }

    if (kind === 'event') {
        return (
            <>
                <section className="card form-section">
                    <h2>Your event</h2>
                    {text('title', 'Event name', { maxLength: 100 })}
                    {pick('event_type', 'Type of event', options.eventTypes, 'Choose a type')}
                    {values.event_type === 'Other' ? text('event_type_other', 'What kind of event?', { maxLength: 60 }) : null}
                    {text('organizer', 'Who is putting it on?', { maxLength: 150 })}
                </section>
                <section className="card form-section">
                    <h2>Where and when</h2>
                    {text('venue', 'Venue name', { maxLength: 150 })}
                    {where('Street address')}
                    <div className="form-pair">
                        {text('first_date', 'Date', { type: 'date' })}
                        {text('last_date', 'Last date, if more than one', { type: 'date' })}
                    </div>
                    {text('hours', 'Start and end times', { maxLength: 200, placeholder: '5 to 9 pm, Fridays and Saturdays' })}
                </section>
                <section className="card form-section">
                    <h2>The details</h2>
                    {text('about', 'Describe the event', { rows: 5, maxLength: 2000 })}
                    {text('cost', 'Cost to attend', { maxLength: 200, placeholder: 'Free, or the price' })}
                    {text('ticket_url', 'Ticket or RSVP link', { inputMode: 'url', placeholder: 'Paste a link' })}
                    {text('links', 'Website or social media links', {
                        rows: 2,
                        maxLength: 1000,
                        help: 'One to a line, such as facebook.com/yourpage',
                    })}
                    <div className="form-pair">
                        {pick('setting', 'Indoors or outdoors?', options.settings, 'Not sure')}
                        {text('ages', 'Age limit, if any', { maxLength: 60, placeholder: 'All ages' })}
                    </div>
                    {photo('Event flyer (optional)')}
                    {text('notes', 'Anything else to include?', { rows: 3, maxLength: 2000, help: 'Parking, seating, what to bring and so on.' })}
                </section>
            </>
        );
    }

    if (kind === 'change') {
        return (
            <section className="card form-section">
                <h2>Which listing?</h2>
                <Choices
                    name="change_action"
                    legend="I would like to"
                    options={options.changes}
                    value={values.change_action}
                    onChange={(v) => set('change_action', v)}
                    error={errors.change_action}
                />
                {where('Street address', 'Use the address first submitted.')}
                {text('message', 'What should change, or why remove it?', { rows: 4, maxLength: 3000 })}
            </section>
        );
    }

    return (
        <section className="card form-section">
            <h2>Your question</h2>
            {text('message', 'How can we help?', { rows: 5, maxLength: 3000 })}
            <label className="form-check">
                <input type="checkbox" checked={values.wants_reply} onChange={(e) => set('wants_reply', e.target.checked)} />
                <span>Yes, please reply to me</span>
            </label>
        </section>
    );
}
