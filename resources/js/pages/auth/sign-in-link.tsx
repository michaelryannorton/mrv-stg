import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { Head, useForm } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

/**
 * Behind the link in the email. The page signs the person in on its own. It is a page, and not a redirect, because mail
 * programs fetch links to check them, and a fetch must not use the link up. The button is for when the request fails.
 */
export default function SignInLink({ token, email }: { token: string; email: string }) {
    const { post, processing } = useForm({});
    const signIn = () => post(route('login.link.store', token));

    // After a moment, not at once: when this is the first page a person opens, the router starts after the page is drawn,
    // and a request sent before that goes nowhere.
    const latest = useRef(signIn);
    latest.current = signIn;
    useEffect(() => {
        const timer = setTimeout(() => latest.current(), 0);
        return () => clearTimeout(timer);
    }, []);

    return (
        <AuthLayout title="Signing you in" description={`Signing in to Mojave River Valley as ${email}.`}>
            <Head title="Signing you in" />
            <Button type="button" className="w-full" disabled={processing} onClick={signIn}>
                Continue
            </Button>
            <p className="text-center text-sm">
                <TextLink href={route('login')}>Go to the sign-in page</TextLink>
            </p>
        </AuthLayout>
    );
}
