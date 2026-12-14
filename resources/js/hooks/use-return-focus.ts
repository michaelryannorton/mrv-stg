import { useRef } from 'react';

/**
 * For a dialog opened from state instead of by its own trigger: the dialog component returns focus only to a trigger,
 * so without this a keyboard user is dropped at the top of the page on closing it. Spread the result on DialogContent.
 */
export function useReturnFocus() {
    const opener = useRef<HTMLElement | null>(null);

    return {
        // Fires before focus moves into the dialog, so the focused element is still the one that opened it.
        onOpenAutoFocus: () => {
            opener.current = document.activeElement as HTMLElement | null;
        },
        onCloseAutoFocus: (event: Event) => {
            // An opener that has gone from the page (a removed row) is left to the dialog's own handling.
            if (opener.current?.isConnected) {
                event.preventDefault();
                opener.current.focus();
            }
        },
    };
}
