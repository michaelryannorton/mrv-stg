import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { useState } from 'react';

const storageKey = (key: string) => `mrv-notice-dismissed-${key}`;

/** Whether this visitor dismissed this notice (by its key, which changes with its text). Storage may be blocked: then it shows. */
function dismissedBefore(key: string): boolean {
    try {
        return window.localStorage.getItem(storageKey(key)) === '1';
    } catch {
        return false;
    }
}

/** The banner above the header, set in Site settings. */
export default function SiteNotice() {
    const notice = usePage<SharedData>().props.site_settings?.notice ?? null;
    const [dismissed, setDismissed] = useState<string | null>(null);

    if (!notice || dismissed === notice.key || (notice.dismissible && dismissedBefore(notice.key))) return null;

    return (
        <div className={`site-notice site-notice-${notice.tone}`} role="region" aria-label="Site notice">
            <div className="mrv-container site-notice-inner">
                <p>
                    {notice.text}
                    {notice.link ? (
                        <>
                            {' '}
                            <a href={notice.link.url}>{notice.link.label}</a>
                        </>
                    ) : null}
                </p>
                {notice.dismissible ? (
                    <button
                        type="button"
                        className="site-notice-close"
                        aria-label="Dismiss this notice"
                        onClick={() => {
                            try {
                                window.localStorage.setItem(storageKey(notice.key), '1');
                            } catch {
                                // Not kept; it is hidden until the next page.
                            }
                            setDismissed(notice.key);
                        }}
                    >
                        <span aria-hidden="true">&times;</span>
                    </button>
                ) : null}
            </div>
        </div>
    );
}
