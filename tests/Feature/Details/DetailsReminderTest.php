<?php

namespace Tests\Feature\Details;

use App\Models\DetailReminder;
use App\Models\Market;
use App\Models\MarketAssignment;
use App\Models\RecordRevision;
use App\Models\User;
use App\Notifications\ConfirmDetails;
use App\Services\Places\Geocoder;
use App\Support\Details\MarketKind;
use App\Support\Details\Reminders;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\PublishesImports;
use Tests\TestCase;

/** The "confirm your details" email for a market's managers: who is asked, the two links, and the one-time sign-in. */
class DetailsReminderTest extends TestCase
{
    use PublishesImports;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.invite_only' => false]);
        CarbonImmutable::setTestNow('2026-12-21 20:00:00 UTC');
        $this->travelTo('2026-12-21 20:00:00 UTC');
        $this->artisan('markets:import', ['--file' => base_path('tests/Fixtures/markets/farmers_markets.json')])->assertSuccessful();
        $this->publishImported(Market::class);
        $this->app->instance(Geocoder::class, new class implements Geocoder
        {
            public function name(): string
            {
                return 'fake';
            }

            public function locate(string $address): ?array
            {
                return ['latitude' => 34.4, 'longitude' => -117.3, 'matched_address' => null];
            }
        });
    }

    private function market(?string $checked = null): Market
    {
        $market = Market::where('is_hidden', false)->orderBy('id')->firstOrFail();
        $market->update(['checked_on' => $checked]);

        return $market;
    }

    private function manager(Market $market): User
    {
        $user = User::factory()->create()->assignRole('market_manager');
        MarketAssignment::create(['market_id' => $market->id, 'user_id' => $user->id, 'status' => 'active', 'started_at' => now()]);

        return $user;
    }

    private function link(Market $market, User $user): string
    {
        return Reminders::link('market', $market, $user);
    }

    public function test_a_market_not_checked_for_ninety_days_asks_its_manager_and_a_checked_one_does_not(): void
    {
        $market = $this->market('2026-09-01');
        $user = $this->manager($market);

        $this->assertSame([$user->id], collect(Reminders::due('2026-12-21'))->pluck('user.id')->all());

        $market->update(['checked_on' => '2026-10-15']);
        $this->assertSame([], Reminders::due('2026-12-21'));
    }

    public function test_a_hidden_market_a_suspended_manager_and_a_person_without_the_role_are_left_out(): void
    {
        $market = $this->market();
        $user = $this->manager($market);

        $market->update(['is_hidden' => true]);
        $this->assertSame([], Reminders::due('2026-12-21'));

        $market->update(['is_hidden' => false]);
        $user->removeRole('market_manager');
        $this->assertSame([], Reminders::due('2026-12-21'));

        $user->assignRole('market_manager');
        $this->assertCount(1, Reminders::due('2026-12-21'));
        $user->forceFill(['suspended_at' => now()])->save();
        $this->assertSame([], Reminders::due('2026-12-21'));
    }

    public function test_the_command_lists_without_sending_and_sends_once_a_month(): void
    {
        Notification::fake();
        $market = $this->market();
        $user = $this->manager($market);

        $this->artisan('details:remind')->expectsOutputToContain('Nothing was sent')->assertSuccessful();
        Notification::assertNothingSent();
        $this->assertSame(0, DetailReminder::count());

        $this->artisan('details:remind', ['--send' => true])->assertSuccessful();
        Notification::assertSentTo($user, ConfirmDetails::class);
        $this->assertSame(1, DetailReminder::where('user_id', $user->id)->count());

        $this->artisan('details:remind', ['--send' => true])->expectsOutputToContain('Nobody is due')->assertSuccessful();
        $this->assertSame(1, DetailReminder::count());

        $this->travelTo('2027-01-25 20:00:00 UTC');
        $this->artisan('details:remind', ['--send' => true])->assertSuccessful();
        $this->assertSame(2, DetailReminder::count());
    }

    public function test_the_email_has_one_button_to_the_signed_link(): void
    {
        Notification::fake();
        $market = $this->market();
        $user = $this->manager($market);
        $this->artisan('details:remind', ['--send' => true])->assertSuccessful();

        Notification::assertSentTo($user, ConfirmDetails::class, function (ConfirmDetails $mail) use ($user, $market) {
            $message = $mail->toMail($user);

            return $message->actionText === 'Review and confirm'
                && str_contains($mail->url, "/details/market/{$market->id}/{$user->id}")
                && str_contains($mail->url, 'signature=');
        });
    }

    public function test_the_link_signs_the_manager_in_and_opens_the_edit_screen_without_marking_anything(): void
    {
        $market = $this->market('2026-08-01');
        $user = $this->manager($market);

        $this->assertGuest();
        $this->get($this->link($market, $user))->assertRedirect("/my-markets/{$market->id}");
        $this->assertAuthenticatedAs($user);

        $this->assertSame('2026-08-01', $market->refresh()->checked_on->toDateString());
        $this->get("/my-markets/{$market->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('markets-admin/edit')->where('manager.due', true)->where('manager.checkedUrl', "/my-markets/{$market->id}/checked")->etc());
    }

    public function test_the_link_can_be_opened_again_so_a_mail_program_that_opens_it_first_does_not_use_it_up(): void
    {
        $market = $this->market('2026-08-01');
        $user = $this->manager($market);
        $link = $this->link($market, $user);

        $this->get($link)->assertRedirect("/my-markets/{$market->id}");
        auth()->logout();
        $this->get($link)->assertRedirect("/my-markets/{$market->id}");
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_confirm_button_marks_the_market_checked_and_answers_the_reminder(): void
    {
        Notification::fake();
        $market = $this->market('2026-08-01');
        $user = $this->manager($market);
        $this->artisan('details:remind', ['--send' => true])->assertSuccessful();

        $this->actingAs($user)->post("/my-markets/{$market->id}/checked")
            ->assertSessionHas('success', "Thanks for confirming! Information about {$market->name} has been marked current.");

        $this->assertSame('2026-12-21', $market->refresh()->checked_on->toDateString());
        $this->assertSame($user->id, $market->updated_by);
        $this->assertNotNull(DetailReminder::firstOrFail()->confirmed_at);
        $this->get("/my-markets/{$market->id}")->assertInertia(fn (Assert $page) => $page->where('manager.due', false)->etc());
    }

    public function test_a_link_that_is_not_signed_has_expired_or_was_changed_is_refused(): void
    {
        $market = $this->market('2026-08-01');
        $user = $this->manager($market);
        $other = Market::where('id', '!=', $market->id)->firstOrFail();

        $this->get("/details/market/{$market->id}/{$user->id}")->assertForbidden();
        $tampered = str_replace("/market/{$market->id}/", "/market/{$other->id}/", $this->link($market, $user));
        $this->get($tampered)->assertForbidden();

        $link = $this->link($market, $user);
        $this->travelTo('2026-12-25 20:00:00 UTC');
        $this->get($link)->assertForbidden();
        $this->assertGuest();
    }

    public function test_a_fetch_that_says_it_is_a_prefetch_does_nothing(): void
    {
        $market = $this->market('2026-08-01');
        $user = $this->manager($market);

        $this->get($this->link($market, $user), ['Sec-Purpose' => 'prefetch'])->assertNoContent();
        $this->get($this->link($market, $user), ['Purpose' => 'preview'])->assertNoContent();

        $this->assertGuest();
        $this->assertSame('2026-08-01', $market->refresh()->checked_on->toDateString());
    }

    public function test_a_person_who_no_longer_looks_after_the_market_gets_the_same_answer_as_a_missing_one(): void
    {
        $market = $this->market('2026-08-01');
        $user = $this->manager($market);
        $link = $this->link($market, $user);

        MarketAssignment::where('user_id', $user->id)->update(['status' => 'ended']);

        $this->get($link)->assertNotFound();
        $this->assertGuest();
    }

    public function test_a_suspended_account_is_not_signed_in_by_the_link(): void
    {
        $market = $this->market('2026-08-01');
        $user = $this->manager($market);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->get($this->link($market, $user))->assertNotFound();
        $this->assertGuest();
    }

    public function test_the_link_opens_while_the_site_is_private(): void
    {
        config(['app.invite_only' => true]);
        $market = $this->market('2026-08-01');
        $user = $this->manager($market);

        $this->get($this->link($market, $user))->assertRedirect("/my-markets/{$market->id}");
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_person_who_needs_the_second_sign_in_step_is_held_at_it_after_the_link(): void
    {
        config(['auth.second_step.enabled' => true]);
        $market = $this->market('2026-08-01');
        $user = $this->manager($market)->assignRole('editor');

        $this->get($this->link($market, $user))->assertRedirect("/my-markets/{$market->id}");
        $this->assertAuthenticatedAs($user);
        $this->get("/my-markets/{$market->id}")->assertRedirect(route('two-step.show'));
    }

    public function test_the_banner_is_not_shown_for_a_market_checked_lately(): void
    {
        $market = $this->market('2026-12-01');
        $user = $this->manager($market);

        $this->actingAs($user)->get("/my-markets/{$market->id}")->assertInertia(fn (Assert $page) => $page->where('manager.due', false)->etc());
    }

    private function admin(): User
    {
        return User::factory()->create()->assignRole('administrator');
    }

    public function test_an_administrator_asks_one_manager_even_when_the_market_was_checked_lately(): void
    {
        Notification::fake();
        $market = $this->market('2026-12-01');
        $user = $this->manager($market);
        $other = $this->manager($market);
        $admin = $this->admin();

        $this->actingAs($admin)->get("/manage/markets/{$market->id}")->assertInertia(fn (Assert $page) => $page
            ->where('reminders.shown', true)->has('reminders.people', 2)
            ->where('reminders.people.0', ['id' => $user->id, 'name' => $user->name, 'asked' => null, 'answered' => null, 'recent' => false])->etc());

        $this->post("/manage/markets/{$market->id}/remind", ['user' => $user->id])->assertSessionHas('success', "Sent to {$user->name}.");

        Notification::assertSentToTimes($user, ConfirmDetails::class, 1);
        Notification::assertNotSentTo($other, ConfirmDetails::class);
        $this->assertSame([$user->id], DetailReminder::pluck('user_id')->all());
        $line = RecordRevision::where('action', 'reminder_sent')->sole();
        $this->assertSame([$admin->id, $market->id, 'markets'], [$line->user_id, $line->record_id, $line->collection]);
        $this->assertSame('2026-12-01', $market->refresh()->checked_on->toDateString());
        $this->get("/manage/markets/{$market->id}")->assertInertia(fn (Assert $page) => $page
            ->where('reminders.people.0.asked', 'Dec 21, 2026')->where('reminders.people.0.recent', true)
            ->where('history.0.action', 'reminder_sent')->etc());
    }

    public function test_a_second_reminder_within_a_month_needs_to_be_asked_for(): void
    {
        Notification::fake();
        $market = $this->market();
        $user = $this->manager($market);
        $this->actingAs($this->admin())->post("/manage/markets/{$market->id}/remind", ['user' => $user->id])->assertSessionHas('success');

        $this->post("/manage/markets/{$market->id}/remind", ['user' => $user->id])
            ->assertSessionHas('error', "Not sent. {$user->name} was already asked on Dec 21, 2026. Use Send again if you still want to.");
        Notification::assertSentToTimes($user, ConfirmDetails::class, 1);

        $this->post("/manage/markets/{$market->id}/remind", ['user' => $user->id, 'again' => true])->assertSessionHas('success');
        Notification::assertSentToTimes($user, ConfirmDetails::class, 2);

        // The command still counts it: nobody is asked by itself again within the month.
        $this->assertSame([], Reminders::due('2026-12-21'));
        $this->travelTo('2027-01-25 20:00:00 UTC');
        $this->post("/manage/markets/{$market->id}/remind", ['user' => $user->id])->assertSessionHas('success');
    }

    public function test_only_an_administrator_can_ask_and_only_a_manager_of_a_market_on_the_page_is_asked(): void
    {
        Notification::fake();
        $market = $this->market();
        $user = $this->manager($market);
        $stranger = User::factory()->create()->assignRole('market_manager');
        $address = "/manage/markets/{$market->id}/remind";

        $editor = User::factory()->create()->assignRole('editor');
        $this->actingAs($editor)->get("/manage/markets/{$market->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('reminders', null)->etc());
        $this->post($address, ['user' => $user->id])->assertForbidden();
        $this->actingAs($user)->post($address, ['user' => $user->id])->assertForbidden();

        $this->actingAs($this->admin())->post($address, ['user' => $stranger->id])->assertSessionHas('error');
        $user->forceFill(['suspended_at' => now()])->save();
        $this->post($address, ['user' => $user->id])->assertSessionHas('error');
        $user->forceFill(['suspended_at' => null])->save();
        $market->update(['is_hidden' => true]);
        $this->post($address, ['user' => $user->id])->assertSessionHas('error');

        Notification::assertNothingSent();
        $this->assertSame(0, DetailReminder::count());
    }

    public function test_a_reminder_that_cannot_be_sent_is_not_recorded(): void
    {
        $market = $this->market();
        $user = $this->manager($market);
        Notification::shouldReceive('send')->andThrow(new \RuntimeException('mail server away'));

        $this->actingAs($this->admin())->post("/manage/markets/{$market->id}/remind", ['user' => $user->id])
            ->assertSessionHas('error', 'The email could not be sent. Try again in a few minutes.');

        $this->assertSame(0, DetailReminder::count());
        $this->assertSame(0, RecordRevision::where('action', 'reminder_sent')->count());
    }

    public function test_a_manager_who_was_asked_sees_the_confirm_box_until_they_answer_or_an_editor_checks(): void
    {
        Notification::fake();
        $market = $this->market('2026-12-01');
        $user = $this->manager($market);
        $box = fn (bool $due) => $this->actingAs($user)->get("/my-markets/{$market->id}")
            ->assertInertia(fn (Assert $page) => $page->where('manager.due', $due)->etc());

        Reminders::send(new MarketKind, $market, $user);
        $box(true);
        $this->post("/my-markets/{$market->id}/checked");
        $box(false);

        Reminders::send(new MarketKind, $market->refresh(), $user);
        $box(true);
        $market->refresh()->update(['checked_on' => '2026-12-22']);
        $box(false);
    }

    public function test_the_kind_finds_the_market_and_its_edit_page(): void
    {
        $market = $this->market();
        $kind = new MarketKind;

        $this->assertSame($market->id, $kind->find($market->id)->id);
        $this->assertSame("/my-markets/{$market->id}", $kind->editPath($market));
        $this->assertNull($kind->find(999999));
    }
}
