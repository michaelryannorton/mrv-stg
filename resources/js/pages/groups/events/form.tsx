import { AccessFields, NO_ACCESS, PlacePicker, TopicFields, type Access, type Places } from '@/components/groups/event-details-fields';
import { QuestionFields, type Question } from '@/components/groups/event-questions';
import { TemplatePicker, type Template } from '@/components/groups/event-templates';
import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

type Values = {
    title: string;
    description: string;
    date: string;
    days: string;
    start_time: string;
    end_time: string;
    place: string;
    address: string;
    join_url: string;
    signup_url: string;
    audience: string;
    draft: boolean;
    capacity: string;
    guest_list: string;
    hide_location: boolean;
    invite_only: boolean;
    approval: boolean;
    guest_limit: string;
    opens_days: string;
    closes_hours: string;
    repeat: string;
    until: string;
    scope: string;
    venue_id: number | null;
    access: Access;
    ages: string;
    photos: boolean;
    category_ids: number[];
    questions: Question[];
    waiver: string;
    outdoors: boolean;
    weather_city_id: string;
};

interface FormProps {
    /** `active` is false for a draft or archived group, whose members are not emailed. */
    group: { name: string; slug: string; active: boolean };
    event: (Values & { uuid: string }) | null;
    /** An existing event to start a new one from. */
    copy: Partial<Values> | null;
    /** Set when the date being edited is part of a repeating event that goes on. */
    series: { frequency: string } | null;
    canBePublic: boolean;
    places: Places;
    categories: { id: number; name: string }[];
    /** A new event starts with the group's topics. */
    groupTopics: number[];
    templates: Template[];
    postponed: boolean;
    /** A waiver speaks for the group, so only its leaders write one. */
    canSetWaiver: boolean;
    towns: { id: number; name: string }[];
    groupCity: string | null;
}

const BLANK: Values = {
    title: '',
    description: '',
    date: '',
    days: '',
    start_time: '',
    end_time: '',
    place: '',
    address: '',
    join_url: '',
    signup_url: '',
    audience: 'group',
    draft: false,
    capacity: '',
    guest_list: 'members',
    hide_location: false,
    invite_only: false,
    approval: false,
    guest_limit: '',
    opens_days: '',
    closes_hours: '',
    repeat: '',
    until: '',
    scope: 'one',
    venue_id: null,
    access: NO_ACCESS,
    ages: '',
    photos: false,
    category_ids: [],
    questions: [],
    waiver: '',
    outdoors: false,
    weather_city_id: '',
};

