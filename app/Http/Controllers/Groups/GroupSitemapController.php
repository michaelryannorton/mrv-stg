<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\CommunityGroup;
use App\Support\Groups\PublicGroup;
use App\Support\Groups\PublicGroupEvent;
use Illuminate\Http\Response;

/**
 * The addresses of the public groups and their coming public events, for search engines. Only a group whose page
 * is public is named, and only its events that are public; nothing here is private to a member.
 */
class GroupSitemapController extends Controller
{
    private const GROUPS = 1000;

    private const EVENTS_PER_GROUP = 50;

    public function __invoke(): Response
    {
        abort_unless(config('groups.enabled'), 404);

        $urls = [];
        PublicGroup::listed()->where('visibility', 'public')->orderBy('id')->limit(self::GROUPS)->get()
            ->each(function (CommunityGroup $group) use (&$urls) {
                $urls[] = [route('groups.show', $group->slug), $group->updated_at];
                PublicGroupEvent::query($group)->where('events.status', 'scheduled')->upcoming()->orderBy('start_at')->limit(self::EVENTS_PER_GROUP)->get()
                    ->each(function ($event) use ($group, &$urls) {
                        $urls[] = [route('groups.events.show', [$group->slug, $event->uuid]), $event->updated_at];
                    });
            });

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as [$url, $changed]) {
            $xml .= '  <url><loc>'.htmlspecialchars($url, ENT_XML1).'</loc>'.($changed ? '<lastmod>'.$changed->toAtomString().'</lastmod>' : '')."</url>\n";
        }

        return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
