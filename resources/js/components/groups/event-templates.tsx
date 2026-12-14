import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';
import { router, useForm } from '@inertiajs/react';

export type Template = { id: number; name: string };

/** On the new event form: start from a saved template, or remove one. */
export function TemplatePicker({ group, templates }: { group: string; templates: Template[] }) {
    if (templates.length === 0) {
        return null;
    }

    return (
        <div className="border-sidebar-border/70 grid gap-2 rounded-lg border p-3">
            <Label htmlFor="event-template">{t('template.start')}</Label>
            <select
                id="event-template"
                defaultValue=""
                onChange={(change) =>
                    change.target.value !== '' && router.get(route('groups.events.create', { group, template: change.target.value }))
                }
                className="border-input bg-background h-9 rounded-md border px-3 text-sm"
            >
                <option value="">{t('template.choose')}</option>
                {templates.map((template) => (
                    <option key={template.id} value={template.id}>
                        {template.name}
                    </option>
                ))}
            </select>
            <details className="text-sm">
                <summary className="cursor-pointer">{t('template.manage')}</summary>
                <ul className="mt-2 flex flex-col gap-1">
                    {templates.map((template) => (
                        <li key={template.id} className="flex items-center justify-between gap-3">
                            <span>{template.name}</span>
                            <button
                                type="button"
                                className="text-muted-foreground text-xs underline underline-offset-4"
                                onClick={() => router.delete(route('groups.templates.destroy', [group, template.id]))}
                            >
                                {t('common.remove')}
                                <span className="sr-only"> {template.name}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            </details>
        </div>
    );
}

/** On an event's page: keep its details to start later events from. */
export function SaveTemplate({ group, uuid, title }: { group: string; uuid: string; title: string }) {
    const form = useForm({ name: title.slice(0, 100) });

    return (
        <details className="border-sidebar-border/70 rounded-lg border p-3">
            <summary className="cursor-pointer text-sm font-medium">{t('template.save')}</summary>
            <form
                className="mt-3 flex flex-col gap-2"
                onSubmit={(submitted) => {
                    submitted.preventDefault();
                    form.post(route('groups.events.template', [group, uuid]), { preserveScroll: true });
                }}
            >
                <Label htmlFor="template-name">{t('template.name')}</Label>
                <Input
                    id="template-name"
                    value={form.data.name}
                    maxLength={100}
                    required
                    onChange={(change) => form.setData('name', change.target.value)}
                />
                <p className="text-muted-foreground text-sm">{t('template.help')}</p>
                <InputError message={form.errors.name} />
                <div>
                    <Button type="submit" size="sm" disabled={form.processing}>
                        {t('common.save')}
                    </Button>
                </div>
            </form>
        </details>
    );
}
