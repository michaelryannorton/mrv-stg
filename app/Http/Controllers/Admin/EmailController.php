<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Emails\EmailCatalog;
use App\Support\Emails\EmailPreview;
use App\Support\Emails\EmailSamples;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** The emails the site sends: a list, and each one as it arrives, made with sample data. Read-only. */
class EmailController extends Controller
{
    public function index(): Response
    {
        $samples = EmailSamples::all();
        $person = EmailSamples::person();

        return Inertia::render('admin/emails/index', [
            'sections' => array_map(fn (array $section) => [
                'title' => $section['title'],
                'intro' => $section['intro'],
                'emails' => array_map(fn (array $email) => [
                    'key' => $email['key'],
                    'number' => $email['number'],
                    'title' => $email['title'],
                    'subjects' => array_values(array_unique(array_map(fn (string $id) => $samples[$id]->toMail($person)->subject, array_keys($email['samples'])))),
                    'recipient' => Str::before(EmailCatalog::words($email['recipient']), '. '),
                    'timing' => EmailCatalog::DELIVERY[$email['delivery']],
                ], $section['emails']),
            ], EmailCatalog::shown()),
        ]);
    }

    public function show(Request $request, string $key): Response
    {
        $email = EmailCatalog::find($key) ?? abort(404);
        $version = (string) $request->query('version', '');
        $version = isset($email['samples'][$version]) ? $version : array_key_first($email['samples']);
        $preview = EmailPreview::of(EmailSamples::all()[$version]);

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
                    ['label' => 'What the person can control', 'text' => EmailCatalog::words($email['controls'])],
                ],
            ],
            'versions' => array_map(fn (string $id, string $label) => ['id' => $id, 'label' => $label], array_keys($email['samples']), $email['samples']),
            'version' => $version,
            'preview' => [
                'subject' => $preview->subject,
                'html' => $preview->framed(),
                'text' => trim($preview->text),
                'unsubscribe' => str_contains($preview->headers, 'List-Unsubscribe'),
            ],
            'values' => array_map(fn (string $name) => [
                'name' => $name,
                'about' => EmailCatalog::VALUES[$name] ?? '',
                'sample' => Str::limit($this->unformatted($preview->values[$name]->plain), 160),
            ], array_keys($preview->values)),
        ]);
    }

    /** A value without its Markdown marks: the words of a link, not its address. */
    private function unformatted(string $value): string
    {
        return str_replace('**', '', preg_replace('/\[([^\]]+)\]\([^)]*\)/', '$1', $value));
    }
}
