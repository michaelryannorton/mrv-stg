import { DirectoryHero } from '@/components/mrv/directory-hero';
import { resolveNav } from '@/components/mrv/navigation';
import ActivityList from '@/components/recreation/activity-list';
import { ACTIVITIES_PAGE, DRAFT, DRAFT_NOTE } from '@/content/recreation';
import PublicLayout from '@/layouts/public-layout';
import { Head } from '@inertiajs/react';

// The regional activities. This is the page as built into the code; once a version is published in the page editor,
// pages/content/show.tsx is shown instead. The words are in content/recreation.ts.

export default function ActivitiesIndex() {
    const { pages, account } = resolveNav(false);

    return (
        <PublicLayout activeId="activities" pages={pages} account={account}>
            <Head title="Activities">
                <meta head-key="description" name="description" content={ACTIVITIES_PAGE.description} />
            </Head>

            <DirectoryHero eyebrow={ACTIVITIES_PAGE.eyebrow} title={ACTIVITIES_PAGE.title}>
                {ACTIVITIES_PAGE.intro}
            </DirectoryHero>

            <section className="alt">
                <div className="mrv-container">
                    {DRAFT ? <p className="draft-note">{DRAFT_NOTE}</p> : null}

                    <div className="section-heading">
                        <h2>{ACTIVITIES_PAGE.heading}</h2>
                    </div>

                    <ActivityList />
                </div>
            </section>
        </PublicLayout>
    );
}
