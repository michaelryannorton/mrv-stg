import { JoinLayout } from '@/components/groups/join-layout';
import { t } from '@/lib/i18n';
import { Link } from '@inertiajs/react';

export default function InvalidInvitation() {
    return (
        <JoinLayout title={t('join.invalidTitle')}>
            <p className="text-muted-foreground text-center text-sm">{t('join.invalid')}</p>
            <p className="text-center text-sm">
                <Link href={route('groups.join.code')} className="underline underline-offset-4">
                    {t('join.typeCode')}
                </Link>
            </p>
        </JoinLayout>
    );
}
