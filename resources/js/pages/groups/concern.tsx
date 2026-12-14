import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { DirectoryHero } from '@/components/mrv/directory-hero';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import PublicLayout from '@/layouts/public-layout';
import { t } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/react';

interface ConcernProps {
    group: { name: string; slug: string };
    event: { uuid: string; title: string } | null;
    categories: Record<string, string>;
    signedIn: boolean;
    formToken: string;
}

const FIELD = 'border-input bg-background rounded-md border px-3 py-2 text-sm';

/** Reporting a public group or event page. */
export default function Concern({ group, event, categories, signedIn, formToken }: ConcernProps) {
    const errors = usePage().props.errors as Record<string, string | undefined>;
    const form = useForm({
        event: event?.uuid ?? null,
        category: '',
        description: '',
        email: '',
        wants_contact: false as boolean,
        website: '',
        form_token: formToken,
    });
    const title = event ? t('concern.eventTitle') : t('concern.groupTitle');
    const back = event ? route('groups.events.show', [group.slug, event.uuid]) : route('groups.show', group.slug);

    return (
        <PublicLayout activeId="groups">
            <Head title={title} />
            <DirectoryHero eyebrow={group.name} title={title}>
                {event ? event.title : t('concern.intro')}
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    <Flash />
                    <p style={{ maxWidth: '720px' }}>
                        <strong>{t('concern.danger')}</strong>
                    </p>
                    <form
                        onSubmit={(submitted) => {
                            submitted.preventDefault();
                            form.post(route('groups.concern.store', group.slug), {
                                preserveScroll: true,
                                onSuccess: () => form.reset('category', 'description', 'email'),
                            });
                        }}
                        className="card flex flex-col gap-4"
                        style={{ maxWidth: '720px' }}
                    >
                        <InputError message={errors.form} />
                        <div className="grid gap-1">
                            <label htmlFor="concern-category" className="text-sm font-medium">
                                {t('report.about')}
                            </label>
                            <select
                                id="concern-category"
                                required
                                value={form.data.category}
                                onChange={(picked) => form.setData('category', picked.target.value)}
                                className={FIELD}
                            >
                                <option value="">{t('report.choose')}</option>
                                {Object.entries(categories).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={form.errors.category} />
                        </div>
                        <div className="grid gap-1">
                            <label htmlFor="concern-description" className="text-sm font-medium">
                                {t('concern.what')}
                            </label>
                            <textarea
                                id="concern-description"
                                rows={5}
                                maxLength={2000}
                                required
                                value={form.data.description}
                                onChange={(typed) => form.setData('description', typed.target.value)}
                                className={FIELD}
                            />
                            <InputError message={form.errors.description} />
                        </div>
                        {signedIn ? (
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox checked={form.data.wants_contact} onCheckedChange={(on) => form.setData('wants_contact', on === true)} />
                                {t('report.contact')}
                            </label>
                        ) : (
                            <div className="grid gap-1">
                                <label htmlFor="concern-email" className="text-sm font-medium">
                                    {t('concern.email')}
                                </label>
                                <input
                                    id="concern-email"
                                    type="email"
                                    autoComplete="email"
                                    value={form.data.email}
                                    onChange={(typed) => form.setData('email', typed.target.value)}
                                    className={FIELD}
                                />
                                <InputError message={form.errors.email} />
                            </div>
                        )}
                        {/* A field people never see; a script that fills in every field fills it. */}
                        <div aria-hidden="true" style={{ position: 'absolute', left: '-10000px' }}>
                            <label htmlFor="concern-website">{t('concern.website')}</label>
                            <input
                                id="concern-website"
                                type="text"
                                tabIndex={-1}
                                autoComplete="off"
                                value={form.data.website}
                                onChange={(typed) => form.setData('website', typed.target.value)}
                            />
                        </div>
                        <div>
                            <Button type="submit" disabled={form.processing}>
                                {t('report.send')}
                            </Button>
                        </div>
                    </form>
                    <p className="card-note" style={{ marginTop: '28px' }}>
                        <Link href={back}>{t('concern.back')}</Link>
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
