<?php

namespace App\Http\Controllers\Markets;

use App\Http\Controllers\Collections\PlacePictureController;
use App\Http\Controllers\Controller;
use App\Models\Market;
use App\Models\PlacePicture;
use App\Models\User;
use App\Rules\ImageDeclared;
use App\Support\Collections\Revisions;
use App\Support\Details\MarketKind;
use App\Support\Details\Reminders;
use App\Support\Markets\MarketAttention;
use App\Support\Markets\MarketForm;
use App\Support\Markets\MarketSaver;
use App\Support\Markets\MarketSeasons;
use App\Support\Pictures\ImageDeclaration;
use App\Support\Pictures\PictureRights;
use App\Support\Pictures\PlacePictures;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A market's manager: the markets they are assigned to and nothing else. Any other market is a 404. They change what a
 * visitor reads on the market's card; internal notes, the verification flag and the research sources
 * stay with editors (MarketSaver::EDITORS_ONLY). A save to a Public market keeps it Public and writes a history line, which shows an administrator "Changed since made Public".
 */
class MarketManagerController extends Controller
{
    public function index(Request $request): RedirectResponse|Response
    {
        $markets = $request->user()->managedMarkets()->orderBy('markets.city')->orderBy('markets.name')->get();

        if ($markets->count() === 1) {
            return redirect()->route('my-markets.edit', $markets->first());
        }

        $today = MarketSeasons::today();
        $stale = MarketAttention::staleBefore($today);

        return Inertia::render('markets-manager/index', [
            'markets' => $markets->map(fn (Market $market) => MarketAttention::row($market, $today, $stale))->values(),
        ]);
    }

    public function edit(Request $request, Market $market): Response
    {
        $this->mine($request, $market);
        $editor = $market->updated_by ? User::find($market->updated_by)?->name : null;

        return Inertia::render('markets-admin/edit', [
            'options' => MarketForm::options(),
            // Internal notes and the research sources are the editors'; they are not sent.
            'values' => [...MarketForm::values($market), 'internal_notes' => ''],
            'market' => [
                'id' => $market->id,
                'name' => $market->name,
                'builtLine' => MarketSeasons::line($market->seasons),
                'seasonNote' => MarketSeasons::note($market->seasons, $market->closed_dates ?? [], MarketSeasons::today()),
                'warnings' => MarketSeasons::warnings($market->seasons),
                'sources' => [],
                'saved' => $editor ? "Last saved {$market->updated_at->timezone(MarketSeasons::TIMEZONE)->format('M j, Y')} by {$editor}." : null,
            ],
            'manager' => [
                'listUrl' => route('my-markets.index', absolute: false),
                'updateUrl' => route('my-markets.update', $market, absolute: false),
                'checkedUrl' => route('my-markets.checked', $market, absolute: false),
                'pictureUrl' => route('my-markets.pictures.store', $market, absolute: false),
                'pictureWording' => PictureRights::MARKET_MANAGER_WORDING,
                'pictures' => $market->pictures()->with('media')->get()->map(fn (PlacePicture $p) => [
                    'id' => $p->id, 'url' => $p->media?->thumbnail() ?? '', 'kind' => $p->kind, 'caption' => $p->caption, 'alt' => $p->alt,
                    'status' => PlacePictureController::row($p)['rights']['shown'] ? 'On the page' : 'Waiting for an administrator to check it',
                ])->all(),
                'checkedOn' => $market->checked_on?->format('M j, Y'),
                // The details have not been checked for the staleness period, or this person was sent a reminder that
                // nobody has answered since: the screen asks, near the top, whether they are current.
                'due' => $market->checked_on === null || $market->checked_on->toDateString() < MarketAttention::staleBefore(MarketSeasons::today())
                    || $this->asked($request->user(), $market),
                'hidden' => $market->is_hidden,
                'flagged' => $market->needs_check,
            ],
        ]);
    }

    /** Was this person's newest reminder about the market sent since the details were last checked, and not answered? */
    private function asked(User $user, Market $market): bool
    {
        $last = Reminders::last(new MarketKind, $market, $user);

        return $last !== null && $last->confirmed_at === null
            && $last->sent_at->copy()->timezone(MarketSeasons::TIMEZONE)->toDateString() >= $market->checked_on->toDateString();
    }

    public function update(Request $request, Market $market, MarketSaver $saver): RedirectResponse
    {
        $this->mine($request, $market);
        [$market, $problem] = $saver->save($request, $market, manager: true);

        $done = redirect()->route('my-markets.edit', $market);

        return $problem !== null
            ? $done->with('error', $problem)
            : $done->with('success', $market->is_hidden ? 'Saved. This market is not on the page yet.' : 'Saved. Visitors see it now.');
    }

    /**
     * A manager adds a photo of their market. It starts Not checked and not on the page: only an administrator clears it, so adding one never
     * changes whether the market is shown. Who confirmed, when and the wording they saw are kept with the picture.
     */
    public function addPicture(Request $request, Market $market, PlacePictures $pictures): RedirectResponse
    {
        $this->mine($request, $market);
        $data = $request->validate([
            'picture' => 'required|file|max:15360',
            'kind' => ['required', Rule::in(array_keys(PlacePicture::KINDS['market']))],
            'caption' => 'nullable|string|max:300',
            'alt' => 'required|string|max:300',
            'creator' => 'required|string|max:300',
            'confirm' => 'accepted',
            'no_ai' => [new ImageDeclared],
        ], ['confirm.accepted' => 'Tick the box to confirm you may share this photo.']);
        abort_if($market->pictures()->count() >= 12, 422, 'This market already has twelve pictures. Ask an editor to remove one first.');

        $picture = $pictures->addUpload($market, $request->file('picture'), [
            'kind' => $data['kind'], 'caption' => trim((string) ($data['caption'] ?? '')), 'alt' => trim($data['alt']), 'creator' => trim($data['creator']),
            'license' => 'Permission from the market', 'approved' => false, 'rights_status' => 'not_checked', 'rights_basis' => 'owner_permission',
            'rights_given_by' => $request->user()->id, 'rights_given_at' => now(), 'rights_given_text' => PictureRights::MARKET_MANAGER_WORDING,
        ], $request->user());
        ImageDeclaration::record('place_picture', $picture->id, $request->user());
        PictureRights::history($market, $picture->id, 'No picture', 'Sent by the market manager, waiting for an administrator', $request->user());

        return back()->with('success', 'Thanks. An administrator will check the photo before it is shown.');
    }

    /** For when the details were confirmed and nothing changed. */
    public function checked(Request $request, Market $market): RedirectResponse
    {
        $this->mine($request, $market);
        // A manager holds no collection access, so this is a plain save with a history line rather than a review action.
        Revisions::save($market, ['checked_on' => MarketSeasons::today(), 'checked_by' => $request->user()->id, 'updated_by' => $request->user()->id], $request->user(), 'checked');
        Reminders::answered('market', $market, $request->user());

        return back()->with('success', "Thanks for confirming! Information about {$market->name} has been marked current.");
    }

    /** The market must be one this person is assigned to; an administrator or editor uses the editors' screens. */
    private function mine(Request $request, Market $market): void
    {
        abort_unless($request->user()->managedMarkets()->whereKey($market->id)->exists(), 404);
    }
}
