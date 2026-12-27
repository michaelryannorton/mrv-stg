<?php

namespace App\Services\Emails;

use App\Models\EmailWordingVersion;
use App\Models\User;
use App\Support\Emails\EditableWording;
use App\Support\Emails\WordingCheck;
use Illuminate\Support\Facades\DB;

/**
 * The words changed on the Emails screen: what is in use, the drafts, and the history.
 *
 * An email must go out whatever is wrong here. When the saved words cannot be read or break a rule, the words in the
 * code are used and the problem is logged. `mail.custom_wording` turned off puts the whole set back to the code's words.
 */
class SavedWording
{
    /** @var array<string, array<string, string>>|null entry => words, read once a request */
    private ?array $live = null;

    /** @var array<string, array<string, string>> words being looked at before they are in use */
    private array $trying = [];

    /** @var array<string, bool> */
    private array $sound = [];

    /**
     * The words to use in place of the code's, or null to use the code's.
     *
     * @param  list<string>  $names  the {names} there are values for
     * @return array<string, string>|null
     */
    public function for(string $entry, array $names): ?array
    {
        if (isset($this->trying[$entry])) {
            return $this->trying[$entry];
        }
        if (! config('mail.custom_wording') || EditableWording::isLocked($entry)) {
            return null;
        }
        try {
            $words = $this->live()[$entry] ?? null;
            if ($words === null) {
                return null;
            }
            sort($names);
            $sound = $this->sound[$entry.':'.implode(',', $names)] ??= $this->isSound($entry, $words, $names);

            return $sound ? $words : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Runs something with an entry's words set to these, without saving them.
     *
     * @param  array<string, string>  $words
     */
    public function trying(string $entry, array $words, callable $do): mixed
    {
        $this->trying[$entry] = $words;
        try {
            return $do();
        } finally {
            unset($this->trying[$entry]);
        }
    }

    public function draft(string $entry): ?EmailWordingVersion
    {
        return EmailWordingVersion::where('draft_of', $entry)->first();
    }

    /** The newest published row. Its words are empty when the original was put back. */
    public function published(string $entry): ?EmailWordingVersion
    {
        return $this->history($entry)->first();
    }

    public function history(string $entry)
    {
        return EmailWordingVersion::where('entry', $entry)->whereNotNull('published_at')->orderByDesc('id');
    }

    /** What a screen sends back with a change, so that a change made from an older copy is refused. */
    public function token(string $entry): string
    {
        $draft = $this->draft($entry);

        return $draft ? "draft:{$draft->id}:{$draft->revision}" : 'live:'.($this->published($entry)?->id ?? 0);
    }

    /** @param  array<string, string>  $words  tidied */
    public function save(string $entry, array $words, User $user, string $token): void
    {
        $this->change($entry, $token, function () use ($entry, $words, $user) {
            $values = ['words' => $words, 'original' => EditableWording::fingerprint($entry), 'updated_by' => $user->id];
            $draft = $this->draft($entry);
            $draft
                ? $draft->update($values + ['revision' => $draft->revision + 1])
                : EmailWordingVersion::create($values + ['entry' => $entry, 'draft_of' => $entry]);
        });
    }

    /** The draft comes into use. It is checked by the caller first. */
    public function publish(string $entry, User $user, string $token): void
    {
        $this->change($entry, $token, function () use ($entry, $user) {
            $draft = $this->draft($entry) ?? throw new StaleWording;
            // A new row, so that the newest published row is the one with the highest number.
            EmailWordingVersion::create([
                'entry' => $entry, 'words' => $draft->words, 'original' => $draft->original,
                'published_at' => now(), 'updated_by' => $draft->updated_by, 'published_by' => $user->id,
            ]);
            $draft->delete();
        });
    }

    public function discard(string $entry, string $token): void
    {
        $this->change($entry, $token, fn () => $this->draft($entry)?->delete());
    }

    /** The words in the code come back into use. The history keeps what was there. */
    public function useOriginal(string $entry, User $user, string $token): void
    {
        $this->change($entry, $token, function () use ($entry, $user) {
            $this->draft($entry)?->delete();
            if ($this->published($entry)?->words !== null) {
                EmailWordingVersion::create([
                    'entry' => $entry, 'words' => null, 'original' => EditableWording::fingerprint($entry),
                    'published_at' => now(), 'updated_by' => $user->id, 'published_by' => $user->id,
                ]);
            }
        });
    }

    /** One change to an entry at a time, and only from the copy that is current. */
    private function change(string $entry, string $token, callable $change): void
    {
        DB::transaction(function () use ($entry, $token, $change) {
            EmailWordingVersion::where('entry', $entry)->lockForUpdate()->get(['id']);
            if (! hash_equals($this->token($entry), $token)) {
                throw new StaleWording;
            }
            $change();
        });
        $this->live = null;
        $this->sound = [];
    }

    /** @return array<string, array<string, string>> */
    private function live(): array
    {
        if ($this->live === null) {
            // Set first: when the table cannot be read, that is reported once and not for each email.
            $this->live = [];
            $newest = EmailWordingVersion::whereNotNull('published_at')->selectRaw('max(id)')->groupBy('entry');
            $this->live = EmailWordingVersion::whereIn('id', $newest)->whereNotNull('words')->get(['entry', 'words'])->pluck('words', 'entry')->all();
        }

        return $this->live;
    }

    /** @param  list<string>  $names */
    private function isSound(string $entry, mixed $words, array $names): bool
    {
        $problems = is_array($words) && EditableWording::original($entry) !== null ? WordingCheck::problems($entry, $words, $names) : [['field' => '', 'message' => 'No such email.']];
        if ($problems !== []) {
            logger()->error("The saved wording of \"{$entry}\" cannot be used, so the original is sent.", ['problems' => $problems]);
        }

        return $problems === [];
    }
}
