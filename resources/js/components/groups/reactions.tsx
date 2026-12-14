import { Button } from '@/components/ui/button';
import { t } from '@/lib/i18n';
import { classes } from '@/lib/mrv/classes';
import { router } from '@inertiajs/react';
import { useState } from 'react';

const ICONS = { like: '👍', love: '❤️', laugh: '😂', celebrate: '🎉', thanks: '🙏' };

type Kind = keyof typeof ICONS;

export interface Reaction {
    kind: Kind;
    count: number;
    mine: boolean;
}

/** The totals on a post, and for someone who may react, the five to pick from. */
export function Reactions({ reactions, canReact, url, name }: { reactions: Reaction[]; canReact: boolean; url: string; name: string }) {
    const [open, setOpen] = useState(false);
    if (!canReact && reactions.length === 0) {
        return null;
    }
    const shown = open
        ? (Object.keys(ICONS) as Kind[]).map((kind) => reactions.find((one) => one.kind === kind) ?? { kind, count: 0, mine: false })
        : reactions;

    return (
        <div role="group" aria-label={t('react.group', { name })} className="flex flex-wrap items-center gap-1">
            {shown.map((reaction) => (
                <button
                    key={reaction.kind}
                    type="button"
                    className={classes(
                        'border-sidebar-border/70 min-h-8 rounded-full border px-2 text-sm',
                        reaction.mine && 'bg-accent border-foreground/50',
                    )}
                    aria-pressed={reaction.mine}
                    aria-label={t('react.label', { kind: t(`react.kind.${reaction.kind}`), count: reaction.count })}
                    title={t(`react.kind.${reaction.kind}`)}
                    disabled={!canReact}
                    onClick={() =>
                        router.put(url, { kind: reaction.kind, on: !reaction.mine }, { preserveScroll: true, onSuccess: () => setOpen(false) })
                    }
                >
                    <span aria-hidden="true">{ICONS[reaction.kind]}</span>
                    {reaction.count > 0 && <span className="ml-1 text-xs">{reaction.count}</span>}
                </button>
            ))}
            {canReact && (
                <Button type="button" variant="ghost" size="sm" aria-expanded={open} onClick={() => setOpen(!open)}>
                    {t(open ? 'react.done' : 'react.add')}
                    <span className="sr-only"> {name}</span>
                </Button>
            )}
        </div>
    );
}
