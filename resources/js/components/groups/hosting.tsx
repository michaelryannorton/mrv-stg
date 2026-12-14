import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';

export interface MyPart {
    id: number;
    role: 'host' | 'helper';
    status: 'invited' | 'accepted';
}

export interface Staff {
    rows: { id: number; name: string; role: 'host' | 'helper'; status: 'invited' | 'accepted'; everyDate: boolean }[];
    members: { id: number; name: string }[];
}

const SELECT = 'border-input bg-background h-9 rounded-md border px-3 text-sm';

/** A request to host, or the person's own part with a way out of it. */
export function MyHosting({ group, uuid, part }: { group: string; uuid: string; part: MyPart }) {
    const at = [group, uuid];
    const answer = (accept: boolean) => router.post(route('groups.events.hosts.respond', at), { accept }, { preserveScroll: true });

    return (
        <section className="border-sidebar-border/70 flex flex-wrap items-center gap-3 rounded-lg border p-4">
            <p className="text-sm">{part.status === 'invited' ? t('host.invited') : part.role === 'host' ? t('host.youHost') : t('host.youHelp')}</p>
            {part.status === 'invited' ? (
                <div className="flex gap-2">
                    <Button size="sm" onClick={() => answer(true)}>
                        {t('host.accept')}
                    </Button>
                    <Button size="sm" variant="outline" onClick={() => answer(false)}>
                        {t('host.decline')}
                    </Button>
                </div>
            ) : (
                <Button
                    size="sm"
                    variant="outline"
                    onClick={() => router.delete(route('groups.events.hosts.destroy', [...at, part.id]), { preserveScroll: true })}
                >
                    {t('host.stepDown')}
                </Button>
            )}
        </section>
    );
}

/** For the group's leaders: who hosts and who helps, and asking someone else. */
export function HostManager({ group, uuid, staff, repeating }: { group: string; uuid: string; staff: Staff; repeating: boolean }) {
    const at = [group, uuid];
    const form = useForm<{ membership: string; role: string; every_date: boolean }>({ membership: '', role: 'host', every_date: false });

    return (
        <section className="flex flex-col gap-3">
            <h2 className="text-lg font-medium">{t('host.title')}</h2>
            <p className="text-muted-foreground text-sm">{t('host.about')}</p>
            {staff.rows.length > 0 && (
                <ul className="flex flex-col gap-1 text-sm">
                    {staff.rows.map((row) => (
                        <li key={row.id} className="flex flex-wrap items-center justify-between gap-3">
                            <span>
                                {row.name}
                                <span className="text-muted-foreground">
                                    {' · '}
                                    {row.role === 'host' ? t('host.hostRole') : t('host.helperRole')}
                                    {row.everyDate && ` · ${t('host.everyDate')}`}
                                    {row.status === 'invited' && ` · ${t('host.notYet')}`}
                                </span>
                            </span>
                            <button
                                type="button"
                                className="text-muted-foreground text-xs underline underline-offset-4"
                                onClick={() => router.delete(route('groups.events.hosts.destroy', [...at, row.id]), { preserveScroll: true })}
                            >
                                {t('common.remove')}
                                <span className="sr-only"> {row.name}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
            <form
                className="flex flex-wrap items-end gap-3"
                onSubmit={(submit) => {
                    submit.preventDefault();
                    form.post(route('groups.events.hosts.store', at), { preserveScroll: true, onSuccess: () => form.reset() });
                }}
            >
                <div className="flex flex-col gap-1">
                    <Label htmlFor="host-member">{t('host.person')}</Label>
                    <select
                        id="host-member"
                        required
                        className={SELECT}
                        value={form.data.membership}
                        onChange={(change) => form.setData('membership', change.target.value)}
                    >
                        <option value="">{t('host.choose')}</option>
                        {staff.members.map((member) => (
                            <option key={member.id} value={member.id}>
                                {member.name}
                            </option>
                        ))}
                    </select>
                </div>
                <div className="flex flex-col gap-1">
                    <Label htmlFor="host-role">{t('host.role')}</Label>
                    <select id="host-role" className={SELECT} value={form.data.role} onChange={(change) => form.setData('role', change.target.value)}>
                        <option value="host">{t('host.hostRole')}</option>
                        <option value="helper">{t('host.helperRole')}</option>
                    </select>
                </div>
                {repeating && (
                    <label className="flex h-9 items-center gap-2 text-sm">
                        <Checkbox checked={form.data.every_date} onCheckedChange={(on) => form.setData('every_date', on === true)} />
                        {t('host.forEvery')}
                    </label>
                )}
                <Button type="submit" size="sm" disabled={form.processing}>
                    {t('host.add')}
                </Button>
            </form>
        </section>
    );
}
