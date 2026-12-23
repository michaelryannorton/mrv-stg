<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\Event;
use App\Models\EventCheckin;
use App\Models\EventResponse;
use App\Models\GroupExportLog;
use App\Models\GroupMembership;
use App\Models\User;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The lists a group's leaders can take away as CSV. Every download is recorded. */
class Exports
{
    /** Names, roles and when each joined. No email address: nobody agreed to give theirs to a group's leaders. */
    public static function members(CommunityGroup $group, User $actor): StreamedResponse
    {
        $order = array_flip(GroupMembership::ROLES);
        $rows = $group->activeMemberships()->with('user:id,name')->get()
            ->sortBy(fn (GroupMembership $m) => [$order[$m->role] ?? 9, mb_strtolower($m->user->name)])
            ->map(fn (GroupMembership $m) => [
                $m->user->name,
                GroupMembership::roleLabel($m->role),
                $m->joined_at?->copy()->setTimezone(GroupEvents::ZONE)->toDateString() ?? '',
            ])->values()->all();

        self::record($group, null, $actor, 'members', count($rows));

        return self::csv("{$group->slug}-members", [
            __('groups.export.name'), __('groups.export.role'), __('groups.export.joined'),
        ], $rows);
    }

    /** Everyone who answered or was checked in, with their guests, waiver and answers to the event's questions. */
    public static function event(CommunityGroup $group, Event $event, User $actor): StreamedResponse
    {
        $responses = EventResponse::where('event_id', $event->id)->get()->keyBy('user_id');
        // Someone taking part online who opened the link counts as present.
        $present = EventCheckin::where('event_id', $event->id)->pluck('user_id')->merge(CheckIns::onlineAttended($event))->flip();
        $hybrid = EventAdmissions::hybrid($event);
        $signed = EventQuestions::acceptedBy($event);
        $signed = $signed === null ? null : array_flip($signed);
        // The questions as they stand, and any a person answered before it was changed or dropped.
        $questions = array_column($event->settings?->questions ?? [], 'label', 'id');
        foreach ($responses as $response) {
            foreach ($response->answers ?? [] as $given) {
                $questions += [$given['id'] => $given['question']];
            }
        }

        $rows = User::whereIn('id', $responses->keys()->merge($present->keys())->unique())->get(['id', 'name'])
            ->sortBy(fn (User $user) => mb_strtolower($user->name))
            ->map(function (User $user) use ($responses, $present, $signed, $questions, $hybrid) {
                $response = $responses->get($user->id);
                $answers = array_column($response?->answers ?? [], 'answer', 'id');

                return [
                    $user->name,
                    $response === null ? '' : __("groups.export.answer.{$response->answer}"),
                    ...$hybrid ? [$response === null || $response->answer !== 'going' ? '' : __($response->mode === 'online' ? 'groups.export.online' : 'groups.export.in_person')] : [],
                    implode('; ', $response?->guests ?? []),
                    $present->has($user->id) ? __('groups.export.yes') : __('groups.export.no'),
                    ...$signed === null ? [] : [isset($signed[$user->id]) ? __('groups.export.yes') : __('groups.export.no')],
                    ...array_map(fn (string $id) => (string) ($answers[$id] ?? ''), array_map(strval(...), array_keys($questions))),
                ];
            })->values()->all();

        self::record($group, $event, $actor, 'event', count($rows));

        return self::csv("{$group->slug}-event-".$event->start_at->copy()->setTimezone(GroupEvents::ZONE)->toDateString(), [
            __('groups.export.name'), __('groups.export.reply'), ...$hybrid ? [__('groups.export.mode')] : [], __('groups.export.guests'), __('groups.export.came'),
            ...$signed === null ? [] : [__('groups.export.waiver')],
            ...array_values($questions),
        ], $rows);
    }

    private static function record(CommunityGroup $group, ?Event $event, User $actor, string $kind, int $rows): void
    {
        GroupExportLog::create([
            'community_group_id' => $group->id, 'event_id' => $event?->id, 'user_id' => $actor->id, 'kind' => $kind, 'rows' => $rows,
        ]);
    }

    /**
     * @param  list<string>  $head
     * @param  list<list<string>>  $rows
     */
    private static function csv(string $name, array $head, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            // The mark that tells a spreadsheet the file is UTF-8.
            fwrite($out, "\xEF\xBB\xBF");
            foreach ([$head, ...$rows] as $row) {
                fputcsv($out, array_map(self::cell(...), $row), ',', '"', '');
            }
            fclose($out);
        }, "{$name}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** A spreadsheet runs a cell that begins like a formula, and these cells hold what people typed. */
    private static function cell(string $value): string
    {
        return preg_match('/^\s*[=+\-@]|^[\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
