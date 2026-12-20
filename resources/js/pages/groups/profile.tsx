import { Flash } from '@/components/groups/flash';
import { GroupFrame } from '@/components/groups/group-frame';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';

interface ProfileProps {
    group: { name: string; slug: string };
    values: { nickname: string; introduction: string; member_tag: string };
}

/** What a member says about themselves inside one group. */
export default function GroupProfile({ group, values }: ProfileProps) {
    const form = useForm(values);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('profile.title'), href: `/groups/${group.slug}/profile` },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('profile.pageTitle', { group: group.name })} />
            <GroupFrame current="overview" above={<Flash />}>
                <Panel title={t('profile.title')}>
                    <form
                        className="flex max-w-xl flex-col gap-4"
                        onSubmit={(event) => {
                            event.preventDefault();
                            form.put(route('groups.profile.update', group.slug), { preserveScroll: true });
                        }}
                    >
                        <p className="text-muted-foreground text-sm">{t('profile.note')}</p>
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="nickname">{t('profile.nickname')}</Label>
                            <Input
                                id="nickname"
                                maxLength={40}
                                value={form.data.nickname}
                                onChange={(event) => form.setData('nickname', event.target.value)}
                            />
                            <p className="text-muted-foreground text-xs">{t('profile.nicknameHelp')}</p>
                            {form.errors.nickname && <p className="text-destructive text-sm">{form.errors.nickname}</p>}
                        </div>
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="member_tag">{t('profile.tag')}</Label>
                            <Input
                                id="member_tag"
                                maxLength={30}
                                value={form.data.member_tag}
                                onChange={(event) => form.setData('member_tag', event.target.value)}
                            />
                            <p className="text-muted-foreground text-xs">{t('profile.tagHelp')}</p>
                            {form.errors.member_tag && <p className="text-destructive text-sm">{form.errors.member_tag}</p>}
                        </div>
                        <div className="flex flex-col gap-1">
                            <Label htmlFor="introduction">{t('profile.introduction')}</Label>
                            <Textarea
                                id="introduction"
                                rows={4}
                                maxLength={500}
                                value={form.data.introduction}
                                onChange={(event) => form.setData('introduction', event.target.value)}
                            />
                            <p className="text-muted-foreground text-xs">{t('profile.introductionHelp')}</p>
                            {form.errors.introduction && <p className="text-destructive text-sm">{form.errors.introduction}</p>}
                        </div>
                        <div>
                            <Button type="submit" disabled={form.processing}>
                                {t('common.save')}
                            </Button>
                        </div>
                    </form>
                </Panel>
            </GroupFrame>
        </MemberLayout>
    );
}
