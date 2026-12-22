<?php

namespace App\Support\Leaders;

use App\Models\LeaderGuide;
use App\Support\Content\MarkdownTree;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The one way leader guides reach a public page: a fixed list of fields. Internal notes, the reviewer, hidden guides and
 * the record id are never part of it.
 *
 * Who sees what: a guide an editor has reviewed (ready) is always sent. A draft is sent only while the site is private
 * (the invite-only gate, or the local environment), as ArtDirectory does for unapproved pictures, and is marked as a draft.
 */
class LeaderGuides
{
    /** The stages of a group's life, in the order the page lists them. */
    public const STAGES = [
        'start' => ['Before you start', 'Deciding whether to lead, and what to lead.'],
        'first' => ['Your first gathering', 'Planning it, choosing a place and welcoming people.'],
        'keep' => ['Keeping it going', 'From one gathering to a group that meets again.'],
        'share' => ['Sharing the work', 'Helpers, co-organizers and a backup.'],
        'trouble' => ['When something goes wrong', 'Problems at a gathering, and stepping back.'],
        'others' => ['Working with others', 'Other groups, and help for the people in yours.'],
    ];

    /** The checklists a guide can show under its text. */
    public const TOOLS = ['readiness' => 'Readiness check', 'first-gathering' => 'First gathering checklist'];

    public function isPrivate(): bool
    {
        return (bool) config('app.invite_only') || app()->environment('local');
    }

    /**
     * @return list<array{id: string, label: string, blurb: string, guides: list<array<string, mixed>>}>
     */
    public function index(): array
    {
        $by = [];
        foreach ($this->ordered() as $guide) {
            $by[$guide->stage][] = $this->card($guide);
        }

        $stages = [];
        foreach (self::STAGES as $id => [$label, $blurb]) {
            if (! empty($by[$id])) {
                $stages[] = ['id' => $id, 'label' => $label, 'blurb' => $blurb, 'guides' => $by[$id]];
            }
        }

        return $stages;
    }

    /** @return array<string, mixed>|null */
    public function detail(string $slug): ?array
    {
        $all = $this->ordered();
        $at = $all->search(fn (LeaderGuide $g) => $g->slug === $slug);
        if ($at === false) {
            return null;
        }
        $guide = $all[$at];

        return [
            ...$this->card($guide),
            'stage_label' => self::STAGES[$guide->stage][0] ?? '',
            'body' => MarkdownTree::make($guide->body),
            'reviewed_label' => $guide->status === 'ready' && $guide->reviewed_on ? 'Reviewed by an editor on '.CarbonImmutable::parse($guide->reviewed_on)->format('F j, Y') : null,
            'previous' => $at > 0 ? $this->link($all[$at - 1]) : null,
            'next' => $at < $all->count() - 1 ? $this->link($all[$at + 1]) : null,
        ];
    }

    /** Whether a public page would send this guide now. */
    public function shows(LeaderGuide $guide): bool
    {
        return ! $guide->is_hidden && ($guide->status === 'ready' || ($guide->status === 'draft' && $this->isPrivate()));
    }

    /** Words in a guide's text, as a reading time in whole minutes (at least 1). */
    public static function minutes(string $body): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags($body)) / 200));
    }

    /** @return Collection<int, LeaderGuide> */
    private function ordered()
    {
        $private = $this->isPrivate();
        $order = array_flip(array_keys(self::STAGES));

        return LeaderGuide::query()->where('is_hidden', false)
            ->where(fn ($w) => $w->where('status', 'ready')->when($private, fn ($p) => $p->orWhere('status', 'draft')))
            ->get()
            ->sortBy(fn (LeaderGuide $g) => sprintf('%02d-%04d-%s', $order[$g->stage] ?? 99, $g->position, $g->slug))
            ->values();
    }

    /** @return array<string, mixed> */
    private function card(LeaderGuide $guide): array
    {
        return [
            'slug' => $guide->slug,
            'title' => $guide->title,
            'summary' => $guide->summary,
            'stage' => $guide->stage,
            'minutes' => self::minutes($guide->body),
            'tool' => $guide->tool,
            'draft' => $guide->status !== 'ready',
        ];
    }

    /** @return array{slug: string, title: string} */
    private function link(LeaderGuide $guide): array
    {
        return ['slug' => $guide->slug, 'title' => $guide->title];
    }
}
