import { ConfirmDialog } from '@/components/confirm-dialog';
import { Flash } from '@/components/groups/flash';
import { GroupFrame, LibraryNav } from '@/components/groups/group-frame';
import InputError from '@/components/input-error';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import MemberLayout from '@/layouts/member-layout';
import { t } from '@/lib/i18n';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FormEventHandler, useRef, useState } from 'react';

interface SharedFile {
    uuid: string;
    name: string;
    size: string;
    by: string | null;
    made: string;
    canRemove: boolean;
}

interface FilesProps {
    group: { name: string; slug: string };
    files: SharedFile[];
    canAdd: boolean;
    types: string[];
    maxBytes: number;
}

function AddFile({ group, types, maxBytes }: { group: string; types: string[]; maxBytes: number }) {
    const form = useForm<{ file: File | null }>({ file: null });
    const input = useRef<HTMLInputElement>(null);

    const limit = Math.floor(maxBytes / 1048576);
    const tooLarge = (form.data.file?.size ?? 0) > maxBytes;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        form.post(route('groups.files.store', group), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                form.reset();
                if (input.current) {
                    input.current.value = '';
                }
            },
        });
    };

    return (
        <form onSubmit={submit} className="border-sidebar-border/70 flex flex-col gap-2 rounded-lg border p-4">
            <Label htmlFor="file">{t('file.add')}</Label>
            <Input
                id="file"
                ref={input}
                type="file"
                accept={types.map((type) => `.${type}`).join(',')}
                required
                onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
            />
            <InputError message={tooLarge ? t('upload.tooLarge', { size: limit }) : form.errors.file} />
            <p className="text-muted-foreground text-xs">{t('file.note', { size: limit })}</p>
            <div>
                <Button type="submit" size="sm" disabled={form.processing || !form.data.file || tooLarge}>
                    {t('file.send')}
                </Button>
            </div>
        </form>
    );
}

export default function Files({ group, files, canAdd, types, maxBytes }: FilesProps) {
    const [removing, setRemoving] = useState<SharedFile | null>(null);
    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('nav.groups'), href: '/groups' },
        { title: group.name, href: `/groups/${group.slug}` },
        { title: t('file.title'), href: `/groups/${group.slug}/files` },
    ];

    return (
        <MemberLayout breadcrumbs={breadcrumbs}>
            <Head title={t('file.heading', { group: group.name })} />
            <GroupFrame current="library" above={<Flash />}>
                <LibraryNav slug={group.slug} current="files" />
                <Panel title={t('file.title')}>
                    <div className="flex flex-col gap-4">
                        {canAdd && <AddFile group={group.slug} types={types} maxBytes={maxBytes} />}
                        {files.length === 0 ? (
                            <p className="text-sm">{t('file.none')}</p>
                        ) : (
                            <ul className="divide-border divide-y">
                                {files.map((file) => (
                                    <li key={file.uuid} className="flex flex-wrap items-center justify-between gap-2 py-2.5 first:pt-0 last:pb-0">
                                        <div className="min-w-0">
                                            <a
                                                href={route('groups.files.download', [group.slug, file.uuid])}
                                                className="text-sm font-medium break-all underline underline-offset-4"
                                            >
                                                {file.name}
                                            </a>
                                            <p className="text-muted-foreground text-xs">
                                                {[file.size, file.by, file.made].filter(Boolean).join(' · ')}
                                            </p>
                                        </div>
                                        {file.canRemove && (
                                            <Button variant="ghost" size="sm" onClick={() => setRemoving(file)}>
                                                {t('topic.remove')}
                                                <span className="sr-only"> {file.name}</span>
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </Panel>
            </GroupFrame>
            <ConfirmDialog
                open={removing !== null}
                title={t('file.removeTitle')}
                description={t('file.removeWarning', { name: removing?.name ?? '' })}
                confirmLabel={t('topic.remove')}
                destructive
                onCancel={() => setRemoving(null)}
                onConfirm={() => {
                    if (removing) {
                        router.delete(route('groups.files.destroy', [group.slug, removing.uuid]), { preserveScroll: true });
                    }
                    setRemoving(null);
                }}
            />
        </MemberLayout>
    );
}
