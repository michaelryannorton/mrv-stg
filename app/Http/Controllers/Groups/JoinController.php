<?php

namespace App\Http\Controllers\Groups;

use App\Http\Controllers\Controller;
use App\Models\GroupInvitation;
use App\Models\GroupSignup;
use App\Models\User;
use App\Notifications\GroupAccountExists;
use App\Notifications\GroupSignupConfirmation;
use App\Support\Content\MarkdownTree;
use App\Support\Groups\GroupPictures;
use App\Support\Groups\Invitations;
use App\Support\Groups\InviteCode;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Joining a group with an invitation or a code, with or without an account already. */
class JoinController extends Controller implements HasMiddleware
{
    public function __construct(private Invitations $invitations) {}

    /** Off with the Groups switch: nobody can join where Groups is not open. */
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            abort_unless(config('groups.enabled'), 404);

            return $next($request);
        }];
    }

    /** The page for typing a code. */
    public function code(): Response
    {
        return Inertia::render('groups/join/code');
    }

    public function lookup(Request $request): HttpResponse
    {
        $code = InviteCode::normalize($request->validate(['code' => 'required|string|max:60'])['code']);
        if (! $this->invitations->usable($code)) {
            throw ValidationException::withMessages(['code' => __('groups.refused.bad_code')]);
        }

        return redirect()->route('groups.join.show', $code);
    }

    public function show(Request $request, string $code): Response|HttpResponse
    {
        $invitation = $this->invitations->usable($code);
        if (! $invitation) {
            return Inertia::render('groups/join/invalid');
        }

        $user = $request->user();
        if ($user && $invitation->group->membershipFor($user)) {
            return redirect()->route('groups.index');
        }

        $state = match (true) {
            $invitation->group->joins_paused_at !== null => 'paused',
            $user && $invitation->email && Str::lower($user->email) !== $invitation->email => 'wrong-account',
            $user !== null => 'join',
            $invitation->email && User::where('email', $invitation->email)->exists() => 'sign-in',
            default => 'signup',
        };
        if ($state === 'sign-in') {
            redirect()->setIntendedUrl(route('groups.join.show', InviteCode::normalize($code)));
        }

        return Inertia::render('groups/join/show', [
            'state' => $state,
            'code' => InviteCode::normalize($code),
            'email' => $invitation->email,
            'inviter' => $invitation->issuer?->name,
            'needsTerms' => ! $user || ! Invitations::hasAcceptedTerms($user),
            'group' => [
                'name' => $invitation->group->name,
                'city' => $invitation->group->city,
                'picture' => GroupPictures::sources($invitation->group),
                'rules' => MarkdownTree::make((string) $invitation->group->rules),
            ],
        ]);
    }

    public function store(Request $request, string $code): HttpResponse|Response
    {
        $invitation = $this->invitations->usable($code);
        if (! $invitation || $invitation->group->joins_paused_at !== null) {
            return redirect()->route('groups.join.show', $code);
        }

        return $request->user()
            ? $this->joinSignedIn($request, $invitation)
            : $this->joinNew($request, $invitation, InviteCode::normalize($code));
    }

    public function confirm(string $token): Response
    {
        $signup = $this->signup($token);

        return $signup
            ? Inertia::render('groups/join/confirm', [
                'token' => $token,
                'email' => $signup->email,
                'group' => $signup->invitation->group->name,
                'paused' => $signup->invitation->group->joins_paused_at !== null,
            ])
            : Inertia::render('groups/join/invalid');
    }

    /** The account is made here, on a button press, so a mail scanner that opens the link makes nothing. */
    public function confirmStore(Request $request, string $token): HttpResponse|Response
    {
        $signup = $this->signup($token);
        if (! $signup || $request->user() || User::where('email', $signup->email)->exists()) {
            return redirect()->route('groups.join.confirm', $token);
        }

        $user = $this->createAccount($signup->invitation, $signup->name, $signup->email, $signup->password, $signup->terms_version, $signup->adult_confirmed_at);
        if (! $user) {
            return redirect()->route('groups.join.confirm', $token);
        }
        GroupSignup::where('email', $signup->email)->delete();

        return $this->signIn($request, $user, $signup->invitation);
    }

    public function terms(): Response
    {
        return $this->policy('terms', __('groups.policy.terms'));
    }

    public function privacy(): Response
    {
        return $this->policy('privacy', __('groups.policy.privacy'));
    }

    private function policy(string $file, string $title): Response
    {
        return Inertia::render('groups/join/policy', [
            'title' => $title,
            'body' => MarkdownTree::make(File::get(resource_path("markdown/groups/{$file}.md"))),
        ]);
    }

    private function joinSignedIn(Request $request, GroupInvitation $invitation): HttpResponse
    {
        $user = $request->user();
        if ($invitation->email && Str::lower($user->email) !== $invitation->email) {
            return redirect()->route('groups.join.show', $request->route('code'));
        }
        if (! Invitations::hasAcceptedTerms($user)) {
            $request->validate(['adult' => 'accepted', 'terms' => 'accepted'], $this->messages());
        }
        if (! $this->invitations->accept($invitation, $user)) {
            return back()->with('error', __('groups.refused.invitation_unusable'));
        }
        Invitations::recordTerms($user);

        return redirect()->to($this->groupAddress($invitation, $user))->with('success', __('groups.done.joined', ['group' => $invitation->group->name]));
    }

    private function joinNew(Request $request, GroupInvitation $invitation, string $code): HttpResponse|Response
    {
        if ($invitation->email) {
            $request->merge(['email' => $invitation->email]);
        }
        $request->merge(['email' => Str::lower((string) $request->input('email'))]);
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'email' => 'required|email|max:255',
            'password' => ['required', 'confirmed', Password::defaults()],
            'adult' => 'accepted',
            'terms' => 'accepted',
        ], $this->messages());
        $exists = User::where('email', $data['email'])->exists();

        // An invitation sent to this address already proves the person can read it.
        if ($invitation->email) {
            $user = $exists ? null : $this->createAccount($invitation, $data['name'], $data['email'], Hash::make($data['password']), config('groups.terms_version'), now());

            return $user ? $this->signIn($request, $user, $invitation) : redirect()->route('groups.join.show', $code);
        }

        GroupSignup::where('expires_at', '<', now())->delete();
        if ($exists) {
            Notification::route('mail', $data['email'])->notify(new GroupAccountExists($invitation->group->name, $code));
        } else {
            $token = Str::random(48);
            GroupSignup::updateOrCreate(
                ['group_invitation_id' => $invitation->id, 'email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make($data['password']),
                    'token_hash' => hash('sha256', $token),
                    'terms_version' => config('groups.terms_version'),
                    'adult_confirmed_at' => now(),
                    'expires_at' => now()->addHours(GroupSignup::HOURS),
                ],
            );
            Notification::route('mail', $data['email'])->notify(new GroupSignupConfirmation($invitation->group->name, $token));
        }

        return Inertia::render('groups/join/check-email', ['email' => $data['email'], 'group' => $invitation->group->name]);
    }

    private function signup(string $token): ?GroupSignup
    {
        $signup = GroupSignup::with('invitation.group')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first();

        return $signup?->invitation->isUsable() ? $signup : null;
    }

    /** Null, with no account left behind, when the invitation was used up in the meantime. */
    private function createAccount(GroupInvitation $invitation, string $name, string $email, string $passwordHash, string $termsVersion, mixed $adultConfirmedAt): ?User
    {
        return DB::transaction(function () use ($invitation, $name, $email, $passwordHash, $termsVersion, $adultConfirmedAt) {
            $user = new User;
            $user->forceFill(['name' => $name, 'email' => $email, 'password' => $passwordHash, 'email_verified_at' => now()])->save();
            $user->assignRole('resident');
            if (! $this->invitations->accept($invitation, $user)) {
                DB::rollBack();

                return null;
            }
            Invitations::recordTerms($user, $termsVersion, $adultConfirmedAt);

            return $user;
        });
    }

    /** A full page load, because the signed-in page carries a different route list. */
    private function signIn(Request $request, User $user, GroupInvitation $invitation): HttpResponse
    {
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->flash('success', __('groups.done.welcome', ['group' => $invitation->group->name]));

        return Inertia::location($this->groupAddress($invitation, $user));
    }

    private function groupAddress(GroupInvitation $invitation, User $user): string
    {
        $group = $invitation->group->refresh();

        return $group->visibleTo($user) ? route('groups.show', $group->slug) : route('groups.index');
    }

    private function messages(): array
    {
        return [
            'adult.accepted' => __('groups.refused.adult_to_join'),
            'terms.accepted' => __('groups.refused.terms_to_join'),
        ];
    }
}
