import { EmailView, ValueTable, VersionSelect } from '@/components/emails/email-view';
import { NameSelect, type EmailValue } from '@/components/emails/name-select';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel, Row, RowList } from '@/components/layout/panel';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { send } from '@/editor/api';
import { useUnsavedWarning } from '@/hooks/use-unsaved-warning';
import AppLayout from '@/layouts/app-layout';
import { insertAt } from '@/lib/insert-at';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { lazy, Suspense, useEffect, useRef, useState } from 'react';

const EmailTextField = lazy(() => import('@/editor/email-text-field'));

interface Field {
    name: string;
    label: string;
    kind: 'line' | 'text' | 'markdown' | 'phrase';
    optional: boolean;
    max: number;
    help: string;
}

type Words = Record<string, string>;

interface Saved {
    at: string;
    by: string | null;
}

interface State {
    token: string;
    draft: Saved | null;
    live: Saved | null;
    originalChanged: boolean;
    history: { id: number; at: string; by: string | null; words: string }[];
}

interface Problem {
    field: string;
    message: string;
}

interface Preview {
    subject: string;
    html: string;
    text: string;
    problems: Problem[];
}

interface Answer {
    state: State;
    words: Words;
    told?: string | null;
}

interface EditProps {
    entry: string;
    title: string;
    guarded: boolean;
    back: { key: string; version: string } | null;
    fields: Field[];
    values: EmailValue[];
    required: string[];
    samples: { id: string; label: string }[];
    original: Words;
    words: Words;
    state: State;
    testTo: string;
}

const by = (saved: Saved) => `${saved.at}${saved.by ? ` by ${saved.by}` : ''}`;
const same = (fields: Field[], a: Words, b: Words) => fields.every(({ name }) => (a[name] ?? '') === (b[name] ?? ''));

