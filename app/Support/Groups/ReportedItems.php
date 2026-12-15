<?php

namespace App\Support\Groups;

use App\Models\Report;
use App\Models\User;

/**
 * What a person has reported, which is then not shown to them again: a conversation, a reply, a photo, a message from
 * a leader, or an event. The report keeps its own copy, so hiding changes nothing for anyone else and nothing for the
 * people who handle the report. A report about a member, a group, feedback or a question hides nothing here: for a
 * member there is blocking, and the other three are not shown to the person in a list of their own.
 */
class ReportedItems
{
    /** The kind of thing reported, and the report column that holds its id. */
    private const COLUMNS = [
        'topic' => 'group_topic_id',
        'reply' => 'group_reply_id',
        'photo' => 'group_photo_id',
        'message' => 'group_message_id',
        'event' => 'event_id',
    ];

    /** @return list<int> the ids this person reported, of one kind */
    public static function of(?User $user, string $kind): array
    {
        if ($user === null) {
            return [];
        }
        $column = self::COLUMNS[$kind];

        return Report::where('reporter_id', $user->id)->where('subject_type', $kind)->whereNotNull($column)
            ->pluck($column)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public static function has(?User $user, string $kind, int $id): bool
    {
        return in_array($id, self::of($user, $kind), true);
    }
}
