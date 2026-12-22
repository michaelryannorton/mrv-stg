import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { useForm } from '@inertiajs/react';

const FIELD = 'border-input bg-card w-full min-w-0 rounded-md border px-3 py-2 text-sm';

/** Tells the editors that a listing is wrong. Nothing about the visitor is asked for or kept. */
export function ReportForm({ slug, kinds, formToken }: { slug: string; kinds: Record<string, string>; formToken: string }) {
    const form = useForm({ kind: '', description: '', website: '', form_token: formToken });

    return (
        <section className="arts-section" id="report">
            <h2>Is something here wrong?</h2>
            <p>
                Tell the site&apos;s editors what is different. They check it and fix the listing. Do not put your name, phone number or other
                personal details in the note, because the form cannot reply to you. If someone is in danger now, call 911.
            </p>
            <Flash />
            <form
                className="grid grid-cols-1 gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(route('findhelp.report', slug), { preserveScroll: true, onSuccess: () => form.reset('kind', 'description') });
                }}
            >
                <div className="grid grid-cols-1 gap-1">
                    <label htmlFor="help-report-kind" className="text-sm font-medium">
                        What is wrong?
                    </label>
                    <select
                        id="help-report-kind"
                        required
                        value={form.data.kind}
                        onChange={(picked) => form.setData('kind', picked.target.value)}
                        className={FIELD}
                    >
                        <option value="">Choose one</option>
                        {Object.entries(kinds).map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <InputError message={form.errors.kind} />
                </div>
                <div className="grid grid-cols-1 gap-1">
                    <label htmlFor="help-report-description" className="text-sm font-medium">
                        What is it now?
                    </label>
                    <textarea
                        id="help-report-description"
                        rows={4}
                        maxLength={1000}
                        required
                        value={form.data.description}
                        onChange={(typed) => form.setData('description', typed.target.value)}
                        className={FIELD}
                    />
                    <InputError message={form.errors.description} />
                </div>
                <InputError message={(form.errors as Record<string, string>).form} />
                {/* A field people never see; a script that fills in every field fills it. */}
                <div aria-hidden="true" style={{ position: 'absolute', left: '-10000px' }}>
                    <label htmlFor="help-report-website">Website</label>
                    <input
                        id="help-report-website"
                        type="text"
                        tabIndex={-1}
                        autoComplete="off"
                        value={form.data.website}
                        onChange={(typed) => form.setData('website', typed.target.value)}
                    />
                </div>
                <div>
                    <Button type="submit" disabled={form.processing}>
                        Send to the editors
                    </Button>
                </div>
            </form>
        </section>
    );
}
