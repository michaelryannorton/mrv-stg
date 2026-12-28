<?php

namespace App\Support\Emails;

use Illuminate\Support\Str;
use League\CommonMark\Extension\CommonMark\Node\Block as B;
use League\CommonMark\Extension\CommonMark\Node\Inline as I;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Node\Node;

/** The rules for the words of an email that were changed on the Emails screen, applied when they are published and again when they are used. */
class WordingCheck
{
    /**
     * The words an entry has a box for, tidied. A box that can be empty and is, is left out.
     *
     * @return array<string, string>
     */
    public static function tidy(string $entry, mixed $words): array
    {
        $kept = [];
        foreach (EditableWording::fields($entry) as $field) {
            $text = is_array($words) && is_string($words[$field['name']] ?? null) ? $words[$field['name']] : '';
            $text = trim(str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text));
            if (in_array($field['kind'], ['line', 'phrase'], true)) {
                $text = Str::squish($text);
            }
            if ($field['kind'] === 'markdown') {
                // What the editor writes for a space at the edge of bold words, a {name} with "_" in it and a bare address.
                $text = str_replace('&#x20;', ' ', $text);
                $text = preg_replace_callback('/\\\\?\{([a-z_\\\\]+)\\\\?\}/', fn (array $match) => '{'.str_replace('\\', '', $match[1]).'}', $text);
                $text = preg_replace('/<(https?:\/\/[^>\s]+)>/', '[$1]($1)', $text);
            }
            if ($text !== '' || ! $field['optional']) {
                $kept[$field['name']] = $text;
            }
        }

        return $kept;
    }

    /**
     * What stops these words from being used, by box. Empty when nothing does.
     *
     * @param  array<string, string>  $words
     * @param  list<string>  $names  the {names} this entry has values for
     * @return list<array{field: string, message: string}>
     */
    public static function problems(string $entry, array $words, array $names): array
    {
        $problems = [];
        $fields = EditableWording::fields($entry);
        foreach ($fields as $field) {
            $text = $words[$field['name']] ?? '';
            $add = function (string $message) use (&$problems, $field) {
                $problems[] = ['field' => $field['name'], 'message' => $message];
            };
            if (! is_string($text)) {
                $add('This is not text.');

                continue;
            }
            if ($text === '') {
                if (! $field['optional']) {
                    $add('This cannot be empty.');
                }

                continue;
            }
            if (mb_strlen($text) > $field['max']) {
                $add("This is too long: {$field['max']} characters at most.");
            }
            if (in_array($field['kind'], ['line', 'phrase'], true) && preg_match('/[\r\n]/', $text)) {
                $add('This has to be one line.');
            }
            preg_match_all('/\{[^{}\n]*\}/', $text, $braces);
            foreach (array_unique($braces[0]) as $name) {
                if (! in_array(trim($name, '{}'), $names, true)) {
                    $add("{$name} is not something this email can fill in.");
                }
            }
            foreach (array_intersect(EditableWording::ADDRESSES, EditableWording::names(preg_replace('/\]\(\{[a-z_]+\}\)/', '', $text))) as $name) {
                $add("{{$name}} is an address. It can only be where a link goes, as in [words]({{$name}}).");
            }
            if ($field['kind'] === 'markdown') {
                array_map($add, array_unique(self::formatting(EmailText::parse($text))));
            }
            if ($field['kind'] === 'phrase') {
                $original = EmailText::parse(EditableWording::original($entry)[$field['name']]);
                $found = EmailText::parse($text);
                array_map($add, array_unique(self::formatting($found)));
                if (array_diff(self::kinds($found), self::kinds($original)) !== []) {
                    $add('This phrase can only have the formatting the original has.');
                }
            }
        }

        // In the text itself: a code or a date that stands only in the subject or on the button is easily missed.
        $all = implode(' ', array_filter(str_starts_with($entry, 'phrases.') ? $words : array_diff_key($words, ['subject' => 0, 'heading' => 0, 'button' => 0]), is_string(...)));
        foreach (array_diff(EditableWording::required($entry), EditableWording::names($all)) as $name) {
            $home = collect($fields)->first(fn (array $field) => str_contains(EditableWording::original($entry)[$field['name']] ?? '', "{{$name}}"));
            $about = str_starts_with($entry, 'phrases.') ? '' : ' '.rtrim(EmailCatalog::VALUES[$name] ?? '', '.').'.';
            $problems[] = ['field' => $home['name'], 'message' => "{{$name}} has to stay.{$about}"];
        }

        return $problems;
    }

    /** @return list<string> */
    private static function formatting(Node $parent): array
    {
        $problems = [];
        foreach ($parent->children() as $node) {
            $problems[] = match (true) {
                $node instanceof B\HtmlBlock, $node instanceof I\HtmlInline => 'HTML cannot be used here. Use the buttons above the text for formatting.',
                $node instanceof I\Image => 'Pictures cannot be used in an email’s text: many mail programs hide them.',
                $node instanceof B\FencedCode, $node instanceof B\IndentedCode, $node instanceof I\Code => 'Code formatting cannot be used in an email. Check for a backtick (`) or a line that starts with four spaces.',
                $node instanceof Table => 'Tables cannot be used in an email: they are hard to read on a phone.',
                $node instanceof B\Heading && ! in_array($node->getLevel(), [2, 3], true) => 'Use Heading 2 or Heading 3.',
                $node instanceof I\Link => self::address($node->getUrl()),
                default => null,
            };
            array_push($problems, ...self::formatting($node));
        }

        return array_values(array_filter($problems));
    }

    /** @return list<string> the kinds of formatting in a text */
    private static function kinds(Node $parent): array
    {
        $kinds = [];
        foreach ($parent->children() as $node) {
            array_push($kinds, $node::class, ...self::kinds($node));
        }

        return array_values(array_unique($kinds));
    }

    private static function address(string $url): ?string
    {
        $url = rawurldecode($url);
        if (preg_match('/^\{([a-z_]+)\}$/', $url, $name)) {
            return in_array($name[1], EditableWording::ADDRESSES, true) ? null : "{$url} is not an address, so a link cannot go to it.";
        }
        $parts = parse_url($url) ?: [];
        $own = array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), 'mojaverivervalley.org', 'www.mojaverivervalley.org']);

        return in_array($parts['scheme'] ?? '', ['http', 'https'], true) && in_array(strtolower($parts['host'] ?? ''), $own, true) && ! isset($parts['user'])
            ? null
            : 'A link has to go to a page of this site, with its full address, such as https://mojaverivervalley.org/museums.';
    }
}
