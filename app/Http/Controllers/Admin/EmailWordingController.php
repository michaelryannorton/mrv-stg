<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailWordingVersion;
use App\Models\User;
use App\Notifications\EmailWordingChanged;
use App\Services\Emails\SavedWording;
use App\Services\Emails\StaleWording;
use App\Support\Emails\EditableWording;
use App\Support\Emails\EmailPreview;
use App\Support\Emails\WordingCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Changing the words of an email: a draft, looked at and tried out, then published. The screen talks to these with JSON,
 * so that what is typed is not redrawn by a save.
 */
class EmailWordingController extends Controller
{
    private const ZONE = 'America/Los_Angeles';

    public function __construct(private SavedWording $saved) {}

    /** The phrases that several emails share, or that depend on a count or a choice. */
    public function phrases(): Response
    {
        $samples = EditableWording::samples();
        $states = $this->states();

        return Inertia::render('admin/emails/phrases', [
            'phrases' => collect(EditableWording::phrases())->filter(fn (string $label, string $entry) => isset($samples[$entry]))
                ->map(fn (string $label, string $entry) => [
                    'entry' => $entry,
                    'label' => $label,
                    'text' => $states[$entry]['words']['text'] ?? EditableWording::original($entry)['text'],
                    'edited' => isset($states[$entry]['words']),
                    'draft' => $states[$entry]['draft'] ?? false,
                    'guarded' => EditableWording::isGuarded($entry),
                ])->values(),
        ]);
    }

    public function edit(string $entry): Response
    {
        $samples = $this->samples($entry);
        $phrase = str_starts_with($entry, 'phrases.');
        $original = WordingCheck::tidy($entry, EditableWording::original($entry));
        $sample = array_key_first($samples);
        $email = $phrase ? null : EmailController::holding($sample);

        return Inertia::render('admin/emails/edit', [
            'entry' => $entry,
            'title' => $phrase ? EditableWording::phrases()[$entry] : $email['title'],
            'guarded' => EditableWording::isGuarded($entry),
            'back' => $phrase ? null : ['key' => $email['key'], 'version' => $sample],
            'fields' => EditableWording::fields($entry),
            'values' => EditableWording::values($entry, array_keys($samples)),
            'required' => EditableWording::required($entry),
            'samples' => array_map(fn (string $id, string $label) => ['id' => $id, 'label' => $label], array_keys($samples), $samples),
            'original' => $original,
            'words' => $this->saved->draft($entry)?->words ?? $this->saved->published($entry)?->words ?? $original,
            'state' => $this->state($entry),
            'testTo' => request()->user()->email,
        ]);
    }

    /** What is typed, as it would arrive. Nothing is saved. */
    public function preview(Request $request, string $entry): JsonResponse
    {
        $samples = $this->samples($entry);
        $words = WordingCheck::tidy($entry, $request->input('words'));
        $sample = (string) $request->input('sample');
        $preview = $this->render($entry, $words, isset($samples[$sample]) ? $sample : array_key_first($samples));

        return response()->json([
            'subject' => $preview->subject,
            'html' => $preview->framed(),
            'text' => trim($preview->text),
            'problems' => $this->problems($entry, $words, $samples),
        ]);
    }

    /** A draft may still have problems; publishing it may not. */
    public function save(Request $request, string $entry): JsonResponse
    {
        $this->samples($entry);
        $words = WordingCheck::tidy($entry, $request->input('words'));
        foreach (EditableWording::fields($entry) as $field) {
            if (mb_strlen($words[$field['name']] ?? '') > 4 * $field['max']) {
                return response()->json(['message' => "{$field['label']} is far too long to save."], 422);
            }
        }

        return $this->change($entry, fn () => $this->saved->save($entry, $words, $request->user(), $this->token($request)));
    }

    public function publish(Request $request, string $entry): JsonResponse
    {
        $samples = $this->samples($entry);
        $draft = $this->saved->draft($entry);
        $problems = $draft ? $this->problems($entry, $draft->words, $samples) : [];
        if ($problems !== []) {
            return response()->json(['message' => 'Not published. '.$problems[0]['message'], 'problems' => $problems], 422);
        }

        return $this->confirmed($request, $entry)
            ?? $this->change($entry, fn () => $this->saved->publish($entry, $request->user(), $this->token($request)), $request->user());
    }

