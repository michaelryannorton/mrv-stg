import { Checkbox } from '@/components/ui/checkbox';
import { t, type MessageKey } from '@/lib/i18n';

const PAUSED: Record<string, MessageKey> = {
    new_event: 'email.paused.new_event',
    confirmed: 'email.paused.confirmed',
    reminder: 'email.paused.reminder',
    new_topic: 'email.paused.new_topic',
    reply: 'email.paused.reply',
};

/** What to email about a group's events. The same choices on the group's page and on the page a message links to. */
export function EmailChoice({
    value,
    announcements,
    newEvents,
    replies,
    off,
    onChange,
    onAnnouncements,
    onNewEvents,
    onReplies,
}: {
    value: string;
    announcements: boolean;
    newEvents: boolean;
    replies: boolean;
    /** The kinds of email that the site is not sending to anyone at present. */
    off: string[];
    onChange: (level: string) => void;
    onAnnouncements: (on: boolean) => void;
    onNewEvents: (on: boolean) => void;
    onReplies: (on: boolean) => void;
}) {
    const choices = [
        { level: 'all', label: t('email.all'), help: t('email.allHelp') },
        { level: 'changes', label: t('email.changes'), help: t('email.changesHelp') },
        { level: 'none', label: t('email.none'), help: t('email.noneHelp') },
    ];

    const paused = off.filter((kind) => kind in PAUSED).map((kind) => t(PAUSED[kind]));

    return (
        <div className="flex flex-col gap-3">
            <fieldset className="grid gap-2">
                <legend className="mb-2 text-sm font-medium">{t('email.events')}</legend>
                {choices.map((choice) => (
                    <label key={choice.level} className="flex items-start gap-2 text-sm">
                        <input
                            type="radio"
                            name="event-email"
                            value={choice.level}
                            checked={value === choice.level}
                            onChange={() => onChange(choice.level)}
                            className="-mt-0.5"
                        />
                        <span>
                            <span className="font-medium">{choice.label}</span>
                            <span className="text-muted-foreground block">{choice.help}</span>
                        </span>
                    </label>
                ))}
            </fieldset>
            <label className="flex items-center gap-2 text-sm">
                <Checkbox checked={newEvents} onCheckedChange={(on) => onNewEvents(on === true)} />
                {t('email.newEvents')}
            </label>
            <label className="flex items-center gap-2 text-sm">
                <Checkbox checked={replies} onCheckedChange={(on) => onReplies(on === true)} />
                {t('email.replies')}
            </label>
            <label className="flex items-center gap-2 text-sm">
                <Checkbox checked={announcements} onCheckedChange={(on) => onAnnouncements(on === true)} />
                {t('email.announcements')}
            </label>
            {paused.length > 0 && (
                <div className="border-border bg-muted/50 rounded-md border px-3 py-2 text-sm">
                    <p>{t('email.paused')}</p>
                    <ul className="mt-1 list-disc pl-5">
                        {paused.map((what) => (
                            <li key={what}>{what}</li>
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}
