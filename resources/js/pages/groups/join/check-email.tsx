import { JoinLayout } from '@/components/groups/join-layout';
import { t } from '@/lib/i18n';

export default function CheckEmail({ email, group }: { email: string; group: string }) {
    return (
        <JoinLayout title={t('join.checkTitle')}>
            <p className="text-muted-foreground text-center text-sm">{t('join.checkSent', { email, group })}</p>
            <p className="text-muted-foreground text-center text-sm">{t('join.checkSpam')}</p>
        </JoinLayout>
    );
}
