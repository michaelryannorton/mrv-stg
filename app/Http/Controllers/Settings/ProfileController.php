<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\GroupMembership;
use App\Models\User;
use App\Models\UserProfile;
use App\Notifications\AccountDeletionRequested;
use App\Rules\ImageDeclared;
use App\Support\Account\EmailChange;
use App\Support\Account\PersonalData;
use App\Support\Account\ProfilePictures;
use App\Support\Content\ContentException;
use App\Support\Emails\StaffNotices;
use App\Support\Groups\QuietHours;
use App\Support\Pictures\ImageDeclaration;
use App\Support\Safety\ContentHolds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A person's own account: name, email address, what their groups see of them, and asking for deletion. */
class ProfileController extends Controller
{
    public function __construct(private EmailChange $emailChange, private ProfilePictures $pictures) {}

    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/profile', [
            'profile' => [
                // What the person wrote last, also while the site holds it for review (see ContentHolds).
                'bio' => ContentHolds::pendingText('bio', $user->id) ?? $user->profile?->bio,
                'city' => $user->profile?->city,
                'picture' => $user->profile?->pictureUrl(),
            ],
            'pendingEmail' => $user->pending_email,
            'deletionRequested' => $user->deletion_requested_at !== null,
            // An administrator's own account is not removed from the site's screens.
            'canAskForDeletion' => ! $user->hasRole('administrator'),
            // Offered to people who are in a group; null hides it.
            'eventEmail' => GroupMembership::where('user_id', $user->id)->where('status', 'active')->exists()
                ? $user->profile?->event_email !== false
                : null,
            'emailTiming' => [
                'from' => $user->profile?->quiet_from,
                'until' => $user->profile?->quiet_until,
                'digest' => (bool) $user->profile?->email_digest,
            ],
            // Offered to staff whose work has a queue; empty hides it.
            'staffEmail' => StaffNotices::of($user),
        ]);
    }

    public function eventEmail(Request $request): RedirectResponse
    {
        $data = $request->validate(['event_email' => 'required|boolean']);
        UserProfile::updateOrCreate(['user_id' => $request->user()->id], ['event_email' => $data['event_email']]);

        return back()->with('success', __('groups.done.email_saved'));
    }

    /** Whether a member of staff is emailed that something of one kind is waiting. */
    public function staffEmail(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['notice' => ['required', Rule::in(array_column(StaffNotices::of($user), 'key'))], 'on' => 'required|boolean']);

        return StaffNotices::choose($user, $data['notice'], $data['on'])
            ? back()->with('success', __('groups.done.email_saved'))
            : back()->with('error', __('account.staff_email_last'));
    }

    /** Quiet hours, in Pacific time, and whether new things arrive as one summary each morning. */
    public function eventEmailTiming(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'quiet_from' => 'nullable|integer|between:0,23',
            'quiet_until' => 'nullable|integer|between:0,23',
            'email_digest' => 'required|boolean',
        ]);
        $from = isset($data['quiet_from']) ? (int) $data['quiet_from'] : null;
        $until = isset($data['quiet_until']) ? (int) $data['quiet_until'] : null;
        if (! QuietHours::valid($from, $until)) {
            throw ValidationException::withMessages(['quiet_from' => __('groups.refused.quiet_hours')]);
        }
        UserProfile::updateOrCreate(['user_id' => $request->user()->id], ['quiet_from' => $from, 'quiet_until' => $until, 'email_digest' => $data['email_digest']]);

        return back()->with('success', __('groups.done.email_saved'));
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $user->fill(['name' => $data['name']])->save();

        if ($data['email'] !== $user->email) {
            $allowed = RateLimiter::attempt("email-change:{$user->id}", 5, fn () => true, 3600);
            if (! $allowed) {
                throw ValidationException::withMessages(['email' => __('account.email_asked_too_often')]);
            }
            $this->emailChange->request($user, $data['email']);
        }

        return to_route('profile.edit');
    }

    /** What the people in a person's groups see beside their name. */
    public function about(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bio' => 'nullable|string|max:300',
            'city' => 'nullable|string|max:80',
            'picture' => 'nullable|file|max:15360',
            'no_ai' => [new ImageDeclared],
            'remove_picture' => 'boolean',
        ]);
        $profile = UserProfile::firstOrNew(['user_id' => $request->user()->id]);

        if ($file = $request->file('picture')) {
            try {
                $this->pictures->replace($profile, $file->getRealPath());
                $declare = true;
            } catch (ContentException $e) {
                throw ValidationException::withMessages(['picture' => $e->getMessage()]);
            }
        } elseif ($request->boolean('remove_picture')) {
            $this->pictures->remove($profile);
        }
        $profile->fill(['city' => $data['city'] ?? null]);
        $bio = trim((string) ($data['bio'] ?? ''));
        $pending = ContentHolds::pendingText('bio', $profile->user_id);
        if ($pending !== null && $bio === $pending) {
            // Sent again as it was shown: still waiting, nothing to change.
        } elseif ($bio !== '' && $bio !== (string) $profile->bio && ContentHolds::holdField('bio', $profile->user_id, null, $request->user(), $bio)) {
            // A new account's introduction that holds contact details waits for a reviewer; the live one stays as it was.
        } else {
            ContentHolds::replace('bio', $profile->user_id);
            $profile->fill(['bio' => $data['bio'] ?? null]);
        }
        $profile->save();
        if (isset($declare)) {
            ImageDeclaration::record('profile_picture', $profile->user_id, $request->user());
        }

        return to_route('profile.edit');
    }

    public function showEmail(Request $request, int $user, string $hash): Response
    {
        abort_unless($request->user()->id === $user, 403);
        $pending = $request->user()->pending_email;

        return Inertia::render('settings/confirm-email', [
            'email' => $pending !== null && hash_equals(sha1($pending), $hash) ? $pending : null,
            'action' => $request->fullUrl(),
        ]);
    }

    /** A button press, not the link itself, so a mail scanner that opens the link changes nothing. */
    public function confirmEmail(Request $request, int $user, string $hash): RedirectResponse
    {
        abort_unless($request->user()->id === $user, 403);

        return $this->emailChange->confirm($request->user(), $hash)
            ? to_route('profile.edit')->with('success', __('account.email_changed'))
            : to_route('profile.edit')->with('error', __('account.email_link_stale'));
    }

    public function cancelEmail(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['pending_email' => null])->save();

        return to_route('profile.edit');
    }

    public function askForDeletion(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasRole('administrator'), 403);
        $request->validate(['current_password' => ['required', 'current_password']]);

        if ($user->deletion_requested_at === null) {
            $user->forceFill(['deletion_requested_at' => now()])->save();
            // The request is stored either way; the Users page marks it if the mail fails.
            foreach (User::role('administrator')->whereNotNull('email')->get() as $administrator) {
                try {
                    $administrator->notify(new AccountDeletionRequested($user->id));
                } catch (\Throwable $e) {
                    Log::error("Deletion request notice failed for user {$administrator->id}: {$e->getMessage()}");
                }
            }
        }

        return to_route('profile.edit');
    }

    public function withdrawDeletion(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['deletion_requested_at' => null])->save();

        return to_route('profile.edit');
    }

    /** The password again, then the file can be fetched for a few minutes. */
    public function prepareData(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $request->session()->put('data_download_until', now()->addMinutes(5)->getTimestamp());

        return back()->with('status', 'data-ready');
    }

    public function data(Request $request): HttpResponse|RedirectResponse
    {
        if ($request->session()->get('data_download_until', 0) < now()->getTimestamp()) {
            return redirect()->route('profile.edit');
        }
        $name = 'mojave-river-valley-my-data-'.now('America/Los_Angeles')->toDateString().'.json';

        return response(json_encode(PersonalData::for($request->user()), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->header('Content-Type', 'application/json; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="'.$name.'"')
            ->header('Cache-Control', 'no-store');
    }
}
