<?php

namespace Tests\Feature\Safety;

use App\Models\CommunityGroup;
use App\Models\ContentHold;
use App\Models\GroupTopic;
use App\Models\User;
use App\Support\Groups\Invitations;
use App\Support\Safety\ContentHolds;
use App\Support\Safety\LanguageScreen;
use App\Support\Safety\SafetySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** A listed offensive word holds a text from anyone but a reviewer, whatever the age of the account. */
class LanguageScreenTest extends TestCase
{
    use RefreshDatabase;

    private const WORDS = ['fuck*', 'shit', 'piss off', 'ass'];

    public function test_words_are_found_whole_and_in_their_common_disguises(): void
    {
        foreach (['What the fuck', 'FUCKING hell', 'f.u.c.k this', 'f u c k this', 'fuuuuck', 'sh1t', '$hit happens', 'sh​it', 'go piss   off', 'you ass.'] as $text) {
            $this->assertTrue(LanguageScreen::scan($text, self::WORDS), $text);
        }
        foreach (['Pass the salt', 'A classic assessment', 'The shitake mushrooms', 'Scunthorpe', 'Shiitake and rice', 'Please assist', 'I a m here', 'It is 5 a.m.'] as $text) {
            $this->assertFalse(LanguageScreen::scan($text, self::WORDS), $text);
        }
    }

    public function test_a_word_must_be_usable(): void
    {
        $this->assertNull(LanguageScreen::regex('a'));
        $this->assertNull(LanguageScreen::regex('ab*'));
        $this->assertNull(LanguageScreen::regex('bad/word'));
        $this->assertNotNull(LanguageScreen::regex('piss off'));
        $this->assertSame(['one', 'two words'], LanguageScreen::parse("One\n\n two words \nONE"));
    }

    public function test_a_topic_with_a_listed_word_is_held_silently_even_for_an_established_account(): void
    {
        config(['app.invite_only' => true, 'groups.enabled' => true]);
        Notification::fake();
        foreach (['resident', 'administrator'] as $role) {
            Role::findOrCreate($role);
        }
        $group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $old = User::factory()->create(['created_at' => now()->subYears(2)])->assignRole('resident');
        Invitations::recordTerms($old);
        $group->appoint($old, 'member');
        $admin = User::factory()->create()->assignRole('administrator');
        $other = User::factory()->create()->assignRole('resident');
        Invitations::recordTerms($other);
        $group->appoint($other, 'member');

        $this->assertSame(['language'], ContentHolds::screen($old, 'Some shit here'), 'on at first, with the starting list');
        $saved = SafetySettings::all()['contact'];
        SafetySettings::saveContact(['language' => ['enabled' => true, 'words' => ['fuck*']]] + $saved, $admin);
        SafetySettings::forget();

        $this->assertSame(['language'], ContentHolds::screen($old, 'What the fuck is that'));
        $this->assertNull(ContentHolds::screen($old, 'What is that'));
        $this->assertNull(ContentHolds::screen($admin, 'What the fuck is that'), 'a reviewer is not read');

        $this->actingAs($old)->post('/groups/walkers/topics', ['title' => 'Hello', 'body' => 'What the fuck is that']);
        $topic = GroupTopic::withoutGlobalScopes()->firstOrFail();
        $this->assertNotNull($topic->screened_at);
        $this->assertSame(['language'], ContentHold::firstOrFail()->rules);
        $this->actingAs($other)->get('/groups/walkers/topics')->assertInertia(fn ($page) => $page->has('topics', 0));
    }

    public function test_the_settings_screen_saves_the_words_and_refuses_one_that_cannot_be_used(): void
    {
        Role::findOrCreate('administrator');
        $admin = User::factory()->create()->assignRole('administrator');
        $form = fn (array $over) => $over + [
            'new_account_hours' => 24, 'new_account_posts' => 3, 'allowed_hosts' => '',
            'rules' => SafetySettings::get('contact.rules'),
        ];

        $this->actingAs($admin)->put('/admin/safety/settings/contact', $form(['language_on' => true, 'language_words' => "Damn*\nbad phrase"]))->assertSessionHasNoErrors();
        $this->assertSame(['damn*', 'bad phrase'], SafetySettings::get('contact.language.words'));
        $this->assertTrue(SafetySettings::get('contact.language.enabled'));

        $this->actingAs($admin)->put('/admin/safety/settings/contact', $form(['language_on' => true, 'language_words' => "ok\nfine"]))->assertSessionHasErrors('language_words');
        $this->actingAs($admin)->put('/admin/safety/settings/contact', $form(['language_words' => 'damn']))->assertSessionHasNoErrors();
        $this->assertFalse(SafetySettings::get('contact.language.enabled'));
    }
}
