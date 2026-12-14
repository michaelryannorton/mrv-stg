import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';

export interface Tab {
    label: string;
    href: string;
    current?: boolean;
    /** Things waiting there. Left out, or 0, shows no number. */
    count?: number;
}

/**
 * The parts of one object, such as a group. They are links, so each part has its own address and the back button
 * works; the current one is marked for screen readers and with a line, not with color alone.
 */
export function TabNav({ label, tabs }: { label: string; tabs: Tab[] }) {
    return (
        <nav aria-label={label}>
            <ul className="border-border flex flex-wrap gap-x-1 border-b">
                {tabs.map((tab) => (
                    <li key={tab.href}>
                        <Link
                            href={tab.href}
                            aria-current={tab.current ? 'page' : undefined}
                            className={cn(
                                '-mb-px inline-flex min-h-11 items-center gap-2 border-b-[3px] px-3 text-sm',
                                tab.current
                                    ? 'border-brand text-foreground font-semibold'
                                    : 'text-muted-foreground hover:text-foreground border-transparent',
                            )}
                        >
                            {tab.label}
                            {tab.count ? <span className="bg-brand text-brand-foreground rounded-full px-1.5 text-xs">{tab.count}</span> : null}
                        </Link>
                    </li>
                ))}
            </ul>
        </nav>
    );
}
