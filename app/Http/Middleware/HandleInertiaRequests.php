<?php

namespace App\Http\Middleware;

use App\Models\Channel;
use App\Services\Content\SiteFooter;
use App\Services\Content\SiteMenu;
use App\Services\Content\SiteSettings;
use App\Support\Account\ProfilePictures;
use App\Support\Dashboard\Waiting;
use App\Support\Groups\GroupFrame;
use App\Support\Groups\MemberAccess;
use App\Support\Groups\PublicGroup;
use App\Support\ScreenHelp;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                // Built when the response is, with the picture beside the account's own visible fields.
                'user' => fn () => $request->user()
                    ? [...$request->user()->attributesToArray(), 'avatar' => ProfilePictures::url($request->user())]
                    : null,
                // Lazy, so the permission lookups only run for Inertia responses. The sidebar uses
                // these to show only what the signed-in user can use; the server still enforces access.
                'roles' => fn () => $request->user()?->getRoleNames()->values() ?? [],
                'permissions' => fn () => $request->user()?->getAllPermissions()->pluck('name')->values() ?? [],
                // While the site is private, an account without a staff role is shown the Groups section only.
                'limited' => fn () => $request->user() !== null && config('app.invite_only') && MemberAccess::isLimited($request->user()),
                'groups' => fn () => $request->user() !== null && MemberAccess::maySeeGroups($request->user()),
            ],
            // The manual section for this signed-in screen, or null.
            'screen_help' => fn () => app(ScreenHelp::class)->for($request),
            // Lazy: the public header shows its Channels link only once a channel is active, so
            // there is never a link to an empty list.
            'public_channels' => fn () => Channel::active()->exists(),
            // The same for Groups: a person who may open them, or a visitor when a group is listed.
            'public_groups' => fn () => $request->user() !== null
                ? MemberAccess::maySeeGroups($request->user())
                : config('groups.enabled') && PublicGroup::listed()->exists(),
            // The public header menu an administrator or editor saved, or null for the one built into the code.
            'site_menu' => fn () => app(SiteMenu::class)->forHeader(),
            // The footer saved in the admin, or null for the one built into the code.
            'site_footer' => fn () => app(SiteFooter::class)->forFooter(),
            // The site's name and notice banner (Site settings), with the built-in name until one is saved.
            'site_settings' => fn () => app(SiteSettings::class)->forPages(),
            // The header and tabs of a group's screens; null everywhere else.
            'groupFrame' => fn () => GroupFrame::forRequest($request),
            // Counts beside the sidebar's queues; empty for anyone who works none.
            'waiting' => fn () => $request->user() ? Waiting::queues($request->user()) : [],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
        ]);
    }
}
