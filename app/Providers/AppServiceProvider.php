<?php

namespace App\Providers;

use App\Models\Gallery;
use App\Models\Market;
use App\Models\Outing;
use App\Models\User;
use App\Services\Emails\SavedWording;
use App\Services\Places\CensusGeocoder;
use App\Services\Places\Geocoder;
use App\Services\Places\GeocodioGeocoder;
use App\Support\Emails\EmailWording;
use App\Support\Safety\SafetySettings;
use App\Support\WaitPhrase;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(SavedWording::class);
        $this->app->bind(GeocodioGeocoder::class, fn () => new GeocodioGeocoder(config('services.geocodio.key')));

        // Which service places:locate asks. An unknown name is a mistake in the settings, not a reason to guess.
        $this->app->bind(Geocoder::class, fn ($app) => $app->make(match (config('services.places.geocoder')) {
            'census' => CensusGeocoder::class,
            'geocodio' => GeocodioGeocoder::class,
        }));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configurePublicSubmissionLimits();
        $this->configureGroupLimits();
        ResetPassword::toMailUsing(fn (User $user, string $token) => EmailWording::message(
            'password-reset',
            ['minutes' => (string) config('auth.passwords.'.config('auth.defaults.passwords').'.expire')],
            url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], absolute: false)),
        ));
        // Pictures of outdoor places, galleries and markets are kept by these names, not by class name.
        Relation::morphMap(['outing' => Outing::class, 'gallery' => Gallery::class, 'market' => Market::class]);
    }

    /**
     * /submit-event is open to anonymous visitors and writes to the database, so each address gets a
     * small allowance. The two limits under one name need distinct key prefixes, or they would share
     * a counter. The key is the request IP: behind a proxy such as Cloudflare it is only the visitor's
     * address once the proxy is trusted (not configured; see the Slice 1 plan, section 13), otherwise
     * every visitor would share the proxy's allowance.
     */
    /** Guessing codes and sending email through the join and invite forms. */
    private function configureGroupLimits(): void
    {
        $tooMany = fn (Request $request, array $headers) => back()
            ->with('error', __('groups.refused.too_many', ['wait' => WaitPhrase::for((int) ($headers['Retry-After'] ?? 60))]))
            ->withHeaders($headers);

        RateLimiter::for('group-join', fn (Request $request) => [
            Limit::perMinute(20)->by('group-join:'.$request->ip())->response($tooMany),
            Limit::perHour(100)->by('group-join-hour:'.$request->ip())->response($tooMany),
        ]);
        RateLimiter::for('group-signup', fn (Request $request) => [
            // Many people at one meeting share one address, so this is generous; the limit on one email address is the
            // one that stops the form being used to send mail to someone else. Both are set under Admin > Safety.
            Limit::perHour(SafetySettings::get('join.per_address_hour'))->by('group-signup:'.$request->ip())->response($tooMany),
            Limit::perHour(SafetySettings::get('join.per_email_hour'))->by('group-signup-email:'.sha1(Str::lower((string) $request->input('email', $request->ip()))))->response($tooMany),
        ]);
        // A person joining groups on their own: a few at a time, and not many in a day.
        RateLimiter::for('group-open-join', fn (Request $request) => [
            Limit::perHour(10)->by('group-open-join:'.$request->user()?->id)->response($tooMany),
            Limit::perDay(30)->by('group-open-join-day:'.$request->user()?->id)->response($tooMany),
        ]);
        // A person asking to join groups: a few at a time, and not many in a day.
        RateLimiter::for('group-apply', fn (Request $request) => [
            Limit::perHour(10)->by('group-apply:'.$request->user()?->id)->response($tooMany),
            Limit::perDay(30)->by('group-apply-day:'.$request->user()?->id)->response($tooMany),
        ]);
        RateLimiter::for('group-email-link', fn (Request $request) => [
            Limit::perMinute(30)->by('group-email-link:'.$request->ip())->response($tooMany),
        ]);
        // Counted for each person's link: calendar services fetch many people's from the same addresses.
        RateLimiter::for('group-calendar', fn (Request $request) => [
            Limit::perMinute(30)->by('group-calendar:'.$request->route('user'))->response($tooMany),
        ]);
        RateLimiter::for('group-report', fn (Request $request) => [
            Limit::perHour(20)->by('group-report:'.$request->user()?->id)->response($tooMany),
        ]);
        // The open form for reporting a public page.
        RateLimiter::for('group-concern', fn (Request $request) => [
            Limit::perHour(5)->by('group-concern:'.$request->ip())->response($tooMany),
            Limit::perDay(20)->by('group-concern-day:'.$request->ip())->response($tooMany),
        ]);
        // The open form for reporting a wrong Find Help listing.
        RateLimiter::for('help-report', fn (Request $request) => [
            Limit::perHour(5)->by('help-report:'.$request->ip())->response($tooMany),
            Limit::perDay(20)->by('help-report-day:'.$request->ip())->response($tooMany),
        ]);
        // Reactions and votes.
        RateLimiter::for('group-react', fn (Request $request) => [
            Limit::perMinute(60)->by('group-react:'.$request->user()?->id)->response($tooMany),
        ]);
        RateLimiter::for('group-invite', fn (Request $request) => [
            Limit::perHour(30)->by('group-invite:'.$request->user()?->id)->response($tooMany),
            Limit::perDay(100)->by('group-invite-day:'.$request->user()?->id)->response($tooMany),
        ]);
    }

    private function configurePublicSubmissionLimits(): void
    {
        // The message says what happened and when to come back, but not the numbers behind the limit.
        // $message gets the wait time as a phrase such as "12 minutes".
        $tooMany = fn (string $message) => fn (Request $request, array $headers) => redirect()
            ->route('submit.create')
            ->with('error', sprintf($message, WaitPhrase::for((int) ($headers['Retry-After'] ?? 60))))
            ->withHeaders($headers);

        $notice = 'The limit keeps spam out of the review queue and applies to everyone.';

        // The data the pages read: a page view makes a handful of requests; this is far above that and below a scraper.
        RateLimiter::for('weather-data', fn (Request $request) => Limit::perMinute(240)->by($request->ip()));

        RateLimiter::for('submissions', fn (Request $request) => [
            Limit::perHour(10)->by('hour:'.$request->ip())
                ->response($tooMany("You've reached the limit for event submissions from your connection for now. What you entered is still in the form. Please try again in about %s. {$notice}")),
            Limit::perDay(30)->by('day:'.$request->ip())
                ->response($tooMany("You've reached today's limit for event submissions from your connection. What you entered is still in the form. Please try again in about %s. {$notice}")),
        ]);

        // The Holiday Lights signup form: its own allowance, so a family adding a display does not use up event submissions.
        RateLimiter::for('holiday-signups', fn (Request $request) => [
            Limit::perHour(10)->by('holiday-hour:'.$request->ip())
                ->response($tooMany("You've reached the limit for sending this form from your connection for now. What you entered is still in the form. Please try again in about %s. {$notice}")),
            Limit::perDay(30)->by('holiday-day:'.$request->ip())
                ->response($tooMany("You've reached today's limit for sending this form from your connection. What you entered is still in the form. Please try again in about %s. {$notice}")),
        ]);

        // Looking up a link makes the server fetch that page, which is the costly part, so it has its
        // own limit; opening the empty form is never limited.
        // The per-minute limit stops a burst; the hourly and daily ones stop a steady trickle, which is
        // what would otherwise send thousands of requests a day from this server to someone else's site.
        RateLimiter::for('submission-lookups', fn (Request $request) => $request->filled('url')
            ? [
                Limit::perMinute(6)->by('lookup:'.$request->ip())
                    ->response($tooMany('Too many link lookups in a short time. You can fill in the form by hand now, or try the link again in about %s. The limit applies to everyone.')),
                Limit::perHour(30)->by('lookup-hour:'.$request->ip())
                    ->response($tooMany('You have used the link lookups available from your connection for now. You can fill in the form by hand, or try the link again in about %s. The limit applies to everyone.')),
                Limit::perDay(100)->by('lookup-day:'.$request->ip())
                    ->response($tooMany('You have used today\'s link lookups from your connection. You can fill in the form by hand, or try the link again in about %s. The limit applies to everyone.')),
            ]
            : Limit::none());
    }
}
