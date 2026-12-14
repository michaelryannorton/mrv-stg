import { JoinLayout } from '@/components/groups/join-layout';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function ConfirmJoin({ token, email, group, paused }: { token: string; email: string; group: string; paused: boolean }) {
    const form = useForm({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.join.confirm.store', token));
    };

    return (
        <JoinLayout title={t('join.title', { group })} description={t('join.confirmIntro', { email })}>
            {paused ? (
                <p className="text-muted-foreground text-center text-sm">{t('join.paused')}</p>
            ) : (
                <form onSubmit={submit} className="grid">
                    <Button type="submit" disabled={form.processing}>
                        {t('join.confirmButton')}
                    </Button>
                </form>
            )}
        </JoinLayout>
    );
}