    public function discard(Request $request, string $entry): JsonResponse
    {
        $this->samples($entry);

        return $this->change($entry, fn () => $this->saved->discard($entry, $this->token($request)));
    }

    public function original(Request $request, string $entry): JsonResponse
    {
        $this->samples($entry);

        return $this->confirmed($request, $entry)
            ?? $this->change($entry, fn () => $this->saved->useOriginal($entry, $request->user(), $this->token($request)), $request->user());
    }

    /** Earlier words become the draft. What is sent does not change until that is published. */
    public function restore(Request $request, string $entry): JsonResponse
    {
        $this->samples($entry);
        $version = $this->saved->history($entry)->findOrFail((int) $request->input('version'));
        $words = WordingCheck::tidy($entry, $version->words ?? EditableWording::original($entry));

        return $this->change($entry, fn () => $this->saved->save($entry, $words, $request->user(), $this->token($request)));
    }

    /** What is typed, sent to the person asking and to no one else. Its links are samples and do not work. */
    public function test(Request $request, string $entry): JsonResponse
    {
        $samples = $this->samples($entry);
        $words = WordingCheck::tidy($entry, $request->input('words'));
        if (($problems = $this->problems($entry, $words, $samples)) !== []) {
            return response()->json(['message' => 'Not sent. '.$problems[0]['message'], 'problems' => $problems], 422);
        }
        $sample = (string) $request->input('sample');
        $preview = $this->render($entry, $words, isset($samples[$sample]) ? $sample : array_key_first($samples));
        $to = $request->user()->email;
        try {
            Mail::send([], [], function ($mail) use ($to, $preview) {
                $mail->to($to)->subject("[Test] {$preview->subject}")->html($preview->html)->text($preview->text);
                if ($preview->replyTo) {
                    $mail->replyTo($preview->replyTo);
                }
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'The test could not be sent. Try again in a few minutes.'], 422);
        }

        return response()->json(['message' => "Sent to {$to}. Its links are samples and do not work."]);
    }

