import { type TextNode } from '@/blocks/rich-text';
import { Acceptance } from '@/components/groups/acceptance';
import { GroupPicture } from '@/components/groups/group-picture';
import { GroupText } from '@/components/groups/group-text';
import { JoinLayout } from '@/components/groups/join-layout';
import { type Picture } from '@/components/groups/types';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface JoinProps {
    state: 'signup' | 'join' | 'sign-in' | 'wrong-account' | 'paused';
    code: string;
    email: string | null;
    inviter: string | null;
    needsTerms: boolean;
    group: { name: string; city: string | null; picture: Picture | null; rules: TextNode[] };
}

export default function JoinGroup({ state, code, email, inviter, needsTerms, group }: JoinProps) {
    const form = useForm({ name: '', email: email ?? '', password: '', password_confirmation: '', adult: false, terms: false });
    const errors = form.errors as Record<string, string | undefined>;
    const setStatement = (key: 'adult' | 'terms', value: boolean) => form.setData((data) => ({ ...data, [key]: value }));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.join.store', code), { onFinish: () => form.reset('password', 'password_confirmation') });
    };

    const field = (name: 'name' | 'email' | 'password' | 'password_confirmation', label: string, type: string, autoComplete: string) => (
        <div className="grid gap-2">
            <Label htmlFor={name}>{label}</Label>
            <Input
                id={name}
                type={type}
                autoComplete={autoComplete}
                value={form.data[name]}
                onChange={(e) => form.setData(name, e.target.value)}
                readOnly={name === 'email' && email !== null}
                required
            />
            <InputError message={errors[name]} />
        </div>
    );

    const about = (
        <div className="flex flex-col gap-3">
            <GroupPicture picture={group.picture} sizes="384px" className="rounded-md" />
            {group.rules.length > 0 && (
                <div className="border-sidebar-border/70 rounded-md border p-3">
                    <h2 className="mb-2 text-sm font-medium">{t('group.rules')}</h2>
                    <GroupText nodes={group.rules} />
                </div>
            )}
        </div>
    );

    const description = [inviter && t('join.invitedBy', { name: inviter }), group.city].filter(Boolean).join(' · ');

    return (
        <JoinLayout title={t('join.title', { group: group.name })} description={description}>
            {about}

            {state === 'paused' && <p className="text-muted-foreground text-center text-sm">{t('join.paused')}</p>}

            {state === 'wrong-account' && <p className="text-muted-foreground text-center text-sm">{t('join.wrongAccount')}</p>}

            {state === 'sign-in' && (
                <div className="grid gap-3 text-center text-sm">
                    <p className="text-muted-foreground">{t('join.haveAccount')}</p>
                    <Button asChild>
                        <Link href={route('login')}>{t('join.logIn')}</Link>
                    </Button>
                </div>
            )}

            {(state === 'signup' || state === 'join') && (
                <form onSubmit={submit} className="grid gap-4">
                    {state === 'signup' && (
                        <>
                            {field('name', t('join.yourName'), 'text', 'name')}
                            {field('email', t('join.email'), 'email', 'email')}
                            {field('password', t('join.password'), 'password', 'new-password')}
                            {field('password_confirmation', t('join.passwordAgain'), 'password', 'new-password')}
                        </>
                    )}
                    {needsTerms && (
                        <Acceptance
                            adult={form.data.adult}
                            terms={form.data.terms}
                            onChange={setStatement}
                            errors={errors}
                            hasRules={group.rules.length > 0}
                        />
                    )}
                    <Button type="submit" disabled={form.processing}>
                        {t('join.button')}
                    </Button>
                </form>
            )}
        </JoinLayout>
    );
}
