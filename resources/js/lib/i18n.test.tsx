import en from '@/lang/en';
import { plural, rich, t } from '@/lib/i18n';
import { renderToStaticMarkup } from 'react-dom/server';
import ts from 'typescript';
import { describe, expect, it } from 'vitest';

// The screens whose text is kept in lang/en.ts.
const sources = import.meta.glob(
    [
        '../pages/groups/**/*.tsx',
        '../components/groups/**/*.{ts,tsx}',
        '../components/confirm-dialog.tsx',
        '../pages/settings/profile.tsx',
        '../pages/settings/confirm-email.tsx',
        '../layouts/settings/layout.tsx',
    ],
    { query: '?raw', import: 'default', eager: true },
) as Record<string, string>;

// Attributes and object properties whose value a person reads.
const READ_ATTRIBUTES = ['title', 'description', 'label', 'placeholder', 'alt', 'aria-label', 'confirmLabel', 'submitLabel'];
const READ_PROPERTIES = ['title', 'confirm', 'label', 'description'];
// The forms' own helpers and where each takes words: field(name, label, …), text(name, label, max, help).
const HELPER_WORDS: Record<string, number[]> = { field: [1], link: [1], text: [1, 3], area: [1, 3] };
// Examples of what to type, the same in every language.
const NOT_LANGUAGE = ['https://', 'ABCD-2345'];

/** True where a string ends up on the page as words, following it up through conditions and joins. */
function isRead(node: ts.Node): boolean {
    const parent = node.parent;
    if (ts.isCallExpression(parent))
        return HELPER_WORDS[parent.expression.getText()]?.includes(parent.arguments.indexOf(node as ts.Expression)) ?? false;
    if (ts.isJsxAttribute(parent)) return READ_ATTRIBUTES.includes(parent.name.getText());
    if (ts.isPropertyAssignment(parent)) return parent.initializer === node && READ_PROPERTIES.includes(parent.name.getText());
    if (ts.isJsxExpression(parent)) return ts.isJsxAttribute(parent.parent) ? isRead(parent) : true;
    if (ts.isConditionalExpression(parent)) return parent.condition !== node && isRead(parent);
    if (ts.isParenthesizedExpression(parent)) return isRead(parent);
    if (ts.isBinaryExpression(parent)) {
        const joins = [
            ts.SyntaxKind.PlusToken,
            ts.SyntaxKind.BarBarToken,
            ts.SyntaxKind.AmpersandAmpersandToken,
            ts.SyntaxKind.QuestionQuestionToken,
        ];
        return joins.includes(parent.operatorToken.kind) && isRead(parent);
    }
    return false;
}

function fixedText(source: string): string[] {
    const file = ts.createSourceFile('screen.tsx', source, ts.ScriptTarget.Latest, true, ts.ScriptKind.TSX);
    const found: string[] = [];
    const note = (text: string) => {
        const words = text.trim();
        if (/\p{L}/u.test(words) && !NOT_LANGUAGE.includes(words)) found.push(words);
    };
    const walk = (node: ts.Node) => {
        if (ts.isJsxText(node)) note(node.text);
        if ((ts.isStringLiteral(node) || ts.isNoSubstitutionTemplateLiteral(node)) && isRead(node)) note(node.text);
        if (ts.isTemplateExpression(node) && isRead(node)) note(node.head.text + node.templateSpans.map((span) => span.literal.text).join(''));
        ts.forEachChild(node, walk);
    };
    walk(file);
    return found;
}

describe('screen text', () => {
    it('is looked for where a person would read it', () => {
        const example = `const x = <div title="Titled" className="not-read">Plain {a ? 'Owner' : 'Leader'} {\`Reports (\${n})\`} {t('common.save')} {field('name', 'Your name', 'text')}</div>;`;
        expect(fixedText(example)).toEqual(['Titled', 'Plain', 'Owner', 'Leader', 'Reports ()', 'Your name']);
    });

    it('is all kept in the language file', () => {
        expect(Object.keys(sources).length).toBeGreaterThan(15);
        const left = Object.entries(sources).flatMap(([path, source]) => fixedText(source).map((text) => `${path}: ${text}`));
        expect(left).toEqual([]);
    });

    it('has no entry that nothing shows', () => {
        const all =
            Object.values(sources).join('\n') +
            Object.values(
                import.meta.glob(['./nav.ts', '../layouts/app/app-sidebar-layout.tsx', '../components/app-sidebar-header.tsx'], {
                    query: '?raw',
                    import: 'default',
                    eager: true,
                }),
            ).join('\n');
        // Keys built from a value: the ending is filled in at run time.
        const built = [
            'status.',
            'form.statusHelp.',
            'form.visibility.',
            'form.visibilityHelp.',
            'form.admission.',
            'form.admissionHelp.',
            'invite.state.',
            'members.count.',
            'message.recipients.',
            'accessItem.',
            'topic.replies.',
            'overview.held.',
            'overview.reports.',
            'overview.questions.',
            'overview.joins.',
            'joinMail.',
            'topic.unreadCount.',
            'mod.days.',
            'mod.slowEvery.',
            'react.kind.',
            'poll.votes.',
            'poll.voters.',
            'home.mark.',
        ];
        const unused = Object.keys(en).filter((key) => !built.some((start) => key.startsWith(start)) && !all.includes(`'${key}'`));
        expect(unused).toEqual([]);
    });
});

describe('showing text', () => {
    it('puts values in and picks the number', () => {
        expect(t('join.title', { group: 'Walkers' })).toBe('Join Walkers');
        expect(plural('members.count', 1)).toBe('1 member');
        expect(plural('members.count', 3)).toBe('3 members');
    });

    it('puts an element inside a sentence', () => {
        const markup = renderToStaticMarkup(<p>{rich('account.confirmStale', { link: <a href="/x">{t('account.goToSettings')}</a> })}</p>);
        expect(markup).toBe('<p>That link is for an earlier request. <a href="/x">Go to your settings</a>.</p>');
    });
});

describe('placeholders in lang/en.ts', () => {
    it('are written as {name}; the server-side :name style is not read here', () => {
        const wrong = Object.entries(en as Record<string, string>)
            .filter(([, text]) => /(^|[\s“(]):[a-z]+\b/.test(text))
            .map(([key]) => key);
        expect(wrong).toEqual([]);
    });
});
