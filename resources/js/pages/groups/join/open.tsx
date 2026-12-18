import { type TextNode } from '@/blocks/rich-text';
import { Acceptance } from '@/components/groups/acceptance';
import { GroupPicture } from '@/components/groups/group-picture';
import { GroupText } from '@/components/groups/group-text';
import { JoinLayout } from '@/components/groups/join-layout';
import { type Picture } from '@/components/groups/types';
import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface OpenJoinProps {
    slug: string;
    needsTerms: boolean;
    group: { name: string; city: string | null; picture: Picture | null; rules: TextNode[] };
}

/** The second step of joining a group on one's own: the rules, then the button. */
export default function OpenJoin({ slug, needsTerms, group }: OpenJoinProps) {
    const form = useForm({ adult: false, terms: false });
    const errors = form.errors as Record<string, string | undefined>;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.open-join.store', slug));
    };

    return (
        <JoinLayout title={t('join.title', { group: group.name })} description={group.city ?? ''}>
            <div className="flex flex-col gap-3">
                <GroupPicture picture={group.picture} sizes="384px" className="rounded-md" />
                {group.rules.length > 0 && (
                    <div className="bg-muted rounded-lg p-3">
                        <h2 className="mb-2 text-sm font-medium">{t('group.rules')}</h2>
                        <GroupText nodes={group.rules} />
                    </div>
                )}
            </div>

            <p className="text-muted-foreground text-center text-sm">{t(group.rules.length > 0 ? 'join.openNote' : 'join.openNoteNoRules')}</p>

            <form onSubmit={submit} className="grid gap-4">
                {needsTerms && (
                    <Acceptance
                        adult={form.data.adult}
                        terms={form.data.terms}
                        onChange={(key, value) => form.setData((data) => ({ ...data, [key]: value }))}
                        errors={errors}
                        hasRules={group.rules.length > 0}
                    />
                )}
                <Button type="submit" disabled={form.processing}>
                    {t('join.button')}
                </Button>
                <p className="text-center text-sm">
                    <Link href={route('groups.show', slug)}>{t('common.cancel')}</Link>
                </p>
            </form>
        </JoinLayout>
    );
}
