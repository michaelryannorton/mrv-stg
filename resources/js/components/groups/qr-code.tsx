import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { qrSvg } from '@/lib/qr';
import { useMemo } from 'react';

/** A QR code for an address, drawn in the browser. The address is not sent to any other site. */
export function QrCode({ address, label, filename }: { address: string; label: string; filename: string }) {
    const svg = useMemo(() => {
        try {
            return qrSvg(address, 4);
        } catch {
            return null;
        }
    }, [address]);

    if (svg === null) {
        return null;
    }

    const download = () => {
        const link = document.createElement('a');
        link.href = URL.createObjectURL(new Blob([svg], { type: 'image/svg+xml' }));
        link.download = `${filename}.svg`;
        link.click();
        URL.revokeObjectURL(link.href);
    };

    return (
        <figure className="flex flex-col items-start gap-2">
            <img src={`data:image/svg+xml;utf8,${encodeURIComponent(svg)}`} alt={label} className="size-44 rounded border" />
            <figcaption className="text-muted-foreground max-w-xs text-xs break-all">{address}</figcaption>
            <Button type="button" variant="outline" size="sm" onClick={download}>
                {t('qr.download')}
            </Button>
        </figure>
    );
}
