import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { Head, router, useForm } from '@inertiajs/react';

interface TwoStepProps {
    email: string;
    sent: boolean;
    days: number;
    status: string | null;
}

export default function TwoStep({ email, sent, days, status }: TwoStepProps) {
    const form = useForm({ code: '', remember: false as boolean });

    return (
        <AuthLayout
            title="Enter your sign-in code"
            description={
                sent
                    ? `We sent a six-digit code to ${email}. Type it here, or use the button in the email.`
                    : `The code could not be sent to ${email}. Try sending it again.`
            }
        >
            <Head title="Sign-in code" />
            <p role="status" className={status ? 'text-center text-sm' : 'sr-only'}>
                {status}
            </p>
            <form
                onSubmit={(submitted) => {
                    submitted.preventDefault();
                    form.post(route('two-step.store'), { onError: () => form.reset('code') });
                }}
                className="flex flex-col gap-4"
            >
                <div className="grid gap-2">
                    <Label htmlFor="code">Code</Label>
                    <Input
                        id="code"
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        maxLength={20}
                        required
                        autoFocus
                        value={form.data.code}
                        onChange={(typed) => form.setData('code', typed.target.value)}
                    />
                    <InputError message={form.errors.code} />
                </div>
                <label className="flex items-center gap-2 text-sm">
                    <Checkbox checked={form.data.remember} onCheckedChange={(on) => form.setData('remember', on === true)} />
                    Do not ask on this device for {days} days
                </label>
                <Button type="submit" disabled={form.processing}>
                    Continue
                </Button>
            </form>
            <p className="mt-4 flex justify-center gap-4 text-sm">
                <button type="button" className="underline underline-offset-4" onClick={() => router.post(route('two-step.resend'))}>
                    Send a new code
                </button>
                <TextLink href={route('logout')} method="post" as="button">
                    Sign out
                </TextLink>
            </p>
        </AuthLayout>
    );
}
