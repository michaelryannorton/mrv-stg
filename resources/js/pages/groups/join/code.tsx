import { JoinLayout } from '@/components/groups/join-layout';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

export default function EnterCode() {
    const form = useForm({ code: '' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.join.lookup'));
    };

    return (
        <JoinLayout title={t('join.codeTitle')} description={t('join.codeIntro')}>
            <form onSubmit={submit} className="grid gap-4">
                <div className="grid gap-2">
                    <Label htmlFor="code">{t('join.codeLabel')}</Label>
                    <Input
                        id="code"
                        value={form.data.code}
                        onChange={(e) => form.setData('code', e.target.value)}
                        autoCapitalize="characters"
                        autoComplete="off"
                        spellCheck={false}
                        placeholder="ABCD-2345"
                        required
                        autoFocus
                    />
                    <InputError message={form.errors.code} />
                </div>
                <Button type="submit" disabled={form.processing}>
                    {t('common.continue')}
                </Button>
            </form>
        </JoinLayout>
    );
}
