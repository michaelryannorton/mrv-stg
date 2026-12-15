import { renderNodes, type TextNode } from '@/blocks/rich-text';
import { Head } from '@inertiajs/react';

export default function Policy({ title, body }: { title: string; body: TextNode[] }) {
    return (
        <main className="bg-background text-foreground min-h-svh p-4 md:p-10">
            <Head title={title} />
            <div className="bg-card border-border mx-auto flex max-w-2xl flex-col gap-4 rounded-xl border p-5 text-sm leading-relaxed sm:p-8 [&_li]:mt-1 [&_ul]:list-disc [&_ul]:pl-5">
                <h1 className="text-2xl font-semibold">{title}</h1>
                {renderNodes(body)}
            </div>
        </main>
    );
}
