import { resolveNav } from '@/components/mrv/navigation';
import PictureSlot from '@/components/recreation/picture';
import { DRAFT, DRAFT_NOTE, GEOCACHING_LINK, GEOCACHING_PAGE as PAGE } from '@/content/recreation';
import PublicLayout from '@/layouts/public-layout';
import { Head, Link } from '@inertiajs/react';

// Geocaching. The words and pictures are in content/recreation.ts.

function StartButton() {
    return (
        <a className="btn-primary" href={GEOCACHING_LINK} target="_blank" rel="noopener noreferrer">
            {PAGE.button}
        </a>
    );
}

export default function Geocaching() {
    const { pages, account } = resolveNav(false);

    return (
        <PublicLayout activeId="geocaching" pages={pages} account={account}>
            <Head title="Geocaching">
                <meta head-key="description" name="description" content={PAGE.description} />
            </Head>

            <section className="hero">
                <div className="mrv-container recreation-split">
                    <div>
                        <div className="eyebrow">{PAGE.eyebrow}</div>
                        <h1>{PAGE.title}</h1>
                        <p className="lede">{PAGE.intro}</p>
                        <StartButton />
                    </div>
                    <PictureSlot picture={PAGE.heroPicture} />
                </div>
            </section>

            <section>
                <div className="mrv-container recreation-text">
                    {DRAFT ? <p className="draft-note">{DRAFT_NOTE}</p> : null}
                    <h2>{PAGE.what.heading}</h2>
                    {PAGE.what.paragraphs.map((text) => (
                        <p key={text}>{text}</p>
                    ))}
                </div>
            </section>

            <section className="alt">
                <div className="mrv-container">
                    <div className="section-heading">
                        <h2>{PAGE.how.heading}</h2>
                    </div>
                    <div className="recreation-split">
                        <ol className="recreation-steps">
                            {PAGE.how.steps.map((step) => (
                                <li key={step.title}>
                                    <h3>{step.title}</h3>
                                    <p>{step.text}</p>
                                </li>
                            ))}
                        </ol>
                        <PictureSlot picture={PAGE.how.picture} shape="photo" />
                    </div>
                </div>
            </section>

            <section>
                <div className="mrv-container">
                    <div className="section-heading">
                        <h2>{PAGE.types.heading}</h2>
                        <p>{PAGE.types.intro}</p>
                    </div>
                    <div className="recreation-cards grid">
                        {PAGE.types.items.map((item) => (
                            <div key={item.title} className="card">
                                <h3>{item.title}</h3>
                                <p className="card-note">{item.text}</p>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            <section className="alt">
                <div className="mrv-container">
                    <div className="recreation-text">
                        <h2>{PAGE.valley.heading}</h2>
                        {PAGE.valley.paragraphs.map((text) => (
                            <p key={text}>{text}</p>
                        ))}
                    </div>
                    <PictureSlot picture={PAGE.valley.picture} />
                </div>
            </section>

            <section>
                <div className="mrv-container">
                    <div className="section-heading">
                        <h2>{PAGE.desert.heading}</h2>
                    </div>
                    <div className="recreation-split">
                        <ul className="recreation-points">
                            {PAGE.desert.points.map((point) => (
                                <li key={point.title}>
                                    <strong>{point.title}.</strong> {point.text}
                                </li>
                            ))}
                        </ul>
                        <PictureSlot picture={PAGE.desert.picture} shape="photo" />
                    </div>
                </div>
            </section>

            <section className="alt">
                <div className="mrv-container recreation-text">
                    <h2>{PAGE.start.heading}</h2>
                    <p>{PAGE.start.text}</p>
                    <StartButton />
                    <p className="card-note recreation-back">
                        <Link href={route('activities.index')}>All activities</Link>
                    </p>
                    <p className="card-note">{PAGE.start.disclaimer}</p>
                </div>
            </section>
        </PublicLayout>
    );
}
