<?php

namespace App\Support\Emails;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block as B;
use League\CommonMark\Extension\CommonMark\Node\Inline as I;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Parser\MarkdownParser;

/** A piece of an edited email, written in Markdown, for its HTML version and its plain-text version. */
final class EmailText
{
    private function __construct(private readonly string $markdown) {}

    public static function markdown(string $markdown): self
    {
        return new self($markdown);
    }

    /** One line whose characters mean only themselves, such as a greeting. */
    public static function line(string $line, string $before = ''): self
    {
        return new self($before.preg_replace('/([\\\\`*_{}\[\]()#+\-.!|~>=])/', '\\\\$1', $line));
    }

    /** Text as a person typed it: blank lines separate paragraphs, line breaks stay, and characters mean only themselves. */
    public static function typed(string $text): self
    {
        $lines = fn (string $paragraph) => implode("\\\n", array_map(fn (string $line) => self::line(trim($line))->markdown, explode("\n", trim($paragraph))));

        return new self(implode("\n\n", array_map($lines, preg_split('/\n\s*\n/', trim(str_replace("\r", '', $text))))));
    }

    public function linkedTo(string $address): self
    {
        return new self("[{$this->markdown}]({$address})");
    }

    /** @param  list<self>  $pieces */
    public static function join(array $pieces): self
    {
        return new self(implode("\n\n", array_filter(array_map(fn (self $piece) => $piece->markdown, $pieces), fn (string $text) => trim($text) !== '')));
    }

    /** Markdown for the mail layout, which reads it. HTML in it is shown as typed, never used. */
    public function html(): string
    {
        // Numeric entities stay: the editor writes a space at the edge of bold words as one.
        return str_replace('<', '&lt;', preg_replace('/&(?!#x?[0-9a-fA-F]+;)/', '&amp;', $this->markdown));
    }

    /** The same words with no Markdown marks. A link is written as its words and its address. */
    public function plain(): string
    {
        return trim(preg_replace("/\n{3,}/", "\n\n", self::blocks(self::parse($this->markdown))));
    }

    public static function parse(string $markdown): Document
    {
        static $parser = null;
        if ($parser === null) {
            // The same reading of Markdown as the mail layout's.
            $environment = new Environment([]);
            $environment->addExtension(new CommonMarkCoreExtension);
            $environment->addExtension(new TableExtension);
            $parser = new MarkdownParser($environment);
        }

        return $parser->parse($markdown);
    }

    private static function blocks(Node $parent, string $between = "\n\n"): string
    {
        $parts = [];
        foreach ($parent->children() as $node) {
            $parts[] = match (true) {
                $node instanceof Paragraph, $node instanceof B\Heading => self::words($node),
                $node instanceof B\ListBlock => self::list($node),
                // A quote is drawn as a box in the HTML version. Without marks here: mail programs fold away lines that start with ">".
                $node instanceof B\BlockQuote => self::blocks($node),
                $node instanceof B\ThematicBreak => '---',
                $node instanceof StringContainerInterface => rtrim($node->getLiteral()),
                default => self::words($node),
            };
        }

        return implode($between, array_filter($parts, fn (string $part) => trim($part) !== ''));
    }

    private static function list(B\ListBlock $list): string
    {
        $number = $list->getListData()->type === B\ListBlock::TYPE_ORDERED ? ($list->getListData()->start ?? 1) : null;
        $items = [];
        foreach ($list->children() as $item) {
            $mark = $number === null ? '- ' : ($number++).'. ';
            $items[] = $mark.str_replace("\n", "\n".str_repeat(' ', strlen($mark)), self::blocks($item, "\n"));
        }

        return implode("\n", $items);
    }

    private static function words(Node $parent): string
    {
        $text = '';
        foreach ($parent->children() as $node) {
            $text .= match (true) {
                $node instanceof I\Link => self::link($node),
                $node instanceof Newline => $node->getType() === Newline::HARDBREAK ? "\n" : ' ',
                $node instanceof StringContainerInterface => $node->getLiteral(),
                default => self::words($node),
            };
        }

        return $text;
    }

    private static function link(I\Link $link): string
    {
        $words = self::words($link);
        $address = $link->getUrl();

        return $words === '' || $words === $address ? $address : "{$words}: {$address}";
    }
}