export default function EventForm(props: FormProps) {
    const { group, event, copy, series, canBePublic, places, categories, groupTopics, templates, postponed, canSetWaiver, towns, groupCity } = props;
    const form = useForm<Values>({ ...BLANK, category_ids: groupTopics, ...(event ?? copy ?? {}) });
    const heading = event ? t('event.editTitle', { title: event.title }) : t('event.newTitle', { group: group.name });
    const back = event ? route('groups.events.show', [group.slug, event.uuid]) : route('groups.show', group.slug);

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: event ? t('event.edit') : t('event.schedule'), href: '' },
    ];

    // Ticking "outdoors" offers the group's own town, where the weather database has it.
    const setOutdoors = (on: boolean) => {
        const own = towns.find((town) => town.name.toLowerCase() === (groupCity ?? '').trim().toLowerCase());
        form.setData((data) => ({ ...data, outdoors: on, weather_city_id: data.weather_city_id || (own ? String(own.id) : '') }));
    };

    const submit = (submitted: React.FormEvent) => {
        submitted.preventDefault();
        // A blank line between choices is not a choice.
        form.transform((data) => ({
            ...data,
            questions: data.questions.map((question) => ({ ...question, options: question.options.filter((option) => option.trim() !== '') })),
        }));
        if (event) {
            form.put(route('groups.events.update', [group.slug, event.uuid]));
        } else {
            form.post(route('groups.events.store', group.slug));
        }
    };

    const field = (
        name:
            | 'title'
            | 'date'
            | 'start_time'
            | 'end_time'
            | 'place'
            | 'address'
            | 'join_url'
            | 'signup_url'
            | 'capacity'
            | 'until'
            | 'opens_days'
            | 'closes_hours',
        label: string,
        type = 'text',
        help?: string,
    ) => (
        <div className="grid gap-2">
            <Label htmlFor={`event-${name}`}>{label}</Label>
            <Input
                id={`event-${name}`}
                type={type}
                value={form.data[name]}
                onChange={(change) => form.setData(name, change.target.value)}
                required={name === 'title' || name === 'date' || name === 'start_time'}
                aria-describedby={help ? `event-${name}-help` : undefined}
            />
            {help && (
                <p id={`event-${name}-help`} className="text-muted-foreground text-sm">
                    {help}
                </p>
            )}
            <InputError message={form.errors[name]} />
        </div>
    );

    // Members hear of an event when it is first published, unless only those invited may know of it.
    const emailsMembers = group.active && (!event || event.draft) && !form.data.draft && !form.data.invite_only;
    const hasErrorIn = (...names: string[]) => Object.keys(form.errors).some((key) => names.includes(key.split('.')[0]));

    const choice = (name: 'audience' | 'guest_list' | 'scope', value: string, label: string, help: string) => (
        <label className="flex items-start gap-2 text-sm">
            <input
                type="radio"
                name={name}
                value={value}
                checked={form.data[name] === value}
                onChange={() => form.setData(name, value)}
                className="mt-1"
            />
            <span>
                <span className="font-medium">{label}</span>
                <span className="text-muted-foreground block">{help}</span>
            </span>
        </label>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={heading} />
            <PageBody className="gap-4 md:gap-5">
                <Flash />
                <PageHeader title={heading} />
                <form onSubmit={submit} className="flex flex-col gap-4">
                    {series && (
                        <fieldset className="bg-tools border-border grid gap-2 rounded-xl border p-4">
                            <legend className="sr-only">{t('series.applyTo')}</legend>
                            <p aria-hidden="true" className="text-base font-semibold">
                                {t('series.applyTo')}
                            </p>
                            {choice('scope', 'one', t('series.thisDate'), t('series.thisDateHelp'))}
                            {choice('scope', 'following', t('series.following'), t('series.followingHelp'))}
                        </fieldset>
                    )}
                    {!event && <TemplatePicker group={group.slug} templates={templates} />}
                    {postponed && <p className="text-sm">{t('event.postponedDate')}</p>}

                    <FormSection title={t('event.partWhen')}>
                        {field('title', t('event.name'))}
                        <div className="grid gap-4 sm:grid-cols-3">
                            {field('date', t('event.date'), 'date')}
                            {field('start_time', t('event.start'), 'time')}
                            {field('end_time', t(Number(form.data.days) > 1 ? 'event.endLastDay' : 'event.end'), 'time')}
                        </div>
                        <p className="text-muted-foreground -mt-2 text-sm">{t('event.pacific')}</p>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid content-start gap-2">
                                <Label htmlFor="event-days">{t('event.days')}</Label>
                                <select
                                    id="event-days"
                                    value={form.data.days}
                                    onChange={(change) => form.setData('days', change.target.value)}
                                    className="border-input bg-card h-9 w-full min-w-0 rounded-md border px-3 text-sm"
                                >
                                    <option value="">1</option>
                                    {Array.from({ length: 13 }, (_, index) => String(index + 2)).map((count) => (
                                        <option key={count} value={count}>
                                            {count}
                                        </option>
                                    ))}
                                </select>
                                <p className="text-muted-foreground text-sm">{t('event.daysHelp')}</p>
                                <InputError message={form.errors.days} />
                            </div>
                            {!event && (
                                <div className="grid content-start gap-2">
                                    <Label htmlFor="event-repeat">{t('series.repeats')}</Label>
                                    <select
                                        id="event-repeat"
                                        value={form.data.repeat}
                                        onChange={(change) => form.setData('repeat', change.target.value)}
                                        className="border-input bg-card h-9 w-full min-w-0 rounded-md border px-3 text-sm"
                                    >
                                        <option value="">{t('series.never')}</option>
                                        <option value="weekly">{t('series.weekly')}</option>
                                        <option value="fortnightly">{t('series.fortnightly')}</option>
                                        <option value="monthly_date">{t('series.monthlyDate')}</option>
                                        <option value="monthly_weekday">{t('series.monthlyWeekday')}</option>
                                    </select>
                                    <InputError message={form.errors.repeat} />
                                </div>
                            )}
                        </div>
                        {((!event && form.data.repeat !== '') || (series && form.data.scope === 'following')) &&
                            field('until', t('series.until'), 'date', t('series.untilHelp'))}
                        <div className="grid gap-2">
                            <Label htmlFor="event-description">{t('event.description')}</Label>
                            <Textarea
                                id="event-description"
                                rows={5}
                                value={form.data.description}
                                onChange={(change) => form.setData('description', change.target.value)}
                            />
                            <InputError message={form.errors.description} />
                        </div>
                    </FormSection>

                    <FormSection title={t('event.partWhere')}>
                        <PlacePicker places={places} onPick={(picked) => form.setData((data) => ({ ...data, ...picked }))} />
                        {field('place', t('event.place'), 'text', t('event.placeHelp'))}
                        {field('address', t('event.address'), 'text', t('event.addressHelp'))}
                        {field('join_url', t('event.link'), 'url', t('event.linkHelp'))}
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={form.data.hide_location} onCheckedChange={(on) => form.setData('hide_location', on === true)} />
                            {t('event.hideLocation')}
                        </label>
                        {towns.length > 0 && (
                            <div className="flex flex-col gap-2">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox checked={form.data.outdoors} onCheckedChange={(on) => setOutdoors(on === true)} />
                                    {t('event.outdoors')}
                                </label>
                                {form.data.outdoors && (
                                    <div className="grid gap-2">
                                        <Label htmlFor="event-town">{t('event.weatherTown')}</Label>
                                        <select
                                            id="event-town"
                                            value={form.data.weather_city_id}
                                            onChange={(change) => form.setData('weather_city_id', change.target.value)}
                                            className="border-input bg-card h-9 w-full min-w-0 rounded-md border px-3 text-sm"
                                        >
                                            <option value="">{t('access.unsaid')}</option>
                                            {towns.map((town) => (
                                                <option key={town.id} value={town.id}>
                                                    {town.name}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={form.errors.weather_city_id} />
                                    </div>
                                )}
                            </div>
                        )}
                    </FormSection>

                    <FormSection title={t('event.partWho')}>
                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm font-medium">{t('event.who')}</legend>
                            {choice('audience', 'group', t('event.whoGroup'), t('event.whoGroupHelp'))}
                            {canBePublic && !form.data.invite_only && choice('audience', 'public', t('event.whoPublic'), t('event.whoPublicHelp'))}
                            <InputError message={form.errors.audience} />
                        </fieldset>
                        <div className="grid gap-1">
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={form.data.invite_only}
                                    onCheckedChange={(on) =>
                                        form.setData((data) => ({
                                            ...data,
                                            invite_only: on === true,
                                            audience: on === true ? 'group' : data.audience,
                                        }))
                                    }
                                    aria-describedby="event-invite-only-help"
                                />
                                {t('event.inviteOnly')}
                            </label>
                            <p id="event-invite-only-help" className="text-muted-foreground text-sm">
                                {t('event.inviteOnlyHelp')}
                            </p>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {field('capacity', t('event.capacity'), 'number', t('event.capacityHelp'))}
                            <div className="grid content-start gap-2">
                                <Label htmlFor="event-guest-limit">{t('event.guestLimit')}</Label>
                                <select
                                    id="event-guest-limit"
                                    value={form.data.guest_limit}
                                    onChange={(change) => form.setData('guest_limit', change.target.value)}
                                    className="border-input bg-card h-9 w-full min-w-0 rounded-md border px-3 text-sm"
                                >
                                    <option value="">{t('event.guestNone')}</option>
                                    {[1, 2, 3, 4, 5].map((count) => (
                                        <option key={count} value={String(count)}>
                                            {count}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.guest_limit} />
                            </div>
                        </div>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={form.data.approval} onCheckedChange={(on) => form.setData('approval', on === true)} />
                            {t('event.approval')}
                        </label>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {field('opens_days', t('event.opensDays'), 'number', t('event.opensHelp'))}
                            {field('closes_hours', t('event.closesHours'), 'number', t('event.closesHelp'))}
                        </div>
                        {field('signup_url', t('event.signupLink'), 'url', t('event.signupHelp'))}
                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm font-medium">{t('event.guestList')}</legend>
                            {choice('guest_list', 'members', t('event.guestMembers'), t('event.guestMembersHelp'))}
                            {choice('guest_list', 'count', t('event.guestCount'), t('event.guestCountHelp'))}
                            {choice('guest_list', 'leaders', t('event.guestLeaders'), t('event.guestLeadersHelp'))}
                            <InputError message={form.errors.guest_list} />
                        </fieldset>
                        <div className="grid gap-2">
                            <Label htmlFor="event-ages">{t('event.ages')}</Label>
                            <select
                                id="event-ages"
                                value={form.data.ages}
                                onChange={(change) => form.setData('ages', change.target.value)}
                                className="border-input bg-card h-9 w-full min-w-0 rounded-md border px-3 text-sm"
                            >
                                <option value="">{t('access.unsaid')}</option>
                                <option value="adults">{t('event.agesAdults')}</option>
                                <option value="family">{t('event.agesFamily')}</option>
                            </select>
                        </div>
                    </FormSection>

                    <FormSection
                        title={t('event.partQuestions')}
                        collapsible
                        errors={form.errors}
                        open={form.data.questions.length > 0 || form.data.waiver !== '' || hasErrorIn('questions', 'waiver')}
                        summary={t('event.optional')}
                    >
                        <QuestionFields
                            value={form.data.questions}
                            onChange={(questions) => form.setData('questions', questions)}
                            errors={form.errors}
                        />
                        {canSetWaiver ? (
                            <div className="grid gap-2">
                                <Label htmlFor="event-waiver">{t('event.waiver')}</Label>
                                <Textarea
                                    id="event-waiver"
                                    rows={5}
                                    maxLength={5000}
                                    value={form.data.waiver}
                                    onChange={(change) => form.setData('waiver', change.target.value)}
                                    aria-describedby="event-waiver-help"
                                />
                                <p id="event-waiver-help" className="text-muted-foreground text-sm">
                                    {t('event.waiverHelp')}
                                </p>
                                <InputError message={form.errors.waiver} />
                            </div>
                        ) : (
                            <p className="text-muted-foreground text-sm">{t('event.waiverLeaders')}</p>
                        )}
                    </FormSection>

                    <FormSection
                        title={t('event.partExtras')}
                        collapsible
                        errors={form.errors}
                        open={form.data.photos || Object.values(form.data.access).some(Boolean) || hasErrorIn('access', 'photos', 'category_ids')}
                        summary={t('event.extrasSummary')}
                    >
                        <AccessFields value={form.data.access} onChange={(access) => form.setData('access', access)} />
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={form.data.photos} onCheckedChange={(on) => form.setData('photos', on === true)} />
                            {t('event.photos')}
                        </label>
                        <TopicFields categories={categories} value={form.data.category_ids} onChange={(ids) => form.setData('category_ids', ids)} />
                    </FormSection>

                    <SaveBar note={emailsMembers ? t('event.emailNote') : undefined} problem={form.hasErrors ? t('common.checkFields') : undefined}>
                        <label className="mr-auto flex min-w-0 flex-1 basis-32 items-center gap-2 text-sm">
                            <Checkbox checked={form.data.draft} onCheckedChange={(on) => form.setData('draft', on === true)} />
                            {t('event.draft')}
                        </label>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={back}>{t('common.cancel')}</Link>
                        </Button>
                        <Button type="submit" size="sm" disabled={form.processing}>
                            {t('common.save')}
                        </Button>
                    </SaveBar>
                </form>
            </PageBody>
        </AppLayout>
    );
}
