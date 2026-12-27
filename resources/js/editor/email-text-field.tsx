import {
    BlockTypeSelect,
    BoldItalicUnderlineToggles,
    CreateLink,
    DiffSourceToggleWrapper,
    InsertThematicBreak,
    ListsToggle,
    MDXEditor,
    UndoRedo,
    diffSourcePlugin,
    headingsPlugin,
    insertMarkdown$,
    linkDialogPlugin,
    linkPlugin,
    listsPlugin,
    markdownShortcutPlugin,
    quotePlugin,
    thematicBreakPlugin,
    toolbarPlugin,
    usePublisher,
    type MDXEditorMethods,
} from '@mdxeditor/editor';
import '@mdxeditor/editor/style.css';
import { useEffect, useRef, useState } from 'react';
import { tidyNames } from './email-names';
import './email-text-field.css';
import './markdown-field.css';

/** The text of an email: rich text and raw Markdown views of the same string. Only what an email can hold is offered. */
export default function EmailTextField({
    label,
    value,
    insert,
    onChange,
}: {
    label: string;
    value: string;
    /** Draws the choice of parts to insert. Passed in, so that this file shares no module with the screen: Vite would then lose the screen's entry. */
    insert: (put: (text: string) => void) => React.ReactNode;
    onChange: (markdown: string) => void;
}) {
    const editor = useRef<MDXEditorMethods>(null);
    const last = useRef(value);
    const [error, setError] = useState<string | null>(null);

    // A change from outside this field (a draft discarded, earlier words brought back) is put into the editor.
    useEffect(() => {
        if (value !== last.current) {
            last.current = value;
            editor.current?.setMarkdown(value);
        }
    }, [value]);

    return (
        <div
            className="mrv-markdown mrv-email-text"
            role="group"
            aria-label={label}
            // Command or Control and B is bold here. Outside the editor it folds the menu at the side.
            onKeyDown={(event) => (event.metaKey || event.ctrlKey) && event.key === 'b' && event.stopPropagation()}
        >
            {error && (
                <p role="alert" className="text-destructive mb-2 text-sm">
                    The rich text view cannot read this Markdown. Your text is kept: use the source view to fix it. ({error})
                </p>
            )}
            <MDXEditor
                ref={editor}
                markdown={value}
                suppressHtmlProcessing
                className="mrv-email-colors"
                contentEditableClassName="mrv-markdown-text"
                toMarkdownOptions={{ bullet: '-', rule: '-' }}
                onChange={(markdown, initialNormalize) => {
                    // Opening a text must not rewrite it.
                    if (initialNormalize) return;
                    setError(null);
                    last.current = tidyNames(markdown);
                    onChange(last.current);
                }}
                onError={(payload) => setError(payload.error)}
                plugins={[
                    headingsPlugin({ allowedHeadingLevels: [2, 3] }),
                    listsPlugin(),
                    quotePlugin(),
                    linkPlugin(),
                    linkDialogPlugin(),
                    thematicBreakPlugin(),
                    markdownShortcutPlugin(),
                    diffSourcePlugin({ viewMode: 'rich-text' }),
                    toolbarPlugin({
                        toolbarContents: () => (
                            <DiffSourceToggleWrapper options={['rich-text', 'source']}>
                                <UndoRedo />
                                <BlockTypeSelect />
                                <BoldItalicUnderlineToggles options={['Bold', 'Italic']} />
                                <ListsToggle options={['bullet', 'number']} />
                                <CreateLink />
                                <InsertThematicBreak />
                                <Insert draw={insert} />
                            </DiffSourceToggleWrapper>
                        ),
                    }),
                ]}
            />
        </div>
    );
}

function Insert({ draw }: { draw: (put: (text: string) => void) => React.ReactNode }) {
    return draw(usePublisher(insertMarkdown$));
}
