<?php

namespace App\Services\Content;

use App\Models\Page;
use App\Models\PageVersion;
use App\Models\User;
use App\Support\Content\BlockDefinitions;
use App\Support\Content\ContentException;
use App\Support\Content\PageData;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Drafts, publishing and history. A page has at most one scheduled version per language, and its working draft is the
 * newest version with no publish time that is newer than anything published or scheduled. Nothing here needs a scheduled job: a scheduled version is live from the
 * moment its time has passed, because the live version is chosen by time when it is read.
 */
class PageVersions
{
    public function draft(Page $page, string $locale = 'en'): ?PageVersion
    {
        // A draft left over from before the newest publish (after a cancelled schedule) is no longer the working one.
        $published = (int) $this->of($page, $locale)->whereNotNull('publish_at')->max('id');

        return $this->of($page, $locale)->whereNull('publish_at')->where('id', '>', $published)->orderByDesc('id')->first();
    }

    public function scheduled(Page $page, string $locale = 'en'): ?PageVersion
    {
        return $this->of($page, $locale)->where('publish_at', '>', now())->orderBy('publish_at')->first();
    }

    /** What a visitor sees now, or nothing if the page was never published or is offline. */
    public function live(Page $page, string $locale = 'en'): ?PageVersion
    {
        $version = $this->of($page, $locale)->where('publish_at', '<=', now())->orderByDesc('publish_at')->orderByDesc('id')->first();
        $offline = $page->offline_at;

        return $version && (! $offline || $version->publish_at->gt($offline)) ? $version : null;
    }

    /** @param array{title: string, description?: string, data: mixed} $input */
    public function save(Page $page, array $input, User $user, ?string $token, string $locale = 'en'): PageVersion
    {
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        if ($title === '' || mb_strlen($title) > 255) {
            throw new ContentException('Give the page a title of up to 255 characters.');
        }
        if (mb_strlen($description) > 500) {
            throw new ContentException('The search description is longer than 500 characters.');
        }
        $values = [
            'title' => $title,
            'description' => $description,
            'data' => PageData::check($input['data'] ?? null),
            'block_versions' => BlockDefinitions::versions(),
            'updated_by' => $user->id,
        ];

        return $this->locked($page, function () use ($page, $values, $user, $token, $locale) {
            $draft = $this->draft($page, $locale);
            if ($draft?->token() !== $token) {
                throw new StaleDraft;
            }
            if (! $draft) {
                return PageVersion::create($values + ['page_id' => $page->id, 'locale' => $locale, 'created_by' => $user->id, 'revision' => 1]);
            }
            $draft->update($values + ['revision' => $draft->revision + 1]);

            return $draft;
        });
    }

    /** Publishes the draft now, or at a later time. */
    public function publish(Page $page, User $user, string $token, ?CarbonInterface $at = null, string $locale = 'en'): PageVersion
    {
        return $this->locked($page, function () use ($page, $user, $token, $at, $locale) {
            $draft = $this->draft($page, $locale);
            if ($draft?->token() !== $token) {
                throw new StaleDraft;
            }
            // Without this, a publish made now would be replaced later by the one already waiting.
            if ($this->scheduled($page, $locale)) {
                throw new ContentException('A publish is already scheduled for this page. Cancel it first.');
            }
            $later = $at !== null && $at->isFuture();
            $draft->update([
                'prepared' => PageData::prepare($draft->data),
                'publish_at' => $later ? $at->toImmutable()->setTimezone(config('app.timezone')) : now(),
                'published_by' => $user->id,
            ]);
            if (! $later) {
                $page->update(['offline_at' => null]);
            }

            return $draft;
        });
    }

    /** The scheduled version becomes a draft again. */
    public function cancelSchedule(Page $page, string $locale = 'en'): void
    {
        $this->locked($page, function () use ($page, $locale) {
            $this->scheduled($page, $locale)?->update(['publish_at' => null, 'prepared' => null, 'published_by' => null]);
        });
    }

    public function takeOffline(Page $page): void
    {
        $this->locked($page, function () use ($page) {
            foreach ($page->versions()->where('publish_at', '>', now())->get() as $waiting) {
                $waiting->update(['publish_at' => null, 'prepared' => null, 'published_by' => null]);
            }
            $page->update(['offline_at' => now()]);
        });
    }

    /** Puts an earlier version's words and blocks into the draft. Nothing a visitor sees changes until it is published. */
    public function restore(Page $page, PageVersion $version, User $user, ?string $token): PageVersion
    {
        abort_unless($version->page_id === $page->id, 404);

        return $this->save($page, ['title' => $version->title, 'description' => $version->description, 'data' => PageData::usable($version->data)], $user, $token, $version->locale);
    }

    private function of(Page $page, string $locale)
    {
        return PageVersion::where('page_id', $page->id)->where('locale', $locale);
    }

    /** One change to a page at a time. */
    private function locked(Page $page, callable $change): mixed
    {
        return DB::transaction(function () use ($page, $change) {
            Page::whereKey($page->id)->lockForUpdate()->first();

            return $change();
        });
    }
}
