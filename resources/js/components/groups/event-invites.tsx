import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { t } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export interface Invites {
    rows: { id: number; name: string; everyDate: boolean; removable: boolean }[];
    members: { id: number; name: string }[];
    canAskToEveryDate: boolean;
}

/** Who has been asked to an event, and asking more members. */
export function EventInvites({ group, uuid, invites, inviteOnly }: { group: string; uuid: string; invites: Invites; inviteOnly: boolean }) {
    const [picked, setPicked] = useState<number[]>([]);
    const [every, setEvery] = useState(false);
    const options = { preserveScroll: true, preserveState: true };

    const send = () =>
        router.post(
            route('groups.events.invites.store', [group, uuid]),
            { members: picked, every_date: every },
            {
                ...options,
                onSuccess: () => setPicked([]),
            },
        );

    return (
        <details className="border-sidebar-border/70 rounded-lg border p-3" open={inviteOnly && invites.rows.length === 0}>
            <summary className="cursor-pointer text-sm font-medium">{t('invited.title', { count: invites.rows.length })}</summary>
            <div className="mt-3 flex flex-col gap-3">
                {invites.rows.length > 0 && (
                    <ul className="flex flex-col gap-1 text-sm">
                        {invites.rows.map((row) => (
                            <li key={row.id} className="flex items-center justify-between gap-3">
                                <span>
                                    {row.name}
                                    {row.everyDate && <span className="text-muted-foreground"> · {t('host.everyDate')}</span>}
                                </span>
                                {row.removable && (
                                    <button
                                        type="button"
                                        className="text-muted-foreground text-xs underline underline-offset-4"
                                        onClick={() => router.delete(route('groups.events.invites.destroy', [group, uuid, row.id]), options)}
                                    >
                                        {t('common.remove')}
                                        <span className="sr-only"> {row.name}</span>
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {inviteOnly && <p className="text-muted-foreground text-sm">{t('invited.removeNote')}</p>}
                {invites.members.length === 0 ? (
                    <p className="text-muted-foreground text-sm">{t('invited.nobodyLeft')}</p>
                ) : (
                    <fieldset className="flex flex-col gap-2">
                        <legend className="mb-2 text-sm font-medium">{t('invited.choose')}</legend>
                        <div className="flex max-h-56 flex-col gap-2 overflow-y-auto">
                            {invites.members.map((member) => (
                                <label key={member.id} className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={picked.includes(member.id)}
                                        onCheckedChange={(on) =>
                                            setPicked(on === true ? [...picked, member.id] : picked.filter((id) => id !== member.id))
                                        }
                                    />
                                    {member.name}
                                </label>
                            ))}
                        </div>
                        {invites.canAskToEveryDate && (
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox checked={every} onCheckedChange={(on) => setEvery(on === true)} />
                                {t('host.everyDate')}
                            </label>
                        )}
                        <div>
                            <Button type="button" size="sm" disabled={picked.length === 0} onClick={send}>
                                {t('invited.send')}
                            </Button>
                        </div>
                    </fieldset>
                )}
            </div>
        </details>
    );
}
