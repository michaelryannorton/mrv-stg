<?php

namespace App\Support\Content;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\CommonMark\Node\Block\ThematicBreak;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Emphasis;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Extension\Table\TableCell;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\Table\TableRow;
use League\CommonMark\Extension\Table\TableSection;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;

/**
 * Markdown to a list of nodes the browser draws with React. Only the elements named here can come out, so no stored
 * text can add a script, a style or an attribute. HTML typed into the text is kept as visible text, not dropped.
 */
class MarkdownTree
{
    /** @return list<array<string, mixed>> */
    public static function make(string $markdown): array
    {
        $environment = new Environment(['max_nesting_level' => 20]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new TableExtension);

        return self::children((new MarkdownParser($environment))->parse($markdown), false);
    }

    /** @return list<array<string, mixed>> */
    private static function children(Node $parent, bool $tight): array
    {
        $out = [];
        foreach ($parent->children() as $node) {
            // In a tight list ("- one", no blank lines) the item holds its text directly, as HTML lists do.
            if ($tight && $node instanceof Paragraph) {
                array_push($out, ...self::children($node, false));

                continue;
            }
            array_push($out, ...self::node($node, $tight));
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function node(Node $node, bool $tight): array
    {
        $wrap = fn (string $tag, array $children): array => [['t' => $tag, 'children' => $children]];
        $text = fn (string $value): array => [['t' => 'text', 'v' => $value]];

        return match (true) {
            $node instanceof Text => $text($node->getLiteral()),
            // A new line in the text is a new line on the page, as the editor shows it. (The editor also writes a forced
            // break back as a plain new line, so treating the two alike keeps the page the same.)
            $node instanceof Newline => [['t' => 'br']],
            $node instanceof Paragraph => $wrap('p', self::children($node, false)),
            $node instanceof Heading => $wrap('h'.max(2, $node->getLevel()), self::children($node, false)),
            $node instanceof Emphasis => $wrap('em', self::children($node, false)),
            $node instanceof Strong => $wrap('strong', self::children($node, false)),
            $node instanceof Code => $wrap('code', $text($node->getLiteral())),
            $node instanceof FencedCode, $node instanceof IndentedCode => $wrap('pre', $wrap('code', $text($node->getLiteral()))),
            $node instanceof ListBlock => $wrap($node->getListData()->type === ListBlock::TYPE_ORDERED ? 'ol' : 'ul', self::children($node, $node->isTight())),
            $node instanceof ListItem => $wrap('li', self::children($node, $tight)),
            $node instanceof BlockQuote => $wrap('blockquote', self::children($node, false)),
            $node instanceof ThematicBreak => [['t' => 'hr']],
            $node instanceof Link => self::link($node),
            $node instanceof Image => self::image($node),
            $node instanceof Table => $wrap('table', self::children($node, false)),
            $node instanceof TableSection => $wrap($node->isHead() ? 'thead' : 'tbody', self::children($node, false)),
            $node instanceof TableRow => $wrap('tr', self::children($node, false)),
            $node instanceof TableCell => $wrap($node->getType() === TableCell::TYPE_HEADER ? 'th' : 'td', self::children($node, false)),
            $node instanceof HtmlInline => $text($node->getLiteral()),
            $node instanceof HtmlBlock => $wrap('p', $text($node->getLiteral())),
            default => self::children($node, $tight),
        };
    }

    /** A link to an unknown kind of address (javascript:, data: …) is shown as its text only. */
    private static function link(Link $node): array
    {
        $href = trim($node->getUrl());
        $children = self::children($node, false);
        $external = (bool) preg_match('#^https?://[^\s]+$#i', $href);
        if (! $external && ! preg_match('#^(mailto:[^\s]+|/(?!/)[^\s\\\\]*|\#[^\s]*)$#i', $href)) {
            return $children;
        }

        return [['t' => 'a', 'href' => $href, 'external' => $external, 'children' => $children]];
    }

    private static function image(Image $node): array
    {
        $src = trim($node->getUrl());
        $alt = '';
        foreach ($node->children() as $child) {
            $alt .= $child instanceof Text ? $child->getLiteral() : '';
        }
        // Only the site's own files: an outside picture would send each visitor's request to someone else.
        if (! preg_match('#^/(?!/)[^\s\\\\]+$#', $src)) {
            return [['t' => 'text', 'v' => $alt]];
        }

        return [['t' => 'img', 'src' => $src, 'alt' => $alt]];
    }
}
