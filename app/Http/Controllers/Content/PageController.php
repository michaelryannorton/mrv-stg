<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\PageVersion;
use App\Models\User;
use App\Services\Content\PageVersions;
use App\Services\Content\SiteFooter;
use App\Services\Content\SiteMenu;
use App\Services\Content\StaleDraft;
use App\Support\Content\ContentException;
use App\Support\Content\EditablePages;
use App\Support\Content\PageAddress;
use App\Support\Content\PageData;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administrators and editors: the editable pages. The editor talks to these with JSON so that it is not redrawn by
 * each save; what it sends is read from the request body as sent (see sent()).
 */
class PageController extends Controller
{
    /** Times are shown and typed in Pacific time. */
    private const ZONE = 'America/Los_Angeles';

    public function __construct(private PageVersions $versions) {}

    public function index(): Response
    {
        $row = fn (array $page, string|int $key) => [
            'key' => (string) $key,
            'name' => $page['name'],
            'address' => $page['address'],
            'made' => $page['made'],
        ] + $this->state($this->record($page));

        return Inertia::render('content/pages/index', [
            'pages' => collect(EditablePages::all())->map($row)->values()
                ->concat(collect(EditablePages::made())->map($row)->values())->values(),
            'copyable' => collect(EditablePages::all() + EditablePages::made())->map(fn (array $page, $key) => ['key' => (string) $key, 'name' => $page['name']])->values(),
        ]);
    }

    /** A new page at an address its maker chose, empty or copied from another page. It opens in the editor as a draft. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'address' => ['required', 'string', 'max:200'],
            'copy' => ['nullable', 'string', 'max:20'],
        ]);
        $title = trim($data['title']);
        $path = PageAddress::normalize($data['address']);
        if ($problem = PageAddress::problem($path)) {
            throw ValidationException::withMessages(['address' => $problem]);
        }
        $start = ($data['copy'] ?? '') === ''
            ? EditablePages::blankContent($title)
            : $this->current($this->record(EditablePages::find($data['copy'])), $data['copy']);

        $page = DB::transaction(function () use ($title, $path, $start, $request) {
            $page = Page::create(['path' => $path, 'name' => $title, 'made' => true, 'created_by' => $request->user()->id]);
            $this->versions->save($page, ['title' => $title, 'description' => $start['description'], 'data' => $start['data']], $request->user(), null);

            return $page;
        });

        // A full page load: the editor then warns before the Back button drops unsaved changes.
        return Inertia::location(route('content.pages.edit', $page->id));
    }

    /** A made page's new address. The old one keeps working as a permanent redirect. */
    public function rename(Request $request, string $key)
    {
        $definition = EditablePages::find($key);
        abort_unless($definition['made'], 404);
        $page = Page::findOrFail($definition['id']);
        $path = PageAddress::normalize((string) $request->validate(['address' => ['required', 'string', 'max:200']])['address']);
        if ($path !== $page->path && ($problem = PageAddress::problem($path, $page))) {
            throw ValidationException::withMessages(['address' => $problem]);
        }
        if ($path !== $page->path) {
            DB::transaction(function () use ($page, $path) {
                // Going back to an earlier address ends that address's redirect.
                $page->redirects()->where('from_path', $path)->delete();
                $page->redirects()->create(['from_path' => $page->path]);
                $page->update(['path' => $path]);
            });
            SiteMenu::forget();
            SiteFooter::forget();
        }

        return back();
    }

    public function edit(string $key): Response
    {
        $definition = EditablePages::find($key);
        $page = $this->record($definition);

        return Inertia::render('content/pages/editor', [
            'page' => ['key' => $key, 'name' => $definition['name'], 'address' => $definition['address'], 'made' => $definition['made']],
            'content' => $this->current($page, $key),
            'state' => $this->state($page),
            'pictures' => MediaController::library(),
        ]);
    }

    /** The draft as a visitor would see it, without the checks that publishing makes. */
    public function preview(string $key): Response
    {
        $definition = EditablePages::find($key);
        $content = $this->current($this->record($definition), $key);

        return Inertia::render('content/show', [
            'page' => PageData::prepare(PageData::check($content['data']), strict: false),
            'title' => $content['title'],
            'description' => $content['description'],
            'nav' => $definition['nav'],
            'previewing' => true,
        ]);
    }

    public function save(Request $request, string $key): JsonResponse
    {
        return $this->answer($key, function (Page $page) use ($request) {
            $sent = $this->sent($request);
            $this->versions->save($page, $sent, $request->user(), $this->token($sent));
        });
    }

    public function publish(Request $request, string $key): JsonResponse
    {
        return $this->answer($key, function (Page $page) use ($request) {
            $sent = $this->sent($request);
            $this->versions->publish($page, $request->user(), (string) $this->token($sent), $this->time($sent['at'] ?? null));
        });
    }

