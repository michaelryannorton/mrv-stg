import { ConfirmButton } from '@/components/confirm-button';
import { Flash } from '@/components/groups/flash';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, Lock } from 'lucide-react';
import { FormEventHandler } from 'react';

interface Venue {
    id: number;
    name: string;
    city: string | null;
}

interface EventValues {
    id: number;
    title: string;
    short_description: string | null;
    description: string | null;
    start_at: string;
    end_at: string | null;
    timezone: string;
    all_day: boolean;
    venue_id: number | null;
    location_name_override: string | null;
    address_override: string | null;
    canonical_url: string | null;
    ticket_url: string | null;
    price_min: string | null;
    price_max: string | null;
    currency: string | null;
    is_free: boolean | null;
    age_restriction: string | null;
    accessibility_notes: string | null;
    overridden_fields: string[];
    stale_fields: string[];
    feed_name: string | null;
    state: 'public' | 'waiting' | 'withdrawn' | 'not_accepted';
}

interface LogEntry {
    action: string;
    fields: Record<string, unknown> | string[];
    by: string | null;
    at: string | null;
}

interface Props {
    organization: { id: number; name: string };
    event: EventValues | null;
    venues: Venue[];
    sourceValues: Record<string, unknown>;
    publishesAtOnce: boolean;
    log: LogEntry[];
}

const ACTIONS: Record<string, string> = {
    created: 'added the event',
    edited: 'changed',
    withdrew: 'withdrew the event',
    put_back: 'put the event back',
    used_feed_value: 'took the feed’s value for',
};

const STATE_TEXT: Record<EventValues['state'], string> = {
    public: 'On the calendar. Visitors see what you save at once.',
    waiting: 'Waiting for an administrator’s review. Visitors do not see it yet.',
    withdrawn: 'Withdrawn by your organization. It is off the calendar.',
    not_accepted: 'An administrator decided it does not belong on the calendar.',
};

