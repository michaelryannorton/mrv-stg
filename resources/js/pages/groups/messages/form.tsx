import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import MemberLayout from '@/layouts/member-layout';
import { plural, t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

interface MessageFormProps {
    group: { name: string; slug: string };
    event: { uuid: string; title: string } | null;
    recipients: number;
    mayPutOff: boolean;
    putOff: { from: string; to: string };
    copy: { subject: string; body: string } | null;
    followUp?: boolean;
}

export default function MessageForm({ group, event, recipients, mayPutOff, putOff, copy, followUp = false }: MessageFormProps) {
    const form = useForm({ subject: copy?.subject ?? '', body: copy?.body ?? '', send_at: '' });
    const [later, setLater] = useState(false);
    const [asking, setAsking] = useState(false);
    const title = event ? t('message.eventTitle', { title: event.title }) : t('message.announceTitle', { group: group.name });
    const back = event ? route('groups.events.show', [group.slug, event.uuid]) : route('groups.show', group.slug);
    const action =
        event && followUp
            ? route('groups.events.follow-up.store', [group.slug, event.uuid])
            : event
              ? route('groups.events.messages.store', [group.slug, event.uuid])
              : route('groups.messages.store', group.slug);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: event ? t('message.writeEvent') : t('message.write'), href: '#' },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <PageBody className="gap-4 md:gap-5">
                <Flash />
                {copy && !followUp && (
                    <p role="status" className="text-muted-foreground text-sm">
                        {t('message.copied')}
                    </p>
                )}
                <PageHeader title={title} facts={t(followUp ? 'message.followUpNote' : event ? 'message.eventNote' : 'message.announceNote')} />
                <form
                    onSubmit={(submitted) => {
                        submitted.preventDefault();
                        setAsking(true);
                    }}
                    className="flex flex-col gap-4"
                >
                    <FormSection title={t('message.yours')}>
                        <div className="grid gap-2">
                            <Label htmlFor="message-subject">{t('message.subject')}</Label>
                            <Input
                                id="message-subject"
                                required
                                maxLength={150}
                                value={form.data.subject}
                                onChange={(e) => form.setData('subject', e.target.value)}
                            />
                            <InputError message={form.errors.subject} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="message-body">{t('message.body')}</Label>
                            <textarea
                                id="message-body"
                                required
                                rows={8}
                                maxLength={2000}
                                aria-describedby="message-body-help"
                                className="border-input bg-card rounded-md border px-3 py-2 text-sm"
                                value={form.data.body}
                                onChange={(e) => form.setData('body', e.target.value)}
                            />
                            <p id="message-body-help" className="text-muted-foreground text-xs">
                                {t('message.plain')}
                            </p>
                            <InputError message={form.errors.body} />
                        </div>
                        {mayPutOff && (
                            <div className="grid gap-2">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={later}
                                        onCheckedChange={(on) => {
                                            setLater(on === true);
                                            if (on !== true) {
                                                form.setData('send_at', '');
                                            }
                                        }}
                                    />
                                    {t('message.later')}
                                </label>
                                {later && (
                                    <>
                                        <Label htmlFor="message-send-at">{t('message.laterAt')}</Label>
                                        <Input
                                            id="message-send-at"
                                            type="datetime-local"
                                            required
                                            min={putOff.from}
                                            max={putOff.to}
                                            aria-describedby="message-send-at-help"
                                            className="max-w-xs"
                                            value={form.data.send_at}
                                            onChange={(e) => form.setData('send_at', e.target.value)}
                                        />
                                        <p id="message-send-at-help" className="text-muted-foreground text-xs">
                                            {t('message.laterHelp')}
                                        </p>
                                        <InputError message={form.errors.send_at} />
                                    </>
                                )}
                            </div>
                        )}
                    </FormSection>
                    <SaveBar note={plural('message.recipients', recipients)}>
                        <Button variant="outline" asChild>
                            <Link href={back}>{t('common.cancel')}</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {later ? t('message.schedule') : t('message.send')}
                        </Button>
                    </SaveBar>
                </form>
            </PageBody>

            <ConfirmDialog
                open={asking}
                title={later ? t('message.scheduleTitle') : t('message.sendTitle')}
                description={later ? t('message.scheduleWarning', { when: form.data.send_at.replace('T', ' ') }) : t('message.sendWarning')}
                confirmLabel={later ? t('message.schedule') : t('message.send')}
                onCancel={() => setAsking(false)}
                onConfirm={() => {
                    setAsking(false);
                    form.post(action);
                }}
            />
        </MemberLayout>
    );
}
