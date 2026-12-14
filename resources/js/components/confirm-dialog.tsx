import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useReturnFocus } from '@/hooks/use-return-focus';
import { t } from '@/lib/i18n';

interface ConfirmDialogProps {
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    destructive?: boolean;
    onConfirm: () => void;
    onCancel: () => void;
}

// An in-page replacement for window.confirm: same two-step safety for destructive actions, but
// styled like the rest of the app and, unlike a native dialog, scriptable in browser testing.
export function ConfirmDialog({ open, title, description, confirmLabel, destructive = false, onConfirm, onCancel }: ConfirmDialogProps) {
    const returnFocus = useReturnFocus();

    return (
        <Dialog open={open} onOpenChange={(next) => !next && onCancel()}>
            <DialogContent {...returnFocus}>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <DialogFooter className="gap-2 sm:gap-2">
                    <Button type="button" variant="outline" onClick={onCancel}>
                        {t('common.cancel')}
                    </Button>
                    <Button type="button" variant={destructive ? 'destructive' : 'default'} onClick={onConfirm}>
                        {confirmLabel}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
