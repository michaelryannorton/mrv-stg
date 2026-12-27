import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler, useRef } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

interface LoginForm {
    email: string;
    password: string;
    remember: boolean;
}

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm<LoginForm>({
        email: '',
        password: '',
        remember: false,
    });

    // The same form, sent to a different address: only the email is needed for a link.
    const emailField = useRef<HTMLInputElement>(null);
    const sendLink = () => {
        if (emailField.current?.reportValidity()) post(route('login.link.send'), { onFinish: () => reset('password') });
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AuthLayout title="Log in to your account" description="Use your password, or have a sign-in link sent to you">
            <Head title="Log in" />

            {status && (
                <p role="status" className="text-success text-center text-sm font-medium">
                    {status}
                </p>
            )}

            <form className="flex flex-col gap-6" onSubmit={submit}>
                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="email">Email address</Label>
                        <Input
                            id="email"
                            ref={emailField}
                            type="email"
                            required
                            autoFocus
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            placeholder="email@example.com"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password">Password</Label>
                        <Input
                            id="password"
                            type="password"
                            required
                            autoComplete="current-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            placeholder="Password"
                        />
                        <InputError message={errors.password} />
                        {canResetPassword && (
                            <TextLink href={route('password.request')} className="justify-self-end text-sm">
                                Forgot password?
                            </TextLink>
                        )}
                    </div>

                    <div className="flex items-center space-x-3">
                        <Checkbox id="remember" checked={data.remember} onCheckedChange={(on) => setData('remember', on === true)} />
                        <Label htmlFor="remember">Remember me</Label>
                    </div>

                    <Button type="submit" className="mt-2 w-full" disabled={processing}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Log in
                    </Button>

                    <div className="text-muted-foreground flex items-center gap-3 text-sm" aria-hidden="true">
                        <span className="bg-border h-px flex-1" />
                        or
                        <span className="bg-border h-px flex-1" />
                    </div>

                    <div className="grid gap-2">
                        <Button type="button" variant="outline" className="w-full" disabled={processing} onClick={sendLink}>
                            Email me a sign-in link
                        </Button>
                        <p className="text-muted-foreground text-center text-sm">No password needed. Enter your email address above first.</p>
                    </div>
                </div>
            </form>
        </AuthLayout>
    );
}
