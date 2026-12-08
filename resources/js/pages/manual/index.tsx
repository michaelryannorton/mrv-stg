import PublicLayout from '@/layouts/public-layout';
import { replaceSearch } from '@/lib/mrv/address';
import { classes } from '@/lib/mrv/classes';
import { countSections, searchManual, type ManualPart } from '@/lib/mrv/manual';
import { Head } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

// The site's manual: a contents list, a search box and every section with its own address. The text is written in
// resources/manual/ and sent for the viewer's role by ManualController.

const typed = (): string => (typeof window === 'undefined' ? '' : (new URLSearchParams(window.location.search).get('q') ?? ''));

export default function Manual({ parts }: { parts: ManualPart[] }) {
    const [query, setQuery] = useState(typed);
    const found = useMemo(() => searchManual(parts, query), [parts, query]);
    const searching = query.trim() !== '';
    const count = countSections(found);
    // On a narrow screen the contents list is closed until asked for, so that it does not push the text far down.
    const [open, setOpen] = useState(false);

    useEffect(() => {
        const params = new URLSearchParams(window.location.search);
        if (query.trim()) params.set('q', query);
        else params.delete('q');
        return replaceSearch(params.toString());
    }, [query]);

    // A link to a section that the search is hiding clears the search; then the section is scrolled to. Arriving from
    // outside jumps there at once: the manual is long, and the site's smooth scrolling would travel all of it.
    useEffect(() => {
        const show = (behavior: ScrollBehavior) => {
            const id = window.location.hash.slice(1);
            if (!id) return;
            const jump = () => document.getElementById(id)?.scrollIntoView({ behavior });
            if (document.getElementById(id)) jump();
            else {
                setQuery('');
                window.setTimeout(jump, 50);
            }
        };
        const onChange = () => show('auto');
        show('instant');
        window.addEventListener('hashchange', onChange);

        return () => window.removeEventListener('hashchange', onChange);
    }, []);

    return (
        <PublicLayout activeId="manual">
            <Head title="Manual — Mojave River Valley">
                <meta
                    head-key="description"
                    name="description"
                    content="What the site shows, where its data comes from and how to read its charts."
                />
            </Head>

            <section>
                <div className="mrv-container">
                    <div className="eyebrow">Help</div>
                    <h1>Manual</h1>
                    <p>What the site shows, where its data comes from and how to read each chart.</p>
                    <div className="manual-search">
                        <label htmlFor="manual-search">Search the manual</label>
                        <input
                            id="manual-search"
                            type="search"
                            value={query}
                            placeholder="For example: wind rose, drought, ZIP code"
                            onChange={(event) => setQuery(event.target.value)}
                        />
                        <p role="status" className="card-note">
                            {searching
                                ? count
                                    ? `${count} ${count === 1 ? 'section matches' : 'sections match'}.`
                                    : 'Nothing matches. Try fewer words.'
                                : ''}
                        </p>
                    </div>

                    <div className="manual-layout">
                        <nav className="manual-contents" aria-label="Contents">
                            <h2>Contents</h2>
                            <button
                                type="button"
                                className="manual-contents-toggle"
                                aria-expanded={open}
                                aria-controls="manual-contents-list"
                                onClick={() => setOpen(!open)}
                            >
                                {open ? 'Hide the contents' : 'Show the contents'}
                            </button>
                            <div id="manual-contents-list" className={classes('manual-contents-list', open && 'open')} onClick={() => setOpen(false)}>
                                {found.map((part) => (
                                    <div key={part.title}>
                                        <h3>{part.title}</h3>
                                        <ul>
                                            {part.sections.map((section) => (
                                                <li key={section.id} className={section.level === 3 ? 'manual-sub' : undefined}>
                                                    <a href={`#${section.id}`}>{section.title}</a>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                ))}
                            </div>
                        </nav>

                        <div className="manual-body">
                            {found.map((part) => (
                                <div key={part.title} className="manual-part">
                                    <p className="eyebrow">{part.title}</p>
                                    {part.sections.map((section) => (
                                        <article key={section.id} id={section.id} className="manual-section">
                                            {section.level === 3 ? <h3>{section.title}</h3> : <h2>{section.title}</h2>}
                                            {/* The manual's own files, rendered by the server with raw HTML stripped. */}
                                            <div dangerouslySetInnerHTML={{ __html: section.html }} />
                                        </article>
                                    ))}
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
