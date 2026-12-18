<?php

namespace App\Support\Groups;

use App\Models\Event;
use App\Models\EventWaiverAcceptance;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What an event asks of a person signing up: questions, and a waiver to accept. */
class EventQuestions
{
    public const MOST = 8;

    public const KINDS = ['text', 'choice'];

    public const WAIVER_LENGTH = 5000;

    private const ANSWER_LENGTH = 500;

    /** @return array<string, mixed> for the event form */
    public static function rules(): array
    {
        return [
            ...self::questionRules('questions', self::MOST),
            'waiver' => 'nullable|string|max:'.self::WAIVER_LENGTH,
        ];
    }

    /**
     * The rules for a list of questions sent under one key, at most this many. An event's form uses 'questions' and
     * eight; a group's form for people who ask to join uses 'join_questions' and three.
     *
     * @return array<string, mixed>
     */
    public static function questionRules(string $key, int $most): array
    {
        return [
            $key => ['nullable', 'array', 'list', 'max:'.$most],
            "{$key}.*.label" => 'required|string|max:200|distinct:ignore_case',
            "{$key}.*.kind" => ['required', Rule::in(self::KINDS)],
            "{$key}.*.required" => 'boolean',
            "{$key}.*.options" => ["exclude_unless:{$key}.*.kind,choice", 'required', 'array', 'list', 'min:2', 'max:10'],
            "{$key}.*.options.*" => ["exclude_unless:{$key}.*.kind,choice", 'required', 'string', 'max:100'],
        ];
    }

    /**
     * What is kept. A question is known by its kind and wording, so a reworded one is a new question.
     *
     * @return list<array{id: string, label: string, kind: string, required: bool, options: list<string>}>|null
     */
    public static function clean(?array $questions): ?array
    {
        $kept = array_values(array_map(function (array $question) {
            $label = trim($question['label']);

            return [
                'id' => substr(hash('sha256', $question['kind'].'|'.$label), 0, 12),
                'label' => $label,
                'kind' => $question['kind'],
                'required' => (bool) ($question['required'] ?? false),
                'options' => $question['kind'] === 'choice' ? array_values(array_unique(array_map('trim', $question['options']))) : [],
            ];
        }, $questions ?? []));

        return $kept === [] ? null : $kept;
    }

    /**
     * The answers to keep, from what was sent and what was there.
     *
     * @param  array<string, mixed>  $given  by question; one left out keeps the earlier answer
     * @param  list<array{id: string, question: string, answer: string}>|null  $had
     * @return list<array{id: string, question: string, answer: string}>|null
     *
     * @throws ValidationException where a required question has no answer, or an answer is not one offered
     */
    public static function answers(Event $event, array $given, ?array $had): ?array
    {
        return self::answersTo($event->settings?->questions ?? [], $given, $had);
    }

    /**
     * The same, for any list of questions: an event's, or a group's for people who ask to join.
     *
     * @param  list<array{id: string, label: string, kind: string, required: bool, options: list<string>}>  $questions
     * @param  array<string, mixed>  $given  by question; one left out keeps the earlier answer
     * @param  list<array{id: string, question: string, answer: string}>|null  $had
     * @return list<array{id: string, question: string, answer: string}>|null
     *
     * @throws ValidationException where a required question has no answer, or an answer is not one offered
     */
    public static function answersTo(array $questions, array $given, ?array $had): ?array
    {
        $had = array_column($had ?? [], 'answer', 'id');
        $kept = [];
        $errors = [];
        foreach ($questions as $question) {
            $id = $question['id'];
            $sent = array_key_exists($id, $given);
            $answer = trim((string) ($sent ? $given[$id] : ($had[$id] ?? '')));
            if ($question['kind'] === 'choice' && $answer !== '' && ! in_array($answer, $question['options'], true)) {
                // An earlier answer the list no longer offers is dropped.
                if ($sent) {
                    $errors["answers.{$id}"] = __('groups.refused.answer_not_offered');
                }
                $answer = '';
            }
            if ($answer === '') {
                if ($question['required']) {
                    $errors["answers.{$id}"] ??= __('groups.refused.answer_required');
                }

                continue;
            }
            $kept[] = ['id' => $id, 'question' => $question['label'], 'answer' => mb_substr($answer, 0, self::ANSWER_LENGTH)];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $kept === [] ? null : $kept;
    }

    /** Which text of the waiver this is; null where the event has none. */
    public static function version(Event $event): ?string
    {
        $waiver = $event->settings?->waiver;

        return $waiver === null ? null : hash('sha256', $waiver);
    }

    public static function accepted(Event $event, User $user): ?EventWaiverAcceptance
    {
        $version = self::version($event);

        return $version === null ? null : EventWaiverAcceptance::where(['event_id' => $event->id, 'user_id' => $user->id, 'version' => $version])->first();
    }

    public static function accept(Event $event, User $user): void
    {
        $version = self::version($event);
        if ($version !== null) {
            EventWaiverAcceptance::firstOrCreate(
                ['event_id' => $event->id, 'user_id' => $user->id, 'version' => $version],
                ['name' => $user->name, 'body' => $event->settings->waiver, 'accepted_at' => now()],
            );
        }
    }

    /**
     * Who has accepted the waiver as it reads now.
     *
     * @return list<int>|null null where the event has no waiver
     */
    public static function acceptedBy(Event $event): ?array
    {
        $version = self::version($event);

        return $version === null ? null : EventWaiverAcceptance::where(['event_id' => $event->id, 'version' => $version])->pluck('user_id')->all();
    }
}
