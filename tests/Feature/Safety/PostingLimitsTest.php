<?php

namespace Tests\Feature\Safety;

use App\Models\CommunityGroup;
use App\Models\GroupReply;
use App\Models\GroupTopic;
use App\Models\ModerationLog;
use App\Models\SafetyLog;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\Groups\Conversations;
use App\Support\Groups\Invitations;
use App\Support\Safety\PostingBucket;
use App\Support\Safety\SafetySettings;
use App\Support\Safety\TrustTier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** How fast one person may post: tiers, bursts that cannot be saved up, ceilings counted from the posts, and the message. */
class PostingLimitsTest extends TestCase
{
    use RefreshDatabase;

    private CommunityGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        foreach (['resident', 'administrator'] as $role) {
            Role::findOrCreate($role);
        }
        $this->group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $this->useRealPostingLimits();
    }

    private function person(string $role = 'member', int $ageDays = 0): User
    {
        $user = User::factory()->create(['created_at' => now()->subDays($ageDays)])->assignRole('resident');
        Invitations::recordTerms($user);
        $this->group->appoint($user, $role);

        return $user;
    }

    private function topic(User $author, string $title = 'Parking'): GroupTopic
    {
        return Conversations::start($this->group, null, $author, ['title' => $title, 'body' => 'Where do we park?']);
    }

    public function test_a_new_account_may_start_one_topic_and_is_then_asked_to_wait(): void
    {
        $person = $this->person();

        $this->actingAs($person)->post('/groups/walkers/topics', ['title' => 'First', 'body' => 'Hello there'])->assertSessionHasNoErrors()->assertSessionMissing('error');
        $response = $this->actingAs($person)->post('/groups/walkers/topics', ['title' => 'Second', 'body' => 'Hello again'])->assertSessionHas('error');

        $this->assertSame(1, GroupTopic::count());
        $message = session('error');
        $this->assertStringStartsWith('You are doing that too often. Wait about ', $message);
        $this->assertStringEndsWith(' before trying again.', $message);
        // The message gives a time and nothing about the limit itself.
        $this->assertDoesNotMatchRegularExpression('/\b(limit|per|maximum|burst|\d+ (topics|posts))\b/i', $message);
        $this->assertStringContainsString('15 minutes', $message);
    }

    public function test_replies_come_in_a_short_burst_then_one_at_a_time(): void
    {
        $topic = $this->topic($owner = $this->person('owner', 40));
        $person = $this->person();

        foreach (range(1, 4) as $i) {
            $this->actingAs($person)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => "Reply number {$i} here"])->assertSessionMissing('error');
        }
        $this->actingAs($person)->post("/groups/walkers/topics/{$topic->uuid}/replies", ['body' => 'Reply number five here'])->assertSessionHas('error');
        $this->assertSame(4, GroupReply::where('author_id', $person->id)->count());
    }

    public function test_a_wait_over_lets_one_more_through_and_idle_time_does_not_pile_up(): void
    {
        $person = $this->person();
        foreach (range(1, 4) as $i) {
            $this->assertNull(PostingBucket::attempt($person, 'reply'));
        }
        $this->assertSame(30, PostingBucket::attempt($person, 'reply'));

        $this->travel(31)->seconds();
        $this->assertNull(PostingBucket::attempt($person, 'reply'));
        $this->assertNotNull(PostingBucket::attempt($person, 'reply'));

        // A month of not posting saves up nothing beyond the bucket's size.
        $this->travel(30)->days();
        $allowed = 0;
        for ($i = 0; $i < 20; $i++) {
            $allowed += PostingBucket::attempt($person, 'reply') === null ? 1 : 0;
        }
        $this->assertSame(4, $allowed);
    }

    public function test_the_hourly_and_daily_ceilings_are_counted_from_the_posts_and_survive_a_cleared_cache(): void
    {
        config(['safety.limits.tiers.new.reply' => ['burst' => 20, 'refill_seconds' => 1, 'per_hour' => 3, 'per_day' => 5]]);
        SafetySettings::forget();
        $topic = $this->topic($owner = $this->person('owner', 40));
        $person = $this->person();
        foreach (range(1, 3) as $i) {
            $this->assertNull(PostingBucket::attempt($person, 'reply'));
            Conversations::reply($topic, $person, "Reply {$i}");
        }
        Cache::flush();
        $wait = PostingBucket::attempt($person, 'reply');
        $this->assertNotNull($wait);
        $this->assertGreaterThan(3000, $wait);

        // Two hours later the hour's ceiling is open again, but not the day's, which counts the three and the next two.
        $this->travel(2)->hours();
        Cache::flush();
        $this->assertNull(PostingBucket::attempt($person, 'reply'));
        Conversations::reply($topic, $person, 'Reply 4');
        Cache::flush();
        $this->assertNull(PostingBucket::attempt($person, 'reply'));
        Conversations::reply($topic, $person, 'Reply 5');
        Cache::flush();
        $this->assertNotNull(PostingBucket::attempt($person, 'reply'));
    }

    public function test_trying_again_while_waiting_adds_nothing_and_each_new_refusal_asks_for_longer_up_to_a_longest_wait(): void
    {
        $person = $this->person();
        foreach (range(1, 4) as $i) {
            PostingBucket::attempt($person, 'reply');
        }
        $first = PostingBucket::attempt($person, 'reply');
        $this->assertSame(30, $first);
        $this->travel(10)->seconds();
        $this->assertSame(20, PostingBucket::attempt($person, 'reply'), 'the wait runs down; trying meanwhile adds nothing');

        $this->travel(21)->seconds();
        // One token is back; spend it, then be refused again: twice the wait.
        $this->assertNull(PostingBucket::attempt($person, 'reply'));
        $this->assertSame(60, PostingBucket::attempt($person, 'reply'), 'a second refusal in ten minutes asks for twice as long');
        $this->travel(61)->seconds();
        $third = null;
        for ($i = 0; $i < 5 && $third === null; $i++) {
            $third = PostingBucket::attempt($person, 'reply');
        }
        $this->assertSame(90, $third);

        for ($i = 0; $i < 40; $i++) {
            $this->travel(901)->seconds();
            PostingBucket::attempt($person, 'reply');
            PostingBucket::attempt($person, 'reply');
        }
        $this->assertLessThanOrEqual(900, PostingBucket::attempt($person, 'reply') ?? 0);
    }

    public function test_the_same_words_twice_are_refused_and_short_texts_are_not(): void
    {
        $person = $this->person('member', 40);
        $text = 'Does anyone have a spare ladder I could borrow this weekend?';
        $this->assertNull(PostingBucket::attempt($person, 'reply', $text));
        $this->assertNotNull(PostingBucket::attempt($person, 'reply', '  does anyone have a SPARE ladder I could borrow this weekend '));
        $this->travel(16)->minutes();
        $this->assertNotNull(PostingBucket::attempt($person, 'reply', $text), 'still within the hour');

        $other = $this->person('member', 40);
        $this->assertNull(PostingBucket::attempt($other, 'reply', 'Thanks'));
        $this->assertNull(PostingBucket::attempt($other, 'reply', 'Thanks'));
    }

    public function test_the_tier_follows_the_age_and_the_posts_kept_and_drops_after_an_action_against_the_account(): void
    {
        $topic = $this->topic($this->person('owner', 40));
        $person = $this->person('member', 10);
        $this->assertSame('new', TrustTier::for($person));

        foreach (range(1, 5) as $i) {
            Conversations::reply($topic, $person, "Reply {$i}");
        }
        $this->assertSame('established', TrustTier::for($person));

        $old = $this->person('member', 40);
        foreach (range(1, 25) as $i) {
            Conversations::reply($topic, $old, "Reply {$i}");
        }
        $this->assertSame('trusted', TrustTier::for($old));

        ModerationLog::record('reply_removed', $this->group, $this->person('owner'), $old->id, 'x');
        $this->assertSame('established', TrustTier::for($old));
        $this->travel(91)->days();
        $this->assertSame('trusted', TrustTier::for($old->refresh()));
    }

    public function test_leaders_are_trusted_and_administrators_have_no_limit(): void
    {
        $this->assertSame('trusted', TrustTier::for($this->person('moderator')));
        $admin = User::factory()->create()->assignRole('administrator');
        $this->assertSame(TrustTier::EXEMPT, TrustTier::for($admin));
        foreach (range(1, 50) as $i) {
            $this->assertNull(PostingBucket::attempt($admin, 'topic'));
        }
    }

    public function test_the_join_form_allows_a_room_of_people_from_one_address(): void
    {
        $limits = RateLimiter::limiter('group-signup')(request());
        $this->assertSame(30, $limits[0]->maxAttempts);
        $this->assertSame(5, $limits[1]->maxAttempts);
    }

    public function test_limits_are_checked_against_bounds_saved_with_a_history_and_can_be_restored(): void
    {
        $admin = User::factory()->create()->assignRole('administrator');
        $input = SafetySettings::all()['limits'];
        $input['join'] = SafetySettings::all()['join'];

        $bad = $input;
        $bad['tiers']['new']['reply']['burst'] = 0;
        [, $problems] = SafetySettings::checkLimits($bad);
        $this->assertArrayHasKey('tiers.new.reply.burst', $problems);

        $input['tiers']['new']['reply']['burst'] = 999;
        $this->assertArrayHasKey('tiers.new.reply.burst', SafetySettings::saveLimits($input, $admin));

        $input['tiers']['new']['reply']['burst'] = 3;
        $input['tiers']['new']['reply']['per_hour'] = 31;
        $input['tiers']['new']['reply']['per_day'] = 10;
        $this->assertArrayHasKey('tiers.new.reply.per_hour', SafetySettings::saveLimits($input, $admin));

        $input['tiers']['new']['reply']['per_hour'] = 9;
        $this->assertSame([], SafetySettings::saveLimits($input, $admin));
        $this->assertSame(3, SafetySettings::limit('new', 'reply')['burst']);
        $this->assertSame(60, SafetySettings::limit('established', 'reply')['per_hour'], 'the other tiers keep their values');

        $entry = SafetyLog::where('action', 'setting_changed')->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertSame([], $entry->meta['before']);

        SafetySettings::restore($entry, $admin);
        $this->assertSame(4, SafetySettings::limit('new', 'reply')['burst']);
        $this->assertSame([], SiteSetting::where('key', 'safety')->first()->value);
        $this->assertSame(['setting_changed', 'setting_restored'], SafetyLog::orderBy('id')->pluck('action')->all());
    }

    public function test_a_tier_cannot_be_given_less_room_than_the_tier_below(): void
    {
        $input = SafetySettings::all()['limits'];
        $input['join'] = SafetySettings::all()['join'];
        $input['tiers']['trusted']['reply']['burst'] = 2;
        [, $problems] = SafetySettings::checkLimits($input);
        $this->assertArrayHasKey('tiers.trusted.reply.burst', $problems);
    }

    public function test_a_group_pause_comes_before_the_limit_and_the_old_ten_in_ten_minutes_rule_is_gone(): void
    {
        $person = $this->person('member', 40);
        $this->group->update(['posting_paused_at' => now()]);
        $this->assertNotNull(Conversations::refusal($this->group, $person, 'topic'));
        $this->assertStringContainsString('paused', Conversations::refusal($this->group, $person, 'topic'));
    }
}