    public function cancelSchedule(string $key): JsonResponse
    {
        return $this->answer($key, fn (Page $page) => $this->versions->cancelSchedule($page));
    }

    /** The public address goes back to the page built into the code. Drafts and history are kept. */
    public function builtIn(string $key): JsonResponse
    {
        return $this->answer($key, fn (Page $page) => $this->versions->takeOffline($page));
    }

    public function restore(Request $request, string $key): JsonResponse
    {
        return $this->answer($key, function (Page $page) use ($request) {
            $sent = $this->sent($request);
            $version = PageVersion::where('page_id', $page->id)->findOrFail((int) ($sent['version'] ?? 0));
            $this->versions->restore($page, $version, $request->user(), $this->token($sent));
        });
    }

    /** The elements a text becomes, for the editor's preview. */
    public function text(Request $request): JsonResponse
    {
        $markdown = $this->sent($request)['markdown'] ?? null;
        if (! is_string($markdown) || mb_strlen($markdown) > 50000) {
            return response()->json(['message' => 'No text, or too much.'], 422);
        }

        return response()->json(['tree' => PageData::text($markdown)]);
    }

    private function answer(string $key, callable $change): JsonResponse
    {
        $definition = EditablePages::find($key);
        $page = $definition['made']
            ? Page::findOrFail($definition['id'])
            : Page::firstOrCreate(['path' => $definition['path']], ['name' => $definition['name']]);
        try {
            $change($page);
            if ($definition['made']) {
                $this->nameAfterTitle($page);
                // A made page's menu entry follows whether it is live.
                SiteMenu::forget();
                SiteFooter::forget();
            }
        } catch (StaleDraft $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (ContentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['state' => $this->state($page->refresh())]);
    }

    private function record(array $definition): ?Page
    {
        return $definition['made']
            ? Page::where('made', true)->find($definition['id'])
            : Page::where('path', $definition['path'])->first();
    }

    /** A made page is listed under the title of its newest version. */
    private function nameAfterTitle(Page $page): void
    {
        $title = $this->versions->draft($page)?->title ?? $this->versions->live($page)?->title;
        if ($title !== null && $title !== $page->name) {
            $page->update(['name' => $title]);
        }
    }

    /**
     * What the editor opens: the draft, else what is scheduled, else what was last published, else the starting copy.
     *
     * @return array{title: string, description: string, data: array<string, mixed>}
     */
    private function current(?Page $page, string $key): array
    {
        $version = $page
            ? $this->versions->draft($page) ?? $this->versions->scheduled($page) ?? $this->published($page)->first()
            : null;

        return $version
            ? ['title' => $version->title, 'description' => $version->description, 'data' => PageData::usable($version->data)]
            : ($page?->made ? EditablePages::blankContent($page->name) : EditablePages::startingContent($key));
    }

    private function published(Page $page)
    {
        return $page->versions()->where('publish_at', '<=', now())->orderByDesc('publish_at')->orderByDesc('id');
    }

    private function state(?Page $page): array
    {
        $live = $page ? $this->versions->live($page) : null;
        $scheduled = $page ? $this->versions->scheduled($page) : null;
        $draft = $page ? $this->versions->draft($page) : null;
        $history = $page ? $this->published($page)->limit(30)->get() : collect();
        $names = User::whereIn('id', $history->pluck('published_by')->push($live?->published_by)->filter()->unique())->pluck('name', 'id');

        return [
            'token' => $draft?->token(),
            'draftSavedAt' => $this->show($draft?->updated_at),
            'live' => $live ? ['at' => $this->show($live->publish_at), 'by' => $names[$live->published_by] ?? null] : null,
            'scheduled' => $scheduled ? ['at' => $this->show($scheduled->publish_at)] : null,
            'history' => $history->map(fn (PageVersion $version) => [
                'id' => $version->id,
                'at' => $this->show($version->publish_at),
                'by' => $names[$version->published_by] ?? null,
                'title' => $version->title,
            ])->values(),
        ];
    }

    private function show($time): ?string
    {
        return $time?->copy()->setTimezone(self::ZONE)->format('M j, Y g:i A T');
    }

    private function time(mixed $at): ?CarbonImmutable
    {
        if ($at === null || $at === '') {
            return null;
        }
        if (! is_string($at) || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/', $at)) {
            throw new ContentException('Give the date and time to publish.');
        }
        $time = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $at, self::ZONE)->startOfMinute();
        if (! $time->isFuture()) {
            throw new ContentException('That time has passed. Choose a later one, or publish now.');
        }

        return $time;
    }

    private function token(array $sent): ?string
    {
        return is_string($sent['token'] ?? null) ? $sent['token'] : null;
    }

    /**
     * What the editor sent, as sent. `$request->input()` has been through the framework's global middleware, which
     * trims every text and turns an empty one into null; both would change the stored page.
     */
    private function sent(Request $request): array
    {
        $body = json_decode($request->getContent(), true, 64);

        return is_array($body) ? $body : [];
    }
}
