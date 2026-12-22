<?php

namespace App\Support\Leaders;

use App\Models\LeaderGuide;
use Illuminate\Validation\Rule;

/** What the staff Add and Edit screens offer and accept for a leader guide. */
class LeaderGuideForm
{
    public const STATUSES = ['draft' => 'Draft, not reviewed', 'ready' => 'Reviewed by an editor'];

    /** @return array<string, mixed> */
    public static function options(): array
    {
        return [
            'stages' => array_map(fn (array $s) => $s[0], LeaderGuides::STAGES),
            'tools' => LeaderGuides::TOOLS,
            'statuses' => self::STATUSES,
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['required', 'string', 'max:400'],
            'stage' => ['required', Rule::in(array_keys(LeaderGuides::STAGES))],
            'position' => ['required', 'integer', 'between:0,99'],
            'tool' => ['nullable', Rule::in(array_keys(LeaderGuides::TOOLS))],
            'body' => ['required', 'string', 'max:30000'],
            'status' => ['required', Rule::in(array_keys(self::STATUSES))],
            'reviewed_on' => ['nullable', 'date', 'before_or_equal:today'],
            'internal_notes' => ['nullable', 'string', 'max:4000'],
            'is_hidden' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'title.required' => 'Give the guide a title.',
            'summary.required' => 'Write a one or two sentence summary for the list.',
            'body.required' => 'Write the guide.',
            'reviewed_on.before_or_equal' => 'The review date cannot be in the future.',
        ];
    }

    /** @return array<string, mixed> The form's values, for an existing guide or an empty one. */
    public static function values(?LeaderGuide $guide): array
    {
        return [
            'title' => $guide?->title ?? '',
            'summary' => $guide?->summary ?? '',
            'stage' => $guide?->stage ?? 'start',
            'position' => $guide?->position ?? 50,
            'tool' => $guide?->tool ?? '',
            'body' => $guide?->body ?? '',
            'status' => $guide?->status ?? 'draft',
            'reviewed_on' => $guide?->reviewed_on?->format('Y-m-d') ?? '',
            'internal_notes' => $guide?->internal_notes ?? '',
            'is_hidden' => $guide?->is_hidden ?? true,
        ];
    }

    /**
     * The checked answers as the columns the table holds.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function record(array $data): array
    {
        return [
            'title' => trim($data['title']),
            'summary' => trim($data['summary']),
            'stage' => $data['stage'],
            'position' => (int) $data['position'],
            'tool' => ($data['tool'] ?? '') === '' ? null : $data['tool'],
            'body' => trim($data['body']),
            'status' => $data['status'],
            'reviewed_on' => ($data['reviewed_on'] ?? '') === '' ? null : $data['reviewed_on'],
            'internal_notes' => ($data['internal_notes'] ?? '') === '' ? null : trim($data['internal_notes']),
            'is_hidden' => (bool) ($data['is_hidden'] ?? false),
        ];
    }
}
