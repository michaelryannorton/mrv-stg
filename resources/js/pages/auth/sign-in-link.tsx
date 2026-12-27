import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { Head, useForm } from '@inertiajs/react';

/** Behind the link in the email. A press of the button signs in, so a mail program that opens the link does not. */
export default function SignInLink({ token, email }: { token: string; email: string }) {
    const form = useForm({});

    return (
        <AuthLayout title="Sign in" description={`Sign in to Mojave River Valley as ${email}.`}>
            <Head title="Sign in" />
            <form
                onSubmit={(submitted) => {
                    submitted.preventDefault();
                    form.post(route('login.link.store', token));
                }}
            >
                <Button type="submit" className="w-full" autoFocus disabled={form.processing}>
                    Sign in
                </Button>
            </form>
            <p className="text-center text-sm">
                <TextLink href={route('login')}>Not you? Go to the sign-in page</TextLink>
            </p>
        </AuthLayout>
    );
}
