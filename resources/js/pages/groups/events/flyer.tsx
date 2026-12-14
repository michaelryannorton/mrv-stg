import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';

interface FlyerProps {
    group: { name: string; slug: string };
    event: {
        uuid: string;
        title: string;
        when: string;
        place: string | null;
        address: string | null;
        addressLater: boolean;
        description: string | null;
        ages: string | null;
        signupUrl: string | null;
        url: string;
        public: boolean;
    };
}

/** A page to print and put up. Black on white whatever the reader's theme, with nothing of the site around it. */
export default function Flyer({ group, event }: FlyerProps) {
    return (
        <main className="min-h-screen bg-white p-8 text-black print:p-0">
            <Head title={t('print.flyerTitle', { title: event.title })} />
            <div className="mx-auto mb-6 flex max-w-2xl flex-col gap-2 border-b border-neutral-300 pb-4 text-sm print:hidden">
                <div className="flex gap-4">
                    <button type="button" className="font-medium underline underline-offset-4" onClick={() => window.print()}>
                        {t('print.print')}
                    </button>
                    <Link href={route('groups.events.show', [group.slug, event.uuid])} className="underline underline-offset-4">
                        {t('print.back')}
                    </Link>
                </div>
                {!event.public && <p>{t('print.membersOnly')}</p>}
            </div>
            <article className="mx-auto flex max-w-2xl flex-col gap-5">
                <p className="text-lg">{group.name}</p>
                <h1 className="text-4xl font-bold break-words">{event.title}</h1>
                <p className="text-2xl">
                    {event.when} <span className="text-base">({t('event.pacific')})</span>
                </p>
                {(event.place || event.address) && (
                    <div className="text-xl">
                        {event.place && <p>{event.place}</p>}
                        {event.address && <p>{event.address}</p>}
                    </div>
                )}
                {event.addressLater && <p>{t('print.addressLater')}</p>}
                {event.ages === 'adults' && <p>{t('event.agesAdults')}</p>}
                {event.ages === 'family' && <p>{t('event.agesFamily')}</p>}
                {event.description && <p className="break-words whitespace-pre-line">{event.description}</p>}
                <div className="mt-4 border-t border-neutral-300 pt-4">
                    <p>{t(event.public ? 'print.moreAt' : 'print.membersAt')}</p>
                    <p className="break-all">{event.url}</p>
                    {event.signupUrl && (
                        <p className="break-all">
                            {t('print.signUpAt')} {event.signupUrl}
                        </p>
                    )}
                </div>
            </article>
        </main>
    );
}
