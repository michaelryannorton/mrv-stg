import AuthLayout from '@/layouts/auth-layout';
import { type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';

/** The frame for the pages a person sees while joining: the sign-in pages' layout, with any refusal shown. */
export function JoinLayout({ title, description = '', children }: { title: string; description?: string; children: React.ReactNode }) {
    const { flash } = usePage<SharedData>().props;

    return (
        <AuthLayout title={title} description={description}>
            <Head title={title} />
            {flash?.error && (
                <div role="alert" className="border-destructive/40 bg-destructive/10 rounded-md border px-4 py-2 text-sm">
                    {flash.error}
                </div>
            )}
            {children}
        </AuthLayout>
    );
}
