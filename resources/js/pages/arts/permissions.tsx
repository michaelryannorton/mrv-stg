import { ArtsPage, Thumbnail, type PictureRow } from '@/components/arts/shared';
import { Panel } from '@/components/layout/panel';
import { Link } from '@inertiajs/react';

interface Props {
    pictures: (PictureRow & { of: string; edit: string })[];
    withheld: { name: string; kind: string; edit: string }[];
    private: boolean;
}

export default function Permissions({ pictures, withheld, private: isPrivate }: Props) {
    return (
        <ArtsPage title="Permissions" crumbs={[{ title: 'Permissions', href: '/manage/arts/permissions' }]}>
            <p className="text-muted-foreground text-sm">
                {isPrivate
                    ? 'The site is private, so everything listed here still shows to people who are signed in. When the site opens, these pictures and records are left off the public pages.'
                    : 'The site is public. Everything listed here is left off the public pages.'}
            </p>

            <Panel title={`Pictures without permission (${pictures.length})`}>
                {pictures.length === 0 && <p className="text-muted-foreground text-sm">None.</p>}
                <ul className="divide-border divide-y">
                    {pictures.map((picture) => (
                        <li key={picture.id} className="flex gap-3 py-3 first:pt-0 last:pb-0">
                            <Thumbnail url={picture.url} />
                            <div className="min-w-0 text-sm">
                                <Link href={picture.edit} className="font-medium break-words underline underline-offset-4">
                                    {picture.of}
                                </Link>
                                <p className="text-muted-foreground">Credit: {picture.credit}</p>
                                {picture.license && <p className="text-muted-foreground">Marked: {picture.license}</p>}
                            </div>
                        </li>
                    ))}
                </ul>
            </Panel>

            <Panel title={`Withheld records (${withheld.length})`}>
                {withheld.length === 0 && <p className="text-muted-foreground text-sm">None.</p>}
                <ul className="text-sm">
                    {withheld.map((item) => (
                        <li key={item.edit} className="py-1">
                            <Link href={item.edit} className="underline underline-offset-4">
                                {item.name}
                            </Link>{' '}
                            <span className="text-muted-foreground">· {item.kind}</span>
                        </li>
                    ))}
                </ul>
            </Panel>
        </ArtsPage>
    );
}
