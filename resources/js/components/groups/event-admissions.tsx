import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';

export type Admission = { id?: string; name: string; capacity: string; members_only?: boolean };

const MOST = 6;

interface AdmissionFieldsProps {
    value: Admission[];
    onChange: (kinds: Admission[]) => void;
    errors: Record<string, string | undefined>;
}

/** Kinds of place an event offers, each with a limit of its own, as the leader writes them. */
export function AdmissionFields({ value, onChange, errors }: AdmissionFieldsProps) {
    const change = (index: number, part: Partial<Admission>) => onChange(value.map((was, at) => (at === index ? { ...was, ...part } : was)));

    return (
        <fieldset className="grid gap-3">
            <legend className="mb-2 text-sm font-medium">{t('admission.title')}</legend>
            <p className="text-muted-foreground text-sm">{t('admission.help')}</p>
            {value.map((kind, index) => (
                <div
                    key={kind.id ?? index}
                    className="border-sidebar-border/70 grid gap-2 rounded-lg border p-3 sm:grid-cols-[1fr_9rem_auto] sm:items-end"
                >
                    <div className="grid gap-1">
                        <Label htmlFor={`admission-${index}-name`}>{t('admission.name', { number: index + 1 })}</Label>
                        <Input
                            id={`admission-${index}-name`}
                            value={kind.name}
                            maxLength={40}
                            required
                            onChange={(typed) => change(index, { name: typed.target.value })}
                        />
                        <InputError message={errors[`admissions.${index}.name`]} />
                    </div>
                    <div className="grid gap-1">
                        <Label htmlFor={`admission-${index}-capacity`}>{t('admission.capacity')}</Label>
                        <Input
                            id={`admission-${index}-capacity`}
                            type="number"
                            min={1}
                            max={1000}
                            value={kind.capacity}
                            onChange={(typed) => change(index, { capacity: typed.target.value })}
                        />
                        <InputError message={errors[`admissions.${index}.capacity`]} />
                    </div>
                    <label className="flex items-center gap-2 text-sm sm:col-span-3">
                        <Checkbox checked={kind.members_only === true} onCheckedChange={(on) => change(index, { members_only: on === true })} />
                        {t('admission.membersOnly')}
                    </label>
                    <Button type="button" variant="ghost" size="sm" onClick={() => onChange(value.filter((_, at) => at !== index))}>
                        {t('common.remove')}
                        <span className="sr-only"> {t('admission.name', { number: index + 1 })}</span>
                    </Button>
                </div>
            ))}
            {value.length < MOST && (
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => onChange([...value, { name: '', capacity: '', members_only: false }])}
                    >
                        {t('admission.add')}
                    </Button>
                </div>
            )}
        </fieldset>
    );
}
