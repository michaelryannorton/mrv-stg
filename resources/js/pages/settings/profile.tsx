import { t } from '@/lib/i18n';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useRef } from 'react';

import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { Panel } from '@/components/layout/panel';
import { NoAiConfirm } from '@/components/pictures/no-ai-confirm';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AccountLayout from '@/layouts/account-layout';
import SettingsLayout from '@/layouts/settings/layout';

interface ProfileProps {
    profile: { bio: string | null; city: string | null; picture: string | null };
    pendingEmail: string | null;
    deletionRequested: boolean;
    canAskForDeletion: boolean;
    eventEmail: boolean | null;
    emailTiming: { from: number | null; until: number | null; digest: boolean };
    /** The notices about waiting work that this member of staff can get; empty for anyone else. */
    staffEmail: { key: string; label: string; note: string; on: boolean; last: boolean }[];
}

function Saved({ show }: { show: boolean }) {
    return (
        <Transition show={show} enter="transition ease-in-out" enterFrom="opacity-0" leave="transition ease-in-out" leaveTo="opacity-0">
            <p role="status" className="text-muted-foreground text-sm">
                {t('common.saved')}
            </p>
        </Transition>
    );
}

export default function Profile({ profile, pendingEmail, deletionRequested, canAskForDeletion, eventEmail, emailTiming, staffEmail }: ProfileProps) {
    const { auth } = usePage<SharedData>().props;
    const breadcrumbs: BreadcrumbItem[] = [{ title: t('account.title'), href: '/settings/profile' }];
    const account = useForm({ name: auth.user.name, email: auth.user.email, current_password: '' });
    const timing = useForm({
        quiet_from: emailTiming.from === null ? '' : String(emailTiming.from),
        quiet_until: emailTiming.until === null ? '' : String(emailTiming.until),
        email_digest: emailTiming.digest,
    });
    const about = useForm<{ bio: string; city: string; picture: File | null; no_ai: boolean; remove_picture: boolean }>({
        bio: profile.bio ?? '',
        city: profile.city ?? '',
        picture: null,
        no_ai: false,
        remove_picture: false,
    });
    const deletion = useForm({ current_password: '' });
    const data = useForm({ current_password: '' });
    const fileInput = useRef<HTMLInputElement>(null);
    const changingEmail = account.data.email !== auth.user.email;

    const submitAccount: FormEventHandler = (e) => {
        e.preventDefault();
        account.patch(route('profile.update'), {
            preserveScroll: true,
            onSuccess: () => account.setData((data) => ({ ...data, email: auth.user.email, current_password: '' })),
        });
    };

    const submitAbout: FormEventHandler = (e) => {
        e.preventDefault();
        about.post(route('profile.about'), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                about.setData((data) => ({ ...data, picture: null, no_ai: false, remove_picture: false }));
                if (fileInput.current) fileInput.current.value = '';
            },
        });
    };

    const submitData: FormEventHandler = (e) => {
        e.preventDefault();
        data.post(route('profile.data.confirm'), {
            preserveScroll: true,
            // The file comes from a plain request, which the browser saves without leaving the page.
            onSuccess: () => window.location.assign(route('profile.data')),
            onFinish: () => data.reset(),
        });
    };

    const submitDeletion: FormEventHandler = (e) => {
        e.preventDefault();
        deletion.post(route('profile.deletion.store'), { preserveScroll: true, onFinish: () => deletion.reset() });
    };

    return (
        <AccountLayout breadcrumbs={breadcrumbs}>
            <Head title={t('account.title')} />

            <SettingsLayout>
                <Flash />
                <Panel title={t('account.information')} description={t('account.informationNote')}>
                    <form onSubmit={submitAccount} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="name">{t('account.name')}</Label>
                            <Input
                                id="name"
                                className="mt-1 block w-full"
                                value={account.data.name}
                                onChange={(e) => account.setData('name', e.target.value)}
                                required
                                autoComplete="name"
                                placeholder={t('account.namePlaceholder')}
                            />
                            <InputError className="mt-2" message={account.errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="email">{t('account.email')}</Label>
                            <Input
                                id="email"
                                type="email"
                                className="mt-1 block w-full"
                                value={account.data.email}
                                onChange={(e) => account.setData('email', e.target.value)}
                                required
                                autoComplete="username"
                                placeholder={t('account.email')}
                            />
                            <InputError className="mt-2" message={account.errors.email} />
                        </div>

                        {changingEmail && (
                            <div className="grid gap-2">
                                <Label htmlFor="email-password">{t('account.passwordForEmail')}</Label>
                                <Input
                                    id="email-password"
                                    type="password"
                                    value={account.data.current_password}
                                    onChange={(e) => account.setData('current_password', e.target.value)}
                                    required
                                    autoComplete="current-password"
                                />
                                <InputError message={account.errors.current_password} />
                            </div>
                        )}

                        <div className="flex items-center gap-4">
                            <Button disabled={account.processing}>{t('common.save')}</Button>
                            <Saved show={account.recentlySuccessful} />
                        </div>
                    </form>

                    {pendingEmail && (
                        <div role="status" className="bg-muted mt-4 space-y-2 rounded-lg p-3 text-sm">
                            <p>{t('account.waiting', { pending: pendingEmail, email: auth.user.email })}</p>
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => router.delete(route('profile.email.cancel'), { preserveScroll: true })}
                            >
                                {t('account.cancelChange')}
                            </Button>
                        </div>
                    )}
                </Panel>

                <Panel title={t('account.seen')} description={t('account.seenNote')}>
                    <form onSubmit={submitAbout} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="picture">{t('account.picture')}</Label>
                            {profile.picture && !about.data.remove_picture && (
                                <img src={profile.picture} alt={t('account.currentPicture')} className="size-20 rounded-full object-cover" />
                            )}
                            <input
                                id="picture"
                                ref={fileInput}
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                className="min-h-8 text-sm"
                                onChange={(e) => about.setData('picture', e.target.files?.[0] ?? null)}
                            />
                            <p className="text-muted-foreground text-xs">{t('account.pictureNote')}</p>
                            {profile.picture && (
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="checkbox"
                                        checked={about.data.remove_picture}
                                        onChange={(e) => about.setData('remove_picture', e.target.checked)}
                                    />
                                    {t('account.removePicture')}
                                </label>
                            )}
                            <InputError message={about.errors.picture} />
                            {about.data.picture && (
                                <NoAiConfirm
                                    id="profile-no-ai"
                                    checked={about.data.no_ai}
                                    onChange={(v) => about.setData('no_ai', v)}
                                    error={about.errors.no_ai}
                                />
                            )}
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="bio">{t('account.bio')}</Label>
                            <textarea
                                id="bio"
                                rows={3}
                                maxLength={300}
                                className="border-input bg-card rounded-md border px-3 py-2 text-sm"
                                value={about.data.bio}
                                onChange={(e) => about.setData('bio', e.target.value)}
                            />
                            <InputError message={about.errors.bio} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="city">{t('account.city')}</Label>
                            <Input
                                id="city"
                                value={about.data.city}
                                onChange={(e) => about.setData('city', e.target.value)}
                                maxLength={80}
                                autoComplete="address-level2"
                            />
                            <InputError message={about.errors.city} />
                        </div>

                        <div className="flex items-center gap-4">
                            <Button disabled={about.processing}>{t('common.save')}</Button>
                            <Saved show={about.recentlySuccessful} />
                        </div>
                    </form>
                </Panel>

                {eventEmail !== null && (
                    <Panel title={t('account.eventEmail')} description={t('account.eventEmailNote')}>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={eventEmail}
                                onCheckedChange={(on) =>
                                    router.put(route('profile.event-email'), { event_email: on === true }, { preserveScroll: true })
                                }
                            />
                            {t('account.eventEmailOn')}
                        </label>
                        <form
                            onSubmit={(submitted) => {
                                submitted.preventDefault();
                                timing.put(route('profile.event-email-timing'), { preserveScroll: true });
                            }}
                            className="mt-4 space-y-4 border-t pt-4"
                        >
                            <fieldset className="grid gap-2">
                                <legend className="text-sm font-medium">{t('account.quietHours')}</legend>
                                <p id="quiet-help" className="text-muted-foreground text-xs">
                                    {t('account.quietHoursNote')}
                                </p>
                                <div className="flex flex-wrap items-center gap-3">
                                    {(['quiet_from', 'quiet_until'] as const).map((name) => (
                                        <div key={name} className="flex items-center gap-2">
                                            <Label htmlFor={`timing-${name}`}>
                                                {t(name === 'quiet_from' ? 'account.quietFrom' : 'account.quietUntil')}
                                            </Label>
                                            <select
                                                id={`timing-${name}`}
                                                aria-describedby="quiet-help"
                                                className="border-input bg-card rounded-md border px-3 py-2 text-sm"
                                                value={timing.data[name]}
                                                onChange={(e) => timing.setData(name, e.target.value)}
                                            >
                                                <option value="">{t('account.quietOff')}</option>
                                                {Array.from({ length: 24 }, (_, hour) => (
                                                    <option key={hour} value={String(hour)}>
                                                        {`${hour % 12 === 0 ? 12 : hour % 12} ${hour < 12 ? 'AM' : 'PM'}`}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    ))}
                                </div>
                                <InputError message={timing.errors.quiet_from} />
                            </fieldset>
                            <label className="flex items-start gap-2 text-sm">
                                <Checkbox
                                    checked={timing.data.email_digest}
                                    onCheckedChange={(on) => timing.setData('email_digest', on === true)}
                                    className="mt-0.5"
                                />
                                {t('account.digest')}
                            </label>
                            <div className="flex items-center gap-4">
                                <Button disabled={timing.processing}>{t('common.save')}</Button>
                                <Saved show={timing.recentlySuccessful} />
                            </div>
                        </form>
                    </Panel>
                )}

                {staffEmail.length > 0 && (
                    <Panel title={t('account.staffEmail')} description={t('account.staffEmailNote')}>
                        <ul className="grid gap-3">
                            {staffEmail.map((notice) => (
                                <li key={notice.key}>
                                    <label className="flex items-start gap-2 text-sm">
                                        <Checkbox
                                            checked={notice.on}
                                            disabled={notice.last}
                                            aria-describedby={`staff-email-${notice.key}`}
                                            onCheckedChange={(on) =>
                                                router.put(
                                                    route('profile.staff-email'),
                                                    { notice: notice.key, on: on === true },
                                                    { preserveScroll: true },
                                                )
                                            }
                                            className="mt-0.5"
                                        />
                                        <span className="font-medium">{notice.label}</span>
                                    </label>
                                    <p id={`staff-email-${notice.key}`} className="text-muted-foreground pl-8 text-sm">
                                        {notice.note}
                                        {notice.last && ` ${t('account.staffEmailLast')}`}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    </Panel>
                )}

                <Panel title={t('account.data')} description={t('account.dataNote')}>
                    <form onSubmit={submitData} className="space-y-4">
                        <div className="grid gap-2">
                            <Label htmlFor="data-password">{t('account.yourPassword')}</Label>
                            <Input
                                id="data-password"
                                type="password"
                                value={data.data.current_password}
                                onChange={(e) => data.setData('current_password', e.target.value)}
                                required
                                autoComplete="current-password"
                            />
                            <InputError message={data.errors.current_password} />
                        </div>
                        <Button variant="outline" disabled={data.processing}>
                            {t('account.dataButton')}
                        </Button>
                    </form>
                </Panel>

                {canAskForDeletion && (
                    <Panel tone="danger" title={t('account.delete')} description={t('account.deleteNote')}>
                        {deletionRequested ? (
                            <div role="status" className="space-y-2 text-sm">
                                <p>{t('account.deleteAsked')}</p>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => router.delete(route('profile.deletion.destroy'), { preserveScroll: true })}
                                >
                                    {t('account.keep')}
                                </Button>
                            </div>
                        ) : (
                            <form onSubmit={submitDeletion} className="space-y-4">
                                <div className="grid gap-2">
                                    <Label htmlFor="deletion-password">{t('account.yourPassword')}</Label>
                                    <Input
                                        id="deletion-password"
                                        type="password"
                                        value={deletion.data.current_password}
                                        onChange={(e) => deletion.setData('current_password', e.target.value)}
                                        required
                                        autoComplete="current-password"
                                    />
                                    <InputError message={deletion.errors.current_password} />
                                </div>
                                <Button variant="destructive" disabled={deletion.processing}>
                                    {t('account.askDelete')}
                                </Button>
                            </form>
                        )}
                    </Panel>
                )}
            </SettingsLayout>
        </AccountLayout>
    );
}
