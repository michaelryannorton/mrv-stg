<?php

namespace App\Support;

use App\Models\GroupMembership;
use App\Models\User;
use App\Support\Groups\MemberAccess;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * The site's manual, written as Markdown in resources/manual/. Each file is one part with a title and an audience;
 * each "## Title {#id}" or "### Title {#id}" heading is one section with its own address. A part for members is only
 * sent to someone signed in, and a part for a role only to someone who has that role.
 */
class Manual
{
    private const HEADING = '/^(#{2,3}) (.+?) \{#([a-z0-9-]+)\}$/';

    /** @return list<array{title: string, audience: string, sections: list<array{id: string, title: string, level: int, html: string, text: string}>}> */
    public function partsFor(?User $viewer): array
    {
        $parts = array_values(array_filter($this->parts(), fn (array $part) => $this->maySee($part['audience'], $viewer)));
        // A signed-in reader's own help comes first; the order within each group is that of the files.
        usort($parts, fn (array $a, array $b) => ($a['audience'] === 'everyone') <=> ($b['audience'] === 'everyone'));

        return $parts;
    }

    /** @return list<array{title: string, audience: string, sections: list<array{id: string, title: string, level: int, html: string, text: string}>}> */
    public function parts(): array
    {
        return array_map(fn (string $file) => $this->part($file), $this->files());
    }

    /** @return list<string> the addresses of the sections this reader is sent; only the headings are read */
    public function sectionIdsFor(?User $viewer): array
    {
        $ids = [];
        foreach ($this->files() as $file) {
            $source = (string) file_get_contents($file);
            preg_match('/^audience: ([a-z]+)\r?$/m', $source, $audience);
            if ($this->maySee($audience[1] ?? '', $viewer)) {
                preg_match_all('/^#{2,3} .+? \{#([a-z0-9-]+)\}\r?$/m', $source, $found);
                array_push($ids, ...$found[1]);
            }
        }

        return $ids;
    }

    /** @return list<string> */
    private function files(): array
    {
        $files = glob(resource_path('manual/*.md')) ?: [];
        sort($files);

        return $files;
    }

    private function maySee(string $audience, ?User $viewer): bool
    {
        return match ($audience) {
            'everyone' => true,
            'member' => $viewer !== null,
            'groups' => $viewer !== null && MemberAccess::maySeeGroups($viewer),
            'leaders' => $viewer !== null && MemberAccess::maySeeGroups($viewer) && self::leadsAGroup($viewer),
            'artist' => (bool) $viewer?->hasAnyRole(['artist', 'administrator']),
            'markets' => (bool) $viewer?->hasAnyRole(['market_manager', 'administrator']),
            'organizations' => (bool) $viewer?->hasAnyRole(['organization_manager', 'administrator']),
            'curator' => (bool) $viewer?->can('channels.curate'),
            'collections' => (bool) $viewer?->hasAnyRole(['collection_editor', 'editor', 'administrator']),
            'editor' => (bool) $viewer?->hasAnyRole(['editor', 'administrator']),
            'administrator' => (bool) $viewer?->hasRole('administrator'),
            default => false,
        };
    }

    private static function leadsAGroup(User $viewer): bool
    {
        return $viewer->hasRole('administrator') || GroupMembership::where('user_id', $viewer->id)
            ->where('status', 'active')->whereIn('role', ['owner', 'co_organizer', 'moderator'])->exists();
    }

    /** @return array{title: string, audience: string, sections: list<array{id: string, title: string, level: int, html: string, text: string}>} */
    private function part(string $file): array
    {
        $source = str_replace("\r\n", "\n", (string) file_get_contents($file));
        if (! preg_match('/\A---\ntitle: (.+)\naudience: ([a-z]+)\n---\n(.*)\z/s', $source, $found)) {
            throw new RuntimeException(basename($file).' has no title and audience at the top.');
        }
        [, $title, $audience, $body] = $found;

        $sections = [];
        $current = null;
        foreach (explode("\n", $body) as $line) {
            if (preg_match(self::HEADING, $line, $heading)) {
                if ($current) {
                    $sections[] = $this->section($current);
                }
                $current = ['level' => strlen($heading[1]), 'title' => $heading[2], 'id' => $heading[3], 'lines' => []];
            } elseif ($current) {
                $current['lines'][] = $line;
            }
        }
        if ($current) {
            $sections[] = $this->section($current);
        }

        return ['title' => $title, 'audience' => $audience, 'sections' => $sections];
    }

    /**
     * @param  array{level: int, title: string, id: string, lines: list<string>}  $section
     * @return array{id: string, title: string, level: int, html: string, text: string}
     */
    private function section(array $section): array
    {
        $html = Str::markdown(implode("\n", $section['lines']), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        // A space at each tag, so that words in neighboring cells and list items stay separate for the search.
        $text = trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES)));

        return ['id' => $section['id'], 'title' => $section['title'], 'level' => $section['level'], 'html' => $html, 'text' => $text];
    }
}
