import { renderBlocks } from '@/blocks/renderer';
import { type PageData } from '@/blocks/types';
import { resolveNav } from '@/components/mrv/navigation';
import PublicLayout from '@/layouts/public-layout';
import { Head } from '@inertiajs/react';

// A page published in the page editor, drawn from its blocks. No editor code is imported here.

export default function ContentPage({
    page,
    title,
    description,
    nav,
    previewing = false,
}: {
    page: PageData;
    title: string;
    description: string;
    nav: string | null;
    previewing?: boolean;
}) {
    const { pages, account } = resolveNav(false);

    return (
        <PublicLayout activeId={nav ?? undefined} pages={pages} account={account}>
            <Head title={title}>
                <meta head-key="description" name="description" content={description} />
            </Head>
            {renderBlocks(page.content)}
            {previewing ? (
                <p
                    role="status"
                    style={{
                        position: 'fixed',
                        insetInline: 0,
                        bottom: 0,
                        margin: 0,
                        padding: 10,
                        textAlign: 'center',
                        background: '#181818',
                        color: '#fff',
                        zIndex: 2000,
                    }}
                >
                    Preview of a draft. Visitors do not see this.
                </p>
            ) : null}
        </PublicLayout>
    );
}
