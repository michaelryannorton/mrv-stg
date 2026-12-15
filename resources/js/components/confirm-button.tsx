import { ConfirmDialog } from '@/components/confirm-dialog';
import { Button } from '@/components/ui/button';
import { useState, type ComponentProps } from 'react';

/** A button for something that removes or takes down: it asks first, saying what will happen. */
export function ConfirmButton({
    title,
    description,
    confirmLabel,
    onConfirm,
    destructive = true,
    variant = 'destructiveOutline',
    children,
    ...button
}: {
    title: string;
    description: string;
    confirmLabel: string;
    onConfirm: () => void;
    destructive?: boolean;
} & Omit<ComponentProps<typeof Button>, 'onClick' | 'type' | 'title'>) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button type="button" variant={variant} onClick={() => setOpen(true)} {...button}>
                {children}
            </Button>
            <ConfirmDialog
                open={open}
                title={title}
                description={description}
                confirmLabel={confirmLabel}
                destructive={destructive}
                onCancel={() => setOpen(false)}
                onConfirm={() => {
                    setOpen(false);
                    onConfirm();
                }}
            />
        </>
    );
}
