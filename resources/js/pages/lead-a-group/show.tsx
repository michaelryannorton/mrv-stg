import { renderNodes } from '@/blocks/rich-text';
import { Checklist } from '@/components/lead/checklist';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import { type GuideDetail } from '@/lib/lead-a-group';
import { Head, Link } from '@inertiajs/react';

export default function LeadAGroupShow({ guide, preview = false }: { guide: GuideDetail; private?: boolean; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);

    return (
        <PublicLayout activeId="lead" pages={pages} account={account}>
            <Head title={`${guide.title} — Lead a Group — Mojave River Valley`}>
                <meta head-key="description" name="description" content={guide.summary} />
            </Head>

            <div className="arts-backbar museum-backbar">
                <div className="mrv-container">
                    <Link href={route('lead.index')}>&larr; All guides</Link>
                </div>
            </div>

            <div className="mrv-container arts-detail lead-detail">
                <header className="arts-title">
                    <div className="activity-eyebrow">{guide.stage_label}</div>
                    <h1>{guide.title}</h1>
                    <p className="card-note">
                        {guide.minutes} min read. {guide.reviewed_label ?? 'Draft: an editor has not yet reviewed this guide.'} It gives general
                        advice, not legal, tax or insurance advice.
                    </p>
                </header>

                <div className="lead-body">{renderNodes(guide.body)}</div>

                {guide.tool ? <Checklist tool={guide.tool} /> : null}

                <nav className="lead-next" aria-label="More guides">
                    {guide.previous ? <Link href={route('lead.show', guide.previous.slug)}>&larr; {guide.previous.title}</Link> : <span />}
                    {guide.next ? <Link href={route('lead.show', guide.next.slug)}>{guide.next.title} &rarr;</Link> : <span />}
                </nav>
            </div>
        </PublicLayout>
    );
}
