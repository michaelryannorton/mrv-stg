import { Link } from '@inertiajs/react';

export interface PublicHost {
    key: string;
    name: string;
    picture: string | null;
    role: string | null;
}

/** The people who agreed to be named: a group's leaders, or an event's hosts. */
export function PublicHosts({ title, hosts }: { title: string; hosts: PublicHost[] }) {
    if (hosts.length === 0) {
        return null;
    }

    return (
        <>
            <div className="section-heading" style={{ marginTop: '28px' }}>
                <h2>{title}</h2>
            </div>
            <ul style={{ listStyle: 'none', padding: 0, display: 'flex', flexWrap: 'wrap', gap: '18px' }}>
                {hosts.map((host) => (
                    <li key={host.key} style={{ display: 'flex', alignItems: 'center', gap: '10px' }}>
                        {host.picture && <img src={host.picture} alt="" width={48} height={48} style={{ borderRadius: '50%' }} />}
                        <span>
                            <Link href={route('groups.host', host.key)}>{host.name}</Link>
                            {host.role && (
                                <span className="card-note" style={{ display: 'block' }}>
                                    {host.role}
                                </span>
                            )}
                        </span>
                    </li>
                ))}
            </ul>
        </>
    );
}
