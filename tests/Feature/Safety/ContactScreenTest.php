<?php

namespace Tests\Feature\Safety;

use App\Models\CommunityGroup;
use App\Models\User;
use App\Support\Groups\Conversations;
use App\Support\Safety\ContactScreen;
use App\Support\Safety\SafetySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** What counts as a contact detail, what does not, and which accounts are screened. */
class ContactScreenTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function details(): array
    {
        return [
            'email' => ['Write to anna.lee@example.com today', 'email'],
            'email with plus' => ['bob+dogs@mail.example.org', 'email'],
            'email in capitals' => ['ANNA@EXAMPLE.COM', 'email'],
            'email spelled with at and dot' => ['anna (at) example (dot) com', 'email'],
            'email with at in brackets' => ['anna[at]example.com', 'email'],
            'email with the word at' => ['write to anna at example dot com please', 'email'],
            'email with zero width marks' => ["anna@exa\u{200B}mple.com", 'email'],
            'link with scheme' => ['see https://example.net/page?x=1', 'url'],
            'link with www' => ['go to www.example.org', 'url'],
            'bare domain' => ['visit example.com now', 'url'],
            'shortener' => ['bit.ly/abc123', 'url'],
            'messaging link' => ['wa.me/17605551234', 'url'],
            'domain in capitals' => ['Visit EXAMPLE.COM', 'url'],
            'phone with dashes' => ['call 760-555-1234', 'phone'],
            'phone with brackets' => ['call (760) 555 1234', 'phone'],
            'phone with dots' => ['760.555.1234', 'phone'],
            'phone with country code' => ['+1 760 555 1234', 'phone'],
            'phone plain digits' => ['7605551234', 'phone'],
            'phone with full width digits' => ['７６０５５５１２３４', 'phone'],
            'phone international' => ['+44 20 7946 0958', 'phone'],
            'phone digit by digit' => ['7 6 0 5 5 5 1 2 3 4', 'phone_spaced'],
            'phone with dotted digits' => ['7.6.0.5.5.5.1.2.3.4', 'phone_spaced'],
        ];
    }

    /** @dataProvider details */
    public function test_a_contact_detail_is_found(string $text, string $rule): void
    {
        $this->assertContains($rule, ContactScreen::scan($text), "“{$text}” should match {$rule}");
    }

    /** @return array<string, array{string}> */
    public static function ordinary(): array
    {
        return [
            'times' => ['We meet 5:30-7:00 at the park'], 'date' => ['On 12/26/2026 or 2026-12-26'], 'people' => ['We are 12 people, bring 3 chairs'],
            'sentence run together' => ['Bring a coat. Thanks everyone. See you Saturday.Welcome back'], 'abbreviation' => ['e.g. a hat, i.e. a coat, etc.'],
            'at the park' => ['Meet at the park at 5, then dot the i and cross the t'], 'price' => ['It costs $5 @ 3 each'],
            'list of numbers' => ['Rows 1 2 3 4 5 and seats 10 11'], 'zip' => ['Hesperia 92345 and 92345-1234'], 'plain' => ['Where do we park?'],
            'off platform words are off at first' => ['add me on whatsapp'],
        ];
    }

    /** @dataProvider ordinary */
    public function test_ordinary_writing_is_not_a_contact_detail(string $text): void
    {
        $this->assertSame([], ContactScreen::scan($text), "“{$text}” should not match");
    }

    public function test_the_sites_own_address_and_the_allowed_hosts_are_not_contact_details(): void
    {
        config(['app.url' => 'https://mojaverivervalley.org']);
        $this->assertSame([], ContactScreen::scan('Our page is https://mojaverivervalley.org/groups/walkers and www.mojaverivervalley.org too'));
        $this->assertSame([], ContactScreen::scan('Write to office@mojaverivervalley.org'));
        $this->assertContains('url', ContactScreen::scan('See https://evil-mojaverivervalley.org.example.com/x'));

        $this->assertContains('url', ContactScreen::scan('See https://library.example.gov/events'));
        config(['safety.contact.allowed_hosts' => ['library.example.gov']]);
        SafetySettings::forget();
        $this->assertSame([], ContactScreen::scan('See https://library.example.gov/events'));
    }

    public function test_the_off_platform_rule_works_when_it_is_turned_on(): void
    {
        $rules = config('safety.contact.rules');
        foreach ($rules as &$rule) {
            $rule['enabled'] = $rule['key'] === 'off_platform';
        }
        config(['safety.contact.rules' => $rules]);
        SafetySettings::forget();

        $this->assertSame(['off_platform'], ContactScreen::scan('Message me on Telegram'));
        $this->assertSame([], ContactScreen::scan('call 760-555-1234'), 'a rule that is off finds nothing');
    }

    public function test_a_pattern_is_checked_before_it_is_saved(): void
    {
        $this->assertNull(ContactScreen::checkRule(['pattern' => '\bfoo\b', 'must' => ['a foo b'], 'must_not' => ['food']]));
        $this->assertStringContainsString('not a valid', ContactScreen::checkRule(['pattern' => '(unclosed']));
        $this->assertStringContainsString('nearly every post', ContactScreen::checkRule(['pattern' => '.*']));
        $this->assertStringContainsString('nearly every post', ContactScreen::checkRule(['pattern' => '[a-z]']));
        $this->assertStringContainsString('must', ContactScreen::checkRule(['pattern' => '\bfoo\b', 'must' => ['bar']]));
        $this->assertStringContainsString('must not', ContactScreen::checkRule(['pattern' => '\bfoo\b', 'must_not' => ['a foo b']]));
        $this->assertNotNull(ContactScreen::checkRule(['pattern' => '']));
        $this->assertNotNull(ContactScreen::checkRule(['pattern' => str_repeat('a', 801)]));
        $this->assertStringContainsString('slow', ContactScreen::checkRule(['pattern' => '^(\\d+)+$']) ?? 'none');
        // A tilde in a pattern is written as it is.
        $this->assertNull(ContactScreen::checkRule(['pattern' => 'a~b', 'must' => ['xa~by']]));
        // The patterns that come with the site pass their own examples.
        foreach (config('safety.contact.rules') as $rule) {
            $this->assertNull(ContactScreen::checkRule($rule), $rule['key']);
        }
    }

    public function test_only_new_accounts_are_screened_and_not_leaders_or_reviewers(): void
    {
        foreach (['resident', 'administrator'] as $role) {
            Role::findOrCreate($role);
        }
        $group = CommunityGroup::create(['name' => 'Walkers', 'slug' => 'walkers', 'status' => 'active']);
        $person = fn (int $days) => User::factory()->create(['created_at' => now()->subDays($days)])->assignRole('resident');

        $fresh = $person(0);
        $this->assertTrue(ContactScreen::covers($fresh));
        $older = $person(10);
        $this->assertTrue(ContactScreen::covers($older), 'an account with fewer than three posts kept is still covered');

        $topic = Conversations::start($group, null, $leader = $person(10), ['title' => 'x', 'body' => 'y']);
        foreach (range(1, 3) as $i) {
            Conversations::reply($topic, $older, "reply {$i}");
        }
        $this->assertFalse(ContactScreen::covers($older->refresh()));

        $group->appoint($moderator = $person(0), 'moderator');
        $this->assertFalse(ContactScreen::covers($moderator));
        $this->assertFalse(ContactScreen::covers($person(0)->assignRole('administrator')));

        Permission::findOrCreate('moderation.review', 'web');
        $reviewer = $person(0);
        $reviewer->givePermissionTo('moderation.review');
        $this->assertFalse(ContactScreen::covers($reviewer));
    }
}
