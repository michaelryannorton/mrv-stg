<?php

namespace App\Http\Controllers\Admin\Safety;

use App\Http\Controllers\Controller;
use App\Models\ContentHold;
use App\Support\Groups\GroupEvents;
use App\Support\Safety\ContentHolds;
use App\Support\Safety\SafetyAccess;
use App\Support\Safety\SafetySettings;
use App\Support\Safety\TrustTier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The held items: topics and replies that the site holds for review. For administrators and holders of the permission
 * moderation.review. What is shown here is read by no one else; an item's author is told nothing of what is done.
 */
class QueueController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->query('status', ContentHold::PENDING);
        $search = trim((string) $request->query('q', ''));
        $rule = $request->query('rule');

        $holds = ContentHolds::queue()->with(['person:id,name,email,created_at', 'group:id,name,slug', 'reviewer:id,name'])
            ->when(in_array($status, [ContentHold::PENDING, ContentHold::APPROVED, ContentHold::REJECTED], true), fn ($q) => $q->where('status', $status))
            ->when($rule, fn ($q) => $q->whereJsonContains('rules', $rule))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn ($any) => $any->where('snapshot', 'like', $like)
                    ->orWhereHas('person', fn ($p) => $p->where('name', 'like', $like)->orWhere('email', 'like', $like))
                    ->orWhereHas('group', fn ($g) => $g->where('name', 'like', $like)));
            })
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->orderBy('created_at')->orderBy('id')
            ->paginate(25)->withQueryString();

        $labels = collect(SafetySettings::get('contact.rules'))->pluck('label', 'key')->put('language', 'An offensive word');
        $zone = fn ($time) => $time?->copy()->setTimezone(GroupEvents::ZONE)->format('M j, Y g:i A').' Pacific';

        return Inertia::render('admin/safety/queue', [
            'status' => $status,
            'search' => $search,
            'rule' => $rule,
            'rules' => $labels->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'counts' => ContentHold::query()->whereNull('parent_hold_id')->where('scope', 'platform')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'canConfigure' => SafetyAccess::configure($request->user()),
            'holds' => $holds->getCollection()->map(fn (ContentHold $hold) => [
                'id' => $hold->id,
                'kind' => $hold->kind,
                'kindLabel' => ContentHold::KINDS[$hold->kind] ?? $hold->kind,
                'status' => $hold->status,
                'rules' => collect($hold->rules)->map(fn ($key) => $labels[$key] ?? $key)->values(),
                'text' => $hold->snapshot,
                'written' => $zone($hold->created_at),
                'group' => $hold->group?->name,
                'person' => $hold->person === null ? null : [
                    'id' => $hold->person->id,
                    'name' => $hold->person->name,
                    'email' => $hold->person->email,
                    'made' => $zone($hold->person->created_at),
                    'tier' => TrustTier::for($hold->person),
                    'suspended' => $hold->person->isSuspended(),
                ],
                'reviewer' => $hold->reviewer?->name,
                'reviewed' => $zone($hold->reviewed_at),
                'note' => $hold->review_note,
            ])->values(),
            'page' => ['current' => $holds->currentPage(), 'last' => $holds->lastPage(), 'total' => $holds->total(), 'prev' => $holds->previousPageUrl(), 'next' => $holds->nextPageUrl()],
        ]);
    }

    public function approve(Request $request, ContentHold $hold): RedirectResponse
    {
        $data = $request->validate(['note' => 'nullable|string|max:500']);
        ContentHolds::approve($hold, $request->user(), $data['note'] ?? null);

        return back()->with('success', 'Approved. It is up now, with the time it was written.');
    }

    public function reject(Request $request, ContentHold $hold): RedirectResponse
    {
        $data = $request->validate(['note' => 'nullable|string|max:500', 'suspend' => 'sometimes|boolean']);
        ContentHolds::reject($hold, $request->user(), $data['note'] ?? null, (bool) ($data['suspend'] ?? false));

        return back()->with('success', 'Not approved. Its author is told nothing and still sees it.');
    }

    public function reopen(Request $request, ContentHold $hold): RedirectResponse
    {
        ContentHolds::reopen($hold, $request->user());

        return back()->with('success', 'Put back in the queue.');
    }

    /** Several at once. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'reject'])],
            'ids' => 'required|array|min:1|max:100',
            'ids.*' => 'integer',
            'note' => 'nullable|string|max:500',
            'suspend' => 'sometimes|boolean',
        ]);
        $count = 0;
        foreach (ContentHolds::queue()->whereIn('id', $data['ids'])->get() as $hold) {
            $data['action'] === 'approve'
                ? ContentHolds::approve($hold, $request->user(), $data['note'] ?? null)
                : ContentHolds::reject($hold, $request->user(), $data['note'] ?? null, (bool) ($data['suspend'] ?? false));
            $count++;
        }

        return back()->with('success', $count === 1 ? 'Done for 1 item.' : "Done for {$count} items.");
    }
}
