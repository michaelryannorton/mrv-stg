import { DirectoryHero } from '@/components/mrv/directory-hero';
import PublicLayout from '@/layouts/public-layout';
import { Head } from '@inertiajs/react';

type Words = { title: string; text: string };

/** What each status says. Nothing here names a cause the visitor could use to learn what exists: a 403 and a 404 read alike in spirit. */
const WORDS: Record<number, Words> = {
    403: {
        title: 'You cannot open this page',
        text: 'It may need an account, or a link you were sent may have expired or been changed. If you think you should have access, sign in and try again.',
    },
    404: {
        title: 'We could not find that page',
        text: 'The address may have been typed a little differently, or the page may have moved. The menu above lists what is on the site.',
    },
    419: {
        title: 'This page has expired',
        text: 'It was open for a long time. Go back, reload the page and try again.',
    },
    429: {
        title: 'Too many tries',
        text: 'Please wait a minute and try again.',
    },
};

const FALLBACK: Words = { title: 'Something went wrong', text: 'Go back and try again.' };

export default function ErrorPage({ status }: { status: number }) {
    const words = WORDS[status] ?? FALLBACK;

    return (
        <PublicLayout>
            <Head title={`${words.title} — Mojave River Valley`} />

            <DirectoryHero eyebrow={`Error ${status}`} title={words.title}>
                {words.text}
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    <p>
                        <a className="btn-toggle active" href="/">
                            Go to the home page
                        </a>{' '}
                        <button type="button" className="btn-toggle" onClick={() => window.history.back()}>
                            Go back
                        </button>
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
