import AppLayout from '@/layouts/app-layout';
import MemberLayout from '@/layouts/member-layout';
import { isStaff } from '@/lib/audience';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { type PropsWithChildren } from 'react';

/**
 * The shell of a screen that every signed-in person has (the dashboard and the account settings): site staff keep
 * the staff shell, whose sidebar is how they move between their screens; everyone else is in the public shell, with
 * a path back to the dashboard unless the account has none (decisions/2026-12-20-shell-by-audience.md).
 */
export default function AccountLayout({ children, breadcrumbs = [] }: PropsWithChildren<{ breadcrumbs?: BreadcrumbItem[] }>) {
    const { auth } = usePage<SharedData>().props;

    if (isStaff(auth)) {
        return <AppLayout breadcrumbs={breadcrumbs}>{children}</AppLayout>;
    }

    const first = breadcrumbs[0]?.href;
    const trail = auth.limited || first === '/dashboard' ? breadcrumbs : [{ title: 'Dashboard', href: '/dashboard' }, ...breadcrumbs];

    return (
        <MemberLayout breadcrumbs={trail} activeId="account">
            {children}
        </MemberLayout>
    );
}