    /** The changed words of the whole set, as a file to keep. */
    public function export(): JsonResponse
    {
        $rows = fn ($query) => $query->orderBy('entry')->get()->mapWithKeys(fn (EmailWordingVersion $row) => [$row->entry => $row->words])->all();
        $newest = EmailWordingVersion::whereNotNull('published_at')->selectRaw('max(id)')->groupBy('entry');

        return response()->json([
            'about' => 'The email wording changed on the Emails screen of '.config('app.url').'. An email that is not here has its original words.',
            'made' => now(self::ZONE)->format('Y-m-d H:i').' Pacific',
            'in_use' => (object) $rows(EmailWordingVersion::whereIn('id', $newest)->whereNotNull('words')),
            'drafts' => (object) $rows(EmailWordingVersion::whereNotNull('draft_of')),
        ], options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Content-Disposition', 'attachment; filename="email-wording-'.now(self::ZONE)->format('Y-m-d').'.json"');
    }

    /**
     * The state of each entry that was ever changed.
     *
     * @return array<string, array{words: array<string, string>|null, draft: bool}>
     */
    public static function states(): array
    {
        $newest = EmailWordingVersion::whereNotNull('published_at')->selectRaw('max(id)')->groupBy('entry');
        $states = [];
        foreach (EmailWordingVersion::whereIn('id', $newest)->orWhereNotNull('draft_of')->get() as $row) {
            $states[$row->entry] ??= ['words' => null, 'draft' => false];
            $row->draft_of === null ? $states[$row->entry]['words'] = $row->words : $states[$row->entry]['draft'] = true;
        }

        return $states;
    }

    /** The samples that show an entry. An entry that cannot be changed, or is of a hidden section, is not found. @return array<string, string> */
    private function samples(string $entry): array
    {
        abort_if(EditableWording::isLocked($entry) || EditableWording::original($entry) === null, 404);

        return EditableWording::samples()[$entry] ?? abort(404);
    }

    /** @param  array<string, string>  $words */
    private function render(string $entry, array $words, string $sample): EmailPreview
    {
        return $this->saved->trying($entry, $words, fn () => EditableWording::preview($sample));
    }

    private function problems(string $entry, array $words, array $samples): array
    {
        return WordingCheck::problems($entry, $words, array_column(EditableWording::values($entry, array_keys($samples)), 'name'));
    }

    private function token(Request $request): string
    {
        return (string) $request->input('token');
    }

    /** For a guarded email, what stops a change that has not come with the administrator's own password. */
    private function confirmed(Request $request, string $entry): ?JsonResponse
    {
        if (! EditableWording::isGuarded($entry)) {
            return null;
        }
        $tries = "email-wording-password:{$request->user()->id}";
        if (RateLimiter::tooManyAttempts($tries, 5)) {
            return response()->json(['message' => 'There were too many wrong passwords. Wait a few minutes, then try again. What is sent has not changed.'], 429);
        }
        $password = $request->input('password');
        if (! is_string($password) || $password === '') {
            return response()->json(['message' => 'Type your password to go on. What is sent has not changed.'], 422);
        }
        if (! Hash::check($password, (string) $request->user()->password)) {
            RateLimiter::hit($tries, 300);

            return response()->json(['message' => 'That is not your password. What is sent has not changed.'], 422);
        }
        RateLimiter::clear($tries);

        return null;
    }

    /** Tells the other administrators that a guarded email reads differently now, and says how that went. */
    private function tell(string $entry, bool $original, User $by): string
    {
        $title = str_starts_with($entry, 'phrases.')
            ? 'Shared phrase: '.EditableWording::phrases()[$entry]
            : EmailController::holding(array_key_first($this->samples($entry)))['title'];
        $administrators = User::role('administrator')->whereNotNull('email')->get();
        $others = $administrators->where('id', '!=', $by->id);
        $told = 0;
        foreach ($others->isEmpty() ? [$by] : $others as $administrator) {
            try {
                $administrator->notify(new EmailWordingChanged($entry, $title, $original, $by->name, now()));
                $told++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return match (true) {
            $told === 0 => 'The email about this change could not be sent, so nobody was told.',
            $others->isEmpty() => 'You are the only administrator, so the email about this change went to you.',
            $told < $others->count() => 'The email about this change did not go to each of the other administrators.',
            default => 'The other administrators were told by email.',
        };
    }

    /** @param  User|null  $by  who brings words into use, for a change that does so */
    private function change(string $entry, callable $change, ?User $by = null): JsonResponse
    {
        $before = $this->saved->published($entry)?->id;
        try {
            $change();
        } catch (StaleWording $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        $now = $this->saved->published($entry);

        return response()->json([
            'told' => $by && $now?->id !== $before && EditableWording::isGuarded($entry) ? $this->tell($entry, $now->words === null, $by) : null,
            'state' => $this->state($entry),
            'words' => $this->saved->draft($entry)?->words ?? $this->saved->published($entry)?->words
                ?? WordingCheck::tidy($entry, EditableWording::original($entry)),
        ]);
    }

    private function state(string $entry): array
    {
        $draft = $this->saved->draft($entry);
        $history = $this->saved->history($entry)->limit(30)->get();
        $live = $history->first();
        $names = User::whereIn('id', $history->pluck('published_by')->push($draft?->updated_by)->filter()->unique())->pluck('name', 'id');
        $when = fn ($time) => $time?->copy()->setTimezone(self::ZONE)->format('M j, Y, g:i A');

        return [
            'token' => $this->saved->token($entry),
            'draft' => $draft ? ['at' => $when($draft->updated_at), 'by' => $names[$draft->updated_by] ?? null] : null,
            'live' => $live?->words !== null ? ['at' => $when($live->published_at), 'by' => $names[$live->published_by] ?? null] : null,
            // The words in the code were changed after these were written, so the two may no longer say the same.
            'originalChanged' => $live?->words !== null && $live->original !== EditableWording::fingerprint($entry),
            'history' => $history->map(fn (EmailWordingVersion $row) => [
                'id' => $row->id,
                'at' => $when($row->published_at),
                'by' => $names[$row->published_by] ?? null,
                'words' => $row->words === null ? 'The original words' : ($row->words['subject'] ?? $row->words['text'] ?? ''),
            ])->all(),
        ];
    }
}
