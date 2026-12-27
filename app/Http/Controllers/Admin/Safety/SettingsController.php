<?php

namespace App\Http\Controllers\Admin\Safety;

use App\Http\Controllers\Controller;
use App\Models\ContentHold;
use App\Models\SafetyLog;
use App\Support\Safety\ContactScreen;
use App\Support\Safety\LanguageScreen;
use App\Support\Safety\SafetySettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The safety limits and the contact-detail patterns. For administrators and holders of the permission
 * moderation.configure. Every change is written to the history with the values before and after, and can be put back.
 */
class SettingsController extends Controller
{
    public function show(Request $request): Response
    {
        $all = SafetySettings::all();
        $saved = SafetySettings::saved();

        return Inertia::render('admin/safety/settings', [
            'limits' => $all['limits'],
            'join' => $all['join'],
            'contact' => [
                'new_account_hours' => $all['contact']['new_account_hours'],
                'new_account_posts' => $all['contact']['new_account_posts'],
                'allowed_hosts' => implode("\n", (array) $all['contact']['allowed_hosts']),
                'language_on' => (bool) $all['contact']['language']['enabled'],
                'language_words' => implode("\n", (array) $all['contact']['language']['words']),
                'rules' => array_values($all['contact']['rules']),
                'surfaces' => collect(ContentHold::KINDS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'on' => (bool) ($all['contact']['surfaces'][$key] ?? true)])->values(),
            ],
            'defaults' => ['limits' => config('safety.limits'), 'join' => config('safety.join')],
            'bounds' => ['limit' => SafetySettings::LIMIT_BOUNDS, 'threshold' => SafetySettings::THRESHOLD_BOUNDS],
            'changed' => ['limits' => isset($saved['limits']) || isset($saved['join']), 'contact' => isset($saved['contact'])],
            'ownHosts' => collect(ContactScreen::allowedHosts())->diff((array) ($all['contact']['allowed_hosts'] ?? []))->values(),
            'testResult' => $request->session()->get('safety_test'),
        ]);
    }

    public function updateLimits(Request $request): RedirectResponse
    {
        $problems = SafetySettings::saveLimits($request->only(['tiers', 'thresholds', 'longest_wait_seconds', 'duplicate_minutes', 'duplicate_min_length', 'join']), $request->user());
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }

        return back()->with('success', 'Saved. The new limits apply to the next post.');
    }

    public function updateContact(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'new_account_hours' => 'required|integer|min:0|max:720',
            'new_account_posts' => 'required|integer|min:0|max:100',
            'allowed_hosts' => 'nullable|string|max:2000',
            'language_on' => 'nullable|boolean',
            'language_words' => 'nullable|string|max:12000',
            'surfaces' => 'nullable|array',
            'surfaces.*' => 'boolean',
            'rules' => 'required|array|min:1|max:20',
            'rules.*.key' => ['required', 'regex:/^[a-z][a-z0-9_]{1,29}$/', 'distinct'],
            'rules.*.label' => 'required|string|max:80',
            'rules.*.enabled' => 'required|boolean',
            'rules.*.pattern' => 'required|string|max:800',
            'rules.*.must' => 'nullable|array|max:10',
            'rules.*.must.*' => 'string|max:200',
            'rules.*.must_not' => 'nullable|array|max:10',
            'rules.*.must_not.*' => 'string|max:200',
        ]);

        $hosts = [];
        foreach (preg_split('/\R/u', (string) ($data['allowed_hosts'] ?? '')) as $line) {
            $host = mb_strtolower(trim(preg_replace('~^https?://~i', '', trim($line)) ?? ''));
            $host = explode('/', $host)[0];
            if ($host === '') {
                continue;
            }
            if (! preg_match('/^[a-z0-9]([a-z0-9.\-]*[a-z0-9])?\.[a-z]{2,}$/', $host)) {
                throw ValidationException::withMessages(['allowed_hosts' => "“{$host}” is not a host name such as library.example.gov."]);
            }
            $hosts[] = $host;
        }
        if (count($hosts) > 50) {
            throw ValidationException::withMessages(['allowed_hosts' => 'Allow up to 50 hosts.']);
        }

        $words = LanguageScreen::parse((string) ($data['language_words'] ?? ''));
        if (count($words) > LanguageScreen::MAX_WORDS) {
            throw ValidationException::withMessages(['language_words' => 'Use up to '.LanguageScreen::MAX_WORDS.' words.']);
        }
        foreach ($words as $word) {
            if (LanguageScreen::regex($word) === null) {
                throw ValidationException::withMessages(['language_words' => "“{$word}” is not usable: write 3 to 40 letters or digits, one word or phrase a line, with * at the end to match longer words."]);
            }
        }

        $problems = [];
        $rules = [];
        foreach ($data['rules'] as $i => $rule) {
            $rule['must'] = array_values(array_filter($rule['must'] ?? [], fn ($s) => $s !== null && $s !== ''));
            $rule['must_not'] = array_values(array_filter($rule['must_not'] ?? [], fn ($s) => $s !== null && $s !== ''));
            if (($problem = ContactScreen::checkRule($rule)) !== null) {
                $problems["rules.$i.pattern"] = $problem;
            }
            $rules[] = $rule;
        }
        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }

        SafetySettings::saveContact([
            'new_account_hours' => (int) $data['new_account_hours'],
            'new_account_posts' => (int) $data['new_account_posts'],
            'allowed_hosts' => array_values(array_unique($hosts)),
            'language' => ['enabled' => (bool) ($data['language_on'] ?? false), 'words' => $words],
            'surfaces' => collect(ContentHold::KINDS)->map(fn ($label, $key) => (bool) ($data['surfaces'][$key] ?? SafetySettings::get("contact.surfaces.{$key}", true)))->all(),
            'rules' => $rules,
        ], $request->user());

        return back()->with('success', 'Saved. The new patterns apply to the next post.');
    }

    /** Tries text against the saved patterns, and optionally a pattern that is not saved yet. */
    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['text' => 'required|string|max:5000', 'pattern' => 'nullable|string|max:800']);
        $result = ContactScreen::test($data['text']);
        $labels = collect(SafetySettings::get('contact.rules'))->pluck('label', 'key')->put('language', 'An offensive word');
        $result['hits'] = [...$result['hits'], ...(LanguageScreen::scan($data['text']) ? ['language'] : [])];

        return back()->with('safety_test', [
            'tidied' => $result['tidied'],
            'hits' => collect($result['hits'])->map(fn ($key) => $labels[$key] ?? $key)->values()->all(),
            'draft' => ($data['pattern'] ?? '') === '' ? null : ContactScreen::tryPattern($data['pattern'], $data['text']),
        ]);
    }

    public function reset(Request $request, string $part): RedirectResponse
    {
        abort_unless(in_array($part, ['limits', 'contact'], true), 404);
        SafetySettings::reset($part, $request->user());

        return back()->with('success', 'Put back to the values the site starts with.');
    }

    public function restore(Request $request, SafetyLog $entry): RedirectResponse
    {
        abort_unless(in_array($entry->action, ['setting_changed', 'setting_reset', 'setting_restored'], true) && isset($entry->meta['before']), 404);
        SafetySettings::restore($entry, $request->user());

        return back()->with('success', 'Put back the settings as they were before that change.');
    }
}
