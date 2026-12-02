<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Content\SiteSettings;
use App\Support\Content\ContentException;
use App\Support\Content\SiteSettingsData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Administrators and editors: the site's name, default description and share picture, and the notice banner. */
class SiteSettingsController extends Controller
{
    private const ZONE = 'America/Los_Angeles';

    public function __construct(private SiteSettings $settings) {}

    public function edit(): Response
    {
        return Inertia::render('content/settings', [
            'settings' => $this->settings->row()?->value,
            'saved' => $this->saved(),
            'builtIn' => ['name' => SiteSettingsData::BUILT_IN_NAME, 'description' => SiteSettingsData::BUILT_IN_DESCRIPTION],
            'pictures' => MediaController::library(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        try {
            $settings = SiteSettingsData::check(json_decode($request->getContent(), true, 32));
        } catch (ContentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $this->settings->save($settings, $request->user());

        return response()->json(['settings' => $settings, 'saved' => $this->saved()]);
    }

    /** The built-in name and description, no share picture and no notice. */
    public function reset(): JsonResponse
    {
        $this->settings->reset();

        return response()->json(['settings' => null, 'saved' => null]);
    }

    /** @return array{at: string, by: ?string}|null */
    private function saved(): ?array
    {
        $row = $this->settings->row();

        return $row ? [
            'at' => $row->updated_at->copy()->setTimezone(self::ZONE)->format('M j, Y g:i A T'),
            'by' => $row->updated_by ? User::whereKey($row->updated_by)->value('name') : null,
        ] : null;
    }
}
