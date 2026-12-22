<?php

namespace App\Http\Controllers\Holiday;

use App\Http\Controllers\Controller;
use App\Models\HolidaySubmission;
use App\Services\HolidayMail;
use App\Support\HolidayForm;
use App\Support\SubmissionFormGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The public signup form. It writes only to holiday_submissions; nothing shows until someone publishes it. */
class SignupController extends Controller
{
    private const THANKS = [
        'display' => 'Thank you! Your display was sent. It will show on the map once we have looked at it.',
        'event' => 'Thank you! Your event was sent. It will show on the map once we have looked at it.',
        'change' => 'Thank you. Your request was sent and we will take care of it.',
        'question' => 'Thank you. Your question was sent.',
    ];

    public function create(Request $request): Response
    {
        $kind = (string) $request->query('kind');

        return Inertia::render('holiday-lights/add', [
            'options' => HolidayForm::options(),
            'signupsOpen' => HolidayForm::signupsOpen(),
            'season' => HolidayForm::season(),
            'startKind' => isset(HolidayForm::KINDS[$kind]) ? $kind : '',
            'formToken' => SubmissionFormGuard::issue(),
        ]);
    }

    public function store(Request $request, HolidayMail $mail): RedirectResponse
    {
        $back = redirect()->route('holiday.create');

        // Before validation, so a script gets no hints about which field it got wrong.
        switch (SubmissionFormGuard::check($request->input('homepage_url'), $request->input('form_token'))) {
            case SubmissionFormGuard::BOT:
                return $back->with('success', self::THANKS['display']);
            case SubmissionFormGuard::INVALID:
                return $back->with('error', 'The form could not be checked. What you entered is still in the form. Please reload the page and send it again.');
            case SubmissionFormGuard::TOO_FAST:
                return $back->with('error', 'That was sent very quickly. What you entered is still in the form. Please wait a few seconds and send it again.');
        }

        $request->merge(HolidayForm::withSchemes($request->only('photo_url', 'ticket_url', 'links')));

        $kinds = HolidayForm::signupsOpen() ? array_keys(HolidayForm::KINDS) : ['change', 'question'];
        $kind = $request->validate(['kind' => ['required', Rule::in($kinds)]], HolidayForm::messages())['kind'];
        $listing = in_array($kind, ['display', 'event'], true);

        $data = $request->validate([
            'contact_name' => 'required|string|max:100',
            'contact_email' => 'required|email|max:255',
            'agreed' => $listing ? 'accepted' : 'nullable',
            ...HolidayForm::rules($kind),
        ], HolidayForm::messages());

        $submission = HolidaySubmission::create([
            'kind' => $kind,
            'contact_name' => $data['contact_name'],
            'contact_email' => $data['contact_email'],
            'data' => array_diff_key($data, array_flip(['contact_name', 'contact_email', 'agreed'])),
        ]);
        $mail->received($submission);

        return $back->with('success', self::THANKS[$kind]);
    }
}
