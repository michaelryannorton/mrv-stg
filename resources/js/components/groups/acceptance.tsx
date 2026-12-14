import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { rich, t } from '@/lib/i18n';

interface AcceptanceProps {
    adult: boolean;
    terms: boolean;
    onChange: (key: 'adult' | 'terms', value: boolean) => void;
    errors: { adult?: string; terms?: string };
    hasRules: boolean;
}

/** The two statements a person makes before joining. The links open apart, so the form keeps what was typed. */
export function Acceptance({ adult, terms, onChange, errors, hasRules }: AcceptanceProps) {
    const link = (name: 'groups.join.terms' | 'groups.join.privacy', label: string) => (
        <a href={route(name)} target="_blank" rel="noopener" className="underline underline-offset-4">
            {label}
        </a>
    );

    return (
        <div className="grid gap-3 text-sm">
            <div className="grid gap-1">
                <div className="flex items-start gap-2">
                    <Checkbox id="accept-adult" checked={adult} onCheckedChange={(on) => onChange('adult', on === true)} className="mt-0.5" />
                    <label htmlFor="accept-adult">{t('statements.adult')}</label>
                </div>
                <InputError message={errors.adult} />
            </div>
            <div className="grid gap-1">
                <div className="flex items-start gap-2">
                    <Checkbox id="accept-terms" checked={terms} onCheckedChange={(on) => onChange('terms', on === true)} className="mt-0.5" />
                    <label htmlFor="accept-terms">
                        {rich(hasRules ? 'statements.termsAndRules' : 'statements.terms', {
                            terms: link('groups.join.terms', t('statements.termsLink')),
                            privacy: link('groups.join.privacy', t('statements.privacyLink')),
                        })}
                    </label>
                </div>
                <InputError message={errors.terms} />
            </div>
        </div>
    );
}
