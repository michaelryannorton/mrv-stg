import { ArtsPage, Thumbnail, type PictureRow } from '@/components/arts/shared';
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

            <section className="flex flex-col gap-3">
                <h2 className="text-lg font-semibold">Pictures without permission ({pictures.length})</h2>
                {pictures.map((picture) => (
                    <div key={picture.id} className="flex gap-3 rounded-md border p-3">
                        <Thumbnail url={picture.url} />
                        <div className="text-sm">
                            <Link href={picture.edit} className="font-medium underline">
                                {picture.of}
                            </Link>
                            <p className="text-muted-foreground">Credit: {picture.credit}</p>
                            {picture.license && <p className="text-muted-foreground">Marked: {picture.license}</p>}
                        </div>
                    </div>
                ))}
            </section>

            <section className="flex flex-col gap-2">
                <h2 className="text-lg font-semibold">Withheld records ({withheld.length})</h2>
                {withheld.length === 0 && <p className="text-muted-foreground text-sm">None.</p>}
                <ul className="text-sm">
                    {withheld.map((item) => (
                        <li key={item.edit}>
                            <Link href={item.edit} className="underline">
                                {item.name}
                            </Link>{' '}
                            <span className="text-muted-foreground">· {item.kind}</span>
                        </li>
                    ))}
                </ul>
            </section>
        </ArtsPage>
    );
}
