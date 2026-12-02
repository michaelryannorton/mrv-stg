<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\User;
use App\Services\Content\PageVersions;
use App\Services\Content\SiteMenu;
use App\Support\Content\ContentException;
use App\Support\Content\MenuData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators and editors: the public header menu. The screen talks to this with JSON, as the page editor does. */
class MenuController extends Controller
{
    private const ZONE = 'America/Los_Angeles';

    public function __construct(private SiteMenu $menu, private PageVersions $versions) {}

    public function edit(): Response
    {
        return Inertia::render('content/menu', [
            'menu' => $this->menu->row()?->value,
            'saved' => $this->saved(),
            'madePages' => Page::where('made', true)->orderBy('id')->get()->map(fn (Page $page) => [
                'id' => $page->id,
                'name' => $page->name,
                'address' => '/'.$page->path,
                'live' => $this->versions->live($page) !== null,
            ])->values(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        try {
            $menu = MenuData::check(json_decode($request->getContent(), true, 32));
        } catch (ContentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $this->menu->save($menu, $request->user());

        return response()->json(['menu' => $menu, 'saved' => $this->saved()]);
    }

    /** The header goes back to the one built into the code. */
    public function reset(): JsonResponse
    {
        $this->menu->reset();

        return response()->json(['menu' => null, 'saved' => null]);
    }

    /** @return array{at: string, by: ?string}|null */
    private function saved(): ?array
    {
        $row = $this->menu->row();

        return $row ? [
            'at' => $row->updated_at->copy()->setTimezone(self::ZONE)->format('M j, Y g:i A T'),
            'by' => $row->updated_by ? User::whereKey($row->updated_by)->value('name') : null,
        ] : null;
    }
}
