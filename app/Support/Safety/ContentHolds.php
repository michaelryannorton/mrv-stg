<?php

namespace App\Support\Safety;

use App\Models\ContentHold;
use App\Models\GroupApplication;
use App\Models\GroupMembership;
use App\Models\GroupPhoto;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\SafetyLog;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\ContentWaitingForReview;
use App\Support\Account\Suspension;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupNotices;
use App\Support\Groups\Questions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Topics and replies that the site holds for review. A held item looks posted to its author and does not exist for anyone
 * else: it is left out of every list, count, mail and search (see App\Models\Scopes\ScreenedPosts), no one is told of it,
 * and the author is shown no sign of it. A reviewer approves it, and it then takes the place it would have had, with the
 * time it was written. The reason for holding it is not shown to the author, and nothing about a hold goes to a group.
 */
class ContentHolds
{
    /** Is the check switched on for this kind of text? (Safety, Settings.) */
    public static function surfaceOn(string $kind): bool
    {
        return (bool) (SafetySettings::get('contact.surfaces', [])[$kind] ?? true);
    }

    /** The rules a text breaks for this person, or null when it may go up. */
    public static function screen(User $author, string $text, string $kind = 'topic'): ?array
    {
        if (! self::surfaceOn($kind)) {
            return null;
        }
        $rules = ContactScreen::covers($author) ? ContactScreen::scan($text) : [];
        if (LanguageScreen::covers($author) && LanguageScreen::scan($text)) {
            $rules[] = 'language';
        }

        return $rules === [] ? null : $rules;
    }

    /**
     * Screens a row that is a whole item (a photo with its caption, a question, feedback, a request to join) after it has
     * been written or changed. A held row is marked and recorded; a held row that its writer has changed to text that is
     * not held is released. Returns whether the row is held now. $changed false leaves things as they are.
     */
    public static function screenRow(string $kind, Model $item, User $author, ?int $groupId, string $text, bool $changed = true): bool
    {
        if (! $changed) {
            return $item->getAttribute('screened_at') !== null;
        }
        $rules = self::screen($author, $text, $kind);
        if ($rules === null) {
            if ($item->getAttribute('screened_at') !== null) {
                self::mark($item, null);
                self::replace($kind, $item->getKey());
            }

            return false;
        }
        self::mark($item, $item->getAttribute('screened_at') ?? now());
        self::upsert($kind, $item->getKey(), $groupId, $author->id, $rules, $text);

        return true;
    }

    /**
     * For text that is a field of something else (the profile introduction, an introduction in a group): returns whether it
     * is held, in which case the caller leaves the field as it was. The text waits in the hold and its writer is shown it.
     */
    public static function holdField(string $kind, int $itemId, ?int $groupId, User $author, string $text): bool
    {
        $rules = self::screen($author, $text, $kind);
        if ($rules === null) {
            self::replace($kind, $itemId);

            return false;
        }
        self::upsert($kind, $itemId, $groupId, $author->id, $rules, $text);

        return true;
    }

    /** What the writer of a field that waits (or was not approved) is shown in place of what is live; null when nothing waits. */
    public static function pendingText(string $kind, int $itemId): ?string
    {
        return ContentHold::where(['kind' => $kind, 'item_id' => $itemId])->whereIn('status', [ContentHold::PENDING, ContentHold::REJECTED])->value('snapshot');
    }

    /** The writer has written something that is not held, so what was waiting is no longer to be decided. */
    public static function replace(string $kind, int $itemId): void
    {
        $hold = ContentHold::where(['kind' => $kind, 'item_id' => $itemId])->whereIn('status', [ContentHold::PENDING, ContentHold::REJECTED])->first();
        if ($hold === null) {
            return;
        }
        $hold->update(['status' => ContentHold::REPLACED]);
        SafetyLog::record('hold_replaced', null, null, $hold);
    }

    private static function mark(Model $item, $at): void
    {
        DB::table($item->getTable())->where($item->getKeyName(), $item->getKey())->update(['screened_at' => $at]);
        $item->setAttribute('screened_at', $at);
        $item->syncOriginalAttribute('screened_at');
    }

    /** One row for each item. Written again, the same row is reset to waiting with the new text. */
    private static function upsert(string $kind, int $itemId, ?int $groupId, int $personId, array $rules, string $text): ContentHold
    {
        $hold = ContentHold::where(['kind' => $kind, 'item_id' => $itemId])->first();
        if ($hold === null) {
            return self::create($kind, $itemId, $groupId, $personId, $rules, $text, null, null);
        }
        $wasWaiting = $hold->status === ContentHold::PENDING;
        $hold->update([
            'rules' => $rules, 'snapshot' => $text, 'status' => ContentHold::PENDING, 'reviewed_by' => null, 'reviewed_at' => null,
            'review_note' => null, 'notified_at' => $wasWaiting ? $hold->notified_at : null,
        ]);
        if (! $wasWaiting) {
            SafetyLog::record('hold_created', null, null, $hold, null, ['rules' => $rules]);
            self::tellReviewers(false);
        }

        return $hold;
    }

