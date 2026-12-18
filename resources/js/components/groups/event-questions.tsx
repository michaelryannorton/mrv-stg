import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { t } from '@/lib/i18n';

export type Question = {
    id?: string;
    label: string;
    kind: 'text' | 'choice';
    required: boolean;
    options: string[];
};

const MOST = 8;

interface QuestionFieldsProps {
    value: Question[];
    onChange: (questions: Question[]) => void;
    errors: Record<string, string | undefined>;
    /** The field the list is sent under; an event's is 'questions', a group's for people who ask to join is 'join_questions'. */
    name?: string;
    most?: number;
    title?: string;
    help?: string;
}

/** The questions a person answers when they sign up, as the leader writes them. */
export function QuestionFields({ value, onChange, errors, name = 'questions', most = MOST, title, help }: QuestionFieldsProps) {
    const change = (index: number, part: Partial<Question>) => onChange(value.map((was, at) => (at === index ? { ...was, ...part } : was)));

    return (
        <fieldset className="grid gap-3">
            <legend className="mb-2 text-sm font-medium">{title ?? t('question.title')}</legend>
            <p className="text-muted-foreground text-sm">{help ?? t('question.help')}</p>
            {value.map((question, index) => (
                <div key={index} className="border-sidebar-border/70 grid gap-2 rounded-lg border p-3">
                    <Label htmlFor={`${name}-${index}`}>{t('question.label', { number: index + 1 })}</Label>
                    <Input
                        id={`${name}-${index}`}
                        value={question.label}
                        maxLength={200}
                        required
                        onChange={(typed) => change(index, { label: typed.target.value })}
                    />
                    <InputError message={errors[`${name}.${index}.label`]} />
                    <Label htmlFor={`${name}-${index}-kind`}>{t('question.kind')}</Label>
                    <select
                        id={`${name}-${index}-kind`}
                        value={question.kind}
                        onChange={(chosen) => change(index, { kind: chosen.target.value as Question['kind'] })}
                        className="border-input bg-card h-9 rounded-md border px-3 text-sm"
                    >
                        <option value="text">{t('question.text')}</option>
                        <option value="choice">{t('question.choice')}</option>
                    </select>
                    {question.kind === 'choice' && (
                        <>
                            <Label htmlFor={`${name}-${index}-options`}>{t('question.options')}</Label>
                            <Textarea
                                id={`${name}-${index}-options`}
                                rows={3}
                                value={question.options.join('\n')}
                                onChange={(typed) => change(index, { options: typed.target.value.split('\n') })}
                            />
                            <InputError
                                message={
                                    errors[`${name}.${index}.options`] ??
                                    Object.entries(errors).find(([key]) => key.startsWith(`${name}.${index}.options.`))?.[1]
                                }
                            />
                        </>
                    )}
                    <div className="flex items-center justify-between gap-3">
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={question.required} onCheckedChange={(on) => change(index, { required: on === true })} />
                            {t('question.required')}
                        </label>
                        <Button type="button" variant="ghost" size="sm" onClick={() => onChange(value.filter((_, at) => at !== index))}>
                            {t('common.remove')}
                            <span className="sr-only"> {t('question.label', { number: index + 1 })}</span>
                        </Button>
                    </div>
                </div>
            ))}
            {value.length < most && (
                <div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => onChange([...value, { label: '', kind: 'text', required: false, options: [] }])}
                    >
                        {t('question.add')}
                    </Button>
                </div>
            )}
            <InputError message={errors[name]} />
        </fieldset>
    );
}
