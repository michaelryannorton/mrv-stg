<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Models\GroupGuide;
use App\Models\ModerationLog;
use App\Models\User;
use App\Support\Content\MarkdownTree;
use App\Support\Groups\Conversations;
use App\Support\Groups\GroupRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** A group's how-to pages: its owner and co-organizers write them, its members read them. */
class GuideController extends Controller
{
    private const MOST = 50;

    public function index(Request $request, CommunityGroup $group): Response
    {
        $user = $this->reader($request, $group);

        return Inertia::render('groups/guides/index', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'guides' => GroupGuide::where('community_group_id', $group->id)->orderBy('title')->get()
                ->map(fn (GroupGuide $guide) => [
                    'uuid' => $guide->uuid,
                    'title' => $guide->title,
                    'changed' => Conversations::when($guide->updated_at),
                ]),
            'canWrite' => $this->writes($group, $user),
        ]);
    }

    public function create(Request $request, CommunityGroup $group): Response
    {
        $this->writer($request, $group);

        return Inertia::render('groups/guides/form', ['group' => ['name' => $group->name, 'slug' => $group->slug], 'guide' => null]);
    }

    public function store(Request $request, CommunityGroup $group): RedirectResponse
    {
        $user = $this->writer($request, $group);
        $data = $this->data($request);
        if (GroupGuide::where('community_group_id', $group->id)->count() >= self::MOST) {
            return back()->with('error', __('groups.refused.guides_full'));
        }
        $guide = GroupGuide::create([...$data, 'uuid' => (string) Str::uuid(), 'community_group_id' => $group->id, 'updated_by' => $user->id]);

        return redirect()->route('groups.guides.show', [$group->slug, $guide->uuid])->with('success', __('groups.done.guide_saved'));
    }

    public function show(Request $request, CommunityGroup $group, string $guide): Response
    {
        $user = $this->reader($request, $group);
        $guide = $this->find($group, $guide);

        return Inertia::render('groups/guides/show', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'guide' => [
                'uuid' => $guide->uuid,
                'title' => $guide->title,
                'body' => MarkdownTree::make($guide->body),
                'changed' => Conversations::when($guide->updated_at),
            ],
            'canWrite' => $this->writes($group, $user),
        ]);
    }

    public function edit(Request $request, CommunityGroup $group, string $guide): Response
    {
        $this->writer($request, $group);
        $guide = $this->find($group, $guide);

        return Inertia::render('groups/guides/form', [
            'group' => ['name' => $group->name, 'slug' => $group->slug],
            'guide' => ['uuid' => $guide->uuid, 'title' => $guide->title, 'body' => $guide->body],
        ]);
    }

    public function update(Request $request, CommunityGroup $group, string $guide): RedirectResponse
    {
        $user = $this->writer($request, $group);
        $guide = $this->find($group, $guide);
        $guide->update([...$this->data($request), 'updated_by' => $user->id]);

        return redirect()->route('groups.guides.show', [$group->slug, $guide->uuid])->with('success', __('groups.done.guide_saved'));
    }

    public function destroy(Request $request, CommunityGroup $group, string $guide): RedirectResponse
    {
        $user = $this->writer($request, $group);
        $guide = $this->find($group, $guide);
        ModerationLog::record('guide_removed', $group, $user, null, $guide->title);
        $guide->delete();

        return redirect()->route('groups.guides.index', $group->slug)->with('success', __('groups.done.guide_removed'));
    }

    /** @return array{title: string, body: string} */
    private function data(Request $request): array
    {
        return $request->validate(['title' => 'required|string|max:150', 'body' => 'required|string|max:20000']);
    }

    private function reader(Request $request, CommunityGroup $group): User
    {
        $user = $request->user();
        abort_unless(Conversations::maySee($group, null, $user), 404);

        return $user;
    }

    private function writer(Request $request, CommunityGroup $group): User
    {
        $user = $this->reader($request, $group);
        abort_unless($this->writes($group, $user), 403);

        return $user;
    }

    private function writes(CommunityGroup $group, User $user): bool
    {
        return $group->status === 'active' && GroupRules::for($group, $user)->editsSettings();
    }

    private function find(CommunityGroup $group, string $uuid): GroupGuide
    {
        return GroupGuide::where('community_group_id', $group->id)->where('uuid', $uuid)->firstOrFail();
    }
}
