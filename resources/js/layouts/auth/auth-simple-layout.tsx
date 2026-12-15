import { useSiteName, Wordmark } from '@/components/mrv/wordmark';
import { Link } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    const siteName = useSiteName();

    return (
        <main className="bg-background flex min-h-svh flex-col items-center justify-center p-4 md:p-10">
            <div className="flex w-full max-w-sm flex-col items-center gap-4">
                {/* The site's name, as the public header writes it: the site has no drawn mark. */}
                <Link href={route('home')} className="text-lg font-semibold">
                    <Wordmark name={siteName} />
                </Link>

                <div data-auth-card className="bg-card border-border flex w-full flex-col gap-5 rounded-xl border p-5 sm:p-6">
                    <div className="space-y-2 text-center">
                        <h1 className="text-xl font-semibold break-words">{title}</h1>
                        {description && <p className="text-muted-foreground text-sm">{description}</p>}
                    </div>
                    {children}
                </div>
            </div>
        </main>
    );
}