export default function EditEmail({
    entry,
    title,
    guarded,
    back,
    fields,
    values,
    required,
    samples,
    original,
    words: opened,
    state: first,
    testTo,
}: EditProps) {
    const [words, setWords] = useState<Words>(opened);
    const [saved, setSaved] = useState<Words>(opened);
    const [state, setState] = useState(first);
    const [sample, setSample] = useState(samples[0].id);
    const [preview, setPreview] = useState<Preview | null>(null);
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<{ text: string; error: boolean } | null>(null);
    // What is waiting for the password, for an email that is protected.
    const [asking, setAsking] = useState<'publish' | 'original' | null>(null);
    const unsaved = !same(fields, words, saved);
    const problems = preview?.problems ?? [];

    useUnsavedWarning(unsaved);

    const url = (action: string) => route(`admin.emails.wording.${action}`, entry);

    // The preview follows the typing. An answer that arrives after a newer question is dropped.
    useEffect(() => {
        let current = true;
        const timer = setTimeout(() => {
            send<Preview>('POST', route('admin.emails.wording.preview', entry), { words, sample })
                .then((answer) => current && setPreview(answer))
                .catch((error: Error) => current && setMessage({ text: `The preview is not up to date. ${error.message}`, error: true }));
        }, 400);

        return () => {
            current = false;
            clearTimeout(timer);
        };
    }, [entry, words, sample]);

    const change = (name: string, text: string) => {
        setWords((now) => ({ ...now, [name]: text }));
        setMessage(null);
    };

    /** Runs a change on the server, then shows what it says is there now. What was typed in the meantime stays. */
    async function run(action: () => Promise<Answer>, done: string): Promise<string | null> {
        setBusy(true);
        setMessage(null);
        const sent = words;
        try {
            const answer = await action();
            setState(answer.state);
            setSaved(answer.words);
            setWords((now) => (same(fields, now, sent) ? answer.words : now));
            setMessage({ text: answer.told ? `${done} ${answer.told}` : done, error: false });
            return null;
        } catch (error) {
            setMessage({ text: (error as Error).message, error: true });
            return (error as Error).message;
        } finally {
            setBusy(false);
        }
    }

    const save = () => send<Answer>('PUT', url('save'), { words, token: state.token });

    const publish = (password?: string) =>
        run(async () => {
            const draft = unsaved || !state.draft ? await save() : { state };
            // Kept at once: if publishing is refused, the draft is still there and has a new token.
            setState(draft.state);
            if (unsaved) setSaved(words);
            return send<Answer>('POST', url('publish'), { token: draft.state.token, password });
        }, 'Published. Emails sent from now on use these words.');

    const putOriginalBack = (password?: string) =>
        run(() => send<Answer>('POST', url('original'), { token: state.token, password }), 'The original words are in use again.');

    const test = async () => {
        setBusy(true);
        setMessage(null);
        try {
            const answer = await send<{ message: string }>('POST', url('test'), { words, sample });
            setMessage({ text: answer.message, error: false });
        } catch (error) {
            setMessage({ text: (error as Error).message, error: true });
        } finally {
            setBusy(false);
        }
    };

    const inUse = state.live ? 'your published words' : 'the original words';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Emails', href: '/admin/emails' },
        back ? { title, href: `/admin/emails/${back.key}?version=${back.version}` } : { title: 'Shared phrases', href: '/admin/emails/phrases' },
        { title: 'Change the words', href: `/admin/emails/edit/${entry}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Change the words: ${title}`} />
            <PageBody width="wide" className="max-w-7xl">
                <PageHeader
                    title={title}
                    facts={state.live ? `Changed words in use since ${by(state.live)}` : 'The original words are in use'}
                    badge={state.draft && <Badge variant="secondary">Draft saved {by(state.draft)}</Badge>}
                />

                {guarded && (
                    <Panel tone="attention" title="This one is protected">
                        <p className="text-sm">
                            It is part of an email that carries a code or a personal link, or that is about the safety of an account. Publishing asks
                            for your password, and the other administrators are told by email. Drafts and tests work as usual.
                        </p>
                    </Panel>
                )}

                {state.originalChanged && (
                    <Panel tone="attention" title="The original words have changed">
                        <p className="text-sm">
                            The site was updated after these words were written, and the original of this email reads differently now. Compare it
                            below, and change your words if they need it.
                        </p>
                    </Panel>
                )}

                <div className="grid items-start gap-6 xl:grid-cols-2">
                    <Panel title="Words" description={`What is sent does not change until you publish. Until then people get ${inUse}.`}>
                        <div className="grid gap-5">
                            {fields.map((field) => (
                                <FieldBox
                                    key={field.name}
                                    field={field}
                                    value={words[field.name] ?? ''}
                                    values={values}
                                    problems={problems.filter((problem) => problem.field === field.name)}
                                    onChange={(text) => change(field.name, text)}
                                />
                            ))}
                        </div>
                    </Panel>

                    <Panel
                        title="Preview"
                        description="What you have typed, with sample names, dates and codes. The links do nothing here."
                        className="xl:sticky xl:top-4"
                    >
                        {preview ? (
                            <EmailView title={title} subject={preview.subject} html={preview.html} text={preview.text}>
                                <VersionSelect value={sample} versions={samples} onChange={setSample} />
                            </EmailView>
                        ) : (
                            <p className="text-muted-foreground text-sm">Making the preview…</p>
                        )}
                    </Panel>
                </div>

                <div className="bg-background sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center gap-2 border-t px-4 py-3 md:-mx-6 md:px-6">
                    <Button
                        type="button"
                        disabled={busy || problems.length > 0 || (!unsaved && !state.draft)}
                        onClick={() => (guarded ? setAsking('publish') : publish())}
                    >
                        Publish
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy || !unsaved}
                        onClick={() => run(save, 'Draft saved. It stays here until you publish or discard it.')}
                    >
                        Save draft
                    </Button>
                    <Button type="button" variant="outline" disabled={busy || problems.length > 0} onClick={test}>
                        Send me a test
                    </Button>
                    {(state.draft || unsaved) && (
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={busy}
                            onClick={() => {
                                if (!window.confirm(`Discard your changes and go back to ${inUse}?`)) return;
                                run(
                                    () => send<Answer>('DELETE', url('discard'), { token: state.token }),
                                    `Changes discarded. You are back to ${inUse}.`,
                                );
                            }}
                        >
                            Discard changes
                        </Button>
                    )}
                    <p role="status" className={`min-w-0 flex-1 basis-60 text-sm ${message?.error ? 'text-destructive' : 'text-muted-foreground'}`}>
                        {message?.text ??
                            (problems.length > 0
                                ? 'Something needs a change before this can be published. See the notes in red.'
                                : unsaved
                                  ? 'Changes not saved'
                                  : `A test goes to ${testTo} only.`)}
                    </p>
                </div>

                {values.length > 0 && (
                    <Panel
                        title="What can be filled in"
                        description="Write a name with its braces, or choose it from Insert, and the site puts the real thing there."
                    >
                        <ValueTable values={values} required={required} />
                    </Panel>
                )}

                <Panel title="The original words" description="The words the site came with.">
                    <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
                        {fields.map((field) => (
                            <div key={field.name} className="contents">
                                <dt className="font-medium">{field.label}</dt>
                                <dd className="text-muted-foreground mb-2 break-words whitespace-pre-wrap sm:mb-0">
                                    {original[field.name] || 'Shared words'}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {state.live && (
                        <Button
                            type="button"
                            variant="outline"
                            className="mt-4"
                            disabled={busy}
                            onClick={() => {
                                if (guarded) return setAsking('original');
                                if (
                                    !window.confirm(
                                        'Use the original words from now on? Your published words stay in the history. A draft is discarded.',
                                    )
                                )
                                    return;
                                putOriginalBack();
                            }}
                        >
                            Use the original words
                        </Button>
                    )}
                </Panel>

                {state.history.length > 0 && (
                    <Panel
                        title="History"
                        description="What was published. Bringing one back puts it in the draft; it is not sent until you publish it."
                    >
                        <RowList>
                            {state.history.map((version, index) => (
                                <Row key={version.id} title={version.words} description={`${by(version)}${index === 0 ? ' · in use' : ''}`}>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={busy}
                                        onClick={() => {
                                            if ((unsaved || state.draft) && !window.confirm('Replace your draft with these words?')) return;
                                            run(
                                                () => send<Answer>('POST', url('restore'), { version: version.id, token: state.token }),
                                                'Brought back as a draft. Publish it to use it.',
                                            );
                                        }}
                                    >
                                        Bring back
                                    </Button>
                                </Row>
                            ))}
                        </RowList>
                    </Panel>
                )}
            </PageBody>
            {asking && (
                <PasswordDialog
                    title={asking === 'publish' ? 'Publish these words?' : 'Use the original words?'}
                    about={
                        asking === 'publish'
                            ? 'Emails sent from now on use them.'
                            : 'Emails sent from now on use them. Your published words stay in the history. A draft is discarded.'
                    }
                    action={asking === 'publish' ? 'Publish' : 'Use the original words'}
                    onConfirm={asking === 'publish' ? publish : putOriginalBack}
                    onClose={() => setAsking(null)}
                />
            )}
        </AppLayout>
    );
}

/** Asks for the administrator's password. It stays open, with the reason, until the change is made or dropped. */
function PasswordDialog({
    title,
    about,
    action,
    onConfirm,
    onClose,
}: {
    title: string;
    about: string;
    action: string;
    onConfirm: (password: string) => Promise<string | null>;
    onClose: () => void;
}) {
    const [password, setPassword] = useState('');
    const [problem, setProblem] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    async function submit(event: React.FormEvent) {
        event.preventDefault();
        setBusy(true);
        const refused = await onConfirm(password);
        if (refused === null) return onClose();
        setBusy(false);
        setPassword('');
        setProblem(refused);
    }

    return (
        <Dialog open onOpenChange={(open) => !open && !busy && onClose()}>
            <DialogContent>
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{about} The other administrators are told by email.</DialogDescription>
                <form onSubmit={submit} className="grid gap-4">
                    <div className="grid gap-2">
                        <Label htmlFor="confirm-password">Your password</Label>
                        <Input
                            id="confirm-password"
                            type="password"
                            autoComplete="current-password"
                            autoFocus
                            value={password}
                            aria-invalid={problem !== null}
                            aria-describedby="confirm-password-problem"
                            onChange={(event) => setPassword(event.target.value)}
                        />
                        <p id="confirm-password-problem" role="alert" className="text-destructive text-sm">
                            {problem}
                        </p>
                    </div>
                    <DialogFooter className="gap-2">
                        <Button type="button" variant="outline" disabled={busy} onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={busy || password === ''}>
                            {action}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function FieldBox({
    field,
    value,
    values,
    problems,
    onChange,
}: {
    field: Field;
    value: string;
    values: EmailValue[];
    problems: Problem[];
    onChange: (text: string) => void;
}) {
    const box = useRef<HTMLInputElement & HTMLTextAreaElement>(null);
    const id = `words-${field.name}`;
    const names = values.filter((candidate) => !candidate.address);
    const insert = (name: string) => {
        const at = insertAt(value, name, box.current?.selectionStart ?? value.length, box.current?.selectionEnd ?? value.length);
        onChange(at.text);
        requestAnimationFrame(() => {
            box.current?.focus();
            box.current?.setSelectionRange(at.cursor, at.cursor);
        });
    };
    const shared = {
        id,
        ref: box,
        value,
        'aria-invalid': problems.length > 0,
        'aria-describedby': `${id}-notes`,
        onChange: (event: React.ChangeEvent<HTMLInputElement & HTMLTextAreaElement>) => onChange(event.target.value),
    };

    return (
        <div className="grid min-w-0 gap-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Label htmlFor={field.kind === 'markdown' ? undefined : id}>{field.label}</Label>
                {field.kind !== 'markdown' && <NameSelect values={names} onPick={insert} />}
            </div>
            {field.kind === 'markdown' ? (
                <Suspense fallback={<p className="text-muted-foreground text-sm">Opening the editor…</p>}>
                    <EmailTextField
                        label={field.label}
                        value={value}
                        insert={(put) => <NameSelect values={names} onPick={put} />}
                        onChange={onChange}
                    />
                </Suspense>
            ) : field.kind === 'text' ? (
                <Textarea {...shared} rows={Math.min(12, Math.max(3, value.split('\n').length + 1))} />
            ) : (
                <Input {...shared} />
            )}
            <div id={`${id}-notes`} className="text-sm">
                {problems.map((problem) => (
                    <p key={problem.message} className="text-destructive">
                        {problem.message}
                    </p>
                ))}
                {field.help && <p className="text-muted-foreground">{field.help}</p>}
            </div>
        </div>
    );
}
