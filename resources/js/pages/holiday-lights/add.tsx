import { HolidayFields } from '@/components/holiday/fields';
import { DirectoryHero } from '@/components/mrv/directory-hero';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PublicLayout from '@/layouts/public-layout';
import { classes } from '@/lib/mrv/classes';
import { EMPTY_VALUES, type HolidayOptions } from '@/lib/mrv/holiday-form';
import { type SharedData } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useEffect, type FormEventHandler } from 'react';

interface Props {
    options: HolidayOptions;
    signupsOpen: boolean;
    startKind: string;
    formToken: string;
}

export default function HolidayAdd({ options, signupsOpen, startKind, formToken }: Props) {
    const { flash } = usePage<SharedData>().props;
    const kinds = Object.entries(options.kinds).filter(([key]) => signupsOpen || (key !== 'display' && key !== 'event'));

    const { data, setData, post, processing, errors } = useForm({
        ...EMPTY_VALUES,
        kind: kinds.some(([key]) => key === startKind) ? startKind : '',
        contact_name: '',
        contact_email: '',
        agreed: false as boolean,
        // Checks that keep scripts out (App\Support\SubmissionFormGuard).
        homepage_url: '',
        form_token: formToken,
    });
    const listing = data.kind === 'display' || data.kind === 'event';

    // A refused send leaves the visitor looking at the first question that needs an answer.
    useEffect(() => {
        if (Object.keys(errors).length) document.querySelector('form .field-error')?.scrollIntoView({ block: 'center' });
    }, [errors]);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        // Only a real success clears the form; a refusal also comes back to this page and must keep what was typed.
        post(route('holiday.store'), {
            preserveScroll: true,
            onSuccess: (page) => {
                const props = page.props as unknown as SharedData & Props;
                // The thank-you or the refusal is at the top of the page.
                window.scrollTo(0, 0);
                if (!props.flash?.success) return;
                setData((current) => ({
                    ...EMPTY_VALUES,
                    kind: '',
                    contact_name: current.contact_name,
                    contact_email: current.contact_email,
                    agreed: false,
                    homepage_url: '',
                    form_token: props.formToken,
                }));
            },
        });
    };

    return (
        <PublicLayout activeId="holiday">
            <Head title="Add to the 2026 High Desert Holiday Light Tour" />

            <DirectoryHero eyebrow="Holiday Lights" title="Add your lights or holiday event">
                The 2026 High Desert Holiday Light Tour is a free map for the Victor Valley and Pahrump Valley.{' '}
                {signupsOpen
                    ? 'Signups are open through Wednesday, December 23.'
                    : 'Signups for 2026 are closed. You can still change a listing or ask a question.'}{' '}
                <Link href={route('holiday.index')}>See the map</Link>.
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container" style={{ maxWidth: '760px' }}>
                    {/* The thank-you leaves once the next entry is started. */}
                    {flash?.success && !data.kind && <div className="notice success">{flash.success}</div>}
                    {flash?.error && <div className="notice error">{flash.error}</div>}

                    <div className="notice preview holiday-public">
                        The map is public: an address you send for a listing can be seen by anyone. Listings are not verified, and the organizers
                        cannot guarantee the safety or behavior of visitors or hosts.
                    </div>

                    <form onSubmit={submit} className="form-stack">
                        <fieldset className="holiday-kinds">
                            <legend>What would you like to do?</legend>
                            {kinds.map(([key, label]) => (
                                <label key={key} className={classes('btn-toggle', data.kind === key && 'active')}>
                                    <input type="radio" name="kind" value={key} checked={data.kind === key} onChange={() => setData('kind', key)} />
                                    {label}
                                </label>
                            ))}
                        </fieldset>
                        {errors.kind && <p className="field-error">{errors.kind}</p>}

                        {data.kind ? (
                            <>
                                <HolidayFields
                                    kind={data.kind}
                                    options={options}
                                    values={data}
                                    errors={errors}
                                    set={(key, value) => setData((current) => ({ ...current, [key]: value }))}
                                />

                                <section className="card form-section">
                                    <h2>How to reach you</h2>
                                    <p className="card-note">
                                        Used only to confirm details or reply. Never shown on the map, and deleted about 12 months after we have
                                        looked at what you sent.
                                    </p>
                                    <div className="form-pair">
                                        <div className="form-field">
                                            <Label htmlFor="contact_name">Full name</Label>
                                            <Input
                                                id="contact_name"
                                                autoComplete="name"
                                                value={data.contact_name}
                                                onChange={(e) => setData('contact_name', e.target.value)}
                                            />
                                            {errors.contact_name && <p className="field-error">{errors.contact_name}</p>}
                                        </div>
                                        <div className="form-field">
                                            <Label htmlFor="contact_email">Email</Label>
                                            <Input
                                                id="contact_email"
                                                type="email"
                                                autoComplete="email"
                                                value={data.contact_email}
                                                onChange={(e) => setData('contact_email', e.target.value)}
                                            />
                                            {errors.contact_email && <p className="field-error">{errors.contact_email}</p>}
                                        </div>
                                    </div>
                                </section>

                                {listing ? (
                                    <section className="card form-section">
                                        <h2>Please agree</h2>
                                        <ul className="holiday-terms">
                                            <li>
                                                The HD Holiday Light Tour may use the photos, videos and descriptions you send to promote the tour.
                                            </li>
                                            <li>Your listing may appear on the map, our website and social media.</li>
                                            <li>The information is accurate as far as you know.</li>
                                            <li>
                                                {data.kind === 'display'
                                                    ? 'You live at this address or have the resident’s permission.'
                                                    : 'You organize this event or have permission to list it.'}
                                            </li>
                                            <li>The tour is not responsible for traffic, safety or visitor behavior at your location.</li>
                                            <li>You can ask for changes or removal at any time.</li>
                                        </ul>
                                        <label className="form-check">
                                            <input type="checkbox" checked={data.agreed} onChange={(e) => setData('agreed', e.target.checked)} />
                                            <span>I have read and agree to these terms.</span>
                                        </label>
                                        {errors.agreed && <p className="field-error">{errors.agreed}</p>}
                                    </section>
                                ) : null}

                                {/* Hidden from people; a script that fills in every field fills this one too. */}
                                <div
                                    aria-hidden="true"
                                    style={{ position: 'absolute', left: '-10000px', width: '1px', height: '1px', overflow: 'hidden' }}
                                >
                                    <label htmlFor="homepage_url">Leave this field empty</label>
                                    <input
                                        id="homepage_url"
                                        name="homepage_url"
                                        type="text"
                                        tabIndex={-1}
                                        autoComplete="off"
                                        value={data.homepage_url}
                                        onChange={(e) => setData('homepage_url', e.target.value)}
                                    />
                                </div>

                                {Object.keys(errors).length > 0 && <p className="field-error">Please check the questions marked above.</p>}
                                <div className="form-actions">
                                    <button type="submit" className="btn-primary" disabled={processing}>
                                        {processing ? 'Sending…' : 'Send'}
                                    </button>
                                </div>
                            </>
                        ) : null}
                    </form>
                </div>
            </section>
        </PublicLayout>
    );
}
