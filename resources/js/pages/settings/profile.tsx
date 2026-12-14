import { t } from '@/lib/i18n';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Transition } from '@headlessui/react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { FormEventHandler, useRef } from 'react';

import { Flash } from '@/components/groups/flash';
import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';

interface ProfileProps {
    profile: { bio: string | null; city: string | null; picture: string | null };
    pendingEmail: string | null;
    deletionRequested: boolean;
    canAskForDeletion: boolean;
    eventEmail: boolean | null;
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

export default function Profile({ profile, pendingEmail, deletionRequested, canAskForDeletion, eventEmail }: ProfileProps) {
    const { auth } = usePage<SharedData>().props;
    const breadcrumbs: BreadcrumbItem[] = [{ title: t('account.title'), href: '/settings/profile' }];
    const account = useForm({ name: auth.user.name, email: auth.user.email, current_password: '' });
    const about = useForm<{ bio: string; city: string; picture: File | null; remove_picture: boolean }>({
        bio: profile.bio ?? '',
        city: profile.city ?? '',
        picture: null,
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
                about.setData((data) => ({ ...data, picture: null, remove_picture: false }));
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
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('account.title')} />

            <SettingsLayout>
                <Flash />
                <div className="space-y-6">
                    <HeadingSmall title={t('account.information')} description={t('account.informationNote')} />

                    <form onSubmit={submitAccount} className="space-y-6">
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
                        <div role="status" className="border-sidebar-border/70 space-y-2 rounded-md border p-3 text-sm">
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
                </div>

                <div className="space-y-6">
                    <HeadingSmall title={t('account.seen')} description={t('account.seenNote')} />

                    <form onSubmit={submitAbout} className="space-y-6">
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
                                className="text-sm"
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
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="bio">{t('account.bio')}</Label>
                            <textarea
                                id="bio"
                                rows={3}
                                maxLength={300}
                                className="border-input bg-background rounded-md border px-3 py-2 text-sm"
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
                </div>

                {eventEmail !== null && (
                    <div className="space-y-4">
                        <HeadingSmall title={t('account.eventEmail')} description={t('account.eventEmailNote')} />
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={eventEmail}
                                onCheckedChange={(on) =>
                                    router.put(route('profile.event-email'), { event_email: on === true }, { preserveScroll: true })
                                }
                            />
                            {t('account.eventEmailOn')}
                        </label>
                    </div>
                )}

                <div className="space-y-4">
                    <HeadingSmall title={t('account.data')} description={t('account.dataNote')} />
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
                </div>

                {canAskForDeletion && (
                    <div className="space-y-4">
                        <HeadingSmall title={t('account.delete')} description={t('account.deleteNote')} />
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
                    </div>
                )}
            </SettingsLayout>
        </AppLayout>
    );
}