// A datetime-local input needs a bare wall-clock string in the event's own time zone.
function toLocal(iso: string | null, timezone: string): string {
    if (!iso) return '';

    const parts = new Intl.DateTimeFormat('en-US', {
        timeZone: timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).formatToParts(new Date(iso));
    const get = (type: string) => parts.find((p) => p.type === type)?.value ?? '00';

    return `${get('year')}-${get('month')}-${get('day')}T${get('hour') === '24' ? '00' : get('hour')}:${get('minute')}`;
}

function shown(field: string, value: unknown, timezone: string): string {
    if (value === null || value === undefined || value === '') return '(empty)';
    if (field === 'start_at' || field === 'end_at') {
        return new Intl.DateTimeFormat('en-US', { timeZone: timezone, dateStyle: 'medium', timeStyle: 'short' }).format(new Date(String(value)));
    }
    if (field === 'all_day') return value ? 'Yes' : 'No';

    return String(value);
}

export default function OrganizationEvent({ organization, event, venues, sourceValues, publishesAtOnce, log }: Props) {
    const { data, setData, post, put, processing, errors } = useForm({
        title: event?.title ?? '',
        short_description: event?.short_description ?? '',
        description: event?.description ?? '',
        start_at: toLocal(event?.start_at ?? null, event?.timezone ?? 'America/Los_Angeles'),
        end_at: toLocal(event?.end_at ?? null, event?.timezone ?? 'America/Los_Angeles'),
        timezone: event?.timezone ?? 'America/Los_Angeles',
        all_day: event?.all_day ?? false,
        venue_id: event?.venue_id ?? (null as number | null),
        location_name_override: event?.location_name_override ?? '',
        address_override: event?.address_override ?? '',
        canonical_url: event?.canonical_url ?? '',
        ticket_url: event?.ticket_url ?? '',
        price_min: event?.price_min ?? '',
        price_max: event?.price_max ?? '',
        currency: event?.currency ?? '',
        is_free: event?.is_free ?? false,
        age_restriction: event?.age_restriction ?? '',
        accessibility_notes: event?.accessibility_notes ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (event) {
            put(route('my-organization.events.update', event.id));
        } else {
            post(route('my-organization.events.store', organization.id));
        }
    };

    // A full reload makes the form pick up the value the feed just supplied.
    const takeFeedValue = (field: string) =>
        event && router.post(route('my-organization.events.feed-value', event.id), { field }, { onSuccess: () => window.location.reload() });

    const marker = (field: string) => {
        if (!event?.overridden_fields.includes(field)) return null;

        return event.stale_fields.includes(field) ? (
            <Badge variant="outline" className="border-warning/40 text-warning gap-1 text-xs">
                <AlertTriangle className="size-3" />
                The feed now says something else
            </Badge>
        ) : (
            <Badge variant="secondary" className="gap-1 text-xs">
                <Lock className="size-3" />
                Kept as you changed it
            </Badge>
        );
    };

    const notice = (field: string) =>
        event?.stale_fields.includes(field) ? (
            <div className="border-warning/40 bg-warning/10 flex items-center justify-between gap-3 rounded-md border px-3 py-2 text-sm">
                <span>
                    The feed now says: <span className="font-medium">{shown(field, sourceValues[field], event.timezone)}</span>
                </span>
                <Button type="button" size="sm" variant="outline" onClick={() => takeFeedValue(field)}>
                    Use the feed’s value
                </Button>
            </div>
        ) : null;

    const field = (id: keyof typeof data, label: string, input: React.ReactNode) => (
        <div className="flex flex-col gap-1.5">
            <div className="flex items-center gap-2">
                <Label htmlFor={id}>{label}</Label>
                {marker(id)}
            </div>
            {input}
            {errors[id] && <p className="text-destructive text-sm">{errors[id]}</p>}
            {notice(id)}
        </div>
    );

    const text = (
        id: 'title' | 'short_description' | 'timezone' | 'location_name_override' | 'canonical_url' | 'ticket_url' | 'age_restriction' | 'currency',
    ) => <Input id={id} value={data[id]} onChange={(e) => setData(id, e.target.value)} />;

    return (
        <MemberLayout
            activeId="account"
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'My organization', href: '/my-organization' },
                { title: event ? event.title : 'Add an event', href: event ? `/my-organization/events/${event.id}` : '#' },
            ]}
        >
            <Head title={event ? `Edit — ${event.title}` : 'Add an event'} />
            <PageBody>
                <PageHeader title={event ? 'Edit event' : 'Add an event'} facts={organization.name}>
                    <Button variant="ghost" size="sm" asChild>
                        <Link href={route('my-organization.index')}>Back to my organization</Link>
                    </Button>
                </PageHeader>
                <Flash />

                {event ? (
                    <p className="text-sm">
                        {STATE_TEXT[event.state]}
                        {event.feed_name && ` It comes from the feed “${event.feed_name}”. A field you change is kept as you changed it.`}
                    </p>
                ) : (
                    <p className="text-sm">
                        {publishesAtOnce
                            ? 'This event goes on the calendar when you save it.'
                            : 'This event waits for an administrator to review it before visitors see it.'}
                    </p>
                )}

                <form onSubmit={submit} className="flex flex-col gap-4">
                    <FormSection title="Basics">
                        {field('title', 'Title', text('title'))}
                        {field('short_description', 'Short description', text('short_description'))}
                        {field(
                            'description',
                            'Description',
                            <Textarea id="description" rows={5} value={data.description} onChange={(e) => setData('description', e.target.value)} />,
                        )}
                    </FormSection>

                    <FormSection title="When and where">
                        <div className="grid gap-4 sm:grid-cols-2">
                            {field(
                                'start_at',
                                'Starts',
                                <Input
                                    id="start_at"
                                    type="datetime-local"
                                    value={data.start_at}
                                    onChange={(e) => setData('start_at', e.target.value)}
                                />,
                            )}
                            {field(
                                'end_at',
                                'Ends',
                                <Input id="end_at" type="datetime-local" value={data.end_at} onChange={(e) => setData('end_at', e.target.value)} />,
                            )}
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {field('timezone', 'Time zone', text('timezone'))}
                            <div className="flex items-center gap-2 pt-6">
                                <Checkbox id="all_day" checked={data.all_day} onCheckedChange={(checked) => setData('all_day', checked === true)} />
                                <Label htmlFor="all_day">All-day event</Label>
                                {marker('all_day')}
                            </div>
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="venue">Place</Label>
                            <Select
                                value={data.venue_id ? String(data.venue_id) : 'none'}
                                onValueChange={(value) => setData('venue_id', value === 'none' ? null : Number(value))}
                            >
                                <SelectTrigger id="venue">
                                    <SelectValue placeholder="No place chosen" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">No place from the list</SelectItem>
                                    {venues.map((venue) => (
                                        <SelectItem key={venue.id} value={String(venue.id)}>
                                            {venue.name}
                                            {venue.city ? `, ${venue.city}` : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {field('location_name_override', 'Place name of your own', text('location_name_override'))}
                        {field(
                            'address_override',
                            'Address',
                            <Textarea
                                id="address_override"
                                rows={2}
                                value={data.address_override}
                                onChange={(e) => setData('address_override', e.target.value)}
                            />,
                        )}
                    </FormSection>

                    <FormSection title="Links">
                        {field('canonical_url', 'Event link', text('canonical_url'))}
                        {field('ticket_url', 'Ticket link', text('ticket_url'))}
                    </FormSection>

                    <FormSection title="Cost and access">
                        <div className="flex items-center gap-2">
                            <Checkbox id="is_free" checked={data.is_free} onCheckedChange={(checked) => setData('is_free', checked === true)} />
                            <Label htmlFor="is_free">This event is free</Label>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-3">
                            {field(
                                'price_min',
                                'Lowest price',
                                <Input
                                    id="price_min"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={data.price_min}
                                    onChange={(e) => setData('price_min', e.target.value)}
                                />,
                            )}
                            {field(
                                'price_max',
                                'Highest price',
                                <Input
                                    id="price_max"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={data.price_max}
                                    onChange={(e) => setData('price_max', e.target.value)}
                                />,
                            )}
                            {field(
                                'currency',
                                'Currency',
                                <Input
                                    id="currency"
                                    maxLength={3}
                                    value={data.currency}
                                    onChange={(e) => setData('currency', e.target.value.toUpperCase())}
                                    placeholder="USD"
                                />,
                            )}
                        </div>
                        {field('age_restriction', 'Age limit', text('age_restriction'))}
                        {field(
                            'accessibility_notes',
                            'Accessibility notes',
                            <Textarea
                                id="accessibility_notes"
                                rows={2}
                                value={data.accessibility_notes}
                                onChange={(e) => setData('accessibility_notes', e.target.value)}
                            />,
                        )}
                    </FormSection>

                    <SaveBar problem={Object.keys(errors).length > 0 ? 'Something above was not accepted. Look for the line in red.' : undefined}>
                        <Button variant="outline" asChild>
                            <Link href={route('my-organization.index')}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {event ? 'Save changes' : 'Add event'}
                        </Button>
                    </SaveBar>
                </form>

                {event && event.state !== 'withdrawn' && event.state !== 'not_accepted' && (
                    <FormSection title="Take it off the calendar">
                        <p className="text-sm">Withdrawing keeps the event and takes it off the calendar. The feed does not bring it back.</p>
                        <div>
                            <ConfirmButton
                                title="Withdraw this event?"
                                description="Visitors will no longer see it. You can put it back from this page."
                                confirmLabel="Withdraw"
                                onConfirm={() => router.post(route('my-organization.events.withdraw', event.id))}
                            >
                                Withdraw this event
                            </ConfirmButton>
                        </div>
                    </FormSection>
                )}
                {event?.state === 'withdrawn' && (
                    <FormSection title="Put it back">
                        <div>
                            <Button type="button" onClick={() => router.post(route('my-organization.events.restore', event.id))}>
                                Put it back on the calendar
                            </Button>
                        </div>
                    </FormSection>
                )}

                {log.length > 0 && (
                    <FormSection title="What was done to this event">
                        <ul className="flex flex-col gap-1 text-sm">
                            {log.map((entry, index) => {
                                const fields = Array.isArray(entry.fields) ? entry.fields : Object.keys(entry.fields);

                                return (
                                    <li key={index}>
                                        {entry.at ? new Date(entry.at).toLocaleString('en-US', { dateStyle: 'medium', timeStyle: 'short' }) : ''} —{' '}
                                        {entry.by ?? 'A former manager'} {ACTIONS[entry.action] ?? entry.action}
                                        {fields.length > 0 && entry.action !== 'withdrew' && entry.action !== 'put_back'
                                            ? ` ${fields.join(', ')}`
                                            : ''}
                                        .
                                    </li>
                                );
                            })}
                        </ul>
                    </FormSection>
                )}
            </PageBody>
        </MemberLayout>
    );
}
