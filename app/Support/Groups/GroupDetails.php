<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Models\ModerationLog;
use App\Models\User;
use App\Rules\ImageDeclared;
use App\Support\Content\ContentException;
use App\Support\ExternalUrl;
use App\Support\Pictures\ImageDeclaration;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The details of a group that both an administrator and the group's leaders edit. */
class GroupDetails
{
    public static function rules(): array
    {
        return [
            'summary' => 'nullable|string|max:200',
            'description' => 'nullable|string|max:5000',
            'welcome_message' => 'nullable|string|max:2000',
            'rules' => 'nullable|string|max:5000',
            'city' => 'nullable|string|max:80',
            'show_member_list' => 'boolean',
            'show_member_count' => 'boolean',
            'outsiders_can_answer' => 'boolean',
            'who_for' => 'nullable|string|max:300',
            'cost_note' => 'nullable|string|max:200',
            'experience_note' => 'nullable|string|max:200',
            'access_note' => 'nullable|string|max:500',
            'languages' => 'nullable|string|max:100',
            'visibility' => ['sometimes', 'required', Rule::in(CommunityGroup::VISIBILITIES)],
            'admission' => ['sometimes', 'required', Rule::in(CommunityGroup::ADMISSIONS)],
            ...EventQuestions::questionRules('join_questions', CommunityGroup::MOST_JOIN_QUESTIONS),
            'moderators_can_remove' => 'boolean',
            'moderators_can_message' => 'boolean',
            'members_can_schedule' => 'boolean',
            'members_may_invite' => 'boolean',
            'bulk_invites' => 'boolean',
            'invite_followups' => 'boolean',
            'links' => 'array|max:12',
            'links.*.label' => 'required|string|max:40',
            'links.*.url' => ['required', 'string', 'max:300', function (string $attribute, mixed $value, callable $fail) {
                if (ExternalUrl::web($value) === null) {
                    $fail(__('groups.refused.link_address'));
                }
            }],
            'category_ids' => 'array',
            'category_ids.*' => 'integer|exists:categories,id',
            'picture' => 'nullable|file|max:10240',
            'no_ai' => [new ImageDeclared],
        ];
    }

    /**
     * Joining on their own is open only to a Public group. Asked for a group that is not Public, it is refused; a group
     * moved away from Public goes back to invitation in the same save. Returns the values to save.
     *
     * @param  array<string, mixed>  $data  the validated values
     * @return array<string, mixed>
     */
    public static function settleAdmission(array $data, ?CommunityGroup $group): array
    {
        $visibility = $data['visibility'] ?? $group?->visibility ?? 'public';
        if ($visibility === 'public') {
            return $data;
        }
        $asked = $data['admission'] ?? null;
        if ($asked === 'open') {
            throw ValidationException::withMessages(['admission' => __('groups.refused.open_needs_public')]);
        }
        // People may ask to join a Listed group, since they can see that it exists; a Hidden one stays by invitation.
        if ($visibility === 'listed') {
            $data['admission'] = ($asked ?? $group?->admission) === 'approval' ? 'approval' : 'invitation';

            return $data;
        }
        if ($asked === 'approval') {
            throw ValidationException::withMessages(['admission' => __('groups.refused.approval_needs_listed')]);
        }
        $data['admission'] = 'invitation';

        return $data;
    }

    /**
     * The questions as they are kept, where the form sent them. A save that leaves them out keeps what the group has;
     * one that sends an empty list clears them.
     *
     * @param  array<string, mixed>  $data  the validated values
     * @return array<string, mixed>
     */
    public static function settleQuestions(array $data): array
    {
        if (array_key_exists('join_questions', $data)) {
            $data['join_questions'] = EventQuestions::clean($data['join_questions']);
        }

        return $data;
    }

    /** Writes down a change in how people join, whoever made it. */
    public static function logAdmission(CommunityGroup $group, string $before, ?User $actor): void
    {
        if ($group->admission !== $before) {
            ModerationLog::record('admission_changed', $group, $actor, null, $group->admission);
        }
    }

    /** Stores the topics and, when one was sent, the picture. */
    public static function saveExtras(Request $request, CommunityGroup $group, GroupPictures $pictures): void
    {
        if ($group->visibility === 'hidden') {
            Outsiders::withdraw($group);
        }
        $group->categories()->sync($request->input('category_ids', []));

        if (! $request->hasFile('picture')) {
            return;
        }
        try {
            $pictures->replace($group, $request->file('picture')->getRealPath());
            ImageDeclaration::record('group_picture', $group->id, $request->user());
        } catch (ContentException $e) {
            throw ValidationException::withMessages(['picture' => $e->getMessage()]);
        }
    }

    /** @return array<string, mixed> what the edit form starts from */
    public static function formValues(CommunityGroup $group): array
    {
        return [
            'id' => $group->id,
            'name' => $group->name,
            'slug' => $group->slug,
            'summary' => $group->summary,
            'description' => $group->description,
            'welcome_message' => $group->welcome_message,
            'rules' => $group->rules,
            'city' => $group->city,
            'status' => $group->status,
            'show_member_list' => $group->show_member_list,
            'show_member_count' => $group->show_member_count,
            'outsiders_can_answer' => $group->outsiders_can_answer,
            'who_for' => $group->who_for,
            'cost_note' => $group->cost_note,
            'experience_note' => $group->experience_note,
            'access_note' => $group->access_note,
            'languages' => $group->languages,
            'visibility' => $group->visibility,
            'admission' => $group->admission,
            'join_questions' => $group->join_questions ?? [],
            'moderators_can_remove' => $group->moderators_can_remove,
            'moderators_can_message' => $group->moderators_can_message,
            'members_can_schedule' => $group->members_can_schedule,
            'members_may_invite' => $group->members_may_invite,
            'bulk_invites' => $group->bulk_invites,
            'invite_followups' => $group->invite_followups,
            'links' => $group->links ?? [],
            'category_ids' => $group->categories()->pluck('categories.id'),
            'picture' => GroupPictures::sources($group),
        ];
    }
}
