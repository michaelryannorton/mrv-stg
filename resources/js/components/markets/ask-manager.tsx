import { ConfirmButton } from '@/components/confirm-button';
import { Panel } from '@/components/layout/panel';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export interface ManagerReminders {
    /** Whether the market is on the public page: a manager is asked only about details visitors can see. */
    shown: boolean;
    people: { id: number; name: string; asked: string | null; answered: string | null; recent: boolean }[];
}

/** For administrators: email one of a market's managers to ask whether its details are still current. */
export function AskManager({ marketId, reminders }: { marketId: number; reminders: ManagerReminders }) {
    const [sending, setSending] = useState(false);

    const send = (user: number, again: boolean) =>
        router.post(
            route('markets.manage.remind', marketId),
            { user, again },
            { preserveScroll: true, preserveState: true, onStart: () => setSending(true), onFinish: () => setSending(false) },
        );

    return (
        <Panel
            title="Ask a manager to check the details"
            description="Sends the “Are the details still current?” email now. It has one button, which opens this market on their own screen."
        >
            {reminders.people.length === 0 ? (
                <p className="text-sm">
                    Nobody can be asked. The market has no manager, or their account is suspended or no longer has the Market manager role. Managers
                    are assigned under Users.
                </p>
            ) : !reminders.shown ? (
                <p className="text-sm">This market is not on the page, so its managers are not asked about it.</p>
            ) : (
                <ul className="flex flex-col gap-3">
                    {reminders.people.map((person) => (
                        <li key={person.id} className="flex flex-col gap-2 text-sm sm:flex-row sm:items-center sm:justify-between">
                            <span className="min-w-0">
                                <strong className="break-words">{person.name}</strong>
                                <span className="text-muted-foreground block">
                                    {person.asked === null
                                        ? 'Not asked yet.'
                                        : person.answered === null
                                          ? `Asked ${person.asked}. No answer yet.`
                                          : `Asked ${person.asked}. Confirmed ${person.answered}.`}
                                </span>
                            </span>
                            <ConfirmButton
                                title={person.recent ? `Ask ${person.name} again?` : `Ask ${person.name}?`}
                                description={
                                    person.recent
                                        ? `${person.name} was already asked on ${person.asked}, less than a month ago. The email is sent as soon as you confirm.`
                                        : 'The email is sent as soon as you confirm.'
                                }
                                confirmLabel={person.recent ? 'Send again' : 'Send the email'}
                                destructive={false}
                                variant="outline"
                                size="sm"
                                className="self-start"
                                disabled={sending}
                                aria-label={person.recent ? `Send again to ${person.name}` : `Ask ${person.name}`}
                                onConfirm={() => send(person.id, person.recent)}
                            >
                                {person.recent ? 'Send again' : 'Ask'}
                            </ConfirmButton>
                        </li>
                    ))}
                </ul>
            )}
        </Panel>
    );
}
