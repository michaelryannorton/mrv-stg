import { t } from '@/lib/i18n';
import { useState } from 'react';

/**
 * Ordinary sharing: copy the address, the phone's own share sheet where it has one, and an email. No outside
 * service is called and nothing is sent anywhere until the person chooses to.
 */
export function ShareLinks({ url, title }: { url: string; title: string }) {
    const [copied, setCopied] = useState(false);
    const canShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function';

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(url);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 3000);
        } catch {
            window.prompt(t('share.copyPrompt'), url);
        }
    };

    return (
        <p className="card-note" style={{ marginTop: '18px' }}>
            <span>{t('share.label')}</span>{' '}
            <button type="button" className="btn-toggle" onClick={copy}>
                {t('share.copy')}
            </button>
            {canShare && (
                <>
                    {' '}
                    <button type="button" className="btn-toggle" onClick={() => navigator.share({ title, url }).catch(() => undefined)}>
                        {t('share.share')}
                    </button>
                </>
            )}{' '}
            <a className="btn-toggle" href={`mailto:?subject=${encodeURIComponent(title)}&body=${encodeURIComponent(url)}`}>
                {t('share.email')}
            </a>
            <span role="status" aria-live="polite">
                {copied ? ` · ${t('share.copied')}` : ''}
            </span>
        </p>
    );
}
