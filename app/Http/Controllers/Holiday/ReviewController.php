<?php

namespace App\Http\Controllers\Holiday;

use App\Http\Controllers\Controller;
use App\Models\HolidaySubmission;
use App\Services\Places\Geocoder;
use App\Support\HolidayForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** Administrators and editors: what was sent to the Holiday Light Tour. */
class ReviewController extends Controller
{
    private const WHERE = ['address', 'town', 'town_other', 'state'];

    public function index(): Response
    {
        $row = fn (HolidaySubmission $s) => [
            'id' => $s->id,
            'kind' => $s->kind,
            'status' => $s->status,
            'title' => $s->value('title') ?: ($s->kind === 'change' ? $s->value('address') : mb_strimwidth($s->value('message'), 0, 80, '…')),
            'town' => $s->value('town') === 'Other' ? $s->value('town_other') : $s->value('town'),
            'action' => $s->value('change_action'),
            'from' => $s->contact_name,
            'sent' => $s->created_at->timezone('America/Los_Angeles')->format('M j, g:i A'),
        ];

        return Inertia::render('holiday-admin/index', [
            'waiting' => HolidaySubmission::where('status', HolidaySubmission::WAITING)->oldest('id')->get()->map($row),
            'published' => HolidaySubmission::where('status', HolidaySubmission::PUBLISHED)->latest('id')->get()->map($row),
            'closed' => HolidaySubmission::where('status', HolidaySubmission::CLOSED)->latest('reviewed_at')->limit(100)->get()->map($row),
        ]);
    }

    public function edit(HolidaySubmission $submission): Response
    {
        return Inertia::render('holiday-admin/edit', [
            'options' => HolidayForm::options(),
            'submission' => [
                'id' => $submission->id,
                'kind' => $submission->kind,
                'status' => $submission->status,
                'contact_name' => $submission->contact_name,
                'contact_email' => $submission->contact_email,
                'data' => $submission->data,
                'latitude' => $submission->latitude,
                'longitude' => $submission->longitude,
            ],
        ]);
    }

    /** Saves the corrections to a display or event. */
    public function update(Request $request, HolidaySubmission $submission): RedirectResponse
    {
        abort_unless($submission->isListing(), 404);
        $this->save($request, $submission);

        return back()->with('success', 'Saved.');
    }

    /** Saves what is on the screen and puts the listing on the map. */
    public function publish(Request $request, HolidaySubmission $submission, Geocoder $geocoder): RedirectResponse
    {
        abort_unless($submission->isListing(), 404);
        $this->save($request, $submission);

        if ($submission->latitude === null || $submission->longitude === null) {
            $town = $submission->value('town') === 'Other' ? $submission->value('town_other') : $submission->value('town');
            try {
                $found = $geocoder->locate("{$submission->value('address')}, {$town}, {$submission->value('state')}");
            } catch (Throwable $e) {
                report($e);

                return back()->with('error', 'Saved, but not published: the address lookup is not working. Type the latitude and longitude, then publish.');
            }
            if ($found === null) {
                return back()->with('error', 'Saved, but not published: the address was not found. Correct it, or type the latitude and longitude, then publish.');
            }
            $submission->update(['latitude' => $found['latitude'], 'longitude' => $found['longitude']]);
        }

        $this->mark($request, $submission, HolidaySubmission::PUBLISHED);

        return redirect()->route('holiday.manage.index')->with('success', 'Published. It is on the Holiday Lights page now.');
    }

    /** Declines a signup, takes a listing down, or marks a request or question as dealt with. */
    public function close(Request $request, HolidaySubmission $submission): RedirectResponse
    {
        $this->mark($request, $submission, HolidaySubmission::CLOSED);

        return redirect()->route('holiday.manage.index')->with('success', 'Closed. It is not shown on the page.');
    }

    public function destroy(HolidaySubmission $submission): RedirectResponse
    {
        $submission->delete();

        return redirect()->route('holiday.manage.index')->with('success', 'Deleted.');
    }

    private function mark(Request $request, HolidaySubmission $submission, string $status): void
    {
        $submission->update(['status' => $status, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
    }

    private function save(Request $request, HolidaySubmission $submission): void
    {
        $request->merge(HolidayForm::withSchemes($request->only('photo_url', 'ticket_url', 'links')));

        $data = $request->validate([
            ...HolidayForm::rules($submission->kind),
            'latitude' => 'nullable|required_with:longitude|numeric|between:32,43',
            'longitude' => 'nullable|required_with:latitude|numeric|between:-125,-113',
        ], HolidayForm::messages());

        $latitude = isset($data['latitude']) ? round((float) $data['latitude'], 6) : null;
        $longitude = isset($data['longitude']) ? round((float) $data['longitude'], 6) : null;
        unset($data['latitude'], $data['longitude']);

        // A corrected address with the old pin left in place would show the old spot: look it up again.
        $moved = collect(self::WHERE)->contains(fn (string $key) => (string) ($data[$key] ?? '') !== (string) ($submission->data[$key] ?? ''));
        if ($moved && $latitude === $submission->latitude && $longitude === $submission->longitude) {
            $latitude = $longitude = null;
        }

        $submission->update(['data' => $data, 'latitude' => $latitude, 'longitude' => $longitude]);
    }
}