    /** Records a topic that was just written as held. */
    public static function holdTopic(GroupTopic $topic, array $rules, string $text): ContentHold
    {
        return self::create('topic', $topic->id, $topic->community_group_id, $topic->author_id, $rules, $text, null, null);
    }

    /** Records a reply that was just written as held; $parent is the hold of the topic it was written in, if that is held. */
    public static function holdReply(GroupReply $reply, array $rules, string $text, ?ContentHold $parent = null): ContentHold
    {
        return self::create('reply', $reply->id, $reply->topic->community_group_id, $reply->author_id, $rules, $text, $reply->group_topic_id, $parent);
    }

    private static function create(string $kind, int $itemId, ?int $groupId, int $personId, array $rules, string $text, ?int $topicId, ?ContentHold $parent): ContentHold
    {
        $hold = ContentHold::create([
            'kind' => $kind, 'item_id' => $itemId, 'community_group_id' => $groupId, 'person_id' => $personId, 'group_topic_id' => $topicId,
            'rules' => $rules, 'snapshot' => $text, 'parent_hold_id' => $parent?->id,
        ]);
        if ($parent === null) {
            SafetyLog::record('hold_created', null, null, $hold, null, ['rules' => $rules]);
            self::tellReviewers(false);
        }

        return $hold;
    }

    /** The hold of a topic, for a reply written in it by its own author. */
    public static function holdOfTopic(GroupTopic $topic): ?ContentHold
    {
        return $topic->screened_at === null ? null : ContentHold::where(['kind' => 'topic', 'item_id' => $topic->id])->first();
    }

    /**
     * The items the reviewers work: held, not belonging to another held item, and for the site's reviewers.
     *
     * @return Builder<ContentHold>
     */
    public static function queue(): Builder
    {
        return ContentHold::query()->whereNull('parent_hold_id')->where('scope', 'platform');
    }

