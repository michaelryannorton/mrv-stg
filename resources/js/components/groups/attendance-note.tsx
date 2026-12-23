import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

export interface AttendanceNoteData {
    people: { id: number; name: string; came: boolean }[];
    until: string;
}

/** Asked of those who run an event once it is over: who came. */
export function AttendanceNote({ at, note }: { at: string[]; note: AttendanceNoteData }) {
    const [came, setCame] = useState<number[]>(note.people.filter((person) => person.came).map((person) => person.id));
    const [others, setOthers] = useState('');
    const [sending, setSending] = useState(false);

    const all = came.length === note.people.length;
    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        setSending(true);
        router.post(
            route('groups.events.attendance-note', at),
            { came, others: others === '' ? null : others },
            { preserveScroll: true, onFinish: () => setSending(false) },
        );
    };

    return (
        <Panel title={t('attendanceNote.title')}>
            <form onSubmit={submit} className="flex flex-col gap-3">
                <p className="text-muted-foreground text-sm">{t('attendanceNote.intro', { date: note.until })}</p>
                {note.people.length > 0 && (
                    <>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="w-fit"
                            onClick={() => setCame(all ? [] : note.people.map((person) => person.id))}
                        >
                            {all ? t('attendanceNote.none') : t('attendanceNote.everyone')}
                        </Button>
                        <ul className="flex flex-col gap-2">
                            {note.people.map((person) => (
                                <li key={person.id}>
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={came.includes(person.id)}
                                            onCheckedChange={(on) =>
                                                setCame(on === true ? [...came, person.id] : came.filter((id) => id !== person.id))
                                            }
                                        />
                                        {person.name}
                                    </label>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
                <div className="grid max-w-xs gap-1">
                    <Label htmlFor="attendance-others">{t('attendanceNote.others')}</Label>
                    <Input
                        id="attendance-others"
                        type="number"
                        inputMode="numeric"
                        min={0}
                        max={1000}
                        value={others}
                        onChange={(e) => setOthers(e.target.value)}
                    />
                </div>
                <div className="flex gap-2">
                    <Button type="submit" size="sm" disabled={sending}>
                        {t('attendanceNote.send')}
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={sending}
                        onClick={() => router.post(route('groups.events.attendance-note.later', at), {}, { preserveScroll: true })}
                    >
                        {t('attendanceNote.later')}
                    </Button>
                </div>
            </form>
        </Panel>
    );
}
