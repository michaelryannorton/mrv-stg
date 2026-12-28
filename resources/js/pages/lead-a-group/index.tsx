import { DirectoryHero } from '@/components/mrv/directory-hero';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import { type GuideStage } from '@/lib/lead-a-group';
import { Head, Link } from '@inertiajs/react';

const DESCRIPTION =
    'Practical guides for people who lead or want to lead a group in the Mojave River Valley: choosing an idea, a first gathering, keeping a group going, sharing the work and what to do when something goes wrong.';

export default function LeadAGroupIndex({ stages, preview = false }: { stages: GuideStage[]; private?: boolean; preview?: boolean }) {
    const { pages, account } = resolveNav(preview);
    const draft = stages.some((s) => s.guides.some((g) => g.draft));

    return (
        <PublicLayout activeId="lead" pages={pages} account={account}>
            <Head title="Lead a Group — Mojave River Valley">
                <meta head-key="description" name="description" content={DESCRIPTION} />
            </Head>

            <DirectoryHero eyebrow="Community" title="Lead a group">
                Short guides for people who lead a group or would like to. You do not need experience. Start with the first guide, or go to the stage
                you are at. If someone is in danger, call 911.
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    {draft ? (
                        <p className="card-note help-notice">
                            These guides are drafts. An editor has not yet reviewed them, and they are shown only while this site is private. They
                            give general advice, not legal, tax or insurance advice.
                        </p>
                    ) : null}

                    {stages.map((stage) => (
                        <div key={stage.id} className="directory-group">
                            <h2>{stage.label}</h2>
                            <p className="card-note">{stage.blurb}</p>
                            <div className="activity-grid grid">
                                {stage.guides.map((guide) => (
                                    <div key={guide.slug} className="card activity-card lead-card">
                                        <h3>
                                            <Link href={route('lead.show', guide.slug)}>{guide.title}</Link>
                                        </h3>
                                        <p>{guide.summary}</p>
                                        <p className="card-note">
                                            {guide.minutes} min read{guide.tool ? ', with a checklist' : ''}
                                            {guide.draft ? ', draft' : ''}
                                        </p>
                                    </div>
                                ))}
                            </div>
                        </div>
                    ))}

                    {stages.length === 0 ? <p>No guides are ready yet.</p> : null}

                    <p className="card-note lead-links">
                        Looking for a group to join instead? See the <Link href={route('events.index')}>Events</Link> page. Need help for someone in
                        your group? See <Link href={route('findhelp.index')}>Find Help</Link>.
                    </p>
                </div>
            </section>
        </PublicLayout>
    );
}
