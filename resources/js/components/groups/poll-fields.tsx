import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { t } from '@/lib/i18n';

const MIN = 2;
const MAX = 10;

export type PollOption = { key: number; label: string; date: string; time: string };
export type PollDraft = { kind: 'none' | 'choice' | 'date'; multiple: boolean; options: PollOption[] };

const option = (key: number): PollOption => ({ key, label: '', date: '', time: '' });

export const NO_POLL: PollDraft = { kind: 'none', multiple: false, options: [option(1), option(2)] };

/** What is sent for a draft: nothing without a poll, and only the fields its kind uses. */
export function pollData(draft: PollDraft) {
    if (draft.kind === 'none') {
        return null;
    }

    return {
        kind: draft.kind,
        multiple: draft.multiple,
        options: draft.options.map((one) => (draft.kind === 'date' ? { date: one.date, time: one.time || null } : { label: one.label })),
    };
}

/** The part of the new-topic form that adds a poll. Dates are offered to a group's topics only. */
export function PollFields({ draft, dates, onChange }: { draft: PollDraft; dates: boolean; onChange: (draft: PollDraft) => void }) {
    const change = (key: number, values: Partial<PollOption>) =>
        onChange({ ...draft, options: draft.options.map((one) => (one.key === key ? { ...one, ...values } : one)) });

    return (
        <div className="flex flex-col gap-3">
            <div className="grid gap-2">
                <Label htmlFor="poll-kind">{t('poll.add')}</Label>
                <Select value={draft.kind} onValueChange={(kind) => onChange({ ...draft, kind: kind as PollDraft['kind'] })}>
                    <SelectTrigger id="poll-kind">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="none">{t('poll.none')}</SelectItem>
                        <SelectItem value="choice">{t('poll.choice')}</SelectItem>
                        {dates && <SelectItem value="date">{t('poll.date')}</SelectItem>}
                    </SelectContent>
                </Select>
            </div>
            {draft.kind !== 'none' && (
                <>
                    <ul className="flex flex-col gap-2">
                        {draft.options.map((one, index) => (
                            <li key={one.key} className="flex flex-wrap items-center gap-2">
                                {draft.kind === 'choice' ? (
                                    <Input
                                        className="min-w-0 flex-1"
                                        aria-label={t('poll.choiceN', { number: index + 1 })}
                                        placeholder={t('poll.choiceN', { number: index + 1 })}
                                        maxLength={100}
                                        required
                                        value={one.label}
                                        onChange={(e) => change(one.key, { label: e.target.value })}
                                    />
                                ) : (
                                    <>
                                        <Input
                                            type="date"
                                            className="w-44"
                                            aria-label={t('poll.dateN', { number: index + 1 })}
                                            required
                                            value={one.date}
                                            onChange={(e) => change(one.key, { date: e.target.value })}
                                        />
                                        <Input
                                            type="time"
                                            className="w-32"
                                            aria-label={t('poll.timeN', { number: index + 1 })}
                                            value={one.time}
                                            onChange={(e) => change(one.key, { time: e.target.value })}
                                        />
                                    </>
                                )}
                                {draft.options.length > MIN && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => onChange({ ...draft, options: draft.options.filter((other) => other.key !== one.key) })}
                                    >
                                        {t('poll.drop')}
                                        <span className="sr-only"> {index + 1}</span>
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                    {draft.options.length < MAX && (
                        <div>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    onChange({ ...draft, options: [...draft.options, option(Math.max(...draft.options.map((o) => o.key)) + 1)] })
                                }
                            >
                                {t(draft.kind === 'date' ? 'poll.addDate' : 'poll.addChoice')}
                            </Button>
                        </div>
                    )}
                    {draft.kind === 'choice' && (
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="poll-multiple"
                                checked={draft.multiple}
                                onCheckedChange={(checked) => onChange({ ...draft, multiple: checked === true })}
                            />
                            <Label htmlFor="poll-multiple">{t('poll.multiple')}</Label>
                        </div>
                    )}
                </>
            )}
        </div>
    );
}
