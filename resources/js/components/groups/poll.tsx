import { Button } from '@/components/ui/button';
import { plural, t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/react';
import { useState } from 'react';

export interface PollData {
    multiple: boolean;
    ended: boolean;
    voters: number;
    mine: number[];
    canVote: boolean;
    canEnd: boolean;
    options: { id: number; label: string; votes: number; scheduleUrl: string | null }[];
}

/** A topic's poll: the choices with their totals, and for a member, the vote. */
export function Poll({ poll, group, topic }: { poll: PollData; group: string; topic: string }) {
    const [chosen, setChosen] = useState<number[]>(poll.mine);
    const options = { preserveScroll: true };
    const vote = (ids: number[]) => router.put(route('groups.topics.vote', [group, topic]), { options: ids }, options);
    const toggle = (id: number, on: boolean) => {
        if (!poll.multiple) {
            setChosen([id]);
        } else {
            setChosen(on ? [...chosen, id] : chosen.filter((one) => one !== id));
        }
    };

    return (
        <fieldset className="flex flex-col gap-3">
            <legend className="text-sm font-medium">{t(poll.multiple ? 'poll.pickAny' : 'poll.pickOne')}</legend>
            <ul className="flex flex-col gap-2">
                {poll.options.map((option) => (
                    <li key={option.id} className="flex flex-col gap-1 text-sm">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <label className="flex min-h-8 items-center gap-2 break-words">
                                {poll.canVote && (
                                    <input
                                        type={poll.multiple ? 'checkbox' : 'radio'}
                                        name={`poll-${topic}`}
                                        className="accent-primary size-4 shrink-0"
                                        checked={chosen.includes(option.id)}
                                        onChange={(e) => toggle(option.id, e.target.checked)}
                                    />
                                )}
                                {option.label}
                            </label>
                            <span className="text-muted-foreground text-xs">{plural('poll.votes', option.votes)}</span>
                        </div>
                        <div aria-hidden="true" className="bg-muted h-1.5 rounded-full">
                            <div
                                className="bg-primary h-1.5 rounded-full"
                                style={{ width: `${poll.voters === 0 ? 0 : Math.round((option.votes / poll.voters) * 100)}%` }}
                            />
                        </div>
                        {option.scheduleUrl && (
                            <Link href={option.scheduleUrl} className="self-start text-xs underline underline-offset-4">
                                {t('poll.schedule')}
                                <span className="sr-only"> {option.label}</span>
                            </Link>
                        )}
                    </li>
                ))}
            </ul>
            <p className="text-muted-foreground text-xs">
                {[plural('poll.voters', poll.voters), poll.ended ? t('poll.ended') : null, t('poll.private')].filter(Boolean).join(' · ')}
            </p>
            <div className="flex flex-wrap gap-2">
                {poll.canVote && (
                    <Button type="button" size="sm" disabled={chosen.length === 0} onClick={() => vote(chosen)}>
                        {t('poll.save')}
                    </Button>
                )}
                {poll.canVote && poll.mine.length > 0 && (
                    <Button type="button" variant="outline" size="sm" onClick={() => vote([])}>
                        {t('poll.withdraw')}
                    </Button>
                )}
                {poll.canEnd && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => router.put(route('groups.topics.poll', [group, topic]), { ended: !poll.ended }, options)}
                    >
                        {t(poll.ended ? 'poll.reopen' : 'poll.end')}
                    </Button>
                )}
            </div>
        </fieldset>
    );
}
