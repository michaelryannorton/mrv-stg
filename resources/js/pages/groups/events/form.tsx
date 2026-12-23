import { AdmissionFields, type Admission } from '@/components/groups/event-admissions';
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
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';

type Values = {
    title: string;
    description: string;
    formatted: boolean;
    publish_at: string;
    waitlist_mode: string;
    offer_hours: string;
    self_check_in: boolean;
    require_code: boolean;
    online_option: boolean;
    online_capacity: string;
    guest_check_in: boolean;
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
    admissions: Admission[];
    guest_questions: boolean;
    waiver: string;
    /** Whether to email those going or waiting if the waiver text is changed by this save. */
    notify_waiver: boolean;
    /** A short reason for the change, shown in the email. */
    waiver_note: string;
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
    waiverAudience: number;
    towns: { id: number; name: string }[];
    groupCity: string | null;
}

const BLANK: Values = {
    title: '',
    description: '',
    formatted: false,
    publish_at: '',
    waitlist_mode: 'auto',
    offer_hours: '24',
    self_check_in: false,
    require_code: false,
    online_option: false,
    online_capacity: '',
    guest_check_in: false,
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
    admissions: [],
    guest_questions: false,
    waiver: '',
    notify_waiver: true,
    waiver_note: '',
    outdoors: false,
    weather_city_id: '',
};

export default function EventForm(props: FormProps) {
    const {
        group,
        event,
        copy,
        series,
        canBePublic,
        places,
        categories,
        groupTopics,
        templates,
        postponed,
        canSetWaiver,
        waiverAudience,
        towns,
        groupCity,
    } = props;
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
            admissions: data.admissions.map((kind) => ({ ...kind, capacity: kind.capacity })),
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
            | 'online_capacity'
            | 'until'
            | 'opens_days'
            | 'closes_hours'
            | 'offer_hours',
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
        <MemberLayout breadcrumbs={breadcrumbs}>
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
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox checked={form.data.formatted} onCheckedChange={(on) => form.setData('formatted', on === true)} />
                                {t('event.formatted')}
                            </label>
                            <p className="text-muted-foreground text-xs">{t('event.formattedHelp')}</p>
                        </div>
                    </FormSection>

                    <FormSection title={t('event.partWhere')}>
                        <PlacePicker places={places} onPick={(picked) => form.setData((data) => ({ ...data, ...picked }))} />
                        {field('place', t('event.place'), 'text', t('event.placeHelp'))}
                        {field('address', t('event.address'), 'text', t('event.addressHelp'))}
                        {field('join_url', t('event.link'), 'url', t('event.linkHelp'))}
                        {form.data.join_url.trim() !== '' && (
                            <>
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={form.data.online_option}
                                        onCheckedChange={(on) => form.setData('online_option', on === true)}
                                    />
                                    {t('event.onlineOption')}
                                </label>
                                <InputError message={form.errors.online_option} />
                                {form.data.online_option &&
                                    field('online_capacity', t('event.onlineCapacity'), 'number', t('event.onlineCapacityHelp'))}
                            </>
                        )}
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
                        <AdmissionFields value={form.data.admissions} onChange={(kinds) => form.setData('admissions', kinds)} errors={form.errors} />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid content-start gap-2">
                                <Label htmlFor="event-waitlist-mode">{t('event.waitlistMode')}</Label>
                                <select
                                    id="event-waitlist-mode"
                                    value={form.data.waitlist_mode}
                                    onChange={(change) => form.setData('waitlist_mode', change.target.value)}
                                    className="border-input bg-card h-9 w-full min-w-0 rounded-md border px-3 text-sm"
                                >
                                    <option value="auto">{t('event.waitlistAuto')}</option>
                                    <option value="offer">{t('event.waitlistOffer')}</option>
                                    <option value="manual">{t('event.waitlistManual')}</option>
                                </select>
                                <InputError message={form.errors.waitlist_mode} />
                            </div>
                            {form.data.waitlist_mode === 'offer' && field('offer_hours', t('event.offerHours'), 'number', t('event.offerHoursHelp'))}
                        </div>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={form.data.self_check_in} onCheckedChange={(on) => form.setData('self_check_in', on === true)} />
                            {t('event.selfCheckIn')}
                        </label>
                        <p className="text-muted-foreground -mt-2 text-xs">{t('event.selfCheckInHelp')}</p>
                        {form.data.self_check_in && (
                            <label className="flex items-center gap-2 pl-6 text-sm">
                                <Checkbox checked={form.data.require_code} onCheckedChange={(on) => form.setData('require_code', on === true)} />
                                {t('event.requireCode')}
                            </label>
                        )}
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={form.data.guest_check_in} onCheckedChange={(on) => form.setData('guest_check_in', on === true)} />
                            {t('event.guestCheckIn')}
                        </label>
                        <p className="text-muted-foreground -mt-2 text-xs">{t('event.guestCheckInHelp')}</p>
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
                        {form.data.questions.length > 0 && (
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={form.data.guest_questions}
                                    onCheckedChange={(on) => form.setData('guest_questions', on === true)}
                                />
                                {t('event.guestQuestions')}
                            </label>
                        )}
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
                                {event &&
                                    waiverAudience > 0 &&
                                    form.data.waiver.trim() !== '' &&
                                    form.data.waiver.trim() !== (event.waiver ?? '').trim() && (
                                        <div className="flex flex-col gap-2">
                                            <label className="flex items-center gap-2 text-sm">
                                                <Checkbox
                                                    checked={form.data.notify_waiver}
                                                    onCheckedChange={(on) => form.setData('notify_waiver', on === true)}
                                                />
                                                {waiverAudience === 1 ? t('event.waiverTellOne') : t('event.waiverTell', { count: waiverAudience })}
                                            </label>
                                            {form.data.notify_waiver && (
                                                <div className="grid gap-1">
                                                    <Label htmlFor="waiver-note">{t('event.waiverNote')}</Label>
                                                    <Input
                                                        id="waiver-note"
                                                        maxLength={200}
                                                        value={form.data.waiver_note}
                                                        onChange={(e) => form.setData('waiver_note', e.target.value)}
                                                    />
                                                    <InputError message={form.errors.waiver_note} />
                                                </div>
                                            )}
                                        </div>
                                    )}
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

                    {form.data.draft && (
                        <div className="grid gap-1">
                            <Label htmlFor="event-publish-at">{t('event.publishAt')}</Label>
                            <Input
                                id="event-publish-at"
                                type="datetime-local"
                                value={form.data.publish_at}
                                onChange={(change) => form.setData('publish_at', change.target.value)}
                                className="max-w-xs"
                            />
                            <p className="text-muted-foreground text-xs">{t('event.publishAtHelp')}</p>
                            <InputError message={form.errors.publish_at} />
                        </div>
                    )}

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
        </MemberLayout>
    );
}
