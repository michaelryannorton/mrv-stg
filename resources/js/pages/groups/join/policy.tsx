import { renderNodes, type TextNode } from '@/blocks/rich-text';
import { Head } from '@inertiajs/react';

export default function Policy({ title, body }: { title: string; body: TextNode[] }) {
    return (
        <main className="bg-background text-foreground min-h-svh p-6 md:p-10">
            <Head title={title} />
            <div className="mx-auto flex max-w-2xl flex-col gap-4 text-sm leading-relaxed [&_li]:mt-1 [&_ul]:list-disc [&_ul]:pl-5">
                <h1 className="text-xl font-semibold">{title}</h1>
                {renderNodes(body)}
            </div>
        </main>
    );
}
