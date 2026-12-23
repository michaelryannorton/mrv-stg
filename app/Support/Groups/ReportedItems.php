<?php

namespace App\Support\Groups;

use App\Models\Report;
use App\Models\User;

/**
 * What a person has reported, which is then not shown to them again: a conversation, a reply, a photo, a message from
 * a leader, an event, or (for a leader) feedback on an event or a question sent to the group. The report keeps its own copy, so hiding changes nothing for anyone else and nothing for the
 * people who handle the report. A report about a member, a group, feedback or a question hides nothing here: for a
 * member there is blocking, and the other three are not shown to the person in a list of their own. A person can choose
 * to see an item again; that only ends the hiding, and the report is handled as before.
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
        'feedback' => 'event_feedback_id',
        'question' => 'group_question_id',
    ];

    /** @return list<int> the ids this person reported, of one kind */
    public static function of(?User $user, string $kind): array
    {
        if ($user === null) {
            return [];
        }
        $column = self::COLUMNS[$kind];

        return Report::where('reporter_id', $user->id)->where('subject_type', $kind)->whereNotNull($column)->whereNull('hide_withdrawn_at')
            ->pluck($column)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public static function has(?User $user, string $kind, int $id): bool
    {
        return in_array($id, self::of($user, $kind), true);
    }

    /**
     * What this person has hidden by reporting, one line for each item, newest first.
     *
     * @return list<array{id: int, kind: string, text: string, group: ?string, reported: string}>
     */
    public static function hidden(User $user): array
    {
        $seen = [];
        $lines = [];
        foreach (Report::where('reporter_id', $user->id)->whereIn('subject_type', array_keys(self::COLUMNS))->whereNull('hide_withdrawn_at')
            ->latest('id')->get() as $report) {
            $key = $report->subject_type.':'.$report->{self::COLUMNS[$report->subject_type]};
            if ($report->{self::COLUMNS[$report->subject_type]} === null || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $snapshot = $report->snapshot ?? [];
            $text = (string) ($snapshot['title'] ?? $snapshot['subject'] ?? $snapshot['name'] ?? $snapshot['text'] ?? $snapshot['message'] ?? $snapshot['caption'] ?? '');
            // The name in these two snapshots is the writer's, which a leader may not be told for anonymous feedback.
            if ($report->subject_type === 'question') {
                $text = (string) ($snapshot['text'] ?? '');
            } elseif ($report->subject_type === 'feedback') {
                $text = trim(($snapshot['title'] ?? '').': '.($snapshot['text'] ?? ''), ': ');
            }
            $lines[] = [
                'id' => $report->id,
                'kind' => $report->subject_type,
                'text' => mb_strimwidth(trim($text), 0, 120, '…'),
                'group' => $snapshot['group'] ?? $report->group?->name,
                'reported' => $report->created_at->toDateString(),
            ];
        }

        return $lines;
    }

    /** Ends the hiding of the item one of this person's reports is about, for every report of theirs about it. */
    public static function showAgain(User $user, int $reportId): bool
    {
        $report = Report::where('id', $reportId)->where('reporter_id', $user->id)->whereIn('subject_type', array_keys(self::COLUMNS))->first();
        if ($report === null) {
            return false;
        }
        $column = self::COLUMNS[$report->subject_type];
        if ($report->{$column} === null) {
            return false;
        }
        Report::where('reporter_id', $user->id)->where('subject_type', $report->subject_type)->where($column, $report->{$column})
            ->whereNull('hide_withdrawn_at')->update(['hide_withdrawn_at' => now()]);

        return true;
    }
}
