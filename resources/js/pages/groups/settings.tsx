import { type Question } from '@/components/groups/event-questions';
import { Flash } from '@/components/groups/flash';
import GroupForm, { type GroupValues } from '@/components/groups/group-form';
import { GroupFrame } from '@/components/groups/group-frame';
import { type Picture } from '@/components/groups/types';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';

interface SettingsProps {
    group: {
        name: string;
        slug: string;
        summary: string | null;
        description: string | null;
        welcome_message: string | null;
        rules: string | null;
        city: string | null;
        status: string;
        show_member_list: boolean;
        show_member_count: boolean;
        outsiders_can_answer: boolean;
        who_for: string | null;
        cost_note: string | null;
        experience_note: string | null;
        access_note: string | null;
        languages: string | null;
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
        picture: Picture | null;
    };
    mayChooseAccess: boolean;
    categories: { id: number; name: string }[];
    closing: { may: boolean; day: string | null; dayText: string | null; note: string | null; earliest: string; latest: string };
}

export default function GroupSettings({ group, mayChooseAccess, categories, closing }: SettingsProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('settings.breadcrumb'), href: `/groups/${group.slug}/settings` },
    ];

    const initial: GroupValues = {
        name: group.name,
        slug: group.slug,
        summary: group.summary ?? '',
        description: group.description ?? '',
        welcome_message: group.welcome_message ?? '',
        rules: group.rules ?? '',
        city: group.city ?? '',
        status: group.status,
        show_member_list: group.show_member_list,
        show_member_count: group.show_member_count,
        outsiders_can_answer: group.outsiders_can_answer,
        who_for: group.who_for ?? '',
        cost_note: group.cost_note ?? '',
        experience_note: group.experience_note ?? '',
        access_note: group.access_note ?? '',
        languages: group.languages ?? '',
        visibility: group.visibility,
        admission: group.admission,
        join_questions: group.join_questions,
        moderators_can_remove: group.moderators_can_remove,
        moderators_can_message: group.moderators_can_message,
        members_can_schedule: group.members_can_schedule,
        members_may_invite: group.members_may_invite,
        bulk_invites: group.bulk_invites,
        invite_followups: group.invite_followups,
        links: group.links,
        category_ids: group.category_ids,
        picture: null,
    };

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('settings.title', { group: group.name })} />
            <GroupFrame current="manage" above={<Flash />}>
                <div className="flex w-full max-w-3xl flex-col gap-4">
                    <p className="text-muted-foreground text-sm">{t('settings.note')}</p>
                    <GroupForm
                        key={group.picture?.src ?? group.slug}
                        leader
                        mayChooseAccess={mayChooseAccess}
                        currentPicture={group.picture}
                        initial={initial}
                        categories={categories}
                        submitLabel={t('common.save')}
                        cancelHref={route('groups.show', group.slug)}
                        onSubmit={(form) => {
                            // A file cannot be sent with PUT, so the method travels as a field.
                            form.transform((data) => ({ ...data, _method: 'put' }));
                            form.post(route('groups.settings.update', group.slug), { forceFormData: true });
                        }}
                    />
                    {closing.may && <ClosingPanel slug={group.slug} closing={closing} />}
                </div>
            </GroupFrame>
        </MemberLayout>
    );
}

/** Set the day the group closes, or take it back. For the owner and administrators. */
function ClosingPanel({ slug, closing }: { slug: string; closing: SettingsProps['closing'] }) {
    const form = useForm({ day: closing.day ?? '', note: closing.note ?? '' });

    return (
        <Panel title={t('closing.title')}>
            <div className="flex flex-col gap-3">
                <p className="text-muted-foreground text-sm">{t('closing.help')}</p>
                {closing.dayText ? (
                    <div className="flex flex-wrap items-center gap-3">
                        <p className="text-sm font-medium">{t('closing.planned', { day: closing.dayText })}</p>
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => router.delete(route('groups.closing.destroy', slug), { preserveScroll: true })}
                        >
                            {t('closing.keep')}
                        </Button>
                    </div>
                ) : (
                    <form
                        className="flex flex-col gap-3"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.post(route('groups.closing.store', slug), { preserveScroll: true });
                        }}
                    >
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="closing-day">{t('closing.day')}</Label>
                            <Input
                                id="closing-day"
                                type="date"
                                min={closing.earliest}
                                max={closing.latest}
                                value={form.data.day}
                                onChange={(event) => form.setData('day', event.target.value)}
                                className="w-48"
                            />
                            {form.errors.day && <p className="text-destructive text-sm">{form.errors.day}</p>}
                        </div>
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="closing-note">{t('closing.note')}</Label>
                            <Textarea
                                id="closing-note"
                                rows={3}
                                maxLength={1000}
                                value={form.data.note}
                                onChange={(event) => form.setData('note', event.target.value)}
                            />
                        </div>
                        <div>
                            <Button type="submit" size="sm" disabled={form.processing || form.data.day === ''}>
                                {t('closing.set')}
                            </Button>
                        </div>
                    </form>
                )}
            </div>
        </Panel>
    );
}
