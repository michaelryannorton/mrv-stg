import { Button } from '@/components/ui/button';
import { Link } from '@inertiajs/react';
import { Panel } from './panel';

/** A number on a dashboard with where it leads. It is shaded only while something is waiting for the person. */
export function CountCard({
    count,
    label,
    href,
    action,
    waiting = false,
}: {
    count: number;
    label: string;
    href: string;
    action: string;
    waiting?: boolean;
}) {
    return (
        <Panel tone={waiting && count > 0 ? 'attention' : 'plain'} className="flex flex-col items-start gap-2">
            <p className="text-3xl font-semibold">{count.toLocaleString('en-US')}</p>
            <p className="text-sm">{label}</p>
            <Button variant="outline" asChild>
                <Link href={href}>{action}</Link>
            </Button>
        </Panel>
    );
}
