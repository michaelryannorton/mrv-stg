<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Emails\EditableWording;
use App\Support\Emails\EmailCatalog;
use App\Support\Emails\EmailPreview;
use App\Support\Emails\EmailSamples;
use App\Support\Emails\EmailSwitches;
use App\Support\Emails\EmailWording;
use App\Support\Emails\StaffNotices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The emails the site sends: a list, and each one as it arrives, made with sample data. */
class EmailController extends Controller
{
    public function index(): Response
    {
        $samples = EmailSamples::all();
        $states = EmailWordingController::states();
        $off = EmailSwitches::offNow();

        return Inertia::render('admin/emails/index', [
            'sections' => array_map(fn (array $section) => [
                'title' => $section['title'],
                'intro' => $section['intro'],
                'emails' => array_map(function (array $email) use ($samples, $states, $off) {
                    $mails = array_map(fn (string $id) => $samples[$id]->toMail(EmailSamples::person()), array_keys($email['samples']));
                    $entries = array_map(fn ($mail) => $mail->template, $mails);

                    return [
                        'key' => $email['key'],
                        'number' => $email['number'],
                        'title' => $email['title'],
                        'subjects' => array_values(array_unique(array_map(fn ($mail) => $mail->subject, $mails))),
                        'recipient' => Str::before(EmailCatalog::words($email['recipient']), '. '),
                        'timing' => EmailCatalog::DELIVERY[$email['delivery']],
                        'edited' => array_any($entries, fn (string $entry) => isset($states[$entry]['words'])),
                        'draft' => array_any($entries, fn (string $entry) => $states[$entry]['draft'] ?? false),
                        'off' => $off[$email['key']] ?? null,
                    ];
                }, $section['emails']),
            ], EmailCatalog::shown()),
        ]);
    }

    public function show(Request $request, string $key): Response
    {
        $email = EmailCatalog::find($key) ?? abort(404);
        $version = (string) $request->query('version', '');
        $version = isset($email['samples'][$version]) ? $version : array_key_first($email['samples']);
        $sample = EmailSamples::all()[$version];
        $preview = EmailPreview::of($sample);
        $state = EmailWordingController::states()[$preview->template] ?? null;
        $phrases = array_intersect_key(EditableWording::phrases(), array_flip(EmailWording::entriesOf($sample)));

        return Inertia::render('admin/emails/show', [
            'email' => [
                'key' => $email['key'],
                'number' => $email['number'],
                'title' => $email['title'],
                'section' => $email['section'],
                'facts' => [
                    ['label' => 'When it is sent', 'text' => EmailCatalog::words($email['occasion'])],
                    ['label' => 'Who gets it', 'text' => EmailCatalog::words($email['recipient'])],
                    ['label' => 'Timing', 'text' => EmailCatalog::DELIVERY[$email['delivery']]],
                    ['label' => 'Limits', 'text' => EmailCatalog::words($email['limits'])],
                    ['label' => 'Replies go to', 'text' => $preview->replyTo ?? 'The sending address, '.config('mail.from.address').'. This is a notice to the people who run the site.'],
                    ['label' => 'What the person can control', 'text' => EmailCatalog::words($email['controls'])],
                    ...StaffNotices::has($key) ? [['label' => 'Who gets it now', 'text' => StaffNotices::recipients($key)->pluck('name')->join(', ', ' and ') ?: 'Nobody']] : [],
                ],
            ],
            'switch' => EmailSwitches::state($key),
            'versions' => array_map(fn (string $id, string $label) => ['id' => $id, 'label' => $label], array_keys($email['samples']), $email['samples']),
            'version' => $version,
            'preview' => [
                'subject' => $preview->subject,
                'html' => $preview->framed(),
                'text' => trim($preview->text),
                'unsubscribe' => str_contains($preview->headers, 'List-Unsubscribe'),
            ],
            'wording' => [
                'entry' => $preview->template,
                'locked' => EditableWording::isLocked($preview->template),
                'guarded' => EditableWording::isGuarded($preview->template),
                'edited' => isset($state['words']),
                'draft' => $state['draft'] ?? false,
                'phrases' => array_map(fn (string $entry, string $label) => ['entry' => $entry, 'label' => $label], array_keys($phrases), $phrases),
            ],
            'values' => array_map(fn (string $name) => [
                'name' => $name,
                'about' => EmailCatalog::VALUES[$name] ?? '',
                'sample' => Str::limit($preview->values[$name]->words(), 160),
            ], array_keys($preview->values)),
        ]);
    }

    /** Switches one of the emails that can do without on or off, for the whole site. */
    public function switch(Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(EmailSwitches::EMAILS[$key]), 404);
        $on = (bool) $request->validate(['on' => 'required|boolean'])['on'];
        EmailSwitches::set($key, $on, $request->user());

        return back()->with('success', $on ? 'This email is on again. Nothing that was missed is sent.' : 'This email is off.');
    }

    /** The email a sample belongs to. @return array<string, mixed> */
    public static function holding(string $sample): array
    {
        return collect(EmailCatalog::shown())->flatMap(fn (array $section) => $section['emails'])->first(fn (array $email) => isset($email['samples'][$sample]));
    }
}
