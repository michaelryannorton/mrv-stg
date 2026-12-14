import { JoinLayout } from '@/components/groups/join-layout';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { t } from '@/lib/i18n';
import { type SharedData } from '@/types';
import { useForm, usePage } from '@inertiajs/react';

/** Reached from the link in a message to a person who is not in the group that wrote, without signing in. */
export default function EventEmailAll({ off, action }: { off: boolean; action: string }) {
    const { flash } = usePage<SharedData>().props;
    const form = useForm({ off });

    return (
        <JoinLayout title={t('email.allTitle')} description={t('email.allIntro')}>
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
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox checked={form.data.off} onCheckedChange={(on) => form.setData('off', on === true)} />
                    {t('email.everyGroupOff')}
                </label>
                <Button type="submit" disabled={form.processing}>
                    {t('common.save')}
                </Button>
            </form>
        </JoinLayout>
    );
}
