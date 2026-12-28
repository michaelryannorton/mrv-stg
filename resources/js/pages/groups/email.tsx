import { EmailChoice } from '@/components/groups/email-choice';
import { JoinLayout } from '@/components/groups/join-layout';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { t } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { useForm, usePage } from '@inertiajs/react';

interface EmailProps {
    group: string;
    level: string;
    announcements: boolean;
    newEvents: boolean;
    replies: boolean;
    emailsOff: string[];
    everyGroupOff: boolean;
    action: string;
}

/** Reached from the link in a message, without signing in. */
export default function EventEmail({ group, level, announcements, newEvents, replies, emailsOff, everyGroupOff, action }: EmailProps) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ level, announcements, new_events: newEvents, replies, every_group_off: everyGroupOff });

    return (
        <JoinLayout title={t('email.pageTitle')} description={t('email.pageIntro', { group })}>
            <p role="status" className={flash?.success ? 'text-center text-sm' : 'sr-only'}>
                {flash?.success}
            </p>
            <form
                onSubmit={(submitted) => {
                    submitted.preventDefault();
                    form.post(action, { preserveScroll: true });
                }}
                className="flex flex-col gap-4"
            >
                <EmailChoice
                    value={form.data.level}
                    announcements={form.data.announcements}
                    onChange={(chosen) => form.setData('level', chosen)}
                    onAnnouncements={(on) => form.setData('announcements', on)}
                    newEvents={form.data.new_events}
                    replies={form.data.replies}
                    off={emailsOff}
                    onNewEvents={(on) => form.setData('new_events', on)}
                    onReplies={(on) => form.setData('replies', on)}
                />
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox checked={form.data.every_group_off} onCheckedChange={(on) => form.setData('every_group_off', on === true)} />
                    {t('email.everyGroupOff')}
                </label>
                <Button type="submit" disabled={form.processing}>
                    {t('common.save')}
                </Button>
            </form>
        </JoinLayout>
    );
}
