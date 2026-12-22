<?php

namespace App\Http\Controllers\FindHelp;

use App\Http\Controllers\Controller;
use App\Models\HelpReport;
use App\Models\HelpResource;
use App\Support\FindHelp\HelpDirectory;
use App\Support\SubmissionFormGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A visitor tells the editors that a listing is wrong. No sign-in, and nothing about the visitor is kept. The same two
 * checks as the other open forms keep scripts out, and the route limits how many one address sends.
 */
class HelpReportController extends Controller
{
    private const SENT = 'Thank you. Your note went to the site’s editors. It is not sent to the provider, and we cannot reply to it.';

    public function store(Request $request, HelpDirectory $help, string $slug): RedirectResponse
    {
        // Only a listing a visitor could see can be reported.
        abort_if($help->detail($slug) === null, 404);
        $guard = SubmissionFormGuard::check($request->input('website'), $request->input('form_token'));
        // A script is told nothing: it sees what a person would.
        if ($guard === SubmissionFormGuard::BOT) {
            return back()->with('success', self::SENT);
        }
        if ($guard !== SubmissionFormGuard::OK) {
            throw ValidationException::withMessages(['form' => $guard === SubmissionFormGuard::TOO_FAST
                ? 'That was sent very quickly. Wait a few seconds and send it again.'
                : 'This form has expired. Reload the page and send it again.']);
        }
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(HelpReport::KINDS))],
            'description' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'kind.required' => 'Choose what is wrong.',
            'description.required' => 'Say what is different.',
            'description.min' => 'Say a little more, so an editor can check it.',
            'description.max' => 'Keep it under 1,000 characters.',
        ]);
        HelpReport::create([
            'help_resource_id' => HelpResource::where('slug', $slug)->value('id'),
            'kind' => $data['kind'],
            'description' => trim($data['description']),
        ]);

        return back()->with('success', self::SENT);
    }
}
