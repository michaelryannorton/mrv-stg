import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { clearedLine, OPEN_BASES, restrictionText, RIGHTS_BASES, RIGHTS_STATUS, type RightsInfo, type RightsValues } from '@/lib/pictures';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/**
 * The rights record of one picture: the status, the basis, the proof and an end date. A picture is shown to visitors only when it is ticked
 * for the page and its rights are Cleared. An editor clears public-domain and open-license pictures; any other basis needs an administrator.
 */
const selectClass = 'border-input bg-card h-9 w-full min-w-0 rounded-md border px-3 text-sm';

export function RightsFields({
    id,
    values,
    errors,
    info,
    onChange,
}: {
    id: string;
    values: RightsValues;
    errors: Partial<Record<keyof RightsValues, string>>;
    /** What is stored now; absent on a new picture. */
    info?: RightsInfo;
    onChange: (key: keyof RightsValues, value: string | boolean) => void;
}) {
    const { auth } = usePage<SharedData>().props;
    const admin = auth.roles.includes('administrator');
    const open = OPEN_BASES.includes(values.rights_basis);
    const restriction = info ? restrictionText(info.restriction) : '';

    return (
        <fieldset className="bg-muted/40 grid gap-3 rounded-lg border p-3">
            <legend className="px-1 text-sm font-medium">Rights to show this picture</legend>
            {info && (
                <div className="flex flex-wrap items-center gap-2 text-sm">
                    <Badge variant={info.shown ? 'default' : 'outline'}>{info.shown ? 'Shown to visitors' : 'Not shown to visitors'}</Badge>
                    <span>{clearedLine(info)}</span>
                    {restriction && <Badge variant="secondary">License: {restriction}</Badge>}
                </div>
            )}
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="grid content-start gap-2">
                    <Label htmlFor={`${id}-status`}>Rights status</Label>
                    <select
                        id={`${id}-status`}
                        className={selectClass}
                        value={values.rights_status}
                        onChange={(e) => onChange('rights_status', e.target.value)}
                    >
                        {Object.entries(RIGHTS_STATUS).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.rights_status} />
                </div>
                <div className="grid content-start gap-2">
                    <Label htmlFor={`${id}-basis`}>On what basis</Label>
                    <select
                        id={`${id}-basis`}
                        className={selectClass}
                        value={values.rights_basis}
                        onChange={(e) => onChange('rights_basis', e.target.value)}
                    >
                        <option value="">Choose</option>
                        {Object.entries(RIGHTS_BASES).map(([key, label]) => (
                            <option key={key} value={key} disabled={!admin && !OPEN_BASES.includes(key) && key !== values.rights_basis}>
                                {label}
                                {!admin && !OPEN_BASES.includes(key) ? ' (an administrator clears this)' : ''}
                            </option>
                        ))}
                    </select>
                    <InputError message={errors.rights_basis} />
                </div>
            </div>
            <div className="grid content-start gap-2">
                <Label htmlFor={`${id}-evidence`}>{open ? 'What shows the license (optional)' : 'What shows the permission'}</Label>
                <Input id={`${id}-evidence`} value={values.rights_evidence} onChange={(e) => onChange('rights_evidence', e.target.value)} />
                <p className="text-muted-foreground text-xs">
                    {open
                        ? 'The page that states the license is the source address above.'
                        : 'For example "email from J. Smith, 2026-12-10". Required to clear on this basis.'}
                </p>
                <InputError message={errors.rights_evidence} />
            </div>
            <div className="grid content-start gap-2 sm:w-56">
                <Label htmlFor={`${id}-expires`}>Permission ends on (optional)</Label>
                <Input
                    id={`${id}-expires`}
                    type="date"
                    value={values.rights_expires_on}
                    onChange={(e) => onChange('rights_expires_on', e.target.value)}
                />
                <InputError message={errors.rights_expires_on} />
            </div>
            {info?.source === 'import' && info.status === 'cleared' && (
                <div className="flex items-start gap-2">
                    <Checkbox id={`${id}-confirm`} checked={values.rights_confirm} onCheckedChange={(v) => onChange('rights_confirm', v === true)} />
                    <Label htmlFor={`${id}-confirm`} className="leading-snug font-normal">
                        I have checked the license against its source page
                    </Label>
                </div>
            )}
        </fieldset>
    );
}
