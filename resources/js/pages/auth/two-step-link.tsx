import TextLink from '@/components/text-link';
import AuthLayout from '@/layouts/auth-layout';
import { Head } from '@inertiajs/react';

/** The link in the email with a sign-in code, opened where it cannot finish the sign-in. */
export default function TwoStepLink({ waiting }: { waiting: boolean }) {
    return (
        <AuthLayout
            title={waiting ? 'This link is too old' : 'Open this in the other browser'}
            description={
                waiting
                    ? 'A newer code was sent, or this one ran out. Use the latest email, or ask for a new code.'
                    : 'This link works only in the browser where you are signing in. Open it there, or type the six-digit code from the email.'
            }
        >
            <Head title="Sign-in link" />
            <p className="text-center text-sm">
                {waiting ? (
                    <TextLink href={route('two-step.show')}>Back to the code</TextLink>
                ) : (
                    <TextLink href={route('login')}>Sign in here instead</TextLink>
                )}
            </p>
        </AuthLayout>
    );
}
