<?php

namespace App\Support\Groups;

use App\Models\CommunityGroup;
use App\Support\Content\ContentException;
use App\Support\ExternalUrl;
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
            'visibility' => ['sometimes', 'required', Rule::in(CommunityGroup::VISIBILITIES)],
            'moderators_can_remove' => 'boolean',
            'moderators_can_message' => 'boolean',
            'members_can_schedule' => 'boolean',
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
        ];
    }

    /** Stores the topics and, when one was sent, the picture. */
    public static function saveExtras(Request $request, CommunityGroup $group, GroupPictures $pictures): void
    {
        $group->categories()->sync($request->input('category_ids', []));

        if (! $request->hasFile('picture')) {
            return;
        }
        try {
            $pictures->replace($group, $request->file('picture')->getRealPath());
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
            'visibility' => $group->visibility,
            'moderators_can_remove' => $group->moderators_can_remove,
            'moderators_can_message' => $group->moderators_can_message,
            'members_can_schedule' => $group->members_can_schedule,
            'links' => $group->links ?? [],
            'category_ids' => $group->categories()->pluck('categories.id'),
            'picture' => GroupPictures::sources($group),
        ];
    }
}
