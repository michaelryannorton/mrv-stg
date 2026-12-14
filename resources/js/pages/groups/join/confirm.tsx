import { JoinLayout } from '@/components/groups/join-layout';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function ConfirmJoin({ token, email, group }: { token: string; email: string; group: string }) {
    const form = useForm({});

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.join.confirm.store', token));
    };

    return (
        <JoinLayout title={t('join.title', { group })} description={t('join.confirmIntro', { email })}>
            <form onSubmit={submit} className="grid">
                <Button type="submit" disabled={form.processing}>
                    {t('join.confirmButton')}
                </Button>
            </form>
        </JoinLayout>
    );
}
