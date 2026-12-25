import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { NO_AI_EXPLANATION, NO_AI_LABEL } from '@/lib/pictures';
import { Info } from 'lucide-react';
import { useState } from 'react';

/**
 * The box every form that adds an image carries: the image was not created or altered by AI tools. The "i" button opens
 * the explanation in place, so it also works by touch and keyboard.
 */
export function NoAiConfirm({
    id,
    checked,
    onChange,
    error,
}: {
    id: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    error?: string;
}) {
    const [open, setOpen] = useState(false);
    const explanation = `${id}-explanation`;

    return (
        <div className="grid gap-2">
            <div className="flex items-start gap-2">
                <Checkbox id={id} checked={checked} onCheckedChange={(value) => onChange(value === true)} />
                <Label htmlFor={id} className="leading-snug font-normal">
                    {NO_AI_LABEL}
                </Label>
                <button
                    type="button"
                    aria-label="What this means and why it matters"
                    aria-expanded={open}
                    aria-controls={explanation}
                    onClick={() => setOpen((on) => !on)}
                    className="text-muted-foreground hover:text-foreground focus-visible:ring-ring mt-0.5 inline-flex size-5 shrink-0 items-center justify-center rounded-full focus-visible:ring-2 focus-visible:outline-none"
                >
                    <Info className="size-4" aria-hidden="true" />
                </button>
            </div>
            {open && (
                <div id={explanation} className="bg-muted text-muted-foreground grid gap-2 rounded-md p-3 text-xs">
                    {NO_AI_EXPLANATION.map((paragraph) => (
                        <p key={paragraph}>{paragraph}</p>
                    ))}
                </div>
            )}
            <InputError message={error} />
        </div>
    );
}