    /**
     * Puts the item up. If the group's own rules would hold it, it waits for the group's leaders instead. It keeps the time
     * it was written; a topic moves to the top of the list now, so that members see it as new.
     */
    public static function approve(ContentHold $hold, User $reviewer, ?string $note = null): void
    {
        DB::transaction(function () use ($hold, $reviewer, $note) {
            $hold = ContentHold::lockForUpdate()->findOrFail($hold->id);
            if (in_array($hold->status, [ContentHold::APPROVED, ContentHold::REPLACED], true)) {
                return;
            }
            $item = $hold->item();
            $wait = null;
            if (in_array($hold->kind, ContentHold::FIELDS, true)) {
                self::writeField($hold);
            } elseif ($item !== null && $item->screened_at !== null) {
                self::mark($item, null);
                $wait = match ($hold->kind) {
                    'topic' => self::putUpTopic($item),
                    'reply' => self::putUpReply($item),
                    default => self::putUpRow($hold, $item),
                };
            }
            // What its author wrote in a held topic goes up with it.
            foreach (ContentHold::where('parent_hold_id', $hold->id)->get() as $child) {
                GroupReply::withoutGlobalScopes()->whereKey($child->item_id)->update(['screened_at' => null]);
                $child->update(['status' => ContentHold::APPROVED, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
            }
            $hold->update(['status' => ContentHold::APPROVED, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note]);
            SafetyLog::record('hold_approved', $reviewer, null, $hold, $note, $wait === null ? null : ['group_waits' => $wait]);
        });
    }

    /** A profile introduction or an introduction in a group goes into its field now. */
    private static function writeField(ContentHold $hold): void
    {
        if ($hold->kind === 'bio') {
            UserProfile::firstOrNew(['user_id' => $hold->item_id])->fill(['bio' => $hold->snapshot])->save();

            return;
        }
        $membership = GroupMembership::find($hold->item_id);
        if ($membership !== null && $membership->status === 'active') {
            $membership->update(['introduction' => $hold->snapshot]);
        }
    }

    /** @return string|null why the group's own rules hold it, if they do */
    private static function putUpRow(ContentHold $hold, Model $item): ?string
    {
        if ($item instanceof GroupPhoto) {
            $reason = Conversations::holdReason($item->group, $item->author, (string) $item->caption);
            $item->forceFill(['held_at' => $reason === null ? null : now(), 'held_reason' => $reason])->save();

            return $reason;
        }
        if ($item instanceof GroupApplication && $item->isPending()) {
            GroupNotices::queueApplicationReceived($item);
        }
        if ($hold->kind === 'question' && $item->user !== null) {
            Questions::tellLeaders($item->group);
        }

        return null;
    }

    /** @return string|null why the group's own rules hold it, if they do */
    private static function putUpTopic(Model $topic): ?string
    {
        $group = $topic->group;
        $reason = Conversations::holdReason($group, $topic->author, $topic->title."\n".$topic->body);
        $topic->forceFill(['held_at' => $reason === null ? null : now(), 'held_reason' => $reason, 'last_post_at' => now()])->save();
        if ($reason === null) {
            GroupNotices::queueNewTopic($topic);
            Conversations::mention($group, $topic, $topic->author, $topic->title."\n".$topic->body);
        }

        return $reason;
    }

    private static function putUpReply(Model $reply): ?string
    {
        $topic = GroupTopic::withoutGlobalScopes()->with('group')->find($reply->group_topic_id);
        $reason = Conversations::holdReason($topic->group, $reply->author, $reply->body);
        $reply->forceFill(['held_at' => $reason === null ? null : now(), 'held_reason' => $reason])->save();
        if ($reason === null) {
            $topic->update(['last_post_at' => now()]);
            GroupNotices::queueReply($topic, $reply->author_id);
            Conversations::mention($topic->group, $topic, $reply->author, $reply->body);
        }

        return $reason;
    }

    /** The item stays hidden from everyone but its author, who is told nothing. Optionally the account is suspended too. */
    public static function reject(ContentHold $hold, User $reviewer, ?string $note = null, bool $suspend = false): void
    {
        DB::transaction(function () use ($hold, $reviewer, $note, $suspend) {
            $hold = ContentHold::lockForUpdate()->findOrFail($hold->id);
            if ($hold->status !== ContentHold::PENDING) {
                return;
            }
            ContentHold::where('parent_hold_id', $hold->id)->update(['status' => ContentHold::REJECTED, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
            $hold->update(['status' => ContentHold::REJECTED, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_note' => $note]);
            SafetyLog::record('hold_rejected', $reviewer, null, $hold, $note);
            if ($suspend && $hold->person !== null && Suspension::allows($hold->person)) {
                Suspension::suspend($hold->person, $reviewer, $note ?: 'Posts held for review were not approved.');
                SafetyLog::record('account_suspended', $reviewer, $hold->person, $hold, $note);
            }
        });
    }

    /** Puts a rejected item back in the queue to be decided again. */
    public static function reopen(ContentHold $hold, User $reviewer): void
    {
        if ($hold->status !== ContentHold::REJECTED) {
            return;
        }
        ContentHold::where('parent_hold_id', $hold->id)->update(['status' => ContentHold::PENDING, 'reviewed_by' => null, 'reviewed_at' => null]);
        $hold->update(['status' => ContentHold::PENDING, 'reviewed_by' => null, 'reviewed_at' => null, 'notified_at' => null]);
        SafetyLog::record('hold_reopened', $reviewer, null, $hold);
    }

    /**
     * Emails those who may review. With $batch false (an item has just been held) it sends at once unless a message went
     * out in the last hour; the hourly job sends what is left, and once a day a reminder while items are still waiting.
     * The message gives a count and a link, never what was written.
     */
    public static function tellReviewers(bool $batch): void
    {
        $waiting = self::queue()->where('status', ContentHold::PENDING);
        if (! $batch && ContentHold::where('notified_at', '>=', now()->subHour())->exists()) {
            return;
        }
        $due = (clone $waiting)->where(fn (Builder $q) => $q->whereNull('notified_at')->orWhere('notified_at', '<', now()->subDay()));
        $count = (clone $waiting)->count();
        if ($count === 0 || ! $due->exists()) {
            return;
        }
        $oldest = (clone $waiting)->min('created_at');
        $people = User::query()->whereNotNull('email')->where(fn (Builder $any) => $any
            ->whereHas('roles', fn ($roles) => $roles->where('name', 'administrator'))
            ->orWhereHas('permissions', fn ($permissions) => $permissions->where('name', SafetyAccess::REVIEW))
            ->orWhereHas('roles.permissions', fn ($permissions) => $permissions->where('name', SafetyAccess::REVIEW)))->get();
        foreach ($people as $person) {
            try {
                $person->notify(new ContentWaitingForReview($count, Carbon::parse($oldest)));
            } catch (\Throwable $e) {
                Log::error("Held-items email failed for user {$person->id}: {$e->getMessage()}");
            }
        }
        (clone $waiting)->update(['notified_at' => now()]);
    }

    /** What the scheduled job runs each hour. */
    public static function tellReviewersHourly(): void
    {
        self::tellReviewers(true);
    }
}
