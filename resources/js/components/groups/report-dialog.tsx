import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useReturnFocus } from '@/hooks/use-return-focus';
import { t } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface ReportDialogProps {
    title: string;
    action: string;
    categories: Record<string, string>;
    /** Offer to block the person at the same time. */
    offerBlock?: boolean;
    /** What is reported is no longer shown to the person who reports it. */
    hides?: boolean;
    onClose: () => void;
}

export function ReportDialog({ title, action, categories, offerBlock = false, hides = false, onClose }: ReportDialogProps) {
    const returnFocus = useReturnFocus();
    const form = useForm({ category: '', description: '', wants_contact: false as boolean, block: false as boolean });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(action, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(next) => !next && onClose()}>
            <DialogContent {...returnFocus}>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        {t('report.intro')}
                        {hides && ` ${t('report.hides')}`}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="flex flex-col gap-3">
                    <div className="grid gap-2">
                        <Label htmlFor="report-category">{t('report.about')}</Label>
                        <Select value={form.data.category} onValueChange={(value) => form.setData('category', value)}>
                            <SelectTrigger id="report-category">
                                <SelectValue placeholder={t('report.choose')} />
                            </SelectTrigger>
                            <SelectContent>
                                {Object.entries(categories).map(([value, label]) => (
                                    <SelectItem key={value} value={value}>
                                        {label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.category} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="report-description">{t('report.what')}</Label>
                        <textarea
                            id="report-description"
                            rows={4}
                            maxLength={2000}
                            className="border-input bg-card rounded-md border px-3 py-2 text-sm"
                            value={form.data.description}
                            onChange={(e) => form.setData('description', e.target.value)}
                        />
                        <InputError message={form.errors.description} />
                    </div>
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={form.data.wants_contact} onCheckedChange={(on) => form.setData('wants_contact', on === true)} />
                        {t('report.contact')}
                    </label>
                    {offerBlock && (
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={form.data.block} onCheckedChange={(on) => form.setData('block', on === true)} />
                            {t('report.alsoBlock')}
                        </label>
                    )}
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>
                            {t('common.cancel')}
                        </Button>
                        <Button type="submit" disabled={form.processing || form.data.category === ''}>
                            {t('report.send')}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
