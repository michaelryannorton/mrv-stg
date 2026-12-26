import { AccessFields, NO_ACCESS, type Access } from '@/components/groups/event-details-fields';
import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/layout/page';
import { EmptyState, Panel } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

interface Place {
    id: number;
    name: string;
    street: string | null;
    city: string | null;
    state: string | null;
    postal_code: string | null;
    latitude: string | null;
    longitude: string | null;
    access: Partial<Access>;
    upcoming_count: number;
    state_of_map: 'mapped' | 'no_street' | 'not_found' | 'waiting';
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Places', href: '/admin/places' }];

const MAP_STATE: Record<Place['state_of_map'], string> = {
    mapped: 'On the map',
    no_street: 'Needs a street address',
    not_found: 'Address not found',
    waiting: 'Waiting to be looked up',
};

const FIELDS = [
    { key: 'street', label: 'Street', width: 'sm:col-span-2' },
    { key: 'city', label: 'City', width: '' },
    { key: 'state', label: 'State', width: '' },
    { key: 'postal_code', label: 'ZIP', width: '' },
    { key: 'latitude', label: 'Latitude', width: '' },
    { key: 'longitude', label: 'Longitude', width: '' },
] as const;

function PlaceForm({ place, onSaved }: { place: Place; onSaved: () => void }) {
    const { data, setData, put, processing, errors, isDirty } = useForm({
        street: place.street ?? '',
        city: place.city ?? '',
        state: place.state ?? '',
        postal_code: place.postal_code ?? '',
        latitude: place.latitude ?? '',
        longitude: place.longitude ?? '',
        access: { ...NO_ACCESS, ...place.access } as Access,
    });

    function save(e: FormEvent) {
        e.preventDefault();
        put(route('admin.places.update', place.id), { preserveScroll: true, onSuccess: onSaved });
    }

    return (
        <form onSubmit={save} className="grid gap-2 sm:grid-cols-4">
            {FIELDS.map((field) => (
                <label key={field.key} className={`flex flex-col gap-1 text-sm ${field.width}`}>
                    {field.label}
                    <Input value={data[field.key]} onChange={(e) => setData(field.key, e.target.value)} />
                    <InputError message={errors[field.key]} />
                </label>
            ))}
            <p className="text-muted-foreground text-xs sm:col-span-3">
                Change the address and leave the two numbers, and the point is looked up again. Type the numbers to set it yourself.
            </p>
            <div className="sm:col-span-4">
                <AccessFields value={data.access} onChange={(access) => setData('access', access)} />
                <p className="text-muted-foreground mt-2 text-xs">
                    Shown on a group's event at this place when the event says nothing about access itself, and offered to a group that picks the
                    place.
                </p>
            </div>
            <Button type="submit" size="sm" disabled={processing || !isDirty} className="self-end justify-self-end">
                Save
            </Button>
        </form>
    );
}

export default function PlacesIndex({ places, all }: { places: Place[]; all: boolean }) {
    const [missingOnly, setMissingOnly] = useState(places.some((p) => p.state_of_map !== 'mapped'));
    const [editing, setEditing] = useState<number | null>(null);
    const [search, setSearch] = useState('');

    const wanted = search.trim().toLowerCase();
    const shown = places.filter(
        (p) =>
            (!missingOnly || p.state_of_map !== 'mapped') && (wanted === '' || [p.name, p.street, p.city].join(' ').toLowerCase().includes(wanted)),
    );
    const missing = places.filter((p) => p.state_of_map !== 'mapped').length;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Places" />

            <PageBody width="wide">
                <PageHeader
                    title="Places"
                    facts={`Where upcoming events, a group's too, are held. ${places.length} ${places.length === 1 ? 'place' : 'places'}, ${missing} without a map point.`}
                />

                <Flash />

                <Panel tone="tools" className="flex flex-wrap items-center gap-3 p-3">
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search places"
                        aria-label="Search places"
                        className="bg-card max-w-xs"
                    />
                    <label className="flex items-center gap-1.5 text-sm">
                        <input
                            type="checkbox"
                            checked={all}
                            onChange={(e) => router.get(route('admin.places.index'), e.target.checked ? { all: 1 } : {}, { preserveState: true })}
                        />
                        Every place, including those with no coming event
                    </label>
                    <label className="flex items-center gap-1.5 text-sm">
                        <input type="checkbox" checked={missingOnly} onChange={(e) => setMissingOnly(e.target.checked)} />
                        Only those without a map point
                    </label>
                </Panel>

                {shown.length === 0 ? (
                    <EmptyState title="No places to show" />
                ) : (
                    <ul className="bg-card rounded-xl border">
                        {shown.map((place) => (
                            <li key={place.id} className="border-border border-b p-3 last:border-b-0">
                                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span className="font-medium">{place.name}</span>
                                    <span className="text-muted-foreground text-sm">
                                        {[place.street, place.city, place.postal_code].filter(Boolean).join(', ') || 'No address'}
                                    </span>
                                    <Badge variant="outline">{MAP_STATE[place.state_of_map]}</Badge>
                                    <span className="text-muted-foreground text-sm">{place.upcoming_count} upcoming</span>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        className="ml-auto"
                                        aria-expanded={editing === place.id}
                                        onClick={() => setEditing(editing === place.id ? null : place.id)}
                                    >
                                        {editing === place.id ? 'Close' : 'Correct'}
                                    </Button>
                                </div>
                                {editing === place.id && (
                                    <div className="mt-3">
                                        <PlaceForm place={place} onSaved={() => setEditing(null)} />
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </PageBody>
        </AppLayout>
    );
}
