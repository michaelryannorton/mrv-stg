import { QuestionFields, type Question } from '@/components/groups/event-questions';
import { GroupPicture } from '@/components/groups/group-picture';
import InputError from '@/components/input-error';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { NoAiConfirm } from '@/components/pictures/no-ai-confirm';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { t, type MessageKey } from '@/lib/i18n';
import { Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';
import { type Picture } from './types';

export type GroupValues = {
    name: string;
    slug: string;
    summary: string;
    description: string;
    welcome_message: string;
    rules: string;
    city: string;
    status: string;
    show_member_list: boolean;
    show_member_count: boolean;
    outsiders_can_answer: boolean;
    who_for: string;
    cost_note: string;
    experience_note: string;
    access_note: string;
    languages: string;
    visibility: string;
    admission: string;
    join_questions: Question[];
    moderators_can_remove: boolean;
    moderators_can_message: boolean;
    members_can_schedule: boolean;
    members_may_invite: boolean;
    bulk_invites: boolean;
    invite_followups: boolean;
    links: { label: string; url: string }[];
    category_ids: number[];
    picture: File | null;
    /** Ticked to confirm the new picture was not created or altered by AI tools. */
    no_ai?: boolean;
};

interface GroupFormProps {
    initial: GroupValues;
    categories: { id: number; name: string }[];
    statuses?: string[];
    submitLabel: string;
    /** A group's own leaders do not change its name, address or status. */
    leader?: boolean;
    /** A group's leaders choose who outside can see it only when they have been allowed to. */
    mayChooseAccess?: boolean;
    cancelHref?: string;
    /** The picture the group has now, shown above the box that replaces it. */
    currentPicture?: Picture | null;
    onSubmit: (form: ReturnType<typeof useForm<GroupValues>>) => void;
}

export default function GroupForm({
    initial,
    categories,
    statuses = [],
    submitLabel,
    leader = false,
    mayChooseAccess = true,
    cancelHref,
    currentPicture,
    onSubmit,
}: GroupFormProps) {
    const form = useForm<GroupValues>(initial);
    const { data, setData, processing } = form;
    // Errors for a list item are keyed like "links.0.url".
    const errors = form.errors as Record<string, string | undefined>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        onSubmit(form);
    };

    const hasErrorIn = (...names: string[]) => Object.keys(errors).some((key) => names.includes(key));

    const tick = (
        name:
            | 'show_member_list'
            | 'show_member_count'
            | 'outsiders_can_answer'
            | 'moderators_can_remove'
            | 'moderators_can_message'
            | 'members_can_schedule'
            | 'members_may_invite'
            | 'bulk_invites'
            | 'invite_followups',
        label: string,
    ) => (
        <label className="flex items-center gap-2 text-sm">
            <Checkbox checked={data[name]} onCheckedChange={(on) => setData(name, on === true)} />
            {label}
        </label>
    );

    const setLink = (index: number, key: 'label' | 'url', value: string) =>
        setData(
            'links',
            data.links.map((link, i) => (i === index ? { ...link, [key]: value } : link)),
        );

    const text = (name: 'name' | 'slug' | 'summary' | 'city', label: string, max: number, help?: string) => (
        <div className="grid gap-2">
            <Label htmlFor={name}>{label}</Label>
            <Input id={name} value={data[name]} maxLength={max} required={name === 'name'} onChange={(e) => setData(name, e.target.value)} />
            {help && <p className="text-muted-foreground text-xs">{help}</p>}
            <InputError message={errors[name]} />
        </div>
    );

    const detail = (name: 'who_for' | 'cost_note' | 'experience_note' | 'access_note' | 'languages', label: string, max: number) => (
        <div className="grid gap-1">
            <Label htmlFor={name}>{label}</Label>
            <Input id={name} value={data[name]} maxLength={max} onChange={(e) => setData(name, e.target.value)} />
            <InputError message={errors[name]} />
        </div>
    );

    const area = (name: 'description' | 'welcome_message' | 'rules', label: string, rows: number, help?: string) => (
        <div className="grid gap-2">
            <Label htmlFor={name}>{label}</Label>
            <Textarea id={name} rows={rows} value={data[name]} onChange={(e) => setData(name, e.target.value)} />
            {help && <p className="text-muted-foreground text-xs">{help}</p>}
            <InputError message={errors[name]} />
        </div>
    );

    return (
        <form onSubmit={submit} className="flex flex-col gap-4">
            <FormSection title={t('form.partAbout')}>
                {!leader && text('name', t('form.name'), 120)}
                {!leader && text('slug', t('form.slug'), 140, t('form.slugHelp'))}
                {text('summary', t('form.summary'), 200, t('form.summaryHelp'))}
                {text('city', t('form.city'), 80)}
                {area('description', t('form.description'), 8, t('form.descriptionHelp'))}
                <div className="grid gap-2">
                    <Label htmlFor="picture">{t('form.picture')}</Label>
                    {currentPicture && (
                        <GroupPicture picture={currentPicture} sizes="(min-width: 768px) 700px, 90vw" className="max-h-56 rounded-md" />
                    )}
                    <Input
                        id="picture"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        onChange={(e) => setData('picture', e.target.files?.[0] ?? null)}
                    />
                    <p className="text-muted-foreground text-xs">{t('form.pictureHelp')}</p>
                    <InputError message={errors.picture} />
                    {data.picture && (
                        <NoAiConfirm
                            id="group-picture-no-ai"
                            checked={data.no_ai === true}
                            onChange={(v) => setData('no_ai', v)}
                            error={errors.no_ai}
                        />
                    )}
                </div>
                <div className="grid gap-2">
                    <Label>{t('form.topics')}</Label>
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        {categories.map((category) => (
                            <label key={category.id} className="flex items-center gap-1.5 text-sm">
                                <Checkbox
                                    checked={data.category_ids.includes(category.id)}
                                    onCheckedChange={() =>
                                        setData(
                                            'category_ids',
                                            data.category_ids.includes(category.id)
                                                ? data.category_ids.filter((id) => id !== category.id)
                                                : [...data.category_ids, category.id],
                                        )
                                    }
                                />
                                {category.name}
                            </label>
                        ))}
                    </div>
                    <InputError message={errors.category_ids} />
                </div>
                <fieldset className="grid gap-2">
                    <legend className="text-sm font-medium">{t('form.links')}</legend>
                    {data.links.map((link, index) => (
                        <div key={index} className="grid gap-2 sm:grid-cols-[10rem_minmax(0,1fr)_auto]">
                            <Input
                                aria-label={t('form.linkLabel', { number: index + 1 })}
                                placeholder={t('form.linkExample')}
                                value={link.label}
                                onChange={(e) => setLink(index, 'label', e.target.value)}
                            />
                            <Input
                                aria-label={t('form.linkAddress', { number: index + 1 })}
                                placeholder="https://"
                                value={link.url}
                                onChange={(e) => setLink(index, 'url', e.target.value)}
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() =>
                                    setData(
                                        'links',
                                        data.links.filter((_, i) => i !== index),
                                    )
                                }
                            >
                                {t('common.remove')}
                            </Button>
                            <div className="sm:col-span-3">
                                <InputError message={errors[`links.${index}.label`] ?? errors[`links.${index}.url`]} />
                            </div>
                        </div>
                    ))}
                    <div>
                        <Button type="button" variant="outline" size="sm" onClick={() => setData('links', [...data.links, { label: '', url: '' }])}>
                            {t('form.addLink')}
                        </Button>
                    </div>
                </fieldset>
            </FormSection>

            <FormSection title={t('form.partWelcome')}>
                {area('welcome_message', t('form.welcome'), 3, t('form.welcomeHelp'))}
                {area('rules', t('form.rules'), 5)}
            </FormSection>

            <FormSection title={t('form.partSeen')}>
                {!leader && (
                    <div className="grid gap-2">
                        <Label htmlFor="status">{t('form.status')}</Label>
                        <Select value={data.status} onValueChange={(value) => setData('status', value)}>
                            <SelectTrigger id="status">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {statuses.map((status) => (
                                    <SelectItem key={status} value={status}>
                                        {t(`status.${status}` as MessageKey)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <p className="text-muted-foreground text-xs">{t(`form.statusHelp.${data.status}` as MessageKey)}</p>
                        <InputError message={errors.status} />
                    </div>
                )}

                <div className="grid gap-2">
                    <Label htmlFor="visibility">{t('form.visibility')}</Label>
                    {mayChooseAccess ? (
                        <Select
                            value={data.visibility}
                            onValueChange={(value) =>
                                setData((values) => ({
                                    ...values,
                                    visibility: value,
                                    // Open is for a Public group; asking is for a Public or a Listed one.
                                    admission:
                                        value === 'public' || (value === 'listed' && values.admission === 'approval')
                                            ? values.admission
                                            : 'invitation',
                                }))
                            }
                        >
                            <SelectTrigger id="visibility">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {['hidden', 'listed', 'public'].map((value) => (
                                    <SelectItem key={value} value={value}>
                                        {t(`form.visibility.${value}` as MessageKey)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    ) : (
                        <p id="visibility" className="text-sm font-medium">
                            {t(`form.visibility.${data.visibility}` as MessageKey)}
                        </p>
                    )}
                    <p className="text-muted-foreground text-xs">{t(`form.visibilityHelp.${data.visibility}` as MessageKey)}</p>
                    {!mayChooseAccess && <p className="text-muted-foreground text-xs">{t('form.visibilityLocked')}</p>}
                    <InputError message={errors.visibility} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="admission">{t('form.admission')}</Label>
                    {mayChooseAccess && data.visibility !== 'hidden' ? (
                        <Select value={data.admission} onValueChange={(value) => setData('admission', value)}>
                            <SelectTrigger id="admission">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {['invitation', 'open', 'approval']
                                    .filter((value) => value !== 'open' || data.visibility === 'public')
                                    .map((value) => (
                                        <SelectItem key={value} value={value}>
                                            {t(`form.admission.${value}` as MessageKey)}
                                        </SelectItem>
                                    ))}
                            </SelectContent>
                        </Select>
                    ) : (
                        <p id="admission" className="text-sm font-medium">
                            {t(`form.admission.${data.admission}` as MessageKey)}
                        </p>
                    )}
                    <p className="text-muted-foreground text-xs">{t(`form.admissionHelp.${data.admission}` as MessageKey)}</p>
                    {data.admission === 'open' && <p className="text-muted-foreground text-xs">{t('form.admissionMembersOnly')}</p>}
                    {data.visibility !== 'public' && (
                        <p className="text-muted-foreground text-xs">
                            {t(data.visibility === 'listed' ? 'form.admissionNeedsPublicToOpen' : 'form.admissionNeedsListed')}
                        </p>
                    )}
                    {!mayChooseAccess && <p className="text-muted-foreground text-xs">{t('form.visibilityLocked')}</p>}
                    <InputError message={errors.admission} />
                </div>

                {data.admission === 'approval' && (
                    <QuestionFields
                        name="join_questions"
                        most={3}
                        value={data.join_questions}
                        onChange={(questions) => setData('join_questions', questions)}
                        errors={errors}
                        title={t('joinQuestion.title')}
                        help={t('joinQuestion.help')}
                    />
                )}

                {tick('show_member_count', t('form.showMemberCount'))}
                {tick('outsiders_can_answer', t('form.outsidersAnswer'))}
                {tick('show_member_list', t('form.showMembers'))}
            </FormSection>

            <FormSection
                title={t('form.publicDetails')}
                description={t('form.publicDetailsHelp')}
                collapsible
                open={
                    [data.who_for, data.cost_note, data.experience_note, data.access_note, data.languages].some(Boolean) ||
                    hasErrorIn('who_for', 'cost_note', 'experience_note', 'access_note', 'languages')
                }
                summary={t('form.optional')}
            >
                {detail('who_for', t('form.whoFor'), 300)}
                {detail('cost_note', t('form.cost'), 200)}
                {detail('experience_note', t('form.experience'), 200)}
                {detail('access_note', t('form.access'), 500)}
                {detail('languages', t('form.languages'), 100)}
            </FormSection>

            <FormSection title={t('form.partRights')}>
                {tick('moderators_can_remove', t('form.moderatorsRemove'))}
                {tick('moderators_can_message', t('form.moderatorsMessage'))}
                {tick('members_can_schedule', t('form.membersSchedule'))}
                {tick('members_may_invite', t('form.membersInvite'))}
                {tick('bulk_invites', t('form.bulkInvites'))}
                {tick('invite_followups', t('form.inviteFollowups'))}
            </FormSection>

            <SaveBar problem={form.hasErrors ? t('common.checkFields') : undefined}>
                <Button variant="outline" asChild>
                    <Link href={cancelHref ?? route('admin.groups.index')}>{t('common.cancel')}</Link>
                </Button>
                <Button type="submit" disabled={processing}>
                    {submitLabel}
                </Button>
            </SaveBar>
        </form>
    );
}
