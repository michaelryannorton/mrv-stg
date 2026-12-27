<?php

namespace App\Support;

use App\Models\CommunityGroup;
use App\Models\GroupMembership;
use App\Models\User;
use App\Support\Groups\MemberAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The manual section that explains a signed-in screen, for its "Help with this screen" link. A new signed-in screen is
 * added here; ScreenHelpTest fails for one that is neither here nor in its list of screens without help.
 */
class ScreenHelp
{
    /**
     * Route name => section addresses, the closest first. A reader is linked to the first one the manual sends them, so
     * a screen that leaders and members both use names the leaders' section and then the members'.
     */
    public const SCREENS = [
        'dashboard' => ['help-account'],
        'profile.edit' => ['help-account', 'help-groups-account'],
        'profile.email.confirm' => ['help-account', 'help-groups-account'],
        'password.edit' => ['help-account', 'help-groups-account'],
        'appearance' => ['help-account', 'help-groups-account'],

        'admin.picture-rights.*' => ['help-admin-picture-rights'],
        'admin.users.*' => ['help-admin-accounts'],
        'admin.groups.*' => ['help-admin-groups'],
        'admin.photos.*' => ['help-admin-groups'],
        'admin.attendance.*' => ['help-admin-groups'],
        'admin.reports.*' => ['help-admin-groups'],
        'admin.safety.*' => ['help-admin-safety'],
        'admin.emails.wording.*' => ['help-admin-email-words'],
        'admin.emails.*' => ['help-admin-email'],
        'admin.channels.*' => ['help-admin-places'],
        'admin.places.*' => ['help-admin-places'],
        'admin.sources.*' => ['help-admin-places'],
        'admin.events.*' => ['help-admin-queue'],
        'admin.submissions.*' => ['help-admin-submissions'],
        'admin.clip.*' => ['help-admin-submissions'],
        'admin.drafts.*' => ['help-admin-submissions'],

        'content.pages.index' => ['help-editor-pages'],
        'content.pages.edit' => ['help-editor-pages'],
        'content.media.index' => ['help-editor-pictures'],
        'content.menu.edit' => ['help-editor-menu'],
        'content.footer.edit' => ['help-editor-footer'],
        'content.settings.edit' => ['help-editor-settings'],
        'arts.artworks.*' => ['help-editor-art', 'help-editor-review'],
        'arts.*' => ['help-editor-art'],
        'markets.manage.*' => ['help-editor-markets', 'help-editor-review'],
        'museums.manage.*' => ['help-editor-museums', 'help-editor-review'],
        'outdoors.manage.*' => ['help-editor-outdoors', 'help-editor-review'],
        'galleries.manage.*' => ['help-editor-galleries', 'help-editor-review'],
        'findhelp.manage.*' => ['help-editor-find-help', 'help-editor-review'],
        'lead.manage.*' => ['help-editor-lead-a-group', 'help-editor-review'],
        'my-markets.*' => ['help-market-manager'],
        'my-organization.*' => ['help-organization-manager'],

        'artist-page.edit' => ['help-artist-page'],
        'curate.index' => ['help-curator-channels'],
        'curate.channels.show' => ['help-curator-channels'],
        'curate.profile.edit' => ['help-curator-profile'],

        'groups.show' => ['help-groups-pages'],
        'groups.open-join.show' => ['help-groups-join'],
        'groups.apply.show' => ['help-groups-join'],
        'groups.events.show' => ['help-groups-events'],
        'groups.events.create' => ['help-leaders-events', 'help-groups-hosting'],
        'groups.events.edit' => ['help-leaders-events', 'help-groups-hosting'],
        'groups.events.check-in.show' => ['help-leaders-hosts', 'help-groups-hosting'],
        'groups.events.messages.create' => ['help-leaders-messages', 'help-groups-hosting'],
        'groups.events.follow-up.create' => ['help-leaders-messages', 'help-groups-hosting'],
        'groups.messages.create' => ['help-leaders-messages'],
        'groups.topics.*' => ['help-leaders-conversations', 'help-groups-conversations'],
        'groups.photos.index' => ['help-leaders-library', 'help-groups-library'],
        'groups.files.index' => ['help-leaders-library', 'help-groups-library'],
        'groups.guides.*' => ['help-leaders-library', 'help-groups-library'],
        'groups.invitations.index' => ['help-leaders-invite'],
        'groups.members.index' => ['help-leaders-run'],
        'groups.questions.index' => ['help-leaders-run'],
        'groups.applications.index' => ['help-leaders-requests'],
        'groups.settings.edit' => ['help-leaders-run'],
        'groups.moderation.index' => ['help-leaders-moderation'],
        'groups.reports.index' => ['help-leaders-reports'],
        'groups.appeals.index' => ['help-leaders-appeals'],
        'groups.decisions.index' => ['help-groups-appeals'],
        'groups.attendance' => ['help-groups-events'],
        'groups.calendar.index' => ['help-groups-calendar'],
        'groups.topics.scheduled.index' => ['help-leaders-conversations'],
        'groups.activity' => ['help-groups-pages'],
        'groups.saved' => ['help-groups-events'],
        'groups.blocked.index' => ['help-groups-safety'],
        'groups.profile.edit' => ['help-groups-pages'],
    ];

    public function __construct(private Manual $manual) {}

    /** The address of the section for this request's screen, or null where there is none the reader can open. */
    public function for(Request $request): ?string
    {
        $user = $request->user();
        $route = $request->route()?->getName();
        if (! $user || ! $route) {
            return null;
        }
        $sections = collect(self::SCREENS)->first(fn (array $list, string $pattern) => Str::is($pattern, $route));
        if (! $sections) {
            return null;
        }

        $sent = $this->manual->sectionIdsFor($user);
        // An account limited to Groups cannot open the manual; its help is the Groups help page.
        $limited = config('app.invite_only') && MemberAccess::isLimited($user);

        foreach ($sections as $section) {
            $leaders = str_starts_with($section, 'help-leaders-');
            $groups = $leaders || str_starts_with($section, 'help-groups-');
            if (! in_array($section, $sent, true) || ($limited && ! $groups) || ($leaders && ! $this->leadsHere($request, $user))) {
                continue;
            }

            return route($groups ? 'groups.help' : 'manual.index', [], false).'#'.$section;
        }

        return null;
    }

    /** On a screen of one group, leaders' help is for those who lead that group, not another one. */
    private function leadsHere(Request $request, User $user): bool
    {
        $group = $request->route('group');
        if (! $group instanceof CommunityGroup || $user->hasRole('administrator')) {
            return true;
        }

        return in_array($group->membershipFor($user)?->role, [...GroupMembership::LEADERS, 'moderator'], true);
    }
}
