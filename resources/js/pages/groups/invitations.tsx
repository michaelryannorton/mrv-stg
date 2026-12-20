import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { GroupFrame } from '@/components/groups/group-frame';
import { QrCode } from '@/components/groups/qr-code';
import InputError from '@/components/input-error';
import { Panel } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

interface Invitation {
    id: number;
    kind: 'email' | 'code';
    email: string | null;
    role: string;
    uses: number;
    maxUses: number;
    expires: string;
    state: 'open' | 'used' | 'expired' | 'revoked';
    issuedBy: string | null;
    joined: string[];
}

interface Props {
    group: { name: string; slug: string; url: string };
    roles: Record<string, string>;
    canMakeCodes: boolean;
    canBulk: boolean;
    followUps: boolean;
    bulkResult: { sent: number; members: number; waiting: number; failed: number } | null;
    newCode: { code: string; url: string; codeUrl: string } | null;
    invitations: Invitation[];
}

function Copy({ text, label }: { text: string; label: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <Button type="button" variant="outline" size="sm" onClick={() => navigator.clipboard?.writeText(text).then(() => setCopied(true))}>
            {copied ? t('invite.copied') : label}
        </Button>
    );
}

export default function Invitations({ group, roles, canMakeCodes, canBulk, followUps, bulkResult, newCode, invitations }: Props) {
    const [withdrawing, setWithdrawing] = useState<Invitation | null>(null);
    const byEmail = useForm({ kind: 'email', email: '', role: 'member' });
    const byCode = useForm({ kind: 'code', uses: 1, days: '7', role: 'member' });
    const byList = useForm({ emails: '', role: 'member' });
    const choosesRole = Object.keys(roles).length > 1;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('invite.breadcrumb'), href: `/groups/${group.slug}/invitations` },
    ];

    const send: FormEventHandler = (e) => {
        e.preventDefault();
        byEmail.post(route('groups.invitations.store', group.slug), { preserveScroll: true, onSuccess: () => byEmail.reset('email') });
    };

    const make: FormEventHandler = (e) => {
        e.preventDefault();
        byCode.post(route('groups.invitations.store', group.slug), { preserveScroll: true });
    };

    const sendList: FormEventHandler = (e) => {
        e.preventDefault();
        byList.post(route('groups.invitations.bulk', group.slug), { preserveScroll: true, onSuccess: () => byList.reset('emails') });
    };

    const rolePicker = (id: string, value: string, onChange: (value: string) => void) =>
        choosesRole && (
            <div className="grid gap-2">
                <Label htmlFor={id}>{t('invite.role')}</Label>
                <Select value={value} onValueChange={onChange}>
                    <SelectTrigger id={id}>
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        {Object.entries(roles).map(([key, label]) => (
                            <SelectItem key={key} value={key}>
                                {label}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>
        );

    const message = newCode ? t('invite.message', { group: group.name, link: newCode.url }) : '';

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('invite.pageTitle', { group: group.name })} />
            <GroupFrame current="manage" above={<Flash />}>
                <Panel title={t('group.invite')}>
                    <div className="flex flex-col gap-4">
                        {newCode && (
                            <section className="border-foreground/40 flex flex-col gap-3 rounded-lg border p-4">
                                <h2 className="font-medium">{t('invite.newCode')}</h2>
                                <p className="font-mono text-2xl tracking-widest">{newCode.code}</p>
                                <p className="text-sm break-all">{newCode.url}</p>
                                <QrCode address={newCode.url} label={t('invite.codeLabel')} filename={`${group.slug}-invitation`} />
                                <p className="text-muted-foreground text-sm">{t('invite.copyNow', { address: newCode.codeUrl })}</p>
                                <div className="flex flex-wrap gap-2">
                                    <Copy text={message} label={t('invite.copyMessage')} />
                                    <Copy text={newCode.code} label={t('invite.copyCode')} />
                                </div>
                            </section>
                        )}

                        {!canMakeCodes && <p className="text-muted-foreground text-sm">{t('invite.memberNote')}</p>}
                        {followUps && <p className="text-muted-foreground text-sm">{t('invite.followUpNote')}</p>}

                        <div className="grid gap-6 md:grid-cols-2">
                            {canMakeCodes && (
                                <form onSubmit={make} className="flex flex-col gap-3">
                                    <h2 className="text-lg font-medium">{t('invite.makeCode')}</h2>
                                    <p className="text-muted-foreground text-sm">{t('invite.makeCodeNote')}</p>
                                    <div className="grid gap-2">
                                        <Label htmlFor="uses">{t('invite.uses')}</Label>
                                        <Input
                                            id="uses"
                                            type="number"
                                            min={1}
                                            max={50}
                                            value={byCode.data.uses}
                                            onChange={(e) => byCode.setData('uses', Number(e.target.value))}
                                        />
                                        <InputError message={byCode.errors.uses} />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label htmlFor="days">{t('invite.days')}</Label>
                                        <Select value={byCode.data.days} onValueChange={(value) => byCode.setData('days', value)}>
                                            <SelectTrigger id="days">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="1">{t('invite.days.1')}</SelectItem>
                                                <SelectItem value="7">{t('invite.days.7')}</SelectItem>
                                                <SelectItem value="14">{t('invite.days.14')}</SelectItem>
                                                <SelectItem value="30">{t('invite.days.30')}</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    {rolePicker('code-role', byCode.data.role, (value) => byCode.setData('role', value))}
                                    <div>
                                        <Button type="submit" disabled={byCode.processing}>
                                            {t('invite.makeCodeButton')}
                                        </Button>
                                    </div>
                                </form>
                            )}

                            <form onSubmit={send} className="flex flex-col gap-3">
                                <h2 className="text-lg font-medium">{t('invite.sendEmail')}</h2>
                                <p className="text-muted-foreground text-sm">{t('invite.sendEmailNote')}</p>
                                <div className="grid gap-2">
                                    <Label htmlFor="email">{t('invite.theirEmail')}</Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        required
                                        value={byEmail.data.email}
                                        onChange={(e) => byEmail.setData('email', e.target.value)}
                                    />
                                    <InputError message={byEmail.errors.email} />
                                </div>
                                {rolePicker('email-role', byEmail.data.role, (value) => byEmail.setData('role', value))}
                                <div>
                                    <Button type="submit" disabled={byEmail.processing}>
                                        {t('invite.sendButton')}
                                    </Button>
                                </div>
                            </form>
                        </div>

                        {canBulk && (
                            <form onSubmit={sendList} className="flex flex-col gap-3">
                                <h2 className="text-lg font-medium">{t('invite.bulkTitle')}</h2>
                                <p className="text-muted-foreground text-sm">{t('invite.bulkNote')}</p>
                                <div className="grid gap-2">
                                    <Label htmlFor="emails">{t('invite.bulkEmails')}</Label>
                                    <textarea
                                        id="emails"
                                        rows={5}
                                        maxLength={5000}
                                        required
                                        className="border-input bg-background rounded-md border px-3 py-2 text-sm"
                                        value={byList.data.emails}
                                        onChange={(e) => byList.setData('emails', e.target.value)}
                                    />
                                    <InputError message={byList.errors.emails} />
                                </div>
                                {rolePicker('list-role', byList.data.role, (value) => byList.setData('role', value))}
                                <div>
                                    <Button type="submit" disabled={byList.processing}>
                                        {t('invite.bulkButton')}
                                    </Button>
                                </div>
                                {bulkResult && <p className="text-sm">{t('invite.bulkResult', { ...bulkResult })}</p>}
                            </form>
                        )}

                        {canMakeCodes && (
                            <section className="flex flex-col gap-2">
                                <h2 className="text-lg font-medium">{t('invite.posterTitle')}</h2>
                                <p className="text-muted-foreground text-sm">{t('invite.posterNote')}</p>
                                <QrCode address={group.url} label={t('invite.posterLabel', { group: group.name })} filename={group.slug} />
                            </section>
                        )}

                        <section className="flex flex-col gap-2">
                            <h2 className="text-lg font-medium">{t('invite.soFar')}</h2>
                            {invitations.length === 0 ? (
                                <p className="text-muted-foreground text-sm">{t('invite.none')}</p>
                            ) : (
                                <ul className="border-sidebar-border/70 divide-sidebar-border/50 divide-y rounded-md border text-sm">
                                    {invitations.map((invitation) => (
                                        <li key={invitation.id} className="flex flex-wrap items-start justify-between gap-2 px-3 py-2">
                                            <div>
                                                <div className="font-medium">{invitation.email ?? t('invite.code')}</div>
                                                <div className="text-muted-foreground text-xs">
                                                    {[
                                                        invitation.role,
                                                        t('invite.used', { uses: invitation.uses, max: invitation.maxUses }),
                                                        t('invite.expires', { date: invitation.expires }),
                                                        invitation.issuedBy && t('invite.from', { name: invitation.issuedBy }),
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · ')}
                                                </div>
                                                {invitation.joined.length > 0 && (
                                                    <div className="text-xs">{t('invite.joined', { names: invitation.joined.join(', ') })}</div>
                                                )}
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <Badge variant={invitation.state === 'open' ? 'default' : 'secondary'}>
                                                    {t(`invite.state.${invitation.state}`)}
                                                </Badge>
                                                {invitation.state === 'open' && (
                                                    <Button variant="ghost" size="sm" onClick={() => setWithdrawing(invitation)}>
                                                        {t('invite.withdraw')}
                                                    </Button>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>
                </Panel>
            </GroupFrame>

            <ConfirmDialog
                open={withdrawing !== null}
                title={t('invite.withdrawTitle')}
                description={t('invite.withdrawWarning')}
                confirmLabel={t('invite.withdraw')}
                destructive
                onCancel={() => setWithdrawing(null)}
                onConfirm={() => {
                    if (withdrawing) {
                        router.delete(route('groups.invitations.destroy', [group.slug, withdrawing.id]), { preserveScroll: true });
                    }
                    setWithdrawing(null);
                }}
            />
        </MemberLayout>
    );
}
