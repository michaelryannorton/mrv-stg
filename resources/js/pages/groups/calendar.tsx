import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel, Row, RowList } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

interface CalendarProps {
    on: boolean;
    mine: string | null;
    groups: { name: string; url: string }[];
}

function Feed({ id, title, help, url }: { id: string; title: string; help?: string; url: string }) {
    const [copied, setCopied] = useState(false);

    return (
        <div className="flex flex-col gap-2">
            <Label htmlFor={id}>{title}</Label>
            {help && <p className="text-muted-foreground text-sm">{help}</p>}
            <Input id={id} readOnly value={url} onFocus={(focus) => focus.target.select()} />
            <div className="flex flex-wrap items-center gap-3">
                <Button type="button" variant="outline" size="sm" onClick={() => navigator.clipboard?.writeText(url).then(() => setCopied(true))}>
                    {copied ? t('calendar.copied') : t('calendar.copy')}
                    <span className="sr-only"> {title}</span>
                </Button>
                {/* The webcal form opens a calendar app straight away, where the device has one. */}
                <a href={url.replace(/^https?:/, 'webcal:')} className="text-sm underline underline-offset-4">
                    {t('calendar.subscribe')}
                    <span className="sr-only"> {title}</span>
                </a>
            </div>
        </div>
    );
}

export default function Calendar({ on, mine, groups }: CalendarProps) {
    const [asking, setAsking] = useState<'renew' | 'off' | null>(null);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: t('calendar.title'), href: '/groups/calendar' },
    ];
    const make = () => router.post(route('groups.calendar.store'), {}, { preserveScroll: true });

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('calendar.title')} />
            <PageBody>
                <Flash />
                <PageHeader title={t('calendar.title')} facts={t('calendar.about')} />

                <Panel title={t('calendar.addresses')} description={t('calendar.private')}>
                    {!on && <Button onClick={make}>{t('calendar.create')}</Button>}
                    {on && mine && (
                        <div className="divide-border flex flex-col divide-y">
                            <div className="pb-4">
                                <Feed id="calendar-mine" title={t('calendar.mine')} help={t('calendar.mineHelp')} url={mine} />
                            </div>
                            {groups.map((group, index) => (
                                <div key={group.url} className="py-4 last:pb-0">
                                    <Feed id={`calendar-group-${index}`} title={t('calendar.group', { name: group.name })} url={group.url} />
                                </div>
                            ))}
                        </div>
                    )}
                </Panel>

                {on && mine && (
                    <Panel tone="caution" title={t('calendar.change')}>
                        <RowList>
                            <Row title={t('calendar.renew')} description={t('calendar.renewWarning')}>
                                <Button variant="outline" size="sm" onClick={() => setAsking('renew')}>
                                    {t('calendar.renew')}
                                </Button>
                            </Row>
                            <Row title={t('calendar.off')} description={t('calendar.offWarning')}>
                                <Button variant="outline" size="sm" onClick={() => setAsking('off')}>
                                    {t('calendar.off')}
                                </Button>
                            </Row>
                        </RowList>
                    </Panel>
                )}
            </PageBody>

            <ConfirmDialog
                open={asking === 'renew'}
                title={t('calendar.renewTitle')}
                description={t('calendar.renewWarning')}
                confirmLabel={t('calendar.renew')}
                destructive
                onCancel={() => setAsking(null)}
                onConfirm={() => {
                    setAsking(null);
                    make();
                }}
            />
            <ConfirmDialog
                open={asking === 'off'}
                title={t('calendar.offTitle')}
                description={t('calendar.offWarning')}
                confirmLabel={t('calendar.off')}
                destructive
                onCancel={() => setAsking(null)}
                onConfirm={() => {
                    setAsking(null);
                    router.delete(route('groups.calendar.destroy'), { preserveScroll: true });
                }}
            />
        </MemberLayout>
    );
}
