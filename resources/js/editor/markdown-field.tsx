import {
    BlockTypeSelect,
    BoldItalicUnderlineToggles,
    CreateLink,
    DiffSourceToggleWrapper,
    InsertTable,
    InsertThematicBreak,
    ListsToggle,
    MDXEditor,
    UndoRedo,
    codeBlockPlugin,
    codeMirrorPlugin,
    diffSourcePlugin,
    headingsPlugin,
    imagePlugin,
    linkDialogPlugin,
    linkPlugin,
    listsPlugin,
    markdownShortcutPlugin,
    quotePlugin,
    tablePlugin,
    thematicBreakPlugin,
    toolbarPlugin,
    type MDXEditorMethods,
} from '@mdxeditor/editor';
import '@mdxeditor/editor/style.css';
import { useEffect, useRef, useState } from 'react';
import { useLibrary } from './library';
import './markdown-field.css';

// The text editor: rich text view and raw Markdown view of the same string, with a switch between them.

export default function MarkdownField({ value, onChange }: { value: string; onChange: (markdown: string) => void }) {
    const editor = useRef<MDXEditorMethods>(null);
    const last = useRef(value);
    const [error, setError] = useState<string | null>(null);
    const { pictures } = useLibrary();

    // A change from outside this field (undo, another block selected) is put into the editor.
    useEffect(() => {
        if (value !== last.current) {
            last.current = value;
            editor.current?.setMarkdown(value);
        }
    }, [value]);

    function insertPicture(id: number) {
        const picture = pictures.find((candidate) => candidate.id === id);
        if (!picture) return;
        const alt = (picture.alt || picture.name).replace(/[[\]\\]/g, '\\$&');
        editor.current?.insertMarkdown(`![${alt}](${picture.url})`);
    }

    return (
        <div className="mrv-markdown">
            {error ? (
                <p role="alert" style={{ color: '#9b2c2c', fontSize: 13 }}>
                    The rich text view cannot read this Markdown. Your text is kept: use the source view to fix it. ({error})
                </p>
            ) : null}
            <MDXEditor
                ref={editor}
                markdown={value}
                suppressHtmlProcessing
                contentEditableClassName="mrv-markdown-text"
                // Keep the writer's list and rule marks ("-") where Markdown allows a choice.
                toMarkdownOptions={{ bullet: '-', rule: '-' }}
                onChange={(markdown, initialNormalize) => {
                    // Opening a block must not rewrite its text.
                    if (initialNormalize) return;
                    setError(null);
                    last.current = markdown;
                    onChange(markdown);
                }}
                onError={(payload) => setError(payload.error)}
                plugins={[
                    headingsPlugin(),
                    listsPlugin(),
                    quotePlugin(),
                    linkPlugin(),
                    linkDialogPlugin(),
                    imagePlugin(),
                    tablePlugin(),
                    thematicBreakPlugin(),
                    codeBlockPlugin({ defaultCodeBlockLanguage: '' }),
                    codeMirrorPlugin({ codeBlockLanguages: { '': 'Plain text' } }),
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
                                <InsertTable />
                                <InsertThematicBreak />
                            </DiffSourceToggleWrapper>
                        ),
                    }),
                ]}
            />
            {pictures.length > 0 ? (
                <select
                    aria-label="Insert a library picture into the text"
                    value=""
                    onChange={(event) => insertPicture(Number(event.target.value))}
                    style={{ marginTop: 6, padding: 6, border: '1px solid #ccc', borderRadius: 4, fontSize: 13 }}
                >
                    <option value="">Insert a library picture (rich text view)…</option>
                    {pictures.map((picture) => (
                        <option key={picture.id} value={picture.id}>
                            {picture.alt || picture.name}
                        </option>
                    ))}
                </select>
            ) : null}
        </div>
    );
}
