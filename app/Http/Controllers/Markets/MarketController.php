<?php

namespace App\Http\Controllers\Markets;

use App\Http\Controllers\Collections\PlacePictureController;
use App\Http\Controllers\Concerns\ReviewsCollection;
use App\Http\Controllers\Controller;
use App\Models\Market;
use App\Models\PlacePicture;
use App\Models\User;
use App\Support\Collections\CollectionAccess;
use App\Support\Collections\CollectionFilters;
use App\Support\Collections\Collections;
use App\Support\Collections\Review;
use App\Support\Collections\Revisions;
use App\Support\Collections\Visibility;
use App\Support\Details\MarketKind;
use App\Support\Details\Reminders;
use App\Support\Markets\MarketAttention;
use App\Support\Markets\MarketForm;
use App\Support\Markets\MarketSaver;
use App\Support\Markets\MarketSeasons;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Editors of Farmers Markets: the market records behind /farmers-markets. A record reaches the page only when an administrator makes it Public. */
class MarketController extends Controller
{
    use ReviewsCollection;

    private const PER_PAGE = 40;

    /** The choices on the list, as they come in the address. */
    private const STATUSES = ['all' => 'All', 'shown' => 'Shown on the page', 'hidden' => 'Not shown'];

    protected function collectionKey(): string
    {
        return 'markets';
    }

    protected function filteredQuery(Request $request): Builder
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'all';
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $city = mb_substr(trim((string) $request->query('city', '')), 0, 80);

