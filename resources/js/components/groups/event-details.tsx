import InputError from '@/components/input-error';
import { NoAiConfirm } from '@/components/pictures/no-ai-confirm';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import { accessLabel, WORDS, YES_NO, type Access } from './event-details-fields';

export interface Picture {
    src: string;
    srcSet: string;
    alt: string;
}

export interface Details {
    access: Partial<Access>;
    ages: 'adults' | 'family' | null;
    photos: boolean;
    topics: string[];
    venue: { website: string | null; phone: string | null } | null;
    inPerson: boolean;
    online: boolean;
    /** Latitude and longitude of a typed address that was found; only for those told the address. */
    point?: [number, number] | null;
}

export function EventCover({ picture, className = 'w-full rounded-lg' }: { picture: Picture; className?: string }) {
    return <img src={picture.src} srcSet={picture.srcSet} sizes="(min-width: 48rem) 45rem, 100vw" alt={picture.alt} className={className} />;
}

/** What to know before going: who it is for, getting in, and, in person, staying safe. */
export function GoodToKnow({ details }: { details: Details }) {
    const said = [...YES_NO, ...WORDS].filter((key) => details.access[key]);
    const answer = (value: string) => (value === 'yes' ? t('access.yes') : value === 'no' ? t('access.no') : value);

    return (
        <>
            {(details.ages || details.photos) && (
                <section className="flex flex-col gap-1">
                    <h2 className="text-lg font-medium">{t('know.title')}</h2>
                    {details.ages === 'adults' && <p className="text-sm">{t('know.adults')}</p>}
                    {details.ages === 'family' && (
                        <>
                            <p className="text-sm">{t('know.family')}</p>
                            <ul className="list-disc pl-5 text-sm">
                                <li>{t('know.familyWith')}</li>
                                <li>{t('know.familyNoAccounts')}</li>
                                <li>{t('know.familyPhotos')}</li>
                            </ul>
                        </>
                    )}
                    {details.photos && <p className="text-sm">{t('know.photos')}</p>}
                </section>
            )}

            {(said.length > 0 || details.venue?.website || details.venue?.phone) && (
                <section className="flex flex-col gap-1">
                    <h2 className="text-lg font-medium">{t('access.title')}</h2>
                    <dl className="grid grid-cols-[max-content_minmax(0,1fr)] gap-x-4 gap-y-1 text-sm">
                        {said.map((key) => (
                            <div key={key} className="contents">
                                <dt className="text-muted-foreground">{accessLabel(key)}</dt>
                                <dd>{answer(details.access[key] as string)}</dd>
                            </div>
                        ))}
                        {details.venue?.phone && (
                            <div className="contents">
                                <dt className="text-muted-foreground">{t('know.venuePhone')}</dt>
                                <dd>{details.venue.phone}</dd>
                            </div>
                        )}
                        {details.venue?.website && (
                            <div className="contents">
                                <dt className="text-muted-foreground">{t('know.venueSite')}</dt>
                                <dd>
                                    <a
                                        href={details.venue.website}
                                        target="_blank"
                                        rel="noopener noreferrer nofollow"
                                        className="break-all underline underline-offset-4"
                                    >
                                        {details.venue.website}
                                    </a>
                                </dd>
                            </div>
                        )}
                    </dl>
                </section>
            )}

            {details.inPerson && (
                <details className="border-sidebar-border/70 rounded-lg border p-3 text-sm">
                    <summary className="cursor-pointer font-medium">{t('safety.title')}</summary>
                    <ul className="mt-2 list-disc pl-5">
                        <li>{t('safety.public')}</li>
                        <li>{t('safety.tell')}</li>
                        <li>{t('safety.transport')}</li>
                        <li>{t('safety.leave')}</li>
                    </ul>
                </details>
            )}
        </>
    );
}

/** A leader or host putting the picture on, changing it or taking it off. */
export function PictureManager({ group, uuid, has, repeating }: { group: string; uuid: string; has: boolean; repeating: boolean }) {
    const at = [group, uuid];
    const chooser = useRef<HTMLInputElement>(null);
    const form = useForm<{ picture: File | null; alt: string; agreed: boolean; no_ai: boolean; later_dates: boolean }>({
        picture: null,
        alt: '',
        agreed: false,
        no_ai: false,
        later_dates: false,
    });

    return (
        <details className="border-sidebar-border/70 rounded-lg border p-3">
            <summary className="cursor-pointer text-sm font-medium">{has ? t('picture.change') : t('picture.add')}</summary>
            <form
                className="mt-3 flex flex-col gap-3"
                onSubmit={(submit) => {
                    submit.preventDefault();
                    form.post(route('groups.events.picture.store', at), {
                        preserveScroll: true,
                        forceFormData: true,
                        onSuccess: () => {
                            form.reset();
                            if (chooser.current) {
                                chooser.current.value = '';
                            }
                        },
                    });
                }}
            >
                <div className="grid gap-1">
                    <Label htmlFor="event-picture">{t('picture.file')}</Label>
                    <Input
                        ref={chooser}
                        id="event-picture"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        required
                        onChange={(change) => form.setData('picture', change.target.files?.[0] ?? null)}
                    />
                    <InputError message={form.errors.picture} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="event-picture-alt">{t('picture.alt')}</Label>
                    <Input
                        id="event-picture-alt"
                        value={form.data.alt}
                        maxLength={200}
                        onChange={(change) => form.setData('alt', change.target.value)}
                    />
                </div>
                <label className="flex items-start gap-2 text-sm">
                    <Checkbox checked={form.data.agreed} onCheckedChange={(on) => form.setData('agreed', on === true)} />
                    {t('picture.agreed')}
                </label>
                <InputError message={form.errors.agreed} />
                <NoAiConfirm
                    id="event-picture-no-ai"
                    checked={form.data.no_ai}
                    onChange={(v) => form.setData('no_ai', v)}
                    error={form.errors.no_ai}
                />
                {repeating && (
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.later_dates} onCheckedChange={(on) => form.setData('later_dates', on === true)} />
                        {t('picture.later')}
                    </label>
                )}
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" size="sm" disabled={form.processing || form.data.picture === null}>
                        {t('picture.save')}
                    </Button>
                    {has && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.delete(route('groups.events.picture.destroy', at), {
                                    data: { later_dates: form.data.later_dates },
                                    preserveScroll: true,
                                })
                            }
                        >
                            {t('picture.remove')}
                        </Button>
                    )}
                </div>
            </form>
        </details>
    );
}
