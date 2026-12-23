import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';

interface SheetProps {
    group: { name: string; slug: string };
    event: { uuid: string; title: string; when: string; place: string | null };
    waiver: string | null;
    doorCode: string | null;
    people: { name: string; guests: string[]; accepted: boolean | null }[];
}

const BLANK_ROWS = 10;

/** The names of those going, with a line to sign, for places with no signal. */
export default function SignInSheet({ group, event, waiver, doorCode, people }: SheetProps) {
    const rows = people.flatMap((person) => [
        { name: person.name, accepted: person.accepted },
        // A guest has no account, so nothing was accepted for them on the site.
        ...person.guests.map((guest) => ({ name: t('print.guestOf', { guest, name: person.name }), accepted: null })),
    ]);
    const cell = 'border border-neutral-500 px-2 py-2 text-left';

    return (
        <main className="min-h-screen bg-white p-8 text-black print:p-0">
            <Head title={t('print.sheetTitle', { title: event.title })} />
            <div className="mb-4 flex flex-col gap-2 border-b border-neutral-300 pb-4 text-sm print:hidden">
                <div className="flex gap-4">
                    <button type="button" className="font-medium underline underline-offset-4" onClick={() => window.print()}>
                        {t('print.print')}
                    </button>
                    <Link href={route('groups.events.show', [group.slug, event.uuid])} className="underline underline-offset-4">
                        {t('print.back')}
                    </Link>
                </div>
                <p>{t('print.sheetCare')}</p>
                {doorCode && <p className="font-semibold">{t('print.doorCode', { code: doorCode })}</p>}
            </div>
            <h1 className="text-2xl font-bold break-words">{event.title}</h1>
            <p>{[group.name, event.when, event.place].filter(Boolean).join(' · ')}</p>
            {waiver && (
                <section className="mt-3">
                    <h2 className="font-semibold">{t('event.waiver')}</h2>
                    <p className="text-sm break-words whitespace-pre-line">{waiver}</p>
                </section>
            )}
            <table className="mt-4 w-full border-collapse text-sm">
                <thead>
                    <tr>
                        <th className={cell}>{t('print.name')}</th>
                        {waiver && <th className={cell}>{t('print.accepted')}</th>}
                        <th className={`${cell} w-2/5`}>{t('print.signature')}</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => (
                        <tr key={index} className="break-inside-avoid">
                            <td className={cell}>{row.name}</td>
                            {waiver && <td className={cell}>{row.accepted === null ? '' : t(row.accepted ? 'print.yes' : 'print.no')}</td>}
                            <td className={cell} />
                        </tr>
                    ))}
                    {Array.from({ length: BLANK_ROWS }, (_, index) => (
                        <tr key={`blank-${index}`} className="h-10 break-inside-avoid">
                            <td className={cell} />
                            {waiver && <td className={cell} />}
                            <td className={cell} />
                        </tr>
                    ))}
                </tbody>
            </table>
        </main>
    );
}