        $query = Collections::get('markets')->query()
            ->when($status === 'shown', fn ($b) => $b->where('is_hidden', false))
            ->when($status === 'hidden', fn ($b) => $b->where('is_hidden', true))
            ->when($city !== '', fn ($b) => $b->where('city', $city))
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('city', 'like', '%'.addcslashes($q, '%_\\').'%')));

        return CollectionFilters::apply($query, 'markets', $request, $request->user());
    }

    public function index(Request $request): Response
    {
        $status = array_key_exists((string) $request->query('status'), self::STATUSES) ? (string) $request->query('status') : 'all';
        $today = MarketSeasons::today();
        $stale = MarketAttention::staleBefore($today);

        $page = $this->filteredQuery($request)->with(['assignee:id,name', 'checker:id,name'])->orderBy('city')->orderBy('name')->paginate(self::PER_PAGE)->withQueryString();
        // Which markets were last saved by one of their managers, so an editor can look at what changed.
        $managers = User::role('market_manager')->whereIn('id', $page->getCollection()->pluck('updated_by')->filter()->unique())->pluck('id');
        $all = Collections::get('markets')->query();

        return Inertia::render('markets-admin/index', [
            'markets' => $page->getCollection()->map(fn (Market $m) => [
                ...MarketAttention::row($m, $today, $stale),
                'by_manager' => $managers->contains($m->updated_by),
                ...$this->reviewRow($m),
            ])->values(),
            'page' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'choices' => [
                'status' => $status, 'q' => mb_substr(trim((string) $request->query('q', '')), 0, 80), 'city' => (string) $request->query('city', ''),
                'attention' => (string) $request->query('attention', ''), 'state' => (string) $request->query('state', ''),
            ],
            'statuses' => self::STATUSES,
            'cities' => Market::query()->distinct()->orderBy('city')->pluck('city')->filter()->values(),
            'counts' => ['shown' => (clone $all)->where('is_hidden', false)->count(), 'all' => (clone $all)->count()],
            'review' => $this->reviewProps($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('markets-admin/edit', [
            'options' => MarketForm::options(),
            'values' => MarketForm::values(null),
            'market' => null,
            'review' => $this->reviewProps($request),
        ]);
    }

    public function edit(Request $request, Market $market): Response
    {
        $editor = $market->updated_by ? User::find($market->updated_by)?->name : null;

        return Inertia::render('markets-admin/edit', [
            'options' => MarketForm::options(),
            'values' => MarketForm::values($market),
            'market' => [
                'id' => $market->id,
                'name' => $market->name,
                'builtLine' => MarketSeasons::line($market->seasons),
                'seasonNote' => MarketSeasons::note($market->seasons, $market->closed_dates ?? [], MarketSeasons::today()),
                'warnings' => MarketSeasons::warnings($market->seasons),
                'sources' => array_map(fn (array $s) => [
                    'name' => (string) ($s['name'] ?? ''),
                    'url' => (string) ($s['url'] ?? ''),
                ], $market->sources ?? []),
                'saved' => $editor ? "Last saved {$market->updated_at->timezone(MarketSeasons::TIMEZONE)->format('M j, Y')} by {$editor}." : null,
                'version' => $market->updated_at?->toIso8601String(),
                ...$this->reviewRow($market->loadMissing(['assignee:id,name', 'checker:id,name'])),
                'unmet' => Collections::get('markets')->unmet($market),
                'blockers' => Collections::get('markets')->blockers($market),
                'visibility' => Visibility::sentence($market),
            ],
            'review' => $this->reviewProps($request),
            'reminders' => $request->user()->hasRole('administrator') ? $this->reminders($market) : null,
            'pictures' => $market->pictures()->with('media')->get()->map(fn (PlacePicture $p) => PlacePictureController::row($p))->all(),
            'history' => Revisions::recent($market, CollectionAccess::canReadNotes($request->user(), 'markets')),
        ]);
    }

    public function store(Request $request, MarketSaver $saver): RedirectResponse
    {
        return $this->saved(...$saver->save($request, new Market(['slug' => ''])));
    }

    public function update(Request $request, Market $market, MarketSaver $saver): RedirectResponse
    {
        if ($stale = $this->changedSince($request, $market)) {
            return back()->withInput()->with('error', $stale);
        }

        return $this->saved(...$saver->save($request, $market));
    }

    /** For when the details were confirmed and nothing changed. */
    public function checked(Request $request, Market $market): RedirectResponse
    {
        $refusal = Review::apply($market, 'checked', $request->user());

        return $refusal ? back()->with('error', $refusal) : back()->with('success', "{$market->name}: marked as checked today.");
    }

    /**
     * An administrator asks one manager whether the details are still current, with the same email as the scheduled one
     * (App\Support\Details\Reminders). A person asked within the last month is asked again only when `again` says so.
     */
    public function remind(Request $request, Market $market): RedirectResponse
    {
        $data = $request->validate(['user' => ['required', 'integer'], 'again' => ['nullable', 'boolean']]);
        $kind = new MarketKind;
        $user = $kind->managersOf($market)->firstWhere('id', (int) $data['user']);

        if ($market->is_hidden) {
            return back()->with('error', 'Not sent. This market is not on the page, so there is nothing for visitors to check.');
        }
        if ($user === null) {
            return back()->with('error', 'Not sent. That person no longer looks after this market, or their account cannot be used.');
        }
        $last = Reminders::last($kind, $market, $user);
        if (Reminders::isRecent($last, MarketSeasons::today()) && ! $request->boolean('again')) {
            return back()->with('error', "Not sent. {$user->name} was already asked on {$this->day($last->sent_at)}. Use Send again if you still want to.");
        }

        try {
            Reminders::send($kind, $market, $user);
        } catch (Throwable $e) {
            Log::error("Details reminder failed for market {$market->id}, user {$user->id}: {$e->getMessage()}");

            return back()->with('error', 'The email could not be sent. Try again in a few minutes.');
        }
        Revisions::record($market, 'reminder_sent', $request->user());

        return back()->with('success', "Sent to {$user->name}.");
    }

    /** @return array{shown: bool, people: list<array{id: int, name: string, asked: ?string, answered: ?string, recent: bool}>} */
    private function reminders(Market $market): array
    {
        $kind = new MarketKind;

        return [
            'shown' => ! $market->is_hidden,
            'people' => $kind->managersOf($market)->map(function (User $user) use ($kind, $market) {
                $last = Reminders::last($kind, $market, $user);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'asked' => $last ? $this->day($last->sent_at) : null,
                    'answered' => $last?->confirmed_at ? $this->day($last->confirmed_at) : null,
                    'recent' => Reminders::isRecent($last, MarketSeasons::today()),
                ];
            })->all(),
        ];
    }

    private function day(CarbonInterface $when): string
    {
        return $when->copy()->timezone(MarketSeasons::TIMEZONE)->format('M j, Y');
    }

    private function saved(Market $market, ?string $problem): RedirectResponse
    {
        $done = redirect()->route('markets.manage.edit', $market);

        return $problem !== null
            ? $done->with('error', $problem)
            : $done->with('success', $market->wasRecentlyCreated
                ? 'Added. It is In progress and is not on the page. Mark it Complete when it is ready for an administrator to review.'
                : 'Saved.');
    }
}
